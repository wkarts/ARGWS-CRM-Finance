<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
define('BASEPATH', __DIR__); require dirname(__DIR__) . '/autoload.php';
use NfseNacional\SchemaManager;
function xsdCheck(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException($label); } echo "OK: $label\n"; }
function xsdZip(array $files): string {
    $file = tempnam(sys_get_temp_dir(), 'xsd-'); $z = new ZipArchive(); $z->open($file, ZipArchive::OVERWRITE);
    foreach ($files as $name => $bytes) { $z->addFromString($name, $bytes); } $z->close();
    $bytes = file_get_contents($file); unlink($file); return $bytes;
}
$root = sys_get_temp_dir() . '/nfse-schema-test-' . bin2hex(random_bytes(6));
mkdir($root,0700,true);
$files=[]; foreach(glob(dirname(SchemaManager::bundled('2')).'/*.xsd') as $file){$files['1.02/'.basename($file)]=file_get_contents($file);}
$package=xsdZip($files); $requests=[];
$url=SchemaManager::page('2').'/esquemas-xsd-producao-restrita-20261208.zip';
$transport=static function($location,$limit)use(&$requests,&$package,$url){$requests[]=$location;return str_ends_with($location,'.zip')?$package:'<html><a href="'.$url.'">Esquemas XSD</a></html>';};
try {
    $m=new SchemaManager($root,$transport);
    xsdCheck($m->status('2')['origin']==='Incluído no módulo' && !$requests,'Abrir status não executa rede');
    $s=$m->refresh('2');
    xsdCheck($s['state']==='current' && count($requests)===2 && $s['origin']==='Portal Nacional','Pacote oficial compatível é obtido e ativado');
    xsdCheck(SchemaManager::contract($m->path('2'))===SchemaManager::contract(SchemaManager::bundled('2')),'Contrato e dependências correspondem ao gerador');
    $m->refresh('2'); $m->refresh('2',true);
    xsdCheck(count($requests)===2,'Cron diário e clique repetido não duplicam o download');
    $manifest=json_decode(file_get_contents($root.'/2.json'),true);$manifest['attempt_epoch']=0;file_put_contents($root.'/2.json',json_encode($manifest));
    $changed=$files; $key='1.02/tiposComplexos_v1.02.xsd';
    $changed[$key]=str_replace('name="indDest"','name="indDestChanged"',$changed[$key]);$package=xsdZip($changed);
    $before=$m->path('2');$s=$m->refresh('2');
    xsdCheck($s['state']==='pending' && $s['pending_package']!=='' && $m->path('2')===$before,'Mudança de estrutura fica baixada e pendente, sem trocar o ativo');
    foreach (['zip inválido'=>'not zip','travessia'=>xsdZip(['../escape.xsd'=>'bad']),
        'entidade externa'=>xsdZip(['DPS_v1.02.xsd'=>'<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x/>']),
        'dependência externa'=>xsdZip(['DPS_v1.02.xsd'=>'<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:include schemaLocation="https://evil.invalid/a.xsd"/></xs:schema>'])] as $label=>$bytes) {
        $manifest=json_decode(file_get_contents($root.'/2.json'),true);$manifest['attempt_epoch']=0;file_put_contents($root.'/2.json',json_encode($manifest));
        $package=$bytes;$s=$m->refresh('2');xsdCheck($s['state']==='failed' && $m->path('2')===$before,$label.' preserva último pacote válido');
    }
    file_put_contents($before,'corrupted');xsdCheck($m->path('2')===SchemaManager::bundled('2'),'Cache corrompido retorna ao pacote incluído');
    $manifest=json_decode(file_get_contents($root.'/2.json'),true);$manifest['attempt_epoch']=0;file_put_contents($root.'/2.json',json_encode($manifest));
    $package=xsdZip($files);$fixed=$m->refresh('2');
    xsdCheck($fixed['state']==='current' && $fixed['origin']==='Portal Nacional' && $m->path('2')!==SchemaManager::bundled('2'),'Novo download repara o cache corrompido, mesmo mantendo o hash do ZIP');
    $prod=SchemaManager::page('1');
    $prodFiles=['Schemas/1.00/DPS_v1.00.xsd'=>'unused older layout'];
    foreach(glob(dirname(SchemaManager::bundled('1')).'/*.xsd') as $file){
        $bytes=file_get_contents($file);
        if(basename($file)==='tiposSimples_v1.01.xsd'){$bytes=str_replace('value="0{0,4}\\d{1,5}"','value="^0{0,4}\\d{1,5}$"',$bytes);}
        $prodFiles['Schemas/1.01/'.basename($file)]=$bytes;
    }
    $prodBytes=xsdZip($prodFiles);$prodUrl=$prod.'/esquemas-xsd-v1.01-20260209.zip';
    $pm=new SchemaManager($root.'/production',fn($u)=>str_ends_with($u,'.zip')?$prodBytes:'<a href="'.$prodUrl.'">XSD</a>');
    xsdCheck($pm->refresh('1')['state']==='current','ZIP com múltiplos leiautes seleciona 1.01, DTD conhecida sem rede e ajuste libxml versionado');

    xsdCheck(SchemaManager::discover('<a href="'.$prod.'/esquemas-xsd-v1.01-20260209.zip">v1.01</a><a href="'.$prod.'/esquemas-xsd-v1.02-20261208.zip">v1.02</a>','1')===$prod.'/esquemas-xsd-v1.01-20260209.zip','Produção respeita o endpoint e não mistura o leiaute paralelo v2');
    $newUrl=$prod.'/esquemas-xsd-v1.02-20261208.zip';$newBytes=xsdZip($files);
    $parallel=new SchemaManager($root.'/production',fn($u)=>str_ends_with($u,'.zip')?$newBytes:'<a href="'.$prodUrl.'">XSD v1.01</a><a href="'.$newUrl.'">XSD v1.02</a>');
    $legacyPath=$parallel->path('1','1.01');
    xsdCheck($parallel->refresh('1',true,'1.02')['state']==='current','Produção 1.02 baixa e ativa pacote correspondente');
    xsdCheck($parallel->path('1','1.01')===$legacyPath && $parallel->path('1','1.02')!==$legacyPath,'Caches de produção 1.01 e 1.02 independentes');
    xsdCheck($parallel->status('1','1.01')['version']==='1.01' && $parallel->status('1','1.02')['version']==='1.02','Status não mistura os contratos paralelos');
    xsdCheck(SchemaManager::discover('<a href="'.$prodUrl.'">XSD v1.01</a><a href="'.$newUrl.'">XSD v1.02</a>','1','1.02')===$newUrl,'Descoberta seleciona 1.02 explicitamente');
    $testPage=SchemaManager::page('2');$oldUrl=$testPage.'/esquemas_prod_restrita_20261020.zip';
    $oldFiles=[];foreach(glob(dirname(SchemaManager::bundled('2','1.01')).'/*.xsd') as $file){$oldFiles['1.01/'.basename($file)]=file_get_contents($file);}
    $oldBytes=xsdZip($oldFiles);$legacyManager=new SchemaManager($root.'/restricted-legacy',fn($u)=>str_ends_with($u,'.zip')?$oldBytes:'<a href="'.$oldUrl.'">Esquemas XSD v1.01</a><a href="'.$url.'">Esquemas atuais v1.02</a>');
    xsdCheck($legacyManager->refresh('2',true,'1.01')['state']==='current','Homologação 1.01 pode atualizar seu próprio contrato');
    xsdCheck($legacyManager->path('2','1.02')===SchemaManager::bundled('2','1.02'),'Atualização histórica não substitui 1.02');
    try {SchemaManager::discover('<a href="'.$url.'">Esquemas XSD v1.02</a>','2','1.01');throw new LogicException('accepted wrong layout');}
    catch(RuntimeException $expected){xsdCheck(true,'Pedido 1.01 não baixa pacote 1.02 como se fosse compatível');}
    $historicalRoot=$root.'/historical-status'; $historicalCalls=[];
    $historicalManager=new SchemaManager($historicalRoot,function($u)use(&$historicalCalls,$url){$historicalCalls[]=$u;return '<a href="'.$url.'">Esquemas XSD Produção Restrita 20261208</a>';});
    $historicalState=$historicalManager->refresh('2',true,'1.01');
    xsdCheck($historicalState['state']==='historical' && count($historicalCalls)===1 && $historicalState['version']==='1.01' && $historicalManager->path('2','1.01')===SchemaManager::bundled('2','1.01'),'Histórico sem publicação mantém 1.01 e não baixa 1.02 nem informa sucesso de atualização');
    $oldManifest=['state'=>'failed','message'=>'Atualização não concluída. Os esquemas anteriores foram preservados. A página oficial consultada não apresenta pacote identificado para o leiaute 1.01 neste ambiente. O pacote local foi preservado.','checked_at'=>'2026-12-11T00:55:00Z'];
    file_put_contents($historicalRoot.'/2-1.01.json',json_encode($oldManifest));
    xsdCheck($historicalManager->status('2','1.01')['state']==='historical' && count($historicalCalls)===1,'Resultado anterior específico é corrigido ao abrir, sem nova requisição');
    foreach (['HTTP'=>'Conexão indisponível','HTML'=>'<html>Página indisponível</html>','ZIP'=>'invalid zip'] as $failure=>$body) {
        $failing=new SchemaManager($root.'/historical-'.$failure,function($u)use($failure,$body,$oldUrl){
            if($failure==='HTTP'){throw new RuntimeException($body);}
            if($failure==='ZIP' && !str_ends_with($u,'.zip')){return '<a href="'.$oldUrl.'">XSD v1.01</a>';}
            return $body;
        });
        xsdCheck($failing->refresh('2',true,'1.01')['state']==='failed','Falha real '.$failure.' continua visível no histórico');
    }
    $republished=new SchemaManager($historicalRoot,fn($u)=>str_ends_with($u,'.zip')?$oldBytes:'<a href="'.$oldUrl.'">Esquemas XSD v1.01</a>');
    xsdCheck($republished->refresh('2',true,'1.01')['state']==='current','Republicação oficial compatível ainda pode atualizar 1.01');
    foreach (['https://evil.invalid/esquemas.zip','https://user@www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita/esquemas.zip','https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita/../esquemas.zip'] as $bad) {
        try{SchemaManager::discover('<a href="'.$bad.'">XSD</a>','2');throw new LogicException('accepted');}catch(RuntimeException $expected){xsdCheck(true,'Fonte externa ou caminho malformado é recusado');}
    }
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $p){$p->isDir()?rmdir($p->getPathname()):unlink($p->getPathname());}rmdir($root);
}
