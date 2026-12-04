<?php
declare(strict_types=1);
namespace app\services;

/** Bounded installation-wide diagnostic files. Never store request bodies, URLs or exception messages. */
final class MonitorJournal
{
    public const LOG_DIR = __DIR__.'/../logs';
    private const HEADER = "<?php exit; __halt_compiler();\n";
    private const BYTES = 524288;

    public static function record(string $source, string $state, string $reason = '', int $code = 0, string $directory = self::LOG_DIR, array $metrics = []): void
    {
        if (!in_array($source, ['aplicacao','multiempresa','manutencao','provisionamento'], true)
            || !in_array($state, ['ok','falha','desativado','aguardando'], true)) {
            return;
        }
        $entry = ['time'=>time(),'source'=>$source,'state'=>$state,'reason'=>preg_match('/^[a-z0-9_.-]{1,64}$/iD', $reason) ? $reason : '', 'code'=>$code];
        foreach (['connected', 'capacity', 'refused'] as $metric) {
            if (isset($metrics[$metric]) && is_numeric($metrics[$metric])) {
                $entry['mysql'][$metric] = (int)$metrics[$metric];
            }
        }
        $path = $directory.'/monitor.php';
        $lock = @fopen($directory.'/monitor.lock', 'c');
        if (!$lock) { return; }
        try {
            if (!flock($lock, LOCK_EX)) { return; }
            clearstatcache(true, $path);
            if (is_file($path) && filesize($path) >= self::BYTES && !@rename($path, $directory.'/monitor-anterior.php')) { return; }
            $new = !is_file($path);
            $line = ($new ? self::HEADER : '').json_encode($entry)."\n";
            if (@file_put_contents($path, $line, FILE_APPEND) !== false && $new) { @chmod($path, 0644); }
        } finally {
            fclose($lock);
        }
    }

    public static function read(string $directory = self::LOG_DIR): array
    {
        $events = [];
        foreach (['monitor-anterior.php','monitor.php'] as $name) {
            $stream = @fopen($directory.'/'.$name, 'rb');
            if (!$stream) { continue; }
            while (($line = fgets($stream, 1024)) !== false) {
                $event = json_decode($line, true);
                if (isset($event['time'],$event['source'],$event['state'],$event['reason'],$event['code'])) { $events[] = $event; }
            }
            fclose($stream);
        }
        return $events;
    }

    public static function databaseCode(\Throwable $e): int
    {
        if ($e instanceof \PDOException) { return (int)($e->errorInfo[1] ?? $e->getCode()); }
        return $e instanceof \mysqli_sql_exception ? (int)$e->getCode() : 0;
    }
}
