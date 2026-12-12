<?php
declare(strict_types=1);
namespace NfseNacional {
    function curl_setopt_array($handle,array $options): bool {
        if (!str_starts_with($options[CURLOPT_URL]??'', 'https://adn.nfse.gov.br/contribuintes/DFe/')) { throw new \LogicException('Unexpected test host'); }
        // Network redirection exists only in this CLI fixture, never in the module.
        $options[CURLOPT_CONNECT_TO]=['adn.nfse.gov.br:443:127.0.0.1:'.$GLOBALS['tls152Port']];
        $options[CURLOPT_CAINFO]=$GLOBALS['tls152Root'].'/server.pem';
        $options[CURLOPT_PROXY]=''; $options[CURLOPT_NOPROXY]='*';
        return \curl_setopt_array($handle,$options);
    }
}
namespace {
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ob_start();try{require __DIR__.'/national_service_test.php';}finally{ob_end_clean();}
use NfseNacional\{DistributionClient,CertificateResolver,ApiException};
$checks=0;$tls152Root=sys_get_temp_dir().'/nfse_tls152_'.bin2hex(random_bytes(8));mkdir($tls152Root,0700);
try {
    $config=$tls152Root.'/openssl.cnf';
    file_put_contents($config,"[req]\ndistinguished_name=dn\nprompt=no\nx509_extensions=ext\n[dn]\nCN=adn.nfse.gov.br\n[ext]\nsubjectAltName=DNS:adn.nfse.gov.br\nbasicConstraints=critical,CA:TRUE\nkeyUsage=digitalSignature,keyEncipherment,keyCertSign\nextendedKeyUsage=serverAuth\n");
    $key=openssl_pkey_new(['private_key_bits'=>2048,'config'=>$config]);$csr=openssl_csr_new(['commonName'=>'adn.nfse.gov.br'],$key,['config'=>$config]);
    $server=openssl_csr_sign($csr,null,$key,1,['config'=>$config]);openssl_x509_export_to_file($server,$tls152Root.'/server.pem');openssl_pkey_export_to_file($key,$tls152Root.'/server.key',null,['config'=>$config]);
    $base=new NationalFixtureModel(new NationalFixtureDatabase(),$nationalTaxId,nationalPfx($nationalTaxId));
    $certificate=(new CertificateResolver($base))->resolve($nationalTaxId,'1');file_put_contents($tls152Root.'/client.pem',$certificate->certificatePem());
    $note=nationalNote(41,$nationalTaxId,'11144477735','1');
    file_put_contents($tls152Root.'/response.json',json_encode(['TipoAmbiente'=>'PRODUCAO','StatusProcessamento'=>'DOCUMENTOS_LOCALIZADOS','Erros'=>[],'Alertas'=>[],
        'LoteDFe'=>[['NSU'=>'41','TipoDocumento'=>'NFSE','ChaveAcesso'=>$note['access_key'],'ArquivoXml'=>base64_encode(gzencode($note['xml']))]]]));
    foreach(['reset','partial','throttle'] as $mode){
        $pipes=[];$proc=proc_open(['python3',__DIR__.'/fixtures/transport152/tls_server.py',$tls152Root,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('Cannot start local TLS fixture');
        try {
            stream_set_timeout($pipes[1],5);$tls152Port=(int)trim((string)fgets($pipes[1]));nationalCheck($tls152Port>0,'local mTLS server started');$logs=[];
            $client=new DistributionClient('1',$certificate,null,function($log)use(&$logs){$logs[]=$log;});
            if($mode==='throttle'){
                try{$client->distribute('40',$nationalTaxId);throw new RuntimeException('Expected interrupted 429');}catch(ApiException $e){nationalCheck($e->httpStatus()===429&&$e->retryAfter()===120,'native cURL preserves Retry-After even with connection reset');}
            }else{
                $batch=$client->distribute('40',$nationalTaxId);nationalCheck($batch['next_nsu']==='41'&&$batch['items'][0]['xml']===$note['xml'],'native cURL recovers broken TLS stream and validates original XML');
                nationalCheck($logs[0]['transport_attempts']===2&&in_array($logs[0]['transport_first_errno'],[18,52,56],true),'real socket failure is observed and recovered');
            }
            fclose($pipes[0]);stream_get_contents($pipes[1]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);
            $exit=proc_close($proc);$proc=null;nationalCheck($exit===0,'TLS fixture finished: '.$errors);
            $seen=json_decode(file_get_contents($tls152Root.'/observations.json'),true);
            nationalCheck(count($seen)===($mode==='throttle'?1:2),'no extra attempts after rate limit');
            foreach($seen as $row){nationalCheck($row['client_certificate']===true&&str_starts_with($row['request'],'GET /contribuintes/DFe/40?'),'mTLS and identical NSU on each real request');}
            if(count($seen)===2)nationalCheck(str_ends_with($seen[1]['request'],'HTTP/1.1'),'second real request uses HTTP/1.1');
        }finally{if(is_resource($proc)){proc_terminate($proc);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($proc);}}
    }
    echo "OK: $checks verificações HTTPS/mTLS reais em loopback, conexão interrompida, resposta parcial e Retry-After.\n";
}finally{foreach(glob($tls152Root.'/*')?:[] as $file)unlink($file);rmdir($tls152Root);}
}
