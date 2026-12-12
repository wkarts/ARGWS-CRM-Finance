<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
$root150=sys_get_temp_dir().'/nfse-admin150-'.bin2hex(random_bytes(6));mkdir($root150,0700);
$config150=$root150.'/fixture.json';$data150=['root'=>$root150,'prefix'=>'admin150_','tables'=>[]];file_put_contents($config150,json_encode($data150));putenv('NFSE_PUBLIC_FIXTURE='.$config150);
require __DIR__.'/fixtures/package_public_context.php';
require __DIR__.'/fixtures/NationalNote.php';
use NfseNacional\{PackageFiles,ZipBuilder};
$checks=0;function adminCheck150($ok,$label){if(!$ok){throw new RuntimeException($label);}++$GLOBALS['checks'];}
function adminGet150($url,$method='GET',$headers=''):array{$ctx=stream_context_create(['http'=>['method'=>$method,'ignore_errors'=>true,'timeout'=>5,'header'=>$headers]]);$body=file_get_contents($url,false,$ctx);return ['body'=>$body,'headers'=>$http_response_header??[],'status'=>(int)explode(' ',$http_response_header[0]??'HTTP/1.1 0')[1]];}
$job=bin2hex(random_bytes(16));$token=bin2hex(random_bytes(32));$files=new PackageFiles(new PublicModel147(),$job);
$note = nationalNote(1, '11222333000181', '52998224725', '1');
$crypto = (new PublicModel147())->crypto();
$doc = ['id'=>1, 'source'=>'national', 'environment'=>'1', 'issuer_tax_id'=>'11222333000181', 'nfse_number'=>'1',
    'direction'=>'issued', 'status'=>'authorized', 'access_key'=>$note['access_key'], 'event_source'=>'', 'xml_hash'=>hash('sha256', $note['xml'])];
$pdf='%PDF-1.4 synthetic saved closing';$zip=new ZipBuilder();$zip->add('Nfse.xml',$note['xml']);$zip->add('Fechamento_NFSe_2026-11.pdf',$pdf);$bytes=$zip->finish();$files->put('part-1',$bytes);
$scope=nfse_nacional_scope();$expiry=gmdate('Y-m-d H:i:s',time()+86400);
$jobs='admin150_nfse_nacional_package_jobs';$data150['tables']=[
 'admin150_nfse_nacional_national_documents'=>[$doc + ['xml_enc'=>$crypto->encrypt($note['xml'])]],
 'admin150_nfse_nacional_package_items'=>[['job_id'=>$job, 'key_hash'=>hash('sha256',$note['access_key']),
    'payload_enc'=>$crypto->encrypt(json_encode($doc, JSON_THROW_ON_ERROR))]],
 'admin150_nfse_nacional_package_links'=>[['job_id'=>$job,'scope'=>$scope,'issuer_tax_id'=>'11222333000181','token_hash'=>hash('sha256',$token),'expires_at'=>$expiry]],
 $jobs=>[['id'=>$job,'scope'=>$scope,'issuer_tax_id'=>'11222333000181','staff_id'=>7,'delivery_mode'=>'link','status'=>'ready','document_count'=>1,'prepared_count'=>1,'part_count'=>1,'expires_at'=>$expiry,'filters_json'=>json_encode(['month'=>'2026-11','environment'=>'1'])]],
 'admin150_nfse_nacional_package_parts'=>[['job_id'=>$job,'part_number'=>1,'storage'=>'file','document_count'=>1,'byte_size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'file_name'=>'NFSe_2026-11_Producao.zip']]
];file_put_contents($config150,json_encode($data150));
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$proc=proc_open([PHP_BINARY,'-c',php_ini_loaded_file(),'-S',$address,__DIR__.'/fixtures/package_admin_router.php'],[0=>['file','/dev/null','r'],1=>['file',$root150.'/server.log','a'],2=>['file',$root150.'/server.log','a']],$pipes);
try{
 for($i=0;$i<30;$i++){$probe=@fsockopen(explode(':',$address)[0],(int)explode(':',$address)[1]);if($probe){fclose($probe);break;}usleep(50000);}
 $base='http://'.$address;
 $old=adminGet150($base.'/admin/nfse_nacional/package_download?job_id='.$job.'&part=1');
 adminCheck150($old['status']===404&&str_contains(implode('\n',$old['headers']),'Package_download::index'),'reproduces ambiguous internal route selecting public controller with no token');
 if (is_file(dirname(__DIR__, 3) . '/application/third_party/MX/Router.php')) {
     adminCheck150(str_contains(implode("\n",$old['headers']),'X-Fixture-Router: Finance'), 'using the router shipped in Finance');
 }
 foreach(['/','/tenant-a/index.php/','/entry?__pme_route=/tenant-a/'] as $route){
  $endpoint=$base.$route.'admin/nfse_nacional/nfse_nacional/';$sep=str_contains($endpoint,'?')?'&':'?';
  foreach(['ready','sent'] as $status){
   $data150['tables'][$jobs][0]['status']=$status;file_put_contents($config150,json_encode($data150));
   foreach(['package_download'=>$bytes,'package_report'=>$pdf] as $action=>$expected){
    // The Finance buttons omit part. The explicit parameter is retained for existing URLs.
    foreach (['', '&part=1'] as $suffix) {
    $target=$endpoint.$action.$sep.'job_id='.$job.$suffix;
    for($repeat=0;$repeat<2;$repeat++){$r=adminGet150($target);adminCheck150($r['status']===200&&$r['body']===$expected,'exact reusable '.$action.' '.$status.' '.$route.' response='.json_encode(['status'=>$r['status'],'headers'=>$r['headers'],'bytes'=>strlen($r['body']),'expected'=>strlen($expected),'prefix'=>substr($r['body'],0,500)],JSON_INVALID_UTF8_SUBSTITUTE));}
    adminCheck150(str_contains(implode('\n',$r['headers']),'Content-Disposition: attachment;'),'download filename and attachment headers');
    adminCheck150(str_contains(implode('\n',$r['headers']),'Nfse_nacional::'.$action),'real admin controller selected');
    adminCheck150(adminGet150($target,'POST')['status']===405,'download cannot mutate via POST');
    }
   }
  }
 }
 $public=$base.'/nfse_nacional/package_download/index/'.$token;
 $page=adminGet150($public);adminCheck150($page['status']===200&&str_contains($page['body'],'Empresa HTTP de teste')&&str_contains($page['body'],'11.222.333/0001-81'),'public page identifies actual package company');
 for($i=0;$i<2;$i++){adminCheck150(adminGet150($public.'?part=1')['body']===$bytes,'emailed link remains reusable');}
 foreach (['package_download', 'package_report'] as $action) {
 $target=$base.'/admin/nfse_nacional/nfse_nacional/'.$action.'?job_id='.$job;
 foreach(['logged_in'=>false,'allowed'=>false,'staff'=>8,'prefix'=>'other150_','issuer'=>'04252011000110'] as $key=>$value){$changed=$data150;$changed[$key]=$value;file_put_contents($config150,json_encode($changed));$r=adminGet150($target);adminCheck150($r['status']>=400&&$r['body']!==$bytes,'denied mismatched '.$key);}
 $expired=$data150;$expired['tables'][$jobs][0]['expires_at']='2000-01-01 00:00:00';file_put_contents($config150,json_encode($expired));adminCheck150(adminGet150($target)['status']===422,'expired preparation unavailable');
 }
 echo "OK: $checks verificações HTTP de roteamento HMVC, downloads administrativos repetidos, PDF salvo, links públicos e isolamento.\n";
}catch(Throwable $e){fwrite(STDERR,file_get_contents($root150.'/server.log'));throw $e;}finally{
 if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}$files->remove();foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root150,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());}rmdir($root150);
}
