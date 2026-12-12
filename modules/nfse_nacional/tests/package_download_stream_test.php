<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
define('BASEPATH', __DIR__);
require dirname(__DIR__).'/autoload.php';
$root=sys_get_temp_dir().'/nfse-stream-'.bin2hex(random_bytes(8));
if (!mkdir($root,0700)) { throw new RuntimeException('Cannot create HTTP fixture'); }
$zip=new NfseNacional\ZipBuilder();$zip->add('Emitidas/nota.xml',str_repeat('<xml>original</xml>',100));
$zip->add('Emitidas/documento.pdf','%PDF-1.4'.random_bytes(6*1048576));
$path=$zip->finishFile();$size=filesize($path);$hash=hash_file('sha256',$path);
$router=$root.'/index.php';$logs=$root.'/server.log';
$source="<?php\ndefine('BASEPATH',__DIR__);class AdminController {}\nrequire ".var_export(dirname(__DIR__).'/controllers/Nfse_nacional.php',true).";\n";
$source.='$c=(new ReflectionClass(Nfse_nacional::class))->newInstanceWithoutConstructor();' . "\n";
$source.='ob_start();echo "UNEXPECTED_BUFFER_MUST_NOT_CORRUPT_ZIP";' . "\n";
$source.='(new ReflectionMethod(Nfse_nacional::class,"streamPackageDownload"))->invoke($c,'.var_export(['path'=>$path,'filename'=>'NFSe_completo.zip'],true).');';
file_put_contents($router,$source);
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket){throw new RuntimeException($error);}
$address=stream_socket_get_name($socket,false);fclose($socket);
$server=proc_open([PHP_BINARY,'-d','memory_limit=32M','-S',$address,'-t',$root], [0=>['pipe','r'],1=>['file',$logs,'a'],2=>['file',$logs,'a']],$pipes);
if(!is_resource($server)){throw new RuntimeException('HTTP fixture unavailable');}fclose($pipes[0]);
try {
 $ready=false;for($i=0;$i<100;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.1);if($probe){fclose($probe);$ready=true;break;}usleep(50000);}
 if(!$ready){throw new RuntimeException('HTTP fixture did not start');}
 $context=stream_context_create(['http'=>['header'=>"Accept-Encoding: gzip\r\n",'timeout'=>20,'ignore_errors'=>true]]);
 $body=file_get_contents('http://'.$address.'/index.php',false,$context);$headers=implode("\n",$http_response_header??[]);
 if(!is_string($body)||strlen($body)!==$size||hash('sha256',$body)!==$hash){throw new RuntimeException('HTTP download body differs from complete ZIP: '.$headers);}
 foreach(['Content-Type: application/zip','Content-Length: '.$size,'Cache-Control: private, no-store','X-Content-Type-Options: nosniff','Content-Disposition: attachment; filename="NFSe_completo.zip"'] as $header){if(!str_contains($headers,$header)){throw new RuntimeException('Missing header '.$header);}}
 if(stripos($headers,'Content-Encoding:')!==false||is_file($path)){throw new RuntimeException('Unexpected compression or temporary file retained');}
 echo "OK: download HTTP real superior a 5 MB, SHA-256 idêntico, headers privados, sem buffer/gzip e temporário removido.\n";
} finally {
 proc_terminate($server);proc_close($server);
 if(is_file($path)){unlink($path);}unlink($router);if(is_file($logs)){unlink($logs);}rmdir($root);
}
