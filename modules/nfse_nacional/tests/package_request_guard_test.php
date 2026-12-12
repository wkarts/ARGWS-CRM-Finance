<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
use NfseNacional\PackageRequestGuard;
$level=ob_get_level();$value=PackageRequestGuard::run(function(){echo 'UNEXPECTED_OUTPUT';return 42;},['name'=>'csrf','hash'=>'TEST']);
if($value!==42||ob_get_level()!==$level){throw new RuntimeException('Resposta normal alterada');}
try{PackageRequestGuard::run(function(){echo 'UNEXPECTED_OUTPUT';throw new RuntimeException('TEST');},[]);throw new LogicException('Exception lost');}catch(RuntimeException $e){if($e->getMessage()!=='TEST'){throw $e;}}
$script='define("BASEPATH",'.var_export(__DIR__,true).');require '.var_export(dirname(__DIR__).'/autoload.php',true).';NfseNacional\\PackageRequestGuard::run(function(){trigger_error("PRIVATE_FATAL_CONTENT", E_USER_ERROR);},["name"=>"csrf","hash"=>"TEST"]);';
$process=proc_open([PHP_BINARY,'-d','display_errors=1','-r',$script],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
$data=json_decode($out,true,16,JSON_THROW_ON_ERROR);
if($code===0||$data['ok']!==false||$data['csrf']['hash']!=='TEST'||str_contains($out,'PRIVATE_FATAL_CONTENT')){throw new RuntimeException('Erro fatal não gerou JSON seguro');}
echo "OK: resposta JSON preservada, buffers fechados e falha fatal sem vazamento do erro bruto.\n";
