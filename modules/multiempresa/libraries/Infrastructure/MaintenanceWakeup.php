<?php
declare(strict_types=1);

namespace Multiempresa\Infrastructure;

final class MaintenanceWakeup
{
    private const FILE = __DIR__.'/../../../../application/cache/multiempresa-core-update.pending';

    public static function request(): void
    {
        // Multiple notifications need only one maintenance cycle.
        $handle = @fopen(self::FILE, 'x');
        if ($handle !== false) {
            fclose($handle);
        }
    }

    public static function consume(): bool
    {
        clearstatcache(true, self::FILE);
        return is_file(self::FILE) && @unlink(self::FILE);
    }
}
