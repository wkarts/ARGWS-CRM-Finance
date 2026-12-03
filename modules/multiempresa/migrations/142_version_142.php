<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_142 extends App_module_migration
{
    public function up()
    {
        if (!function_exists('opcache_invalidate')) {
            return;
        }
        $directory = new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($directory) as $file) {
            if ($file->isFile() && !$file->isLink() && $file->getExtension() === 'php') {
                // The current request can finish with already-loaded classes. The next one loads the new module.
                @opcache_invalidate($file->getPathname(), true);
            }
        }
    }
}
