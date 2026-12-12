<?php
declare(strict_types=1);
namespace NfseNacional;

/** Capability links restricted to one completed monthly package in the current company. */
final class PackageLinks
{
    private string $prefix;
    private string $scope;
    public function __construct(private $model) { $this->prefix = db_prefix(); $this->scope = nfse_nacional_scope(); }
    public static function schema(): array
    {
        return ['package_links'=>"job_id CHAR(32) NOT NULL, scope CHAR(64) NOT NULL, issuer_tax_id VARCHAR(14) NOT NULL,
            token_hash CHAR(64) NOT NULL, token_enc TEXT NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY(job_id), UNIQUE KEY token_identity(token_hash), KEY expiry(expires_at)"];
    }
    /** Called only under the package mutation lock; retries reuse the original URL and expiration. */
    public function publish(array $job): array
    {
        if (!nfse_nacional_can('accounting_send')) { throw new \RuntimeException('Sem permissão para compartilhar o pacote.', 403); }
        $this->context();
        if (($job['delivery_mode'] ?? '') !== 'link' || !in_array($job['status'], ['ready','sending','sent','blocked'], true)
            || $job['scope'] !== $this->scope || $job['issuer_tax_id'] !== $this->issuer()
            || (int) $job['prepared_count'] !== (int) $job['document_count'] || (int) $job['part_count'] < 1) { throw new \RuntimeException('O pacote ainda não está completo para envio.'); }
        $row = $this->row($this->model->db->where('job_id', $job['id'])->where('scope', $this->scope)->get($this->table()));
        if ($row) {
            if ($row['expires_at'] <= gmdate('Y-m-d H:i:s')) { throw new \RuntimeException('O link expirou. Prepare um novo pacote.'); }
            return $this->published($row);
        }
        $token = bin2hex(random_bytes(32)); $days = self::days($job['retention_days'] ?? '30');
        $row = ['job_id'=>$job['id'], 'scope'=>$this->scope, 'issuer_tax_id'=>$job['issuer_tax_id'],
            'token_hash'=>hash('sha256', $token), 'token_enc'=>$this->model->crypto()->encrypt($token),
            'expires_at'=>gmdate('Y-m-d H:i:s', time() + $days * 86400), 'created_at'=>gmdate('Y-m-d H:i:s')];
        if ($this->model->db->insert($this->table(), $row) === false) { throw new \RuntimeException('Não foi possível disponibilizar o link do pacote.'); }
        return $this->published($row);
    }
    public static function days($value): int
    {
        if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,2}$/D', (string) $value) || (int) $value > 365) { throw new \InvalidArgumentException('Informe a validade do link entre 1 e 365 dias.'); }
        return (int) $value;
    }
    public static function mode(array $settings): string
    {
        $mode = $settings['package_delivery'] ?? 'link';
        if (!in_array($mode, ['link', 'attachment'], true)) { throw new \InvalidArgumentException('Forma de envio do pacote inválida.'); }
        return $mode;
    }
    /** No staff session is required; the random token is the explicit download credential. */
    public function resolve(string $token): array
    {
        $this->context();
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) { throw $this->unavailable(); }
        $row = $this->row($this->model->db->where('token_hash', hash('sha256', $token))->where('scope', $this->scope)->get($this->table()));
        if (!$row || $row['issuer_tax_id'] !== $this->issuer() || $row['expires_at'] <= gmdate('Y-m-d H:i:s')) { throw $this->unavailable(); }
        $job = $this->row($this->model->db->where('id', $row['job_id'])->where('scope', $this->scope)->where('issuer_tax_id', $row['issuer_tax_id'])
            ->get($this->prefix . 'nfse_nacional_package_jobs'));
        if (!$job || ($job['delivery_mode'] ?? '') !== 'link' || $job['expires_at'] <= gmdate('Y-m-d H:i:s')
            || !in_array($job['status'], ['ready','sending','sent','blocked'], true) || (int) $job['prepared_count'] !== (int) $job['document_count']) { throw $this->unavailable(); }
        $query = $this->model->db->where('job_id', $job['id'])->order_by('part_number', 'asc')->get($this->prefix . 'nfse_nacional_package_parts');
        if (!$query) { throw $this->unavailable(); } $parts = $query->result_array();
        if (!$parts || count($parts) !== (int) $job['part_count'] || array_sum(array_column($parts, 'document_count')) !== (int) $job['document_count']) { throw $this->unavailable(); }
        foreach ($parts as $i => $part) { if ((int) $part['part_number'] !== $i + 1 || ($part['storage'] ?? '') !== 'file') { throw $this->unavailable(); } }
        return ['job_id'=>$job['id'], 'expires_at'=>$row['expires_at'], 'documents'=>(int) $job['document_count'],
            'filters'=>json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR), 'parts'=>$parts,
            'company'=>PackageCompany::fromSettings($this->model->settings(), $job['issuer_tax_id'])];
    }
    public function downloadComplete(string $token): array
    {
        $manifest = $this->resolve($token);
        return (new PackageFiles($this->model, $manifest['job_id']))->completeDownload($manifest['parts']);
    }

    public function download(string $token, int $number): array
    {
        $manifest = $this->resolve($token); $part = $manifest['parts'][$number - 1] ?? null;
        if ($number < 1 || !$part) { throw $this->unavailable(); }
        $files = new PackageFiles($this->model, $manifest['job_id']); $name = 'part-' . $number;
        $lease = $files->lease();
        try { $files->verify($name, (int) $part['byte_size'], $part['sha256']); }
        catch (\Throwable $e) { fclose($lease); throw $e; }
        return ['filename'=>self::filename($part, count($manifest['parts'])), 'size'=>(int) $part['byte_size'], 'chunks'=>$files->leasedChunks($name, $lease)];
    }
    public static function filename(array $part, int $count): string
    {
        $name = $part['file_name'];
        if (!preg_match('/^[A-Za-z0-9._-]{1,150}\.zip$/D', $name)) { throw new \RuntimeException('Nome do pacote inválido.'); }
        return $count === 1 ? $name : substr($name, 0, -4) . '_Parte' . str_pad((string) $part['part_number'], 4, '0', STR_PAD_LEFT) . '_de' . str_pad((string) $count, 4, '0', STR_PAD_LEFT) . '.zip';
    }
    private function published(array $row): array
    {
        $token = $this->model->crypto()->decrypt($row['token_enc']);
        if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !hash_equals($row['token_hash'], hash('sha256', $token))) { throw $this->unavailable(); }
        return ['url'=>self::url($token), 'expires_at'=>$row['expires_at']];
    }
    /** Preserve the company route, including installations whose route is a query parameter. */
    public static function url(string $token, int|string|null $part = null): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token) || ($part !== null && $part !== 'all' && (!is_int($part) || $part < 1))) { throw new \InvalidArgumentException('Link inválido.'); }
        $url = site_url('nfse_nacional/package_download/index/' . $token);
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || strpbrk($url, "\r\n") !== false) { throw new \RuntimeException('Configure o endereço público HTTPS da aplicação para enviar links de download.'); }
        return $part === null ? $url : $url . (str_contains($url, '?') ? '&' : '?') . 'part=' . $part;
    }
    private function issuer(): string { return Config::taxId($this->model->settings()['provider']['tax_id'] ?? ''); }
    private function context(): void { if ($this->prefix !== db_prefix() || !hash_equals($this->scope, nfse_nacional_scope())) { throw $this->unavailable(); } }
    private function row($query): array { if (!$query) { throw new \RuntimeException('Não foi possível consultar os links do pacote.'); } return $query->row_array() ?: []; }
    private function table(): string { return $this->prefix . 'nfse_nacional_package_links'; }
    private function unavailable(): \RuntimeException { return new \RuntimeException('Link indisponível ou expirado. Solicite um novo pacote ao remetente.', 404); }
}
