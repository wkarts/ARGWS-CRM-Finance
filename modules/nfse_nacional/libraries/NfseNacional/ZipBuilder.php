<?php
declare(strict_types=1);
namespace NfseNacional;

/** Bounded ZIP writer with private temporary storage and UTF-8 names. No ZIP extension is required. */
final class ZipBuilder
{
    private $stream;
    private array $central = [];
    private int $prefixSize = 0;
    private int $offset = 0;
    private int $uncompressed = 0;

    public function __construct(private int $maxUncompressed = 104857600, private int $compression = 6)
    {
        if ($compression < 0 || $compression > 9) { throw new \InvalidArgumentException('Compactação inválida.'); }
        $this->stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        if ($this->stream === false) { throw new \RuntimeException('Não foi possível preparar o pacote fiscal.'); }
    }

    public function __destruct() { if (is_resource($this->stream)) { fclose($this->stream); } }

    public function add(string $path, string $bytes): void
    {
        if ($path === '' || strlen($path) > 512 || !preg_match('//u', $path) || preg_match('~(?:^/|\\\\|[\x00-\x1f\x7f]|(?:^|/)\.\.?(/|$))~', $path)
            || str_contains($path, ':') || str_ends_with($path, '/') || isset($this->central[$path])) {
            throw new \InvalidArgumentException('Nome de arquivo inválido ou repetido no pacote fiscal.');
        }
        if (($this->prefixSize === 0 && count($this->central) >= 65534) || strlen($bytes) > $this->maxUncompressed - $this->uncompressed) {
            throw new \RuntimeException('O pacote excede a capacidade de armazenamento permitida.');
        }
        $compressed = gzdeflate($bytes, $this->compression);
        if ($compressed === false) { throw new \RuntimeException('Não foi possível compactar o pacote fiscal.'); }
        $method = strlen($compressed) < strlen($bytes) ? 8 : 0;
        $payload = $method === 8 ? $compressed : $bytes;
        $crc = crc32($bytes); $flags = 0x0800; $date = 0x0021; $size = strlen($bytes); $packed = strlen($payload);
        $header = pack('VvvvvvVVVvv', 0x04034b50, 20, $flags, $method, 0, $date, $crc, $packed, $size, strlen($path), 0) . $path;
        $this->central[$path] = [$method, $crc, $packed, $size];
        $this->write($header); $this->write($payload);
        $this->offset += strlen($header) + $packed; $this->uncompressed += $size;
    }

    /** Only the module's own entries, captured before the per-part report and manifest. */
    public function documentIndex(): array { return $this->central; }

    /** Reference existing compressed local records. Only the final ZIP suffix is written here. */
    public function appendPrefix(array $entries): int
    {
        if ($this->offset !== $this->prefixSize || !$entries) { throw new \RuntimeException('Índice de documentos inválido.'); }
        $start = $this->offset;
        foreach ($entries as $path => $entry) {
            if (isset($this->central[$path]) || count($entry) !== 4 || $entry[2] < 0) {
                throw new \RuntimeException('Documento repetido ou inválido no pacote.');
            }
            $this->central[$path] = $entry;
            $this->offset += 30 + strlen($path) + $entry[2];
        }
        $this->prefixSize = $this->offset;
        return $this->offset - $start;
    }

    private function complete(): void
    {
        $count = count($this->central); $position = 0; $directorySize = 0;
        fseek($this->stream, $this->offset - $this->prefixSize);
        foreach ($this->central as $path => [$method, $crc, $packed, $size]) {
            // Each entry is bounded. Only the aggregate count and offsets can need ZIP64.
            $extra = $position >= 0xffffffff ? pack('vvP', 1, 8, $position) : '';
            $record = pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 0x0314, $extra === '' ? 20 : 45,
                0x0800, $method, 0, 0x0021, $crc, $packed, $size, strlen($path), strlen($extra),
                0, 0, 0, 0x81A40000, min($position, 0xffffffff)) . $path . $extra;
            $this->write($record);
            $directorySize += strlen($record);
            $position += 30 + strlen($path) + $packed;
        }
        if ($position !== $this->offset) { throw new \RuntimeException('Índice do pacote inconsistente.'); }
        if ($count >= 65535 || $this->offset >= 0xffffffff || $directorySize >= 0xffffffff) {
            $this->write(pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $directorySize, $this->offset));
            $this->write(pack('VVPV', 0x07064b50, 0, $this->offset + $directorySize, 1));
        }
        $this->write(pack('VvvvvVVv', 0x06054b50, 0, 0, min($count, 65535), min($count, 65535),
            min($directorySize, 0xffffffff), min($this->offset, 0xffffffff), 0));
    }

    public function finish(): string
    {
        $this->complete();
        rewind($this->stream); $bytes = stream_get_contents($this->stream);
        if (!is_string($bytes)) { throw new \RuntimeException('Não foi possível concluir o pacote fiscal.'); }
        return $bytes;
    }

    /** The caller owns the private file and removes it after streaming the download. */
    public function finishFile(): string
    {
        $this->complete();
        $path = tempnam(sys_get_temp_dir(), 'nfse_download_');
        if ($path === false) { throw new \RuntimeException('Não foi possível preparar o download.'); }
        $target = false;
        try {
            if (!chmod($path, 0600) || ($target = fopen($path, 'w+b')) === false) { throw new \RuntimeException('Não foi possível abrir o download.'); }
            $size = ftell($this->stream); rewind($this->stream);
            if (stream_copy_to_stream($this->stream, $target) !== $size || !fflush($target)) { throw new \RuntimeException('Não foi possível concluir o download.'); }
            fclose($target); return $path;
        } catch (\Throwable $error) {
            if (is_resource($target)) { fclose($target); }
            unlink($path); throw $error;
        }
    }

    public function uncompressedSize(): int { return $this->uncompressed; }

    /** Read one report from our hash-verified ZIP format, without extracting files to disk. */
    public static function storedEntry(string $zip, string $wanted, int $limit = 20971520): string
    {
        $offset = 0; $length = strlen($zip);
        while ($offset + 30 <= $length && substr($zip, $offset, 4) === "PK\x03\x04") {
            $h = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra', substr($zip, $offset + 4, 26));
            $start = $offset + 30 + $h['name'] + $h['extra'];
            if ($h['flags'] !== 0x0800 || !in_array($h['method'], [0,8], true) || $h['name'] < 1
                || $start > $length || $h['packed'] > $length - $start) { throw new \RuntimeException('Estrutura do pacote inválida.'); }
            if (substr($zip, $offset + 30, $h['name']) === $wanted) {
                if ($h['size'] < 1 || $h['size'] > $limit) { throw new \RuntimeException('Tamanho do relatório inválido.'); }
                $packed = substr($zip, $start, $h['packed']);
                $bytes = $h['method'] === 8 ? @gzinflate($packed, $limit) : $packed;
                if (!is_string($bytes) || strlen($bytes) !== $h['size'] || sprintf('%u', crc32($bytes)) !== sprintf('%u', $h['crc'])) { throw new \RuntimeException('A integridade do relatório não foi confirmada.'); }
                return $bytes;
            }
            $offset = $start + $h['packed'];
        }
        throw new \RuntimeException('Relatório indisponível no pacote.');
    }

    private function write(string $bytes): void
    {
        $offset = 0; $size = strlen($bytes);
        while ($offset < $size) {
            $written = fwrite($this->stream, substr($bytes, $offset, min(1048576, $size - $offset)));
            if ($written === false || $written === 0) { throw new \RuntimeException('Não foi possível gravar o pacote fiscal temporário.'); }
            $offset += $written;
        }
    }
}
