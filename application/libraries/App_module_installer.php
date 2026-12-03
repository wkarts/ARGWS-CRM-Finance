<?php

defined('BASEPATH') or exit('No direct script access allowed');

class App_module_installer
{
    public function from_upload()
    {
        $file = $_FILES['module'] ?? [];
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Selecione um ZIP válido dentro do limite de upload do servidor.');
        }
        hooks()->do_action('pre_upload_module', $file);
        $ci = &get_instance();
        $this->install_archive($file['tmp_name'], APP_MODULES_PATH, getenv('CRM_MANUAL_MODULES_DIR') ?: APP_MODULES_PATH,
            static function ($name) use ($ci) {
                return (bool) $ci->app_modules->get_database_module($name);
            });
        try {
            hooks()->do_action('module_installed', $file);
        } catch (Throwable $error) {
            log_message('error', 'Falha em hook após instalação do recurso: ' . get_class($error));
        }
        return ['success' => true, 'error' => ''];
    }

    public function install_archive($archive, $modules, $storage, ?callable $registered = null)
    {
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Não foi possível abrir o ZIP.');
        }
        $stage = null;
        $lock = null;
        try {
            if ($zip->numFiles > 20000) {
                throw new RuntimeException('O pacote excedeu o limite de arquivos.');
            }
            $files = [];
            $size = 0;
            $candidates = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $path = rtrim($entry['name'], '/');
                $zip->getExternalAttributesIndex($i, $os, $attr);
                $type = ($attr >> 16) & 0170000;
                if ($path === '' || preg_match('~[\\\\:\x00-\x1f]|(?:^|/)(?:\.{1,2}|\.htaccess|\.user\.ini)(?:/|$)|^/|//~i', $path)
                    || ($os === ZipArchive::OPSYS_UNIX && !in_array($type, [0, 0100000, 0040000], true))) {
                    throw new RuntimeException('O ZIP contém um caminho ou tipo de arquivo não permitido.');
                }
                if (str_ends_with($entry['name'], '/') || str_starts_with($path, '__MACOSX/')) {
                    continue;
                }
                if (isset($files[$path]) || basename($path) === '.crm-manual') {
                    throw new RuntimeException('O ZIP contém entradas duplicadas ou reservadas.');
                }
                $size += $entry['size'];
                if ($size > 256 * 1024 * 1024) {
                    throw new RuntimeException('O pacote descompactado excede 256 MiB.');
                }
                $files[$path] = $entry['size'];
                if (preg_match('~^(?:([a-z][a-z0-9_-]*)/)?([a-z][a-z0-9_-]*)\.php$~D', $path, $match)
                    && ($match[1] === '' || $match[1] === $match[2])) {
                    $header = $zip->getFromIndex($i, 8192);
                    if (is_string($header) && preg_match('/^[ \t\/*#]*Module Name:[ \t]*\S+/mi', $header)) {
                        $candidates[] = [$match[2], $match[1] === '' ? '' : $match[1] . '/', $header];
                    }
                }
            }
            if (count($candidates) !== 1) {
                throw new RuntimeException('O ZIP deve conter um módulo Perfex com arquivo inicial e cabeçalho Module Name.');
            }
            [$name, $prefix, $header] = $candidates[0];
            if (in_array($name, require APPPATH . 'config/retired_modules.php', true)) {
                throw new RuntimeException('Este módulo foi retirado desta distribuição do CRM.');
            }
            if (preg_match('/^[ \t\/*#]*Requires at least:[ \t]*([^\s*]+)/mi', $header, $minimum)
                && version_compare(ARGWS_VERSION, $minimum[1], '<')) {
                throw new RuntimeException('A versão mínima exigida pelo módulo é superior à versão deste CRM.');
            }
            $modules = rtrim($modules, '/');
            $storage = rtrim($storage, '/');
            $target = "$storage/$name";
            $visible = "$modules/$name";
            $lock = fopen("$storage/.crm-install.lock", 'c');
            if (!$lock || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Não foi possível obter acesso para instalar o módulo.');
            }
            if ($registered && $registered($name)) {
                throw new RuntimeException('Este recurso já possui uma instalação registrada no banco.');
            }
            if (file_exists($target) || is_link($target) || file_exists($visible) || is_link($visible)) {
                throw new RuntimeException('Já existe um módulo com esse nome.');
            }
            $stage = "$storage/.install-" . bin2hex(random_bytes(16));
            if (!mkdir($stage, 0700)) {
                throw new RuntimeException('Não foi possível preparar a instalação.');
            }
            foreach ($files as $path => $expected) {
                if (!str_starts_with($path, $prefix)) {
                    throw new RuntimeException('O pacote contém arquivos fora da pasta do módulo.');
                }
                $dest = $stage . '/' . substr($path, strlen($prefix));
                $parent = dirname($dest);
                if (!is_dir($parent) && !mkdir($parent, 0755, true)) {
                    throw new RuntimeException('Não foi possível criar a estrutura do módulo.');
                }
                $in = $zip->getStream($path);
                $out = fopen($dest, 'xb');
                if (!$in || !$out) {
                    throw new RuntimeException('Não foi possível extrair o módulo.');
                }
                try {
                    if (stream_copy_to_stream($in, $out, $expected + 1) !== $expected || !fflush($out)) {
                        throw new RuntimeException('Falha ao gravar o conteúdo do módulo.');
                    }
                } finally {
                    fclose($in);
                    fclose($out);
                }
            }
            if (file_put_contents("$stage/.crm-manual", $name) === false || !rename($stage, $target)) {
                throw new RuntimeException('Não foi possível concluir a instalação.');
            }
            $stage = $target;
            if ($visible !== $target && !symlink($target, $visible)) {
                throw new RuntimeException('Não foi possível registrar o módulo na aplicação.');
            }
            $stage = null;
        } finally {
            $zip->close();
            if ($stage && is_dir($stage)) {
                $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($items as $item) {
                    $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
                }
                rmdir($stage);
            }
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }
}
