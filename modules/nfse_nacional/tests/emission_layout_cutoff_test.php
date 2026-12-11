<?php
declare(strict_types=1);
namespace NfseNacional {
    // Deterministic clock for this isolated test process only.
    function time(): int { return $GLOBALS['nfse_policy_test_time'] ?? \time(); }
}
namespace {
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/service_test.php'; ob_end_clean();
use NfseNacional\{IntegrationProfile, Config, Certificate, DpsBuilder, XmlSigner, ApiClient, Service};
$opensslConfig = tempnam(sys_get_temp_dir(), 'nfse_cutoff_test_');
file_put_contents($opensslConfig, "[req]\ndistinguished_name=dn\nprompt=no\n[dn]\nCN=TESTE OFFLINE:11222333000181\n");
$longCertificate = openssl_csr_sign($csr, null, $key, 3650, ['config'=>$opensslConfig,'digest_alg'=>'sha256']);
unlink($opensslConfig);
openssl_pkcs12_export($longCertificate, $pfx, $key, 'only-in-memory');
$certificate = Certificate::fromPkcs12($pfx, 'only-in-memory', '11222333000181');
$original = $draft;
foreach (['1', '2'] as $environment) {
    $draft = $original; $draft['environment'] = $environment; $draft['layout_version'] = '1.01';
    $draft['issued_at'] = date('c');
    $GLOBALS['nfse_policy_test_time'] = strtotime('2027-01-01T02:59:59Z');
    assertion(IntegrationProfile::legacyEmissionAvailable(), '1.01 disponível até 23:59:59 de Brasília');
    IntegrationProfile::assertEmissionAllowed($environment, '1.01');
    assertion(Config::sanitize(['integration_layout'=>'1.01'])['integration_layout']==='1.01', 'Seleção anterior ao corte permanece disponível');
    $signed = XmlSigner::sign((new DpsBuilder())->build($draft, '1', '19'), $certificate);
    $calls = [];
    $client = new ApiClient($environment, $certificate, function($method,$url)use(&$calls,$environment){
        $calls[] = [$method,$url];
        return ['status'=>404,'body'=>json_encode(['tipoAmbiente'=>(int)$environment,'erro'=>['codigo'=>'E2404','descricao'=>'Não foi gerada uma NFS-e com o identificador de DPS informado']])];
    }, null, '1.01');
    $GLOBALS['nfse_policy_test_time'] = strtotime('2027-01-01T03:00:00Z');
    assertion(!IntegrationProfile::legacyEmissionAvailable(), 'Corte ocorre exatamente à meia-noite de Brasília');
    $error = expectFailure(fn()=>$client->submit($signed), 'Cliente real bloqueia POST legado');
    assertion(str_contains($error->getMessage(),'01/01/2027') && !$calls, 'Bloqueio explicativo antes de qualquer chamada HTTP');
    expectFailure(fn()=>Config::sanitize(['integration_layout'=>'1.01']), 'Formulário adulterado não salva seleção encerrada');
    foreach (['1.02','latest'] as $version) {
        $settings = Config::sanitize(['integration_layout'=>$version]);
        IntegrationProfile::assertEmissionAllowed($environment, IntegrationProfile::selected($settings,$environment));
    }
    assertion($client->findByDps(DpsBuilder::identifier($draft['provider'],'1','19'))===null && $calls[0][0]==='GET', 'Consulta histórica continua disponível');
    $m = new ServiceMemoryModel($draft, $pfx, 'only-in-memory'); $m->config['production_enabled']='1';
    $s = new Service($m, fn()=>$client);
    expectFailure(fn()=>$s->transmit(1), 'Fluxo normal não transmite rascunho 1.01 após corte');
    assertion(empty($m->doc['dps_id']) && (int)$m->doc['attempts']===0, 'Bloqueio antecede reserva de numeração e tentativa');
    $m->doc = array_replace($m->doc, ['status'=>'uncertain','attempts'=>1,'dps_id'=>DpsBuilder::identifier($draft['provider'],'1','19'),
        'dps_series'=>'1','dps_number'=>'19','request_enc'=>$m->crypto()->encrypt($signed)]);
    $stored = $m->doc['request_enc'];
    expectFailure(fn()=>$s->retrySame(1), 'Reenvio consulta primeiro e bloqueia novo POST legado');
    assertion($m->doc['request_enc']===$stored && $m->doc['attempts']===1 && !array_filter($calls,fn($call)=>$call[0]==='POST'), 'XML original, tentativas e consulta preservados sem reenvio');
    assertion(IntegrationProfile::document($m->doc,fn($value)=>$m->crypto()->decrypt($value))==='1.01', 'Histórico conserva contrato original');
    assertion(!(new DpsBuilder())->validateSchema($signed,$environment) && XmlSigner::verify($signed), 'Validação histórica XSD e assinatura continuam funcionando');
    $draft['layout_version']='1.02';
    $currentXml=XmlSigner::sign((new DpsBuilder())->build($draft,'1','20'),$certificate);
    $currentCalls=[];
    $currentClient=new ApiClient($environment,$certificate,function($method,$url)use(&$currentCalls){
        $currentCalls[]=[$method,$url];return ['status'=>400,'body'=>json_encode(['erros'=>[['codigo'=>'E0008','descricao'=>'Resposta sintética de teste']]])];
    },null,'1.02');
    expectFailure(fn()=>$currentClient->submit($currentXml),'Resposta HTTP sintética do contrato atual');
    assertion(count($currentCalls)===1 && $currentCalls[0][0]==='POST','Contrato 1.02 alcança transporte após corte');
}
unset($GLOBALS['nfse_policy_test_time']);
echo "OK: corte em 01/01/2027, fuso de Brasília, produção/homologação, POST bloqueado, consulta e XML histórico preservados.\n";
}
