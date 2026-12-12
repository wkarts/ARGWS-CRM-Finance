<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start();try { require __DIR__.'/monthly_package_test.php'; }finally{ob_end_clean();}
require __DIR__.'/fixtures/PackageContext.php';
use NfseNacional\{PackageQueue,PackageFiles,PackageLinks,MonthlyPackage,MonthlyDelivery,NfseDocument,ZipBuilder};
$checks=0;$root149=sys_get_temp_dir().'/nfse-reuse149-'.bin2hex(random_bytes(5));mkdir($root149,0700);
define('FCPATH',$root149.'/runtime/');mkdir(FCPATH,0700);mkdir($root149.'/tenant-uploads',0700);symlink($root149.'/tenant-uploads',FCPATH.'uploads');
function site_url($path){return 'https://crm.example.invalid/entry?__pme_route=/empresa149/'.$path;}
function finish149($q,$id){for($n=0;$n<30;$n++){$j=$q->process($id);if(!in_array($j['status'],['national','local','building','sending'],true)){return $j;}}throw new RuntimeException('Não concluiu');}
function bytes149($q,$id){$p=$q->downloadStream($id,1);return implode('',iterator_to_array($p['chunks']??[$p['bytes']]));}
function seed149($m,$i,$month='2026-11'){
 $n=nationalNote($i,$GLOBALS['nationalTaxId'],'52998224725','2');$n['xml']=str_replace('2026-11-10',$month.'-10',$n['xml']);$doc=new NfseDocument($n['xml']);
 $m->db->inner->tables[db_prefix().'nfse_nacional_national_documents'][]=['id'=>$i,'issuer_tax_id'=>$GLOBALS['nationalTaxId'],'environment'=>'2','direction'=>'issued','access_key'=>$n['access_key'],'dps_id'=>$doc->dpsId(),'nfse_number'=>(string)$i,'competence'=>$month.'-10','issued_at'=>$month.'-10 00:00:00','status'=>'authorized','xml_enc'=>$m->crypto()->encrypt($n['xml']),'xml_hash'=>hash('sha256',$n['xml']),'fiscal_meta_json'=>'{}','cancellation_event_enc'=>null];
}
try{
 $db=new PackageTestDb();$m=new PackageTestModel($db);$m->configuration['package_delivery']='link';$m->configuration['package_link_days']='60';
 $m->configuration['accounting_recipients']=[['id'=>'1111111111111111','name'=>'Primeiro','email'=>'one@example.invalid'],['id'=>'2222222222222222','name'=>'Segundo','email'=>'two@example.invalid']];
 $db->inner->tables[$m->table('documents')]=[];$db->inner->tables[db_prefix().'nfse_nacional_national_sync']=[['last_nsu'=>'24400']];
 foreach(range(1,4) as $i){seed149($m,$i);}
 $rendered=0;$sent=[];$pdf=new MonthlyPackage($m,null,function()use(&$rendered){++$rendered;return '%PDF-1.4 synthetic '.str_repeat('pdf ',1024);});
 $mail=new MonthlyDelivery($m,null,function($emails,$link)use(&$sent){$sent[]=['emails'=>$emails,'link'=>$link];});
 $q=new PackageQueue($m,$pdf,$mail);$f=['month'=>'2026-11','environment'=>'2','direction'=>'issued','format'=>'both','report_type'=>'analytical'];
 $j=finish149($q,$q->start($f)['id']);$id=$j['id'];
 nationalCheck($j['status']==='ready'&&$rendered===4,'primeira preparação integral e única');
 nationalCheck(abs(strtotime($j['expires_at'].' UTC')-time()-60*86400)<10,'pacote manual pronto permanece pelos dias configurados');
 $bytes=bytes149($q,$id);$hash=hash('sha256',$bytes);$entries=monthlyReadZip($bytes);
 nationalCheck(count(array_filter(array_keys($entries),fn($n)=>str_ends_with($n,'.xml')))===4,'XMLs e PDFs no ZIP original');
 $report=$q->savedReport($id,1);nationalCheck($report['bytes']===$entries['Fechamento_NFSe_2026-11.pdf'],'download de relatório usa bytes do ZIP pronto');
 nationalCheck(is_dir($root149.'/tenant-uploads/nfse_nacional/packages/'.nfse_nacional_scope().'/'.$id),'armazenamento respeita uploads montado pelo ambiente empresarial');
 $archive=$db->inner->tables[db_prefix().'nfse_nacional_national_documents'];$sync=$db->inner->tables[db_prefix().'nfse_nacional_national_sync'];
 seed149($m,5,'2026-12');seed149($m,6,'2026-11');
 $again=new PackageQueue($m,$pdf,$mail);
 nationalCheck($again->start($f)['id']===$id&&$rendered===4,'nova consulta e novo objeto reutilizam pacote, mesmo com notas posteriores');
 $s=$again->summary($id);nationalCheck($s['total']===4&&$s['issued']===4&&!empty($s['saved_package']),'resumo corresponde ao pacote salvo e não ao acervo posterior');
 for($i=0;$i<24;$i++){$again->start(array_replace($f,['month'=>sprintf('%04d-%02d',2023+intdiv($i,12),$i%12+1)]));}
 nationalCheck($again->recent($f)[0]['id']===$id,'busca direta encontra pacote mesmo após mais de vinte outras seleções');
 $k1=str_repeat('a',32);$p=$again->enqueueSend($f,['1111111111111111'],$k1,$id);
 nationalCheck($p['id']===$id&&$p['status']==='sending','primeiro envio parte do pacote já pronto');
 $p=finish149($again,$id);nationalCheck($p['status']==='sent'&&count($sent)===1,'envio completo sem reprocessar');
 $token=basename(parse_url($sent[0]['link']['url'],PHP_URL_QUERY));
 nationalCheck(str_contains($sent[0]['link']['url'],'?__pme_route=/empresa149/'),'publicação preserva a rota da empresa');
 $public=new PackageLinks($m);$manifest=$public->resolve($token);nationalCheck($manifest['documents']===4,'link público mantém composição original');
 $publicBytes=$public->download($token,1);nationalCheck(implode('',iterator_to_array($publicBytes['chunks']))===$bytes,'download público idêntico ao pacote retido');
 nationalCheck(str_contains(PackageLinks::url($token,1),'&part=1'),'botão de download acrescenta parte sem eliminar rota');
 $again->enqueueSend($f,['1111111111111111'],$k1,$id);$again->process($id);nationalCheck(count($sent)===1,'POST repetido não duplica e-mail');
 $k2=str_repeat('b',32);$again->enqueueSend($f,['1111111111111111'],$k2,$id);$p=finish149($again,$id);
 nationalCheck(count($sent)===2&&$p['id']===$id&&$rendered===4,'reenvio explícito aos mesmos destinatários não regenera arquivos');
 nationalCheck($sent[0]['link']===$sent[1]['link'],'mesmo URL e mesmo prazo no reenvio');
 $k3=str_repeat('c',32);$again->enqueueSend($f,['2222222222222222'],$k3,$id);finish149($again,$id);
 nationalCheck(count($sent)===3&&$sent[2]['emails']===['two@example.invalid']&&$rendered===4,'alterar destinatário utiliza o mesmo ZIP');
 nationalCheck(hash('sha256',bytes149($again,$id))===$hash,'hash do ZIP permanece idêntico após reabrir e reenviar');
 $again->enqueueSend($f,['1111111111111111'],$k1,$id);$again->process($id);nationalCheck(count($sent)===3,'replay antigo não desfaz envio posterior');
 nationalReject(fn()=>$again->enqueueSend($f,['2222222222222222'],$k1,$id),'idempotência vincula destinatários');
 nationalReject(fn()=>$again->enqueueSend(array_replace($f,['month'=>'2026-12']),['1111111111111111'],str_repeat('d',32),$id),'id do pacote não aceita outros filtros');
 nationalCheck(count($db->inner->tables[db_prefix().'nfse_nacional_accounting_deliveries'])===3,'histórico mantém três envios explícitos distintos');
 $jobs=db_prefix().'nfse_nacional_package_jobs';
 foreach($db->inner->tables[$jobs] as &$r){if($r['id']===$id){$r['status']='sending';$r['sent_count']=0;}}unset($r);
 finish149($again,$id);nationalCheck(count($sent)===3,'perda da confirmação do worker recupera histórico sem duplicar SMTP');
 // A forged symlink within the package subtree remains rejected.
 $scopeDir=$root149.'/tenant-uploads/nfse_nacional/packages/'.nfse_nacional_scope();$bad=str_repeat('e',32);symlink($root149,$scopeDir.'/'.$bad);
 nationalReject(fn()=>(new PackageFiles($m,$bad))->put('part-1','wrong'),'links simbólicos internos continuam recusados');unlink($scopeDir.'/'.$bad);
 // Explicit rebuild includes newly archived notes, keeps the old link and its files available.
 $new=finish149($again,$again->start($f,true)['id']);nationalCheck($new['id']!==$id&&$new['documents']===5&&$rendered===9,'somente Refazer inclui novos documentos e renderiza novamente');
 nationalCheck($public->resolve($token)['job_id']===$id&&hash('sha256',bytes149($again,$id))===$hash,'refazer não invalida link anterior ainda vigente');
 $beforeSmtp=count($sent);$uncertain=new MonthlyDelivery($m,null,fn()=>throw new RuntimeException('SMTP incerto'));$uq=new PackageQueue($m,$pdf,$uncertain);
 $uq->enqueueSend($f,['1111111111111111'],str_repeat('f',32),$new['id']);$blocked=finish149($uq,$new['id']);nationalCheck($blocked['status']==='blocked','SMTP inconclusivo permanece bloqueado');
 nationalReject(fn()=>$uq->enqueueSend($f,['1111111111111111'],str_repeat('1',32),$new['id']),'novo clique não repete SMTP inconclusivo');
 nationalCheck($sync===$db->inner->tables[db_prefix().'nfse_nacional_national_sync'],'NSU intacto');
 nationalCheck($archive===array_slice($db->inner->tables[db_prefix().'nfse_nacional_national_documents'],0,4),'notas e XMLs originais intactos');
 foreach(['bytes'=>substr($bytes,0,20),'corrupt'=>'PK'.str_repeat('x',100)] as $label=>$badZip){nationalReject(fn()=>ZipBuilder::storedEntry($badZip,'Fechamento_NFSe_2026-11.pdf'),'ZIP inválido '.$label);}
 nationalReject(fn()=>ZipBuilder::storedEntry($bytes,'Fechamento_NFSe_2026-11.pdf',10),'relatório respeita limite de descompactação');
 echo "OK: $checks verificações de reutilização, reenvio, link público, isolamento, relatórios e uploads do runtime.\n";
}finally{
 unlink(FCPATH.'uploads');foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root149,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $p){$p->isDir()&&!$p->isLink()?rmdir($p->getPathname()):unlink($p->getPathname());}rmdir($root149);
}
