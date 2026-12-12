<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }

// Reuse the scoped repository/crypto/transaction fixtures and their regression checks.
require __DIR__ . '/national_service_test.php';

use NfseNacional\NationalService;
use NfseNacional\NationalRepository;
use NfseNacional\OperationalLog;
use NfseNacional\SyncFailure;
use NfseNacional\SyncQueue;

$isolatedDb = new NationalFixtureDatabase();
$isolatedModel = new NationalFixtureModel($isolatedDb, $nationalTaxId, $pfx);
$isolatedModel->configuration['environment'] = '2';
$isolatedService = new NationalService($isolatedModel, $factory, static fn() => time());
$isolatedRepo = new NationalRepository($isolatedModel);
$bad = nationalNote(2, $nationalTaxId, '11144477735');
$bad['xml'] = str_replace('<dCompet>2026-11-10</dCompet>', '<dCompet>2026-02-30</dCompet>', $bad['xml']);
nationalCheck(str_contains($bad['xml'], '2026-02-30'), 'fixture altera a competência do segundo documento');
$queue = [nationalBatch([nationalNote(1, $nationalTaxId, '11144477735'), $bad])];
$failure = null;
try { $isolatedService->sync('2'); } catch (SyncFailure $error) { $failure = $error; }
nationalCheck($failure instanceof SyncFailure, 'erro de validação local mantém a causa original');
$diagnostic = $failure->diagnostics();
nationalCheck($diagnostic['reason'] === 'SYNC_COMPETENCE' && $diagnostic['field_names'] === ['DPS.infDPS.dCompet'], 'código e campo exatos da falha');
nationalCheck($diagnostic['batch_item_index'] === 2 && $diagnostic['batch_items'] === 2
    && $diagnostic['distribution_nsu'] === '2' && $diagnostic['document_type'] === 'nfse', 'posição, NSU e tipo do item que bloqueia o lote');
nationalCheck($diagnostic['document_xml_sha256'] === hash('sha256', $bad['xml']) && !isset($diagnostic['http_status']), 'hash sem XML e sem HTTP 0 fabricado');
nationalCheck(str_contains($failure->getMessage(), 'competência') && str_contains($failure->getMessage(), 'SYNC_COMPETENCE'), 'mensagem da tela explica a conferência que falhou');
nationalCheck($isolatedRepo->state('2')['last_nsu'] === '0' && $isolatedRepo->list('both', ['environment' => '2'])['total'] === 0, 'lote inválido continua atômico: nenhum descarte nem avanço');

$secret = new SyncFailure('document_validation', new RuntimeException('SECRET_XML_PASSWORD_CANARY'),
    ['batch_item_index' => 1, 'document_type' => '<NFSe>SECRET_XML_PASSWORD_CANARY</NFSe>', 'distribution_nsu' => 'not-nsu',
     'document_xml_sha256' => 'bad-hash', 'xml' => $bad['xml'], 'password' => 'SECRET_XML_PASSWORD_CANARY']);
$safe = json_encode([$secret->getMessage(), $secret->diagnostics()]);
nationalCheck(!str_contains($safe, 'SECRET_XML_PASSWORD_CANARY') && !str_contains($safe, '<NFSe')
    && !isset($secret->diagnostics()['distribution_nsu'], $secret->diagnostics()['document_type']), 'exceção e metadados arbitrários não expõem conteúdo fiscal ou segredos');

$directory = sys_get_temp_dir() . '/nfse-sync-diagnostic-' . bin2hex(random_bytes(8));
$store = new OperationalLog($directory, nfse_nacional_scope(), 7);
$correlation = str_repeat('a', 32);
$start = $store->record('info', 'national.sync', 'Operação iniciada.', ['correlation_id' => $correlation, 'stage' => 'start']);
$store->record('info', 'api.distribution', 'Resposta recebida.', ['correlation_id' => $correlation, 'http_status' => 200, 'batch_items' => 2]);
$isolatedDb->tables[db_prefix() . 'staff'] = [['staffid' => 7, 'active' => 1, 'admin' => 1]];
$failureService = new class($failure) {
    public function __construct(private SyncFailure $failure) {}
    public function sync(string $environment): array { throw $this->failure; }
};
$failureId = null;
$worker = new SyncQueue($isolatedModel, $failureService, function (string $message, array $context) use ($store, $correlation, &$failureId): void {
    $failureId = $store->record('error', 'national.sync', $message, ['correlation_id' => $correlation] + $context);
});
$worker->start('2', 'full'); $worker->run(1, true);
nationalCheck($failureId !== null && $worker->state('2')['status'] === 'failed' && $worker->state('2')['recovery_kind'] === 'document', 'fila registra causa fiscal e pausa para revisão sem perder retomada');
$report = json_decode($store->detailedExport([], $failureId)['content'], true);
nationalCheck($report['summary']['records'] === 3 && ($report['summary']['http_statuses']['200'] ?? 0) === 1
    && !isset($report['summary']['http_statuses']['0']), 'exportar o erro reúne início, HTTP 200 e causa local na mesma operação');
nationalCheck($store->find($failureId)['context']['reason'] === 'SYNC_COMPETENCE', 'diagnóstico real da fila preserva o código da causa');

$legacy = $store->record('error', 'national.sync', 'Erro local antigo.', ['stage' => 'document_validation', 'http_status' => 0]);
$legacyReport = json_decode($store->detailedExport([], $legacy)['content'], true);
nationalCheck(!str_contains(json_encode($legacyReport['insights']), 'nao houve resposta HTTP conclusiva')
    && str_contains(json_encode($legacyReport['insights']), 'nao representa falha de conexao'), 'registro legado HTTP 0 local não induz diagnóstico de falha de conexão');

// Logging failures remain optional: keep the same retry and cursor protections.
$worker = new SyncQueue($isolatedModel, $failureService, static function (): void { throw new RuntimeException('LOG_UNAVAILABLE'); });
$worker->start('2', 'full'); $worker->run(1, true);
nationalCheck($worker->state('2')['status'] === 'failed' && $isolatedRepo->state('2')['last_nsu'] === '0', 'falha do observador não muda o resultado fiscal');

// A repaired response resumes from the exact uncommitted cursor and archives both XMLs.
$queue = [nationalBatch([nationalNote(1, $nationalTaxId, '11144477735'), nationalNote(2, $nationalTaxId, '11144477735')])];
$resumed = $isolatedService->sync('2');
nationalCheck($resumed['imported'] === 2 && $resumed['state']['last_nsu'] === '2', 'retomada após conferência válida não perde documentos');

$cleanup = static function (string $path) use (&$cleanup): void {
    if (!is_dir($path)) { if (file_exists($path)) { unlink($path); } return; }
    foreach (new FilesystemIterator($path) as $item) { $cleanup($item->getPathname()); } rmdir($path);
};
$cleanup($directory);
echo 'OK: ' . $checks . " verificações, incluindo causa local, correlação, privacidade e retomada.\n";
