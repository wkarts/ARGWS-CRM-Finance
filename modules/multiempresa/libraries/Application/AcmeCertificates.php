<?php
declare(strict_types=1);
namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;
use Multiempresa\Infrastructure\{AdvisoryLock,Files};
use Multiempresa\Integration\{Acme,Cloudflare,TlsPublisher};

/** Progress is persisted between Perfex cron runs, including ownership of any temporary TXT. */
final class AcmeCertificates
{
    private const STATE = 'acme_wildcard_state';

    public function __construct(
        private App $app,
        private ?Acme $client = null,
        private ?Cloudflare $dns = null,
        private ?TlsPublisher $publisher = null,
        private $resolve = null,
        private $clock = null
    ) {}

    private function now(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }

    public static function defaults(): array
    {
        return ['enabled'=>false,'domain'=>'','email'=>'','mode'=>'staging','zone_id'=>'','token'=>'','alias'=>'','agreed'=>false];
    }

    public function settings(array $input, array $previous): array
    {
        $value = array_intersect_key(array_replace($previous, $input), self::defaults());
        foreach (['domain','email','mode','zone_id','token','alias'] as $field) {
            if (!is_string($value[$field]) || strlen($value[$field]) > 512 || preg_match('/[\x00-\x1f\x7f]/',$value[$field])) {
                throw new Failure('acme_configuration', 'Os campos do Let’s Encrypt contêm valores inválidos.');
            }
            $value[$field] = trim($value[$field]);
        }
        if ($value['token'] === '') {
            $value['token'] = $previous['token'];
        }
        $value['token'] = preg_replace('/\ABearer\s+/i', '', $value['token']);
        foreach (['enabled','agreed'] as $key) {
            $value[$key] = filter_var($value[$key], FILTER_VALIDATE_BOOL);
        }
        if (!in_array($value['mode'], ['staging','production'], true)) {
            throw new Failure('acme_environment', 'Selecione homologação ou produção.');
        }
        if ($value['domain'] !== '') {
            $value['domain'] = GlobalSettings::dnsDomain($value['domain']);
        }
        if ($value['alias'] !== '') {
            $value['alias'] = GlobalSettings::dnsDomain($value['alias']);
        }
        $value['zone_id'] = strtolower($value['zone_id']);
        if ($value['enabled'] && ($value['domain'] === '' || !filter_var($value['email'], FILTER_VALIDATE_EMAIL)
            || !$value['agreed'] || !preg_match('/\A[a-f0-9]{32}\z/',$value['zone_id']) || $value['token'] === '')) {
            throw new Failure('acme_configuration', 'Informe domínio base, e-mail, ID e token da zona DNS e aceite os termos do Let’s Encrypt.');
        }
        $state = $this->load(self::STATE);
        if (isset($state['job']) && !hash_equals($state['profile'], $this->profile($value))) {
            throw new Failure('acme_in_progress', 'Há uma emissão em andamento. Desative o Let’s Encrypt e aguarde o cron remover o TXT antes de trocar domínio, zona ou ambiente.',409);
        }
        return $value;
    }

    private function profile(array $cfg): string
    {
        return hash('sha256', json_encode([$cfg['domain'],$cfg['mode'],$cfg['email'],$cfg['zone_id'],$cfg['alias']], JSON_THROW_ON_ERROR));
    }

    private function load(string $key): array
    {
        $row = $this->app->db->one('SELECT value FROM pme_settings WHERE name=?',[$key]);
        return $row ? $this->app->vault->open($row['value']) : [];
    }

    private function save(string $key, array $value): void
    {
        $payload = $this->app->vault->seal($value);
        $this->app->db->transaction(function () use ($key,$payload): void {
            $updated = $this->app->db->exec('UPDATE pme_settings SET value=? WHERE name=?',[$payload,$key]);
            if ($updated === 0 && !$this->app->db->one('SELECT name FROM pme_settings WHERE name=?',[$key])) {
                $this->app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)',[$key,$payload]);
            }
        });
    }

    private function resultKey(array $cfg): string
    {
        return 'acme_result:'.substr(hash('sha256',$cfg['mode'].'|'.$cfg['domain']),0,48);
    }

    private function remember(array $cfg, array $state): void
    {
        $this->save($this->resultKey($cfg), array_intersect_key($state,array_flip(['status','expires_at','next_at'])));
    }

    public function assertRemovalSafe(array $cfg): void
    {
        if ($cfg['enabled'] || isset($this->load(self::STATE)['job'])) {
            throw new Failure('acme_uninstall', 'Desative o Let’s Encrypt no card e aguarde o cron concluir a limpeza antes de remover o módulo.',409);
        }
    }

    public function status(array $cfg): array
    {
        $state = $this->load(self::STATE);
        if (($state['profile'] ?? '') !== $this->profile($cfg)) {
            $state = $this->load($this->resultKey($cfg));
        }
        $phase = $state['job']['phase'] ?? null;
        $labels = [
            'account'=>'Registrando conta ACME','order'=>'Solicitando certificado','authorize'=>'Aguardando desafio',
            'txt'=>'Criando TXT temporário','propagate'=>'Aguardando propagação DNS','challenge'=>'Enviando validação',
            'verify'=>'Aguardando validação do Let’s Encrypt','key'=>'Preparando chave e CSR','finalize'=>'Finalizando pedido',
            'download'=>'Baixando certificado','cleanup'=>'Removendo TXT temporário','publish'=>'Aguardando publicação no servidor HTTPS',
            'cancel'=>'Cancelando pedido e removendo TXT',
        ];
        $status = $phase ? ($labels[$phase] ?? 'Em andamento') : match($state['status'] ?? '') {
            'published'=>'Certificado instalado no servidor',
            'staging_ok'=>'Emissão validada em homologação',
            'cancelled'=>'Pedido cancelado',
            default=>$cfg['enabled'] ? 'Aguardando cron do Perfex' : 'Desativado',
        };
        return [
            'status'=>$status,'domain'=>$cfg['domain'],'mode'=>$cfg['mode'],'error'=>$state['error'] ?? '',
            'expires_at'=>$state['expires_at'] ?? null,'next_at'=>$state['next_at'] ?? null,'checked_at'=>$state['checked_at'] ?? null,
        ];
    }

    public function tick(): void
    {
        $cfg = (new GlobalSettings($this->app))->get();
        if (!$cfg['acme']['enabled'] && !isset($this->load(self::STATE)['job'])) {
            return;
        }
        try {
            $lock = new AdvisoryLock($this->app, 'acme-wildcard');
        } catch (Failure $failure) {
            if ($failure->reason === 'operation_busy') {
                return;
            }
            throw $failure;
        }
        try {
            $settings = (new GlobalSettings($this->app))->get();
            if ($settings['dns']['dry_run']) {
                return;
            }
            $cfg = $settings['acme'];
            $profile = $this->profile($cfg);
            $state = $this->load(self::STATE);
            if (($state['profile'] ?? '') !== $profile) {
                $state = ['profile'=>$profile] + $this->load($this->resultKey($cfg));
            }
            $job = $state['job'] ?? null;
            if ((!$cfg['enabled'] && !$job) || (($state['next_at'] ?? 0) > $this->now() && ($cfg['enabled'] || ($job['phase'] ?? null) === 'cancel'))) {
                return;
            }
            if (!$job) {
                $job = ['phase'=>'account','deadline'=>$this->now() + 86400];
            }
            if (!$cfg['enabled']) {
                unset($state['next_at']);
            }
            if (!$cfg['enabled'] || ($this->now() > $job['deadline'] && !in_array($job['phase'], ['cleanup','publish'], true))) {
                $job['phase'] = 'cancel';
            }
            $state['job'] = $job;
            $state['checked_at'] = $this->now();
            // This also persists the cancellation before an external mutation.
            $this->save(self::STATE, $state);
            try {
                $this->advance($cfg,$state);
                if (($state['next_at'] ?? 0) <= $this->now()) {
                    unset($state['next_at']);
                }
                unset($state['error'], $state['failures']);
            } catch (\Throwable $failure) {
                $state['failures'] = min(10, (int)($state['failures'] ?? 0) + 1);
                $pause = min(3600, 60 * (2 ** $state['failures']));
                $state['error'] = $failure instanceof Failure ? $failure->getMessage() : 'Falha interna na emissão TLS. Verifique o suporte a OpenSSL, cURL e o publicador.';
                if ($failure instanceof Failure) {
                    $pause = max($pause, (int)($failure->diagnostic['retry_after'] ?? 0));
                }
                $state['next_at'] = $this->now() + $pause;
            }
            $this->save(self::STATE, $state);
        } finally {
            $lock->close();
        }
    }

    private function advance(array $cfg, array &$state): void
    {
        $job = &$state['job'];
        $phase = $job['phase'];
        $publisher = $this->publisher ?? new TlsPublisher();
        $dns = $this->dns ?? new Cloudflare($this->app);
        if ($phase === 'cancel') {
            $this->clean($cfg,$job,$dns);
            unset($state['job']);
            $state['status'] = 'cancelled';
            $state['next_at'] = $this->now() + 900;
            return;
        }
        if ($phase === 'cleanup') {
            $this->clean($cfg,$job,$dns);
            if ($cfg['mode'] === 'staging') {
                $state['status'] = 'staging_ok';
                // Homologation does not change or renew the production installation.
                $state['next_at'] = $job['expires_at'];
                $state['expires_at'] = $job['expires_at'];
                $this->remember($cfg,$state);
                unset($state['job']);
            } else {
                $job['phase'] = 'publish';
            }
            return;
        }
        if ($phase === 'publish') {
            if ($job['expires_at'] <= $this->now() + 3600) {
                throw new Failure('acme_expiry', 'O certificado pendente expirou. Desative a integração para descartar o pedido.');
            }
            $publisher->request($cfg['domain'],'publish',['chain'=>$job['chain'],'key'=>$job['private_key']]);
            $state['expires_at'] = $job['expires_at'];
            $state['status'] = 'published';
            $state['next_at'] = max($this->now() + 3600, $job['expires_at'] - intdiv($job['expires_at']-$job['issued_at'],3) + random_int(0,900));
            $this->remember($cfg,$state);
            unset($state['job']);
            return;
        }
        if ($phase === 'txt') {
            $this->checkAlias($cfg);
            if (!$this->challengeRecords($cfg,$job,$dns)) {
                $dns->api($this->dnsCredentials($cfg),'POST','/dns_records',[
                    'type'=>'TXT','name'=>$job['txt_host'],'content'=>$job['txt_value'],'ttl'=>120,'comment'=>$job['tag'],
                ]);
            }
            $job['phase'] = 'propagate';
            return;
        }
        if ($phase === 'propagate') {
            $this->checkAlias($cfg);
            foreach ($this->records($job['txt_host'],DNS_TXT) as $record) {
                if (($record['txt'] ?? '') === $job['txt_value']) {
                    $job['phase'] = 'challenge';
                    return;
                }
            }
            $state['next_at'] = $this->now() + 45;
            return;
        }
        if ($phase === 'key') {
            [$job['private_key'],$job['csr']] = $this->csr($cfg['domain']);
            $job['phase'] = 'finalize';
            return;
        }

        $client = $this->client ?? new Acme($cfg['mode']);
        $accountKey = 'acme_account:'.substr(hash('sha256',$cfg['mode'].'|'.$cfg['email']),0,48);
        $account = $this->load($accountKey);
        if ($phase === 'account') {
            if ($cfg['mode'] === 'production') {
                $publisher->request($cfg['domain'],'status');
            }
            $this->checkAlias($cfg);
            $dns->records($this->dnsCredentials($cfg),$this->target($cfg));
            if (!$account) {
                $account = ['key'=>Acme::key()];
                $this->save($accountKey,$account);
            }
            if (empty($account['kid'])) {
                $response = $client->post($client->endpoint('newAccount'),$account['key'],null,[
                    'termsOfServiceAgreed'=>true,'contact'=>['mailto:'.$cfg['email']],
                ]);
                $client->result($response,[200,201]);
                $account['kid'] = $client->url($response['headers']['location'] ?? '');
                $this->save($accountKey,$account);
            }
            $job['phase'] = 'order';
            return;
        }
        $key = $account['key'];
        $kid = $account['kid'];
        if ($phase === 'order') {
            $response = $client->post($client->endpoint('newOrder'), $key,$kid,[
                'identifiers'=>[['type'=>'dns','value'=>'*.'.$cfg['domain']]],
            ]);
            $order = $client->result($response,[201]);
            if (count($order['authorizations'] ?? []) !== 1) {
                throw new Failure('acme_authorization','O pedido ACME retornou uma autorização inesperada.');
            }
            $job['order'] = $client->url($response['headers']['location'] ?? '');
            $job['authorization'] = $client->url($order['authorizations'][0] ?? '');
            $job['finalize'] = $client->url($order['finalize'] ?? '');
            $job['phase'] = 'authorize';
            return;
        }
        if (in_array($phase,['authorize','verify'],true)) {
            $response = $client->post($job['authorization'],$key,$kid,null);
            $authorization = $client->result($response,[200]);
            if (($authorization['wildcard'] ?? false) !== true || ($authorization['identifier']['type'] ?? '') !== 'dns'
                || ($authorization['identifier']['value'] ?? '') !== $cfg['domain']) {
                throw new Failure('acme_scope','A autorização do Let’s Encrypt não corresponde ao wildcard solicitado.');
            }
            $status = $authorization['status'] ?? '';
            if ($status === 'valid') {
                $job['phase'] = 'key';
                return;
            }
            if ($status !== 'pending') {
                $job['phase'] = 'cancel';
                throw new Failure('acme_authorization','O Let’s Encrypt recusou a autorização DNS. Confira o apontamento e a propagação do TXT.');
            }
            if ($phase === 'verify') {
                foreach ($authorization['challenges'] ?? [] as $challenge) {
                    if (($challenge['url'] ?? '') === $job['challenge'] && ($challenge['status'] ?? '') === 'pending') {
                        $job['phase'] = 'challenge';
                        break;
                    }
                }
                $state['next_at'] = $this->now() + Acme::retry($response);
                return;
            }
            foreach ($authorization['challenges'] ?? [] as $challenge) {
                if (($challenge['type'] ?? '') !== 'dns-01') {
                    continue;
                }
                $token = (string)($challenge['token'] ?? '');
                if (!preg_match('/\A[A-Za-z0-9_-]{22,256}\z/', $token)) {
                    break;
                }
                $job['challenge'] = $client->url($challenge['url'] ?? '');
                $job['txt_host'] = $this->target($cfg);
                $job['txt_value'] = Acme::dnsValue($token,$key);
                $job['tag'] = 'multiempresa-acme:'.substr($this->app->vault->mac('acme:'.$job['order'].':'.$job['txt_value']),0,40);
                $job['phase'] = 'txt';
                return;
            }
            throw new Failure('acme_challenge','O pedido ACME não retornou um desafio DNS-01 válido.');
        }
        if ($phase === 'challenge') {
            $job['phase'] = 'verify';
            $state['next_at'] = $this->now() + 60;
            $this->save(self::STATE,$state);
            $response = $client->post($job['challenge'],$key,$kid,new \stdClass());
            $client->result($response,[200]);
            $state['next_at'] = $this->now() + Acme::retry($response);
            return;
        }
        if ($phase === 'finalize') {
            $response = $client->post($job['order'],$key,$kid,null);
            $order = $client->result($response,[200]);
            if (($order['status'] ?? '') === 'ready') {
                $response = $client->post($job['finalize'],$key,$kid,['csr'=>$job['csr']]);
                $order = $client->result($response,[200]);
            }
            if (($order['status'] ?? '') === 'invalid') {
                $job['phase'] = 'cancel';
                throw new Failure('acme_order','O Let’s Encrypt recusou o pedido de certificado.');
            }
            if (($order['status'] ?? '') !== 'valid') {
                $state['next_at'] = $this->now() + Acme::retry($response);
                return;
            }
            $job['certificate'] = $client->url($order['certificate'] ?? '');
            $job['phase'] = 'download';
            return;
        }
        if ($phase === 'download') {
            $response = $client->post($job['certificate'],$key,$kid,null,'application/pem-certificate-chain');
            $client->result($response,[200],false);
            $parsed = @openssl_x509_parse($response['body']);
            if (!$parsed || ($parsed['extensions']['subjectAltName'] ?? '') !== 'DNS:*.'.$cfg['domain']
                || !@openssl_x509_check_private_key($response['body'],$job['private_key'])
                || (int)$parsed['validTo_time_t'] <= $this->now()+3600
                || (int)$parsed['validFrom_time_t'] > $this->now()+300) {
                throw new Failure('acme_certificate','O certificado baixado não corresponde ao domínio e à chave do pedido.');
            }
            $job['chain'] = $response['body'];
            $job['issued_at'] = (int)$parsed['validFrom_time_t'];
            $job['expires_at'] = (int)$parsed['validTo_time_t'];
            $job['phase'] = 'cleanup';
            return;
        }
        throw new Failure('acme_phase','Etapa ACME inválida.');
    }

    private function target(array $cfg): string
    {
        return $cfg['alias'] ?: '_acme-challenge.'.$cfg['domain'];
    }

    private function dnsCredentials(array $cfg): array
    {
        return ['zone_id'=>$cfg['zone_id'],'token'=>$cfg['token']];
    }

    private function records(string $host, int $type): array
    {
        $records = $this->resolve !== null ? ($this->resolve)($host,$type) : @dns_get_record($host.'.',$type);
        return $records ?: [];
    }

    private function checkAlias(array $cfg): void
    {
        $source = '_acme-challenge.'.$cfg['domain'];
        $aliases = $this->records($source,DNS_CNAME);
        if (!$aliases && $cfg['alias'] === '') {
            return;
        }
        if ($cfg['alias'] !== '' && count($aliases) === 1 && strtolower(rtrim($aliases[0]['target'] ?? '', '.')) === $cfg['alias']) {
            return;
        }
        throw new Failure('acme_delegation','O CNAME do desafio DNS deve apontar exatamente para o destino de validação configurado.');
    }

    private function challengeRecords(array $cfg, array $job, Cloudflare $dns): array
    {
        return array_values(array_filter($dns->records($this->dnsCredentials($cfg),$job['txt_host']), static function(array $record) use ($job): bool {
            return ($record['type'] ?? '') === 'TXT' && strtolower(rtrim($record['name'] ?? '', '.')) === $job['txt_host']
                && trim($record['content'] ?? '', '"') === $job['txt_value'] && ($record['comment'] ?? '') === $job['tag']
                && preg_match('/\A[a-f0-9]{32}\z/', $record['id'] ?? '');
        }));
    }

    private function clean(array $cfg, array $job, Cloudflare $dns): void
    {
        if (empty($job['txt_host'])) {
            return;
        }
        foreach ($this->challengeRecords($cfg,$job,$dns) as $record) {
            $dns->api($this->dnsCredentials($cfg),'DELETE','/dns_records/'.$record['id']);
        }
    }

    private function csr(string $domain): array
    {
        $pem = Acme::key();
        $key = openssl_pkey_get_private($pem);
        $filename = $this->app->state('acme/req-'.bin2hex(random_bytes(12)).'.cnf');
        Files::write($filename, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:*.{$domain}\n");
        try {
            $csr = openssl_csr_new(['commonName'=>'*.'.$domain],$key,[
                'config'=>$filename,'digest_alg'=>'sha256','req_extensions'=>'v3',
            ]);
            if (!$csr || !openssl_csr_export($csr,$signed)) {
                throw new Failure('acme_csr', 'Não foi possível gerar a solicitação do certificado.');
            }
            $der = base64_decode(preg_replace('/-----[^\n]+-----|\s/','',$signed),true);
            if (!$der) {
                throw new Failure('acme_csr', 'A solicitação do certificado é inválida.');
            }
            return [$pem,Acme::b64($der)];
        } finally {
            @unlink($filename);
        }
    }
}
