<?php
declare(strict_types=1);
namespace NfseNacional {
    function time(): int { return $GLOBALS['nfse_prepare_test_time'] ?? \time(); }
}
namespace {
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/prepare_versions_test.php'; ob_end_clean();
foreach (['1','2'] as $env) {
    $m = new DefaultsModel('cutoff_' . $env . '_');
    $m->configuration['environment'] = $env;
    $m->configuration['integration_layout'] = '1.01';
    $GLOBALS['nfse_prepare_test_time'] = strtotime('2027-01-01T02:59:59Z');
    $id = $m->prepare(41); $original = $m->document($id);
    $GLOBALS['nfse_prepare_test_time'] = strtotime('2027-01-01T03:00:00Z');
    check($m->prepare(41)===$id && $m->document($id)===$original, 'Documento existente abre sem migração após corte');
    $fresh = new DefaultsModel('fresh_cutoff_' . $env . '_');
    $fresh->configuration['environment'] = $env;
    $fresh->configuration['integration_layout'] = '1.01';
    $blocked = false;
    try { $fresh->prepare(41); } catch (InvalidArgumentException $error) { $blocked = str_contains($error->getMessage(),'01/01/2027'); }
    check($blocked, 'Preparação real bloqueia documento novo 1.01 após corte');
    $fresh->configuration['integration_layout'] = '1.02';
    $newId = $fresh->prepare(41);
    check($fresh::decode($fresh->document($newId)['draft_json'])['layout_version']==='1.02', 'Preparação em 1.02 segue funcionando após corte');
    unset($GLOBALS['nfse_prepare_test_time']);
}
echo "OK: preparação real em 2027 bloqueia novos 1.01 e preserva os históricos nos dois ambientes.\n";
}
