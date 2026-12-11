<?php
declare(strict_types=1);
namespace NfseNacional;

/** Official public XSD downloads. No certificates, fiscal data or remote XML entities. */
final class SchemaManager
{
    private const BASE = 'https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/';
    private const HISTORICAL_MESSAGE = 'A página atual de homologação publica o leiaute 1.02 e não oferece atualização para 1.01. O pacote histórico 1.01 foi mantido para validação local. Nenhum esquema de outra versão foi instalado.';
    private string $directory;
    private $transport;

    public function __construct(string $directory, ?callable $transport = null)
    {
        $this->directory = rtrim($directory, '/\\');
        $this->transport = $transport;
    }

    public static function current(): self
    {
        $scope = CompanyContext::current()->descriptor('')['scope'];
        $ci = get_instance();
        $cache = (string) ($ci->config->item('cache_path') ?: APPPATH . 'cache/');
        return new self(rtrim($cache, '/\\') . '/nfse_nacional_xsd/' . hash('sha256', $scope));
    }

    public static function version(string $environment): string
    {
        return IntegrationProfile::version($environment);
    }

    public static function bundled(string $environment, ?string $version = null): string
    {
        $version = IntegrationProfile::version($environment, $version);
        $folder = $environment === '1' ? ($version === '1.01' ? '20260209' : 'production-20261208')
            : ($version === '1.01' ? '20261020' : '20261208');
        return dirname(__DIR__, 2) . '/schemas/' . $folder . '/DPS_v' . $version . '.xsd';
    }

    private static function cacheKey(string $environment, string $version): string
    {
        return $version === self::version($environment) ? $environment : $environment . '-' . $version;
    }

    public static function page(string $environment): string
    {
        self::version($environment);
        return self::BASE . ($environment === '1' ? 'documentacao-atual' : 'producao-restrita');
    }

    private function manifest(string $environment, ?string $version = null): array
    {
        $version = IntegrationProfile::version($environment, $version);
        $cacheKey = self::cacheKey($environment, $version);
        $file = $this->directory . '/' . $cacheKey . '.json';
        if (!is_file($file) || filesize($file) > 131072) { return []; }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    /** Read-only. A missing/corrupt cache falls back to the verified bundled contract. */
    public function path(string $environment, ?string $version = null): string
    {
        $version = IntegrationProfile::version($environment, $version);
        $cacheKey = self::cacheKey($environment, $version);
        $manifest = $this->manifest($environment, $version);
        $active = $manifest['active'] ?? [];
        if (is_array($active) && preg_match('/^[a-f0-9]{64}$/D', (string) ($active['sha256'] ?? ''))
            && ($active['version'] ?? '') === $version) {
            $directory = $this->directory . '/packages/' . $cacheKey . '/' . $active['sha256'];
            try {
                if (self::packageContract($directory . '/DPS_v' . $active['version'] . '.xsd')
                    === self::packageContract(self::bundled($environment, $version))) {
                    return $directory . '/DPS_v' . $active['version'] . '.xsd';
                }
            } catch (\Throwable $ignored) { /* Preserve offline validation with the bundled package. */ }
        }
        return self::bundled($environment, $version);
    }

    public function status(string $environment, ?string $version = null): array
    {
        $version = IntegrationProfile::version($environment, $version);
        $m = $this->manifest($environment, $version);
        $path = $this->path($environment, $version);
        $bundled = $path === self::bundled($environment, $version);
        // Upgrade the exact old "not published" result without hiding real download failures.
        $historical = $environment === '2' && $version === '1.01' && (($m['state'] ?? '') === 'historical'
            || (($m['state'] ?? '') === 'failed' && !isset($m['failure_code']) && ($m['message'] ?? '') === 'Atualização não concluída. Os esquemas anteriores foram preservados. A página oficial consultada não apresenta pacote identificado para o leiaute 1.01 neste ambiente. O pacote local foi preservado.'));
        return ['environment' => $environment, 'version' => $version,
            'source' => self::page($environment), 'origin' => $bundled ? 'Incluído no módulo' : 'Portal Nacional',
            'package' => $bundled ? basename(dirname($path)) : (string) ($m['active']['name'] ?? ''),
            'sha256' => $bundled ? '' : (string) ($m['active']['sha256'] ?? ''),
            'checked_at' => (string) ($m['checked_at'] ?? ''), 'state' => $historical ? 'historical' : (string) ($m['state'] ?? 'bundled'),
            'pending_package' => (string) ($m['pending']['name'] ?? ''),
            'message' => $historical ? self::HISTORICAL_MESSAGE : (string) ($m['message'] ?? 'Esquemas incluídos no módulo disponíveis para validação local.')];
    }

    /** Daily automatic check, or a manual check with a short anti-repeat interval. */
    public function refresh(string $environment, bool $manual = false, ?string $version = null): array
    {
        $version = IntegrationProfile::version($environment, $version);
        $cacheKey = self::cacheKey($environment, $version);
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Não foi possível criar o armazenamento dos esquemas XML.');
        }
        $lock = fopen($this->directory . '/' . $cacheKey . '.lock', 'c');
        if (!$lock) { throw new \RuntimeException('Armazenamento dos esquemas XML indisponível.'); }
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return $this->status($environment, $version); }
        $staging = null;
        try {
            $m = $this->manifest($environment, $version);
            if (time() - (int) ($m['attempt_epoch'] ?? 0) < ($manual ? 60 : 86400)) { return $this->status($environment, $version); }
            $m['attempt_epoch'] = time(); $m['checked_at'] = gmdate('Y-m-d\TH:i:s\Z');
            unset($m['failure_code']);
            try {
                $page = self::page($environment);
                $html = $this->download($page, 4194304);
                $url = self::discover($html, $environment, $version);
                $bytes = $this->download($url, 33554432);
                $sha = hash('sha256', $bytes);
                $packages = $this->directory . '/packages/' . $cacheKey;
                if (!is_dir($packages) && !mkdir($packages, 0700, true) && !is_dir($packages)) { throw new \RuntimeException('Pasta de esquemas indisponível.'); }
                $staging = $packages . '/stage-' . bin2hex(random_bytes(8));
                if (!mkdir($staging, 0700)) { throw new \RuntimeException('Pasta temporária indisponível.'); }
                self::unpack($bytes, $staging, $version);
                $entry = $staging . '/DPS_v' . $version . '.xsd';
                $compatible = is_file($entry) && self::packageContract($entry) === self::packageContract(self::bundled($environment, $version));
                $target = $packages . '/' . $sha;
                if (is_dir($target)) {
                    $intact = true;
                    foreach (glob($staging . '/*.xsd') ?: [] as $file) {
                        $installed = $target . '/' . basename($file);
                        if (!is_file($installed) || is_link($installed) || hash_file('sha256', $file) !== hash_file('sha256', $installed)) {
                            $intact = false; break;
                        }
                    }
                    if (!$intact) {
                        // Repair a damaged cache from the newly verified download. Readers fall
                        // back to bundled schemas during this short directory replacement.
                        $damaged = $packages . '/damaged-' . bin2hex(random_bytes(8));
                        if (!rename($target, $damaged)) { throw new \RuntimeException('Não foi possível substituir o cache danificado.'); }
                        if (!rename($staging, $target)) {
                            rename($damaged, $target);
                            throw new \RuntimeException('Não foi possível restaurar o pacote de esquemas.');
                        }
                        $staging = null;
                        foreach (glob($damaged . '/*') ?: [] as $file) { if (is_file($file) || is_link($file)) { @unlink($file); } }
                        @rmdir($damaged);
                    }
                }
                if (!is_dir($target)) {
                    if (!rename($staging, $target)) { throw new \RuntimeException('Não foi possível armazenar o pacote validado.'); }
                    $staging = null;
                }
                $package = ['name' => basename(parse_url($url, PHP_URL_PATH)), 'source' => $url,
                    'sha256' => $sha, 'version' => $version, 'downloaded_at' => $m['checked_at']];
                if ($compatible) {
                    if (($m['active']['sha256'] ?? '') !== $sha) { $m['previous'] = $m['active'] ?? null; }
                    $m['active'] = $package; unset($m['pending']);
                    $m['state'] = 'current'; $m['message'] = 'Pacote oficial obtido e conferido. Esquemas compatíveis ativos.';
                } else {
                    $m['pending'] = $package; $m['state'] = 'pending';
                    $m['message'] = 'Novo pacote oficial baixado. O contrato XML mudou e exige atualização do módulo antes da ativação. O esquema anterior foi preservado.';
                }
            } catch (SchemaPackageUnavailable $error) {
                $m['state'] = 'historical'; $m['message'] = self::HISTORICAL_MESSAGE;
            } catch (\Throwable $error) {
                $m['state'] = 'failed';
                $m['failure_code'] = 'refresh_failed';
                $m['message'] = 'Atualização não concluída. Os esquemas anteriores foram preservados. ' . mb_substr($error->getMessage(), 0, 300);
            }
            $tmp = $this->directory . '/' . $cacheKey . '.json.' . bin2hex(random_bytes(6));
            if (file_put_contents($tmp, json_encode($m, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false
                || !rename($tmp, $this->directory . '/' . $cacheKey . '.json')) {
                @unlink($tmp); throw new \RuntimeException('Não foi possível salvar o estado da atualização dos esquemas.');
            }
            return $this->status($environment, $version);
        } finally {
            if ($staging !== null && is_dir($staging)) { foreach (glob($staging . '/*') ?: [] as $file) { @unlink($file); } @rmdir($staging); }
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    public static function discover(string $html, string $environment, ?string $version = null): string
    {
        $version = IntegrationProfile::version($environment, $version);
        $page = self::page($environment); $links = []; $currentRestrictedPublished = false;
        $dom = new \DOMDocument(); $prior = libxml_use_internal_errors(true);
        try { $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($prior); }
        foreach ($dom->getElementsByTagName('a') as $anchor) {
            $href = html_entity_decode($anchor->getAttribute('href'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_starts_with($href, '/nfse/')) { $href = 'https://www.gov.br' . $href; }
            elseif (!str_contains($href, '://') && !str_starts_with($href, '/') && !str_contains($href, '..')) { $href = $page . '/' . $href; }
            if (!self::allowedUrl($href) || !str_starts_with($href, $page . '/') || !preg_match('/\.zip$/i', $href)
                || !preg_match('/(?:esquemas?|xsd)/i', $href . ' ' . $anchor->textContent)) { continue; }
            // A declared contract must match the requested one in either environment.
            $label = $href . ' ' . $anchor->textContent;
            if (preg_match('/\bv(?:ers[aã]o)?\s*([0-9]+)[._-]([0-9]{2})(?![0-9])/iu', $label, $declared)) {
                if ($environment === '2' && $declared[1] . '.' . $declared[2] === '1.02') { $currentRestrictedPublished = true; }
                if ($declared[1] . '.' . $declared[2] !== $version) { continue; }
            } elseif ($environment === '1') { continue; }
            elseif ($version !== self::version($environment)
                && basename($href) !== 'esquemas_prod_restrita_20261020.zip') {
                if (preg_match('/(?:^|[-_])20261208\.zip$/', basename($href))) { $currentRestrictedPublished = true; }
                continue;
            }
            preg_match_all('/20[0-9]{6}/', $href . ' ' . $anchor->textContent, $dates);
            $links[$href] = $dates[0] ? max($dates[0]) : '00000000';
        }
        if (!$links && $environment === '2' && $version === '1.01' && $currentRestrictedPublished) {
            throw new SchemaPackageUnavailable(self::HISTORICAL_MESSAGE);
        }
        if (!$links) { throw new \RuntimeException('A página oficial consultada não apresenta pacote identificado para o leiaute ' . $version . ' neste ambiente. O pacote local foi preservado.'); }
        arsort($links, SORT_STRING);
        return (string) array_key_first($links);
    }

    private static function allowedUrl(string $url): bool
    {
        $p = parse_url($url);
        return is_array($p) && ($p['scheme'] ?? '') === 'https' && ($p['host'] ?? '') === 'www.gov.br'
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['port']) && !isset($p['query']) && !isset($p['fragment'])
            && str_starts_with($p['path'] ?? '', '/nfse/pt-br/biblioteca/documentacao-tecnica/')
            && !str_contains($url, '..') && !str_contains($url, '%') && !str_contains($url, '\\');
    }

    private function download(string $url, int $limit): string
    {
        if (!self::allowedUrl($url)) { throw new \RuntimeException('Fonte de esquemas fora do Portal Nacional.'); }
        if ($this->transport !== null) {
            $bytes = ($this->transport)($url, $limit);
            if (!is_string($bytes) || strlen($bytes) > $limit) { throw new \RuntimeException('Resposta excede o limite de download.'); }
            return $bytes;
        }
        if (!function_exists('curl_init')) { throw new \RuntimeException('Habilite PHP cURL para atualizar os esquemas.'); }
        $body = ''; $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 35,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'NfseNacional/1.3.0 XSD updater', CURLOPT_HTTPHEADER => ['Accept: */*'],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $limit): int {
                if (strlen($body) + strlen($chunk) > $limit) { return 0; } $body .= $chunk; return strlen($chunk);
            }]);
        try {
            if (curl_exec($curl) === false || (int) curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200 || $body === '') {
                throw new \RuntimeException('O download oficial não retornou HTTP 200 completo.');
            }
            return $body;
        } finally { curl_close($curl); }
    }

    private static function unpack(string $bytes, string $directory, string $version): void
    {
        if (!class_exists('ZipArchive')) { throw new \RuntimeException('Habilite PHP ZIP para atualizar os esquemas.'); }
        $file = $directory . '/package.zip'; file_put_contents($file, $bytes);
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) { @unlink($file); throw new \RuntimeException('Pacote ZIP inválido.'); }
        try {
            if ($zip->numFiles > 1000) { throw new \RuntimeException('Pacote excede o limite de arquivos.'); }
            // Official archives may contain several layout folders with repeated dependency names.
            $roots = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = $zip->getNameIndex($i);
                if (preg_match('#(?:^|/)DPS_v([0-9]+\.[0-9]+)\.xsd$#D', $name, $match)) {
                    if (isset($roots[$match[1]])) { throw new \RuntimeException('Pacote contém mais de uma raiz para o mesmo leiaute.'); }
                    $roots[$match[1]] = dirname($name) === '.' ? '' : dirname($name) . '/';
                }
            }
            if (!$roots) { throw new \RuntimeException('Pacote sem esquema de DPS.'); }
            uksort($roots, 'version_compare');
            $prefix = $roots[$version] ?? end($roots);
            $seen = []; $size = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i); $name = (string) $stat['name'];
                if (str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/')) { throw new \RuntimeException('Caminho inválido no pacote.'); }
                if (!preg_match('/\.xsd$/i', $name)) { continue; }
                if (($prefix !== '' && !str_starts_with($name, $prefix)) || substr($name, strlen($prefix)) !== basename($name)) { continue; }
                $base = basename($name);
                if (!preg_match('/^[a-zA-Z0-9_.-]+\.xsd$/D', $base) || isset($seen[$base]) || count($seen) >= 100
                    || (int) $stat['size'] > 2097152 || ($size += (int) $stat['size']) > 16777216) {
                    throw new \RuntimeException('Conteúdo XSD duplicado ou acima do limite seguro.');
                }
                $content = $zip->getFromIndex($i, 2097153);
                if (!is_string($content) || strlen($content) !== (int) $stat['size']) { throw new \RuntimeException('XSD incompleto.'); }
                // Preserve the already-shipped libxml compatibility adjustment, only for
                // this exact official file. XML Schema regexes treat ^/$ as literals.
                if ($base === 'tiposSimples_v1.01.xsd'
                    && hash('sha256', $content) === '830ea116c34d7310699e34b214b7214a65f7e5d3b1f09aeaa702f7e3f4283b17') {
                    $content = str_replace('value="^0{0,4}\\d{1,5}$"', 'value="0{0,4}\\d{1,5}"', $content);
                }
                self::schemaDocument($content);
                if (file_put_contents($directory . '/' . $base, $content) === false) { throw new \RuntimeException('Falha ao armazenar XSD.'); }
                $seen[$base] = true;
            }
            if (!$seen) { throw new \RuntimeException('Pacote sem esquemas XSD.'); }
            foreach (array_keys($seen) as $name) { self::contract($directory . '/' . $name); }
        } finally { $zip->close(); @unlink($file); }
    }

    private static function schemaDocument(string $xml): \DOMDocument
    {
        // The official 1.01 XMLDSig file contains the historical W3C DTD declaration.
        // Accept only the exact bundled bytes; remove that unused declaration before parsing.
        // No DTD is fetched and arbitrary downloaded entity declarations remain forbidden.
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml)) {
            $trusted = dirname(__DIR__, 2) . '/schemas/20260209/xmldsig-core-schema.xsd';
            if (!hash_equals((string) hash_file('sha256', $trusted), hash('sha256', $xml))) {
                throw new \RuntimeException('Declaração de entidade não permitida no XSD.');
            }
            $xml = preg_replace('/<!DOCTYPE\s+schema\b.*?\]>\s*/s', '', $xml, 1);
        }
        $doc = XmlSigner::loadSafe($xml);
        if ($doc->documentElement->namespaceURI !== 'http://www.w3.org/2001/XMLSchema'
            || $doc->documentElement->localName !== 'schema') { throw new \RuntimeException('Arquivo não contém um esquema XML válido.'); }
        return $doc;
    }

    /** Compare the complete dependency contract, ignoring documentation/formatting only.
     * Changed restrictions, ordering, types or namespaces are staged, never silently activated.
     */
    private static function packageContract(string $entry): string
    {
        $event = dirname($entry) . '/' . str_replace('DPS_', 'pedRegEvento_', basename($entry));
        return hash('sha256', self::contract($entry) . self::contract($event));
    }

    public static function contract(string $entry): string
    {
        $seen = []; $directory = dirname($entry);
        $visit = static function (string $name) use (&$visit, &$seen, $directory): void {
            if (isset($seen[$name])) { return; }
            if (!preg_match('/^[a-zA-Z0-9_.-]+\.xsd$/D', $name) || !is_file($directory . '/' . $name)
                || is_link($directory . '/' . $name) || filesize($directory . '/' . $name) > 2097152 || count($seen) >= 100) {
                throw new \RuntimeException('Dependência XSD ausente ou inválida.');
            }
            $doc = self::schemaDocument((string) file_get_contents($directory . '/' . $name));
            $xp = new \DOMXPath($doc); $xp->registerNamespace('xs', 'http://www.w3.org/2001/XMLSchema');
            foreach ($xp->query('//xs:annotation | //comment()') as $node) { $node->parentNode->removeChild($node); }
            foreach ($xp->query('//text()[normalize-space(.)=""]') as $node) { $node->parentNode->removeChild($node); }
            $seen[$name] = hash('sha256', (string) $doc->C14N());
            foreach ($xp->query('//xs:include | //xs:import | //xs:redefine') as $node) {
                $location = $node->getAttribute('schemaLocation');
                if ($location === '') { throw new \RuntimeException('Dependência XSD sem localização local.'); }
                $visit($location);
            }
        };
        $visit(basename($entry)); ksort($seen);
        return hash('sha256', json_encode($seen, JSON_THROW_ON_ERROR));
    }
}
