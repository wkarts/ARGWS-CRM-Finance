<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); try { require __DIR__ . '/national_service_test.php'; } finally { ob_end_clean(); }
use NfseNacional\{NationalRepository,NationalService,SyncFailure,OperationalLog};
$checks = 0; $nationalPermissions['settings'] = true;
$db = new NationalFixtureDatabase(); $m = new NationalFixtureModel($db, $nationalTaxId, nationalPfx($nationalTaxId));
$repo = new NationalRepository($m); $calls = 0; $now = time(); $items = [];
for ($n = 20751; $n <= 20800; ++$n) { $items[] = nationalNote($n, $nationalTaxId, '52998224725'); }
$items[15]['xml'] = str_replace(['<cStat>100</cStat>', 'versao="1.01"'], ['<cStat>101</cStat>', 'versao="1.00"'], $items[15]['xml']);
$batch = ['items' => $items, 'empty' => false, 'has_more' => true, 'next_nsu' => '20800', 'retry_after' => 0];
$service = new NationalService($m, function () use (&$calls, &$batch) { return new class($calls, $batch) {
    public function __construct(private int &$calls, private array &$batch) {}
    public function distribute(...$args) { ++$this->calls; return $this->batch; }
    public function queryType() { return 'InscricaoCertificado'; }
}; }, fn() => $now);
$db->tables[db_prefix().'nfse_nacional_national_sync'] = [['issuer_tax_id'=>$nationalTaxId,'environment'=>'2','last_nsu'=>'20750','has_more'=>1,'processed_count'=>20750,'batch_count'=>415]];
$result = $service->sync('2');
nationalCheck($repo->state('2')['last_nsu'] === '20800' && $result['imported'] === 50, 'lote de 50 com substituição no item 16 é integralmente gravado');
$notes = $repo->list('issued',['environment'=>'2'],1,100);
$replacement = array_values(array_filter($notes['rows'], fn($row) => $row['nfse_number'] === '20766'))[0];
nationalCheck($replacement['status'] === 'authorized' && $repo->xml((int)$replacement['id']) === $items[15]['xml'], '101 preserva o XML e não cancela a nota');
nationalCheck(str_starts_with($service->pdf((int) $replacement['id']), '%PDF-'), 'histórico 1.00 com cStat101 também permite DANFSe');
$before = $db->tables[db_prefix().'nfse_nacional_national_documents'];
$batch['items'] = [nationalNote(20801,$nationalTaxId,'52998224725')]; $batch['next_nsu'] = '20801';
$batch['items'][0]['xml'] = str_replace('<cStat>100</cStat>','<cStat>999</cStat>',$batch['items'][0]['xml']);
try { $service->sync('2'); throw new LogicException('Unknown status accepted'); }
catch (SyncFailure $error) {
    nationalCheck($error->diagnostics()['document_status_code'] === '999' && $error->diagnostics()['reason'] === 'SYNC_NOTE_STATUS', 'diagnóstico exporta somente o cStat e motivo seguro');
}
nationalCheck($repo->state('2')['last_nsu'] === '20800' && $db->tables[db_prefix().'nfse_nacional_national_documents'] === $before, 'status desconhecido não pula NSU nem apaga notas');
$table = db_prefix().'nfse_nacional_national_sync'; $db->tables[$table][0]['next_sync_at'] = gmdate('Y-m-d H:i:s',$now+3600);
$stateBefore = $db->tables; $requestsBefore = $calls; $check = $service->checkAccess('2');
nationalCheck($check['status'] === 'waiting' && $check['verified'] === false && $check['query_type'] === null, 'pausa retorna espera explícita, sem simular autenticação');
nationalCheck($calls === $requestsBefore && $db->tables === $stateBefore && isset($check['next_check_at']), 'pausa não consulta cedo nem altera NSU ou acervo');
$db->tables[$table][0]['next_sync_at'] = gmdate('Y-m-d H:i:s',$now-1); $batch['items'] = []; $batch['empty'] = true;
$before = $db->tables; $check = $service->checkAccess('2');
nationalCheck($check['verified'] === true && $calls === $requestsBefore+1 && $db->tables === $before, 'liberado o intervalo, teste real consulta API sem persistir lote');
nationalCheck(OperationalLog::sanitize(['document_status_code'=>'SECRET_XML']) === [], 'valor privado não é registrado como cStat');
echo "OK: $checks verificações históricas, preservação do cursor e pausa ADN.\n";
