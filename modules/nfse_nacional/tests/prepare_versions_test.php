<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/service_defaults_test.php'; ob_end_clean();
use NfseNacional\{Config,Service};
foreach (['1.01','1.02','latest'] as $choice) {
    $m=new DefaultsModel('profile_'.str_replace('.','',$choice).'_');
    $m->configuration=Config::sanitize(['environment'=>'1','integration_layout'=>$choice],$m->configuration);
    $id=$m->prepare(41);$original=$m->document($id);$draft=$m::decode($original['draft_json']);
    $expected=$choice==='latest'?'1.02':$choice;
    check($draft['layout_version']===$expected && $draft['environment']==='1','Preparação fixa contrato resolvido/'.$choice);
    $m->configuration=Config::sanitize(['environment'=>'2'],$m->configuration);
    $testId=$m->prepare(41);$testDraft=$m::decode($m->document($testId)['draft_json']);
    check($m->configuration['integration_layout']===$choice && $testDraft['layout_version']===$expected && $testDraft['environment']==='2',
        'Trocar para homologação conserva o seletor único e prepara o mesmo leiaute/'.$choice);
    $m->configuration=Config::sanitize(['environment'=>'1'],$m->configuration);
    check($m->prepare(41)===$id && $m->document($id)===$original,'Retornar à produção recupera o documento original/'.$choice);
    $m->configuration['integration_layout']=$expected==='1.01'?'1.02':'1.01';
    check($m->prepare(41)===$id && $m->document($id)===$original,'Troca de versão não duplica nem migra rascunho/'.$choice);
    $service=new Service($m);$service->saveDraft($id,[], $original['draft_hash'],false);
    check($m::decode($m->document($id)['draft_json'])['layout_version']===$expected,'Salvar formulário não altera contrato fixado/'.$choice);
    $other=new DefaultsModel('other_profile_'.str_replace('.','',$choice).'_');$other->db=$m->db;
    $other->configuration['environment']='1';$other->configuration['integration_layout']=$m->configuration['integration_layout'];
    $otherId=$other->prepare(41);
    check($other::decode($other->document($otherId)['draft_json'])['layout_version']!==$expected && $m::decode($m->document($id)['draft_json'])['layout_version']===$expected,'Empresa distinta mantém seleção independente/'.$choice);
}
foreach ([['1','1.01','1.01'],['1','1.02','1.02'],['1','latest','latest'],['2','1.01','1.02']] as [$env,$old,$expected]) {
    $migrated=Config::merge(['environment'=>$env,'production_layout'=>$old]);
    check($migrated['integration_layout']===$expected && !isset($migrated['production_layout']),'Configuração anterior vira uma única seleção/'.$env.'/'.$old);
    $switched=Config::sanitize(['environment'=>$env==='1'?'2':'1'],$migrated);
    check($switched['integration_layout']===$expected,'Trocar ambiente após migração mantém seleção/'.$env.'/'.$old);
}
echo "OK: preparação real, persistência, formulário e isolamento por empresa.\n";
check(Config::sanitize(['production_layout'=>'1.01'])['integration_layout']==='1.01','Formulário anterior é recebido como seleção única');
check(Config::sanitize(['production_layout'=>'1.01','integration_layout'=>'1.02'])['integration_layout']==='1.02','Campo único atual tem precedência sobre alias legado');
