<?php
declare(strict_types=1);

// Real SQL transactions with synthetic XML and an offline ADN transport.
require __DIR__ . '/../modules/nfse_nacional/tests/sync_queue_database_test.php';

use NfseNacional\{ApiException, DistributionClient, NationalService, OperationalLog, SyncFailure};

$original = $repo->document(1);
$originalXml = $repo->xml(1);
$key = $original['access_key'];
$eventXml = '<evento xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.00"><infEvento Id="EVT' . $key . '101101001"><verAplic>OFFLINE</verAplic><ambGer>2</ambGer><nSeqEvento>0</nSeqEvento><dhProc>2026-12-02T10:01:00-03:00</dhProc><nDFe>42</nDFe><pedRegEvento versao="1.00"><infPedReg Id="PRE' . $key . '101101001"><tpAmb>2</tpAmb><verAplic>OFFLINE</verAplic><dhEvento>2026-12-02T10:00:00-03:00</dhEvento><CNPJAutor>11222333000181</CNPJAutor><chNFSe>' . $key . '</chNFSe><nPedRegEvento>1</nPedRegEvento><e101101><xDesc>EVENTO SINTÉTICO</xDesc><cMotivo>1</cMotivo><xMotivo>Teste offline</xMotivo></e101101></infPedReg></pedRegEvento></infEvento><Signature xmlns="http://www.w3.org/2000/09/xmldsig#"><SignatureValue>RklYVFVSRSBPRkZMSU5F</SignatureValue></Signature></evento>';
$event = ['nsu' => '24440', 'type' => 'event', 'access_key' => $key, 'xml' => $eventXml];
$items = [];
for ($nsu = 24401; $nsu <= 24450; ++$nsu) {
    $items[] = nationalNote($nsu, $tax, '11144477735', '2');
}
$items[39] = $event;
$valid = $items;
$observed = [];
$clock = time();
$service = new NationalService($model, function ($env, $certificate) use (&$items, &$observed) {
    return new DistributionClient($env, $certificate, function ($method, $url) use (&$items) {
        verify($method === 'GET', 'synchronization never transmits a cancellation');
        $lot = [];
        foreach ($items as $item) {
            $lot[] = ['NSU' => $item['nsu'], 'TipoDocumento' => $item['type'] === 'event' ? 'EVENTO' : 'NFSE',
                'ChaveAcesso' => $item['access_key'], 'ArquivoXml' => base64_encode(gzencode($item['xml']))];
        }
        return ['status' => 200, 'headers' => [], 'body' => json_encode([
            'TipoAmbiente' => 'HOMOLOGACAO', 'TipoConsulta' => 'InscricaoCertificado',
            'StatusProcessamento' => 'DOCUMENTOS_LOCALIZADOS', 'Erros' => [], 'Alertas' => [], 'LoteDFe' => $lot,
        ])];
    }, function ($entry) use (&$observed) { $observed[] = OperationalLog::sanitize($entry); });
}, static function () use (&$clock) { return $clock; });

// Set only this disposable fixture to the already-confirmed cursor from the case.
verify($db->where('issuer_tax_id', $tax)->where('environment', '2')->update('nfse_nacional_national_sync', [
    'last_nsu' => '24400', 'next_sync_at' => null,
]), 'seed disposable confirmed cursor');
$before = $db->get('nfse_nacional_national_documents')->result_array();
$items[49] = $event;
$items[49]['nsu'] = '24450';
$items[49]['xml'] = str_replace('<nPedRegEvento>1</nPedRegEvento>', '<nPedRegEvento>2</nPedRegEvento>', $eventXml);
$failed = false;
try { $service->sync('2'); } catch (ApiException $error) {
    $failed = $error->httpStatus() === 200 && ($error->errors()[0]['code'] ?? '') === 'SYNC_EVENT_IDENTITY';
}
verify($failed && $repo->state('2')['last_nsu'] === '24400', 'invalid later item does not advance cursor');
verify($db->get('nfse_nacional_national_documents')->result_array() === $before
    && $db->count_all_results('nfse_nacional_national_events') === 0, 'invalid batch changes no archived document or event');

$items = $valid;
$db->failOn = 'INSERT INTO `nfse_nacional_national_events`';
$failed = false;
try { $service->sync('2'); } catch (SyncFailure $error) { $failed = $error->stage === 'persistence'; }
verify($failed && $db->failOn === null && $repo->state('2')['last_nsu'] === '24400', 'event insert failure keeps confirmed cursor');
verify($db->get('nfse_nacional_national_documents')->result_array() === $before
    && $db->count_all_results('nfse_nacional_national_events') === 0, 'real SQL rollback undoes the preceding 39 inserts');

$result = $service->sync('2');
verify($result['processed'] === 50 && $result['events'] === 1 && $repo->state('2')['last_nsu'] === '24450', 'retry commits the entire 50-item batch');
verify($db->count_all_results('nfse_nacional_national_documents') === count($before) + 49, 'all 49 new notes persist');
verify($repo->document(1)['status'] === 'cancelled' && $repo->xml(1) === $originalXml, 'cancellation preserves original note XML');
$stored = $db->get('nfse_nacional_national_events')->row_array();
verify($model->crypto()->decrypt($stored['xml_enc']) === $eventXml
    && $stored['xml_hash'] === hash('sha256', $eventXml), 'historical event XML and hash remain byte-for-byte intact');
verify((end($observed)['legacy_zero_sequence_events'] ?? 0) === 1, 'diagnostic counts the compatible historical event');

$items = [$event];
$items[0]['nsu'] = '24451';
$clock += 3601;
$service->sync('2');
verify($repo->state('2')['last_nsu'] === '24451' && $db->count_all_results('nfse_nacional_national_events') === 1,
    'repeated event advances confirmed NSU without duplication');
verify($db->count_all_results('nfse_nacional_national_documents') === count($before) + 49
    && $repo->xml(1) === $originalXml, 'replay preserves notes and original XML');
echo "OK: historical zero sequence, 50-item batch, real MariaDB rollback/retry, encrypted XML and deduplication verified.\n";
