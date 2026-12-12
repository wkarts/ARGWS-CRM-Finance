<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){exit;}
$root147=sys_get_temp_dir().'/nfse-public147-'.bin2hex(random_bytes(6));mkdir($root147,0700);
$config147=$root147.'/fixture.json';$data147=['root'=>$root147,'prefix'=>'public147_','tables'=>[]];file_put_contents($config147,json_encode($data147));putenv('NFSE_PUBLIC_FIXTURE='.$config147);
require __DIR__.'/fixtures/package_public_context.php';
use NfseNacional\{PackageFiles,ZipBuilder};
$checks=0;function publicCheck147($ok,$label){if(!$ok){throw new RuntimeException($label);}++$GLOBALS['checks'];}
function publicGet147(string $url,string $method='GET',string $extra=''): array {$ctx=stream_context_create(['http'=>['method'=>$method,'ignore_errors'=>true,'timeout'=>5,'header'=>$extra]]);$body=file_get_contents($url,false,$ctx);return ['body'=>$body,'headers'=>$http_response_header??[],'status'=>(int)explode(' ',$http_response_header[0]??'HTTP/1.1 0')[1]];}
$job=bin2hex(random_bytes(16));$token=bin2hex(random_bytes(32));$model=new PublicModel147();$files=new PackageFiles($model,$job);$zip=new ZipBuilder();$zip->add('teste.xml','<synthetic>local only</synthetic>');$zip->add('Fechamento.pdf','%PDF-synthetic-http-test');$bytes=$zip->finish();$files->put('part-1',$bytes);
$scope=nfse_nacional_scope();$expiry=gmdate('Y-m-d H:i:s',time()+86400);
$data147['tables']=[
 'public147_nfse_nacional_package_links'=>[['job_id'=>$job,'scope'=>$scope,'issuer_tax_id'=>'11222333000181','token_hash'=>hash('sha256',$token),'expires_at'=>$expiry]],
 'public147_nfse_nacional_package_jobs'=>[['id'=>$job,'scope'=>$scope,'issuer_tax_id'=>'11222333000181','delivery_mode'=>'link','status'=>'sent','document_count'=>1,'prepared_count'=>1,'part_count'=>1,'expires_at'=>$expiry,'filters_json'=>json_encode(['month'=>'2026-11','environment'=>'1'])]],
 'public147_nfse_nacional_package_parts'=>[['job_id'=>$job,'part_number'=>1,'storage'=>'file','document_count'=>1,'byte_size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'file_name'=>'NFSe_2026-11_Producao.zip']]
];file_put_contents($config147,json_encode($data147));
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);
$proc=proc_open([PHP_BINARY,'-c',php_ini_loaded_file(),'-S',$address,__DIR__.'/fixtures/package_public_router.php'],[0=>['file','/dev/null','r'],1=>['file',$root147.'/server.log','a'],2=>['file',$root147.'/server.log','a']],$pipes);
try {
 for($i=0;$i<30;$i++){ $probe=@fsockopen(explode(':',$address)[0],(int)explode(':',$address)[1]);if($probe){fclose($probe);break;}usleep(50000); }
 $url='http://'.$address.'/nfse_nacional/package_download/index/'.$token;
 $r=publicGet147($url);publicCheck147($r['status']===200&&str_contains($r['body'],'Pacote mensal NFS-e')&&str_contains($r['body'],'?part=1'),'recipient opens real public controller without session');
 publicCheck147(str_contains(implode('\n',$r['headers']),'Referrer-Policy: no-referrer')&&str_contains(implode('\n',$r['headers']),'noindex'),'token page blocks referrers and indexing');
 $r=publicGet147($url.'?part=1');publicCheck147($r['status']===200&&$r['body']===$bytes,'public GET downloads byte-identical ZIP');
 publicCheck147(str_contains(implode('\n',$r['headers']),'Content-Type: application/zip')&&str_contains(implode('\n',$r['headers']),'Content-Length: '.strlen($bytes)),'stream headers match actual ZIP');
 $r=publicGet147($url.'?part=1','HEAD');publicCheck147($r['status']===200&&$r['body']==='','HEAD never downloads bytes');
 $r=publicGet147($url.'?part=1','GET','Range: bytes=10-29');publicCheck147($r['status']===206&&$r['body']===substr($bytes,10,20),'Range resumes the correct bytes');
 $r=publicGet147($url.'?part=1','GET','Range: bytes=999999-');publicCheck147($r['status']===416,'invalid Range returns 416');
 publicCheck147(publicGet147($url,'POST')['status']===405,'public endpoint cannot mutate with POST');
 publicCheck147(publicGet147($url.'?part[]=1')['status']===404,'non scalar part rejected');
 publicCheck147(publicGet147(str_replace($token,str_repeat('0',64),$url))['status']===404,'wrong token cannot access the package');
 // Follow the rendered download button with one or multiple encrypted blocks.
 $testRoutes = static function (array $data147, string $expected) use ($config147, $address, $token): void {
    foreach (['/tenant-a/index.php/','/entry?__pme_route=/tenant-a/'] as $routeBase) {
     $data147['route_base']=$routeBase;file_put_contents($config147,json_encode($data147));
     $entry='http://'.$address.$routeBase.'nfse_nacional/package_download/index/'.$token;
     $page=publicGet147($entry);publicCheck147($page['status']===200,'public company page without a login: '.$routeBase);
     $dom=new DOMDocument();@$dom->loadHTML($page['body']);$anchor=$dom->getElementsByTagName('a')->item(0);
     publicCheck147($anchor!==null,'download link rendered');
     $target=str_replace('https://'.$address,'http://'.$address,$anchor->getAttribute('href'));
     $download=publicGet147($target);publicCheck147($download['status']===200&&$download['body']===$expected,'rendered company link downloads exact ZIP: '.$routeBase);
     $partial=publicGet147($target,'GET','Range: bytes=10-29');publicCheck147($partial['status']===206&&$partial['body']===substr($expected,10,20),'company route supports resumed download');
    }
 };
 $testRoutes($data147, $bytes);

 // Two independently encrypted parts must behave as one ordinary ZIP, including cross-part Range.
 $full = new ZipBuilder(); $end = new ZipBuilder(); $layout = []; $parts = [];
 foreach ([1, 2] as $number) {
     $part = new ZipBuilder();
     $part->add("note-$number.xml", "<note>$number</note>");
     $full->add("note-$number.xml", "<note>$number</note>");
     $length = $end->appendPrefix($part->documentIndex());
     $part->add('part-report.pdf', '%PDF-test');
     $stored = $files->put('part-' . $number, $part->finish());
     $layout[] = ['length' => $length, 'sha256' => $stored['sha256']];
     $parts[] = ['job_id' => $job, 'part_number' => $number, 'storage' => 'file', 'document_count' => 1,
         'byte_size' => $stored['size'], 'sha256' => $stored['sha256'], 'file_name' => 'combined.zip'];
 }
 foreach ([$full, $end] as $writer) { $writer->add('Fechamento.pdf', '%PDF-two-documents'); }
 $closing = $files->put('closing', $end->finish());
 $files->put('layout', json_encode(['segments' => $layout, 'size' => $closing['size'], 'sha256' => $closing['sha256']], JSON_THROW_ON_ERROR));
 $data147['tables']['public147_nfse_nacional_package_parts'] = $parts;
 foreach (['prepared_count', 'document_count', 'part_count'] as $field) { $data147['tables']['public147_nfse_nacional_package_jobs'][0][$field] = 2; }
 file_put_contents($config147, json_encode($data147, JSON_THROW_ON_ERROR));
 $combined = $full->finish();
 $page = publicGet147($url);
 publicCheck147(substr_count($page['body'], 'Baixar pacote') === 1 && str_contains($page['body'], '?part=all')
     && !str_contains($page['body'], 'Baixar parte'), 'one public download link for the entire selection');
 $r = publicGet147($url . '?part=all');
 publicCheck147($r['status'] === 200 && $r['body'] === $combined, 'combined download matches a single native ZIP byte for byte');
 $from = $layout[0]['length'] - 5;
 $r = publicGet147($url . '?part=all', 'GET', 'Range: bytes=' . $from . '-' . ($from + 10));
 publicCheck147($r['status'] === 206 && $r['body'] === substr($combined, $from, 11), 'HTTP range across two encrypted blocks');
 publicCheck147(publicGet147($url . '?part=2')['status'] === 404, 'internal blocks not selectable by the recipient');
 $testRoutes($data147, $combined);
 $data147['tables']['public147_nfse_nacional_package_links'][0]['expires_at']='2000-01-01 00:00:00';file_put_contents($config147,json_encode($data147));
 publicCheck147(publicGet147($url)['status']===404&&publicGet147($url.'?part=1')['status']===404,'expired token denies page and download before cron cleanup');
 echo "OK: $checks verificações HTTP reais do controller público, streaming, HEAD, Range e expiração.\n";
} finally {
 if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
 $files->remove();foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root147,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());}rmdir($root147);
}
