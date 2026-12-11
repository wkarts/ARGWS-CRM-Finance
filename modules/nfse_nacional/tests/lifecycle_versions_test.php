<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/lifecycle_service_test.php'; ob_end_clean();
use NfseNacional\{IntegrationProfile,LifecycleService};
$lifePermissions=['view'=>true,'national_view'=>true,'cancel'=>true,'manifest'=>true];
$lifeTaxId='11222333000181';$lifePrefix='life_versions_';
foreach (['1','2'] as $environment) {
foreach (['local','national'] as $origin) {
    foreach (['1.01'=>'SefinNacional','1.02'=>'v2'] as $version=>$path) {
        $model=new LifeModel(new LifeDatabase(),$pfx);
        $model->configuration['production_enabled']='1';$model->configuration['integration_layout']='latest';
        $xml=str_replace('versao="1.01"','versao="'.$version.'"',lifeNote(1,false,$environment));
        lifeSeed($model,$origin,1,$xml);$gateway=new LifeGateway($model);$gateway->postMode='timeout_without_accept';
        $service=new LifecycleService($model,$gateway->factory());
        lifeFails(fn()=>$service->submit($origin,1,'101101','2',$reason),'Pedido incerto preservado/'.$origin.'/'.$version);
        $model->configuration['integration_layout']=$version==='1.01'?'1.02':'1.01';
        $service->consult($origin,1,'101101');
        $gateway->postMode='accept';$service->submit($origin,1,'101101','2',$reason,true);
        lifeCheck(count($gateway->postedXml)===2 && $gateway->postedXml[0]===$gateway->postedXml[1],'Reenvio do evento mantém bytes após troca da configuração/'.$version);
        lifeCheck(IntegrationProfile::xmlVersion($gateway->postedXml[0])===$version,'Evento segue versão da nota/'.$origin.'/'.$version);
        foreach($gateway->calls as $call){lifeCheck(str_starts_with($call[1],($environment==='1'?'https://sefin.nfse.gov.br/'.$path.'/':'https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional/')),'Emissão e recuperação não alternam API/'.$origin.'/'.$version);}
    }
}
}
echo "OK: eventos locais e distribuídos mantêm contrato e pedido original.\n";
