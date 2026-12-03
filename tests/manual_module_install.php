<?php
declare(strict_types=1);
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__) . '/application/');
define('ARGWS_VERSION', '4.0.5');
require dirname(__DIR__) . '/application/libraries/App_module_installer.php';

$root = sys_get_temp_dir() . '/finance-module-' . bin2hex(random_bytes(10));
mkdir($root);
mkdir("$root/modules");
mkdir("$root/persistent");
$installer = new App_module_installer();
$header = "<?php\n/*\nModule Name: Exemplo\nVersion: 1.0.0\nRequires at least: 3.0.0\n*/\n";
function archive(string $target, array $files): void {
    $zip = new ZipArchive();
    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Falha ao preparar o ZIP de teste.');
    }
    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();
}
function ensure(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
try {
    archive("$root/test.zip", ['demo/demo.php' => $header, 'demo/assets/example.txt' => 'ok']);
    $installer->install_archive("$root/test.zip", "$root/modules", "$root/persistent");
    ensure(is_link("$root/modules/demo") && file_get_contents("$root/modules/demo/assets/example.txt") === 'ok', 'Instalação persistente');
    ensure(file_get_contents("$root/persistent/demo/.crm-manual") === 'demo', 'Registro de instalação');
    $rejected = false;
    try { $installer->install_archive("$root/test.zip", "$root/modules", "$root/persistent"); }
    catch (RuntimeException $error) { $rejected = true; }
    ensure($rejected && file_get_contents("$root/modules/demo/demo.php") === $header, 'Conflito deve preservar o módulo');
    archive("$root/test.zip", ['flat.php' => $header, 'assets/readme.txt' => 'ok']);
    $installer->install_archive("$root/test.zip", "$root/modules/", "$root/modules/");
    ensure(is_file("$root/modules/flat/flat.php"), 'ZIP plano em instalação PHP tradicional');
    foreach ([
        ['next/next.php' => str_replace('3.0.0', '99.0.0', $header)],
        ['wrong/another.php' => $header],
        ['one/one.php' => $header, 'two/two.php' => $header],
        ['demo2/demo2.php' => $header, 'other/file.txt' => 'inválido'],
    ] as $invalid) {
        archive("$root/test.zip", $invalid);
        $rejected = false;
        try { $installer->install_archive("$root/test.zip", "$root/modules", "$root/persistent"); }
        catch (RuntimeException $error) { $rejected = true; }
        ensure($rejected, 'Pacote inválido aceito');
    }
    ensure(glob("$root/persistent/.install-*") === [], 'Extração incompleta deixou arquivos');
    echo "OK: instalação de módulos em PHP e volume persistente, colisão e rejeição atômica.\n";
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isLink() || !$item->isDir() ? unlink($item->getPathname()) : rmdir($item->getPathname());
    }
    rmdir($root);
}
