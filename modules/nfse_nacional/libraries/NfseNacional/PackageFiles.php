<?php
declare(strict_types=1);
namespace NfseNacional;

/** Local temporary artifacts. Even a misconfigured public webroot exposes only authenticated ciphertext. */
final class PackageFiles
{
    private string $directory;
    private string $scope;
    private string $root;
    private Crypto $crypto;
    private const CHUNK = 1048576;

    public function __construct(private $model, private string $jobId, ?string $root = null)
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $jobId)) { throw new \InvalidArgumentException('Pacote inválido.'); }
        $this->scope = nfse_nacional_scope(); $this->crypto = $model->crypto();
        if ($root === null) {
            if (!defined('FCPATH')) { throw new \RuntimeException('O diretório da aplicação não está disponível.'); }
            $uploads = rtrim(realpath(FCPATH) ?: FCPATH, '/\\') . '/uploads';
            // Multiempresa maps release/public/uploads to this company's persistent directory.
            // Resolve only that managed mount. The normal guard still checks every real ancestor.
            if (defined('PME_CONTEXT_READY') && PME_CONTEXT_READY === true && is_link($uploads)) {
                $app = $GLOBALS['pme_app'] ?? null;
                $company = $GLOBALS['pme_context']->companyId ?? '';
                if (!is_callable([$app, 'state']) || !preg_match('/^[a-f0-9]{32}$/D', $company)) {
                    throw new \RuntimeException('Contexto da empresa indisponível.');
                }
                $expected = $app->state('companies/' . $company . '/uploads');
                if (!is_dir($expected) || realpath($expected) === false || realpath($uploads) !== realpath($expected)) {
                    throw new \RuntimeException('Diretório de arquivos incompatível com a empresa.');
                }
                $uploads = $expected;
            } else {
                // Standalone installations may mount uploads outside the public directory.
                $uploads = realpath($uploads) ?: $uploads;
            }
            $root = $uploads . '/nfse_nacional/packages';
        }
        $this->root = rtrim($root, '/\\');
        $this->directory = $this->root . '/' . $this->scope . '/' . $jobId;
    }

    /** Commit the manifest last: interrupted writes are never considered complete. */
    public function put(string $name, string $bytes): array
    {
        $this->guard($name); $this->ensureDirectory();
        $generation = bin2hex(random_bytes(12)); $chunks = []; $length = strlen($bytes);
        try {
            for ($offset = 0, $i = 0; $offset < $length; $offset += self::CHUNK, ++$i) {
                $file = $name . '-' . $generation . '-' . $i . '.bin';
                $plain = $this->binding($file) . substr($bytes, $offset, self::CHUNK);
                $this->atomic($file, $this->crypto->encrypt($plain)); $chunks[] = $file;
            }
            $meta = ['name'=>$name, 'size'=>$length, 'sha256'=>hash('sha256', $bytes), 'chunks'=>$chunks];
            $this->atomic($name . '.meta', $this->crypto->encrypt($this->binding($name) . json_encode($meta, JSON_THROW_ON_ERROR)));
            return $meta;
        } catch (\Throwable $error) {
            foreach ($chunks as $file) { @unlink($this->directory . '/' . $file); }
            throw $error;
        }
    }

    public function metadata(string $name): array
    {
        $this->guard($name);
        $plain = $this->open($name . '.meta', 262144); $binding = $this->binding($name);
        if (!str_starts_with($plain, $binding)) { throw new \RuntimeException('Identificação do arquivo temporário inválida.'); }
        $meta = json_decode(substr($plain, strlen($binding)), true, 16, JSON_THROW_ON_ERROR);
        if (($meta['name'] ?? '') !== $name || !is_int($meta['size'] ?? null) || $meta['size'] < 1
            || !preg_match('/^[a-f0-9]{64}$/D', $meta['sha256'] ?? '') || !is_array($meta['chunks'] ?? null)
            || count($meta['chunks']) !== (int) ceil($meta['size'] / self::CHUNK)) { throw new \RuntimeException('Arquivo temporário incompleto.'); }
        foreach ($meta['chunks'] as $file) {
            if (!is_string($file) || !preg_match('/^' . preg_quote($name, '/') . '-[a-f0-9]{24}-[0-9]+\.bin$/D', $file)) { throw new \RuntimeException('Arquivo temporário inválido.'); }
        }
        return $meta;
    }

    /** Bounded memory for downloads, independent of the total package size. */
    public function chunks(string $name): \Generator
    {
        $meta = $this->metadata($name); $hash = hash_init('sha256'); $size = 0;
        foreach ($meta['chunks'] as $file) {
            $plain = $this->open($file, 1500000); $binding = $this->binding($file);
            if (!str_starts_with($plain, $binding)) { throw new \RuntimeException('Arquivo temporário de outro pacote.'); }
            $bytes = substr($plain, strlen($binding)); $size += strlen($bytes); hash_update($hash, $bytes);
            if ($size > $meta['size'] || strlen($bytes) > self::CHUNK) { throw new \RuntimeException('Tamanho do arquivo temporário inválido.'); }
            yield $bytes;
        }
        if ($size !== $meta['size'] || !hash_equals($meta['sha256'], hash_final($hash))) { throw new \RuntimeException('A integridade do arquivo temporário não foi confirmada.'); }
    }

    public function get(string $name): string
    {
        $bytes = ''; foreach ($this->chunks($name) as $chunk) { $bytes .= $chunk; } return $bytes;
    }
    public function verify(string $name, int $size, string $sha, ?\HashContext $digest = null, ?int $length = null): void
    {
        $meta = $this->metadata($name);
        if ($size !== $meta['size'] || !hash_equals($sha, $meta['sha256'])) { throw new \RuntimeException('O arquivo preparado não corresponde ao pacote.'); }
        // Verify the entire stored block, but hash only the bytes used in the recipient ZIP.
        $remaining = $length ?? $size;
        foreach ($this->chunks($name) as $chunk) {
            $used = min($remaining, strlen($chunk));
            if ($digest && $used > 0) { hash_update($digest, substr($chunk, 0, $used)); }
            $remaining -= $used;
        }
    }
    /** A download that began before expiration may finish while cleanup waits. */
    public function lease()
    {
        $this->guard('lease'); $path = $this->directory . '/.read-lock';
        $handle = !is_link($path) ? @fopen($path, 'rb') : false;
        if ($handle === false || !flock($handle, LOCK_SH | LOCK_NB)) { if (is_resource($handle)) { fclose($handle); } throw new \RuntimeException('O pacote não está disponível para leitura.'); }
        return $handle;
    }
    public function leasedChunks(string $name, $lease): \Generator
    {
        try { yield from $this->chunks($name); }
        finally { if (is_resource($lease)) { flock($lease, LOCK_UN); fclose($lease); } }
    }
    /** The encrypted tail contains the full closing, followed by the central directory. */
    public function consolidatedReport(array $parts, string $name): string
    {
        $lease = $this->lease();
        try {
            $layout = json_decode($this->get('layout'), true, 16, JSON_THROW_ON_ERROR);
            if (count($parts) < 2 || count($layout['segments'] ?? []) !== count($parts)) {
                throw new \RuntimeException('Índice do pacote incompleto.');
            }
            foreach ($parts as $i => $part) {
                if ((int) $part['part_number'] !== $i + 1 || $part['storage'] !== 'file'
                    || !hash_equals($part['sha256'], $layout['segments'][$i]['sha256'])) {
                    throw new \RuntimeException('Índice incompatível com os documentos preparados.');
                }
            }
            $tail = $this->get('closing');
            if (strlen($tail) !== $layout['size'] || !hash_equals($layout['sha256'], hash('sha256', $tail))) {
                throw new \RuntimeException('A integridade do fechamento não foi confirmada.');
            }
            $bytes = ZipBuilder::storedEntry($tail, $name);
            if (!str_starts_with($bytes, '%PDF-')) { throw new \RuntimeException('Relatório inválido.'); }
            return $bytes;
        } finally { fclose($lease); }
    }

    /** Stream one ZIP from encrypted blocks, leaving out the per-part reports and directories. */
    public function completeDownload(array $parts): array
    {
        if (!$parts) { throw new \RuntimeException('Pacote vazio.'); }
        $lease = $this->lease();
        try {
            $layout = count($parts) > 1 ? json_decode($this->get('layout'), true, 16, JSON_THROW_ON_ERROR) : null;
            if (count($parts) > 1 && count($layout['segments'] ?? []) !== count($parts)) {
                throw new \RuntimeException('Índice do pacote incompleto.');
            }
            $lengths = [];
            $digest = hash_init('sha256');
            foreach ($parts as $i => $part) {
                $name = 'part-' . ($i + 1);
                if ((int) $part['part_number'] !== $i + 1 || $part['storage'] !== 'file') {
                    throw new \RuntimeException('Composição do pacote inválida.');
                }
                $size = (int) $part['byte_size'];
                $segment = $layout['segments'][$i] ?? null;
                if ($layout && (!hash_equals($part['sha256'], $segment['sha256']) || $segment['length'] < 1 || $segment['length'] >= $size)) {
                    throw new \RuntimeException('Índice incompatível com os documentos preparados.');
                }
                $lengths[$name] = $segment['length'] ?? $size;
                $this->verify($name, $size, $part['sha256'], $digest, $lengths[$name]);
            }
            if ($layout) {
                $this->verify('closing', $layout['size'], $layout['sha256'], $digest);
                $lengths['closing'] = $layout['size'];
            }
            return ['filename' => PackageLinks::filename($parts[0], 1), 'size' => array_sum($lengths),
                'sha256' => hash_final($digest), 'chunks' => $this->completeChunks($lengths, $lease)];
        } catch (\Throwable $error) { fclose($lease); throw $error; }
    }

    private function completeChunks(array $lengths, $lease): \Generator
    {
        try {
            foreach ($lengths as $name => $remaining) {
                foreach ($this->chunks($name) as $chunk) {
                    if ($remaining > 0) {
                        $length = min($remaining, strlen($chunk));
                        yield substr($chunk, 0, $length);
                        $remaining -= $length;
                    }
                }
                if ($remaining !== 0) { throw new \RuntimeException('Download incompleto.'); }
            }
        } finally { fclose($lease); }
    }

    /** Release a cached DANFSe only after its ZIP and database checkpoint have committed. */
    public function discard(string $name): void
    {
        $meta = $this->metadata($name);
        foreach ($meta['chunks'] as $file) { if (!@unlink($this->directory . '/' . $file)) { throw new \RuntimeException('Arquivo temporário ainda em uso.'); } }
        if (!@unlink($this->directory . '/' . $name . '.meta')) { throw new \RuntimeException('Arquivo temporário ainda em uso.'); }
    }
    public function remove(): void
    {
        $this->guard('cleanup');
        if (!is_dir($this->directory)) { return; }
        $lockPath = $this->directory . '/.read-lock';
        $lock = is_file($lockPath) && !is_link($lockPath) ? fopen($lockPath, 'rb') : null;
        if (is_resource($lock) && !flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); throw new \RuntimeException('Download em andamento. A limpeza será repetida pelo cron.'); }
        try {
            foreach (new \DirectoryIterator($this->directory) as $file) {
                if ($file->isDot() || $file->getFilename() === '.read-lock') { continue; }
                if ($file->isDir() && !$file->isLink()) { throw new \RuntimeException('Estrutura temporária inesperada.'); }
                if (!@unlink($file->getPathname())) { throw new \RuntimeException('Não foi possível remover um arquivo temporário expirado.'); }
            }
        } finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
        if (is_file($lockPath)) { @unlink($lockPath); }
        if (!@rmdir($this->directory)) { throw new \RuntimeException('Não foi possível remover o pacote expirado.'); }
    }
    private function guard(string $name): void
    {
        if (!hash_equals($this->scope, nfse_nacional_scope()) || !preg_match('/^[a-z][a-z0-9-]{0,95}$/D', $name)) { throw new \RuntimeException('Contexto do arquivo temporário inválido.'); }
        $path = $this->directory;
        while ($path !== dirname($path)) { if (is_link($path)) { throw new \RuntimeException('Diretório temporário inválido.'); } $path = dirname($path); }
    }
    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) { throw new \RuntimeException('Permita a gravação em uploads/nfse_nacional/packages para preparar os pacotes.'); }
        if (!is_writable($this->directory)) { throw new \RuntimeException('O diretório temporário dos pacotes não permite gravação.'); }
        // Access is enforced cryptographically and by the download controller, including on Nginx.
        if (!is_file($this->directory . '/index.html')) { $this->atomic('index.html', ''); }
        if (!is_file($this->directory . '/.read-lock')) { $this->atomic('.read-lock', ''); }
        if (!is_file($this->directory . '/.htaccess')) { $this->atomic('.htaccess', "Require all denied\n"); }
    }
    private function atomic(string $name, string $bytes): void
    {
        $target = $this->directory . '/' . $name;
        if (is_link($target)) { throw new \RuntimeException('Arquivo temporário inválido.'); }
        $tmp = $this->directory . '/tmp-' . bin2hex(random_bytes(12));
        try {
            if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes) || !@chmod($tmp, 0600) || !@rename($tmp, $target)) { throw new \RuntimeException('Não foi possível gravar o pacote temporário. Confira espaço e permissões.'); }
        } finally { if (is_file($tmp)) { @unlink($tmp); } }
    }
    private function open(string $name, int $limit): string
    {
        $this->guard('read'); $path = $this->directory . '/' . $name;
        if (is_link($path) || !is_file($path) || filesize($path) > $limit) { throw new \RuntimeException('Arquivo temporário indisponível. Prepare novamente o pacote.'); }
        $bytes = file_get_contents($path);
        if (!is_string($bytes)) { throw new \RuntimeException('Não foi possível ler o arquivo temporário.'); }
        return $this->crypto->decrypt($bytes);
    }
    private function binding(string $name): string { return $this->scope . ':' . $this->jobId . ':' . $name . "\n"; }
}
