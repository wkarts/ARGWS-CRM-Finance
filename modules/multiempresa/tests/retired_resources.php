<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/autoload.php';
use Multiempresa\Application\{App, Modules};
use Multiempresa\Infrastructure\Schema;
$root=dirname(__DIR__,3);
$app=new App(['central'=>['dsn'=>'sqlite::memory:'], 'root'=>$root, 'state_dir'=>sys_get_temp_dir().'/pme-retired-'.bin2hex(random_bytes(8)), 'master_key'=>base64_encode(random_bytes(32))]);
Schema::install($app->db,144);
$names=['asaas','issuers','nfse_nacional'];
$settings=['modules'=>['defaults'=>$names], 'users'=>['global_access'=>'explicit']];
$app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)',['global_configuration',$app->vault->seal($settings)]);
foreach ($names as $name) {
    $app->db->exec('INSERT INTO pme_modules(company_id,name,fingerprint,active,approved_by) VALUES(?,?,?,?,?)',['tenant',$name,'unit',1,'admin']);
    $app->db->exec('INSERT INTO pme_module_reviews(release_id,company_id,name,fingerprint) VALUES(?,?,?,?)',['v','tenant',$name,'unit']);
}
$service=new Modules($app);
$service->reconcileRetired();$service->reconcileRetired();
$expected=array_values(array_diff($names,Modules::retired($root)));
foreach (['pme_modules','pme_module_reviews'] as $table) {
    if (array_column($app->db->all("SELECT name FROM $table ORDER BY name"),'name')!==$expected) { throw new RuntimeException($table); }
}
$stored=$app->vault->open($app->db->one('SELECT value FROM pme_settings WHERE name=?',['global_configuration'])['value']);
if ($stored['modules']['defaults']!==$expected || $stored['users']!==$settings['users']) {throw new RuntimeException('preferências');}
echo "OK aprovações, revisões e seleção padrão; repetição idempotente\n";
