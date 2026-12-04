<?php
declare(strict_types=1);
use app\services\MonitorJournal;
require __DIR__.'/../application/services/MonitorJournal.php';

$dir = sys_get_temp_dir().'/monitor-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    MonitorJournal::record('invalida','ok','',0,$dir);
    MonitorJournal::record('manutencao','falha','mysql',1040,$dir,['connected'=>126,'capacity'=>150,'password'=>'segredo']);
    MonitorJournal::record('aplicacao','falha','https://dominio/?token=segredo',503,$dir);
    $events = MonitorJournal::read($dir);
    if (count($events) !== 2 || $events[0]['code'] !== 1040 || $events[0]['mysql'] !== ['connected'=>126,'capacity'=>150] || $events[1]['reason'] !== '') {
        throw new RuntimeException('Eventos ou métricas incorretos.');
    }
    file_put_contents($dir.'/monitor.php',str_repeat("\n",524288),FILE_APPEND);
    MonitorJournal::record('provisionamento','ok','',0,$dir);
    if (!is_file($dir.'/monitor-anterior.php') || count(MonitorJournal::read($dir)) !== 3 ||
        !str_starts_with(file_get_contents($dir.'/monitor.php'), '<?php exit;') ||
        str_contains(file_get_contents($dir.'/monitor-anterior.php'),'segredo')) {
        throw new RuntimeException('Falha na rotação ou na proteção dos dados.');
    }
    echo "Coleta, rotação e remoção de dados sensíveis verificadas.\n";
} finally {
    foreach (glob($dir.'/*') as $file) { unlink($file); }
    rmdir($dir);
}
