<?php
declare(strict_types=1);

// The disposable MariaDB fixture has three documents, an active staff member and NSU 3.
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../modules/nfse_nacional/tests/sync_queue_database_test.php';
require __DIR__ . '/../modules/nfse_nacional/tests/fixtures/RegisteredEvent148.php';

use NfseNacional\{Certificate, DistributionClient, NationalService, OperationalLog, SyncQueue};

$start = time() + 7200;
$clock = static function () use (&$start) { return $start; };
$requests = $observed = $batch = [];
$transport = static function ($method, $url) use (&$requests, &$batch) {
    $requests[] = [$method, parse_url($url, PHP_URL_PATH)];
    return response148($batch, '2');
};
$observer = static function ($entry) use (&$observed) { $observed[] = OperationalLog::sanitize($entry); };
$client = static fn($env, $cert) => new DistributionClient($env, $cert, $transport, $observer);
$worker = static fn() => new SyncQueue($model, new NationalService($model, $client, $clock), static function () {}, $clock);

$documents = 'nfse_nacional_national_documents';
$events = 'nfse_nacional_national_events';
$runs = 'nfse_nacional_sync_runs';
$before = $db->get($documents)->result_array();
$key = $repo->document(1)['access_key'];
$original = $repo->xml(1);
$xml = <<<XML
<evento xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.00">
  <infEvento Id="EVT{$key}105102001">
    <verAplic>OFFLINE</verAplic><ambGer>2</ambGer><nSeqEvento>0</nSeqEvento>
    <dhProc>2026-12-02T10:01:00-03:00</dhProc><nDFSe>42</nDFSe>
    <pedRegEvento versao="1.00">
      <infPedReg Id="pedido-sintetico-148">
        <tpAmb>2</tpAmb><verAplic>OFFLINE</verAplic><dhEvento>2026-12-02T10:00:00-03:00</dhEvento>
        <CNPJAutor>{$tax}</CNPJAutor><chNFSe>{$key}</chNFSe><nPedRegEvento>0</nPedRegEvento>
        <e105102><xDesc>TESTE</xDesc><cMotivo>1</cMotivo><xMotivo>Teste local</xMotivo></e105102>
      </infPedReg>
    </pedRegEvento>
  </infEvento>
</evento>
XML;
$signed = sign148($xml, Certificate::fromPkcs12($pfx, 'offline', $tax));
for ($nsu = 4; $nsu <= 53; ++$nsu) {
    $batch[] = nationalNote($nsu, $tax, '11144477735', '2');
}
$batch[13] = ['nsu' => '17', 'type' => 'event', 'access_key' => $key, 'xml' => $signed];
$valid = $batch;
$batch[13]['xml'] = str_replace('Teste local', 'Alterado', $signed);
$worker()->run(1);
$failure = $worker()->state('2');
verify($failure['status'] === 'failed' && $failure['recovery_code'] === 'SYNC_EVENT_IDENTITY'
    && !$failure['automatic_recovery'], 'modified signed XML pauses for review');
$worker()->run(1);
verify(count($requests) === 1 && $repo->state('2')['last_nsu'] === '3'
    && $db->get($documents)->result_array() === $before, 'current-version failure never loops or skips a record');

// A prior installation paused at this item. Reopen once, after the persisted ADN deadline.
$batch = $valid;
verify($db->where('issuer_tax_id', $tax)->where('environment', '2')->update($runs, [
    'recovery_version' => '1.4.7',
]), 'mark previous version');
verify($db->where('issuer_tax_id', $tax)->where('environment', '2')->update('nfse_nacional_national_sync', [
    'next_sync_at' => gmdate('Y-m-d H:i:s', $start + 600),
]), 'seed pending ADN deadline');
verify($worker()->state('2')['automatic_recovery'], 'previous failure eligible for recheck');
$worker()->run(1);
$start += 599;
$worker()->run(1);
verify(count($requests) === 1 && $repo->state('2')['last_nsu'] === '3', 'upgrade preserves cooldown');
++$start;
$db->failOn = 'INSERT INTO `nfse_nacional_national_events`';
$worker()->run(1);
$waiting = $worker()->state('2');
verify($db->failOn === null && $waiting['status'] === 'waiting' && $waiting['recovery_kind'] === 'storage',
    'failed event write schedules retry');
verify($repo->state('2')['last_nsu'] === '3' && $db->get($documents)->result_array() === $before
    && $db->count_all_results($events) === 0, 'rollback includes the 13 preceding inserts');
$start = strtotime($waiting['next_run_at'] . ' UTC');
$worker()->run(1);
verify($requests === array_fill(0, 3, ['GET', '/contribuintes/DFe/3']), 'all retries use the last committed NSU');
verify($repo->state('2')['last_nsu'] === '53' && $db->count_all_results($documents) === count($before) + 49
    && $db->count_all_results($events) === 1, 'only a complete batch advances NSU');
$stored = $db->get($events)->row_array();
verify($model->crypto()->decrypt($stored['xml_enc']) === $signed && $stored['xml_hash'] === hash('sha256', $signed)
    && $repo->xml(1) === $original && $repo->document(1)['status'] === 'cancelled', 'original signed event and invoice preserved');
verify((end($observed)['recovered_request_identity_events'] ?? 0) === 1, 'recovered event counted');
$batch = [$valid[13]];
$batch[0]['nsu'] = '54';
$worker()->run(1);
verify($repo->state('2')['last_nsu'] === '54' && $db->count_all_results($events) === 1,
    'a repeated signed event does not duplicate the record');
$batch = [];
$worker()->run(1);
verify($worker()->state('2')['status'] === 'completed' && count($requests) === 5, 'empty page completes sync');
echo "OK: signed event 17, failed signature, previous-version recovery, deadline, rollback, retry and deduplication in MariaDB.\n";
