<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }

// Real parser, ADN decoder, crypto and repository with an in-memory transactional DB.
// Documents and certificates are synthetic; the transport cannot reach the national API.
require __DIR__ . '/national_service_test.php';

use NfseNacional\DistributionClient;
use NfseNacional\NationalRepository;
use NfseNacional\NationalService;
use NfseNacional\NfseDocument;
use NfseNacional\SyncFailure;

function keyNote(int $number, string $env, string $random = 'A1Z9'): array
{
    $item = nationalNote($number, $GLOBALS['nationalTaxId'], '11144477735', $env);
    $key = substr_replace($item['access_key'], $random, 45, 4);
    $item['xml'] = str_replace(['NFS' . $item['access_key'], 'versao="1.01"'], ['NFS' . $key, 'versao="1.02"'], $item['xml']);
    $item['access_key'] = $key;
    return $item;
}

function keyResponse(array $items, string $env): array
{
    $batch = [];
    foreach ($items as $item) {
        $batch[] = ['NSU' => $item['nsu'], 'ChaveAcesso' => $item['access_key'], 'TipoDocumento' => 'NFSE',
            'ArquivoXml' => base64_encode(gzencode($item['xml'])), 'DataHoraGeracao' => null];
    }
    return ['status' => 200, 'headers' => [], 'body' => json_encode([
        'StatusProcessamento' => $batch ? 'DOCUMENTOS_LOCALIZADOS' : 'NENHUM_DOCUMENTO_LOCALIZADO',
        'LoteDFe' => $batch, 'Erros' => [], 'Alertas' => [],
        'TipoAmbiente' => $env === '1' ? 'PRODUCAO' : 'HOMOLOGACAO',
        'TipoConsulta' => 'InscricaoCertificado', 'VersaoAplicativo' => 'OFFLINE',
        'DataHoraProcessamento' => '2026-12-11T00:00:00-03:00',
    ], JSON_THROW_ON_ERROR)];
}

function keyXsdAccepts(string $key, string $directory, string $version): bool
{
    $schema = realpath(dirname(__DIR__) . '/schemas/' . $directory . '/tiposSimples_v' . $version . '.xsd');
    nationalCheck($schema !== false, 'XSD oficial incluído no pacote');
    $wrapper = '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:n="http://www.sped.fazenda.gov.br/nfse" targetNamespace="http://www.sped.fazenda.gov.br/nfse" elementFormDefault="qualified">'
        . '<xs:include schemaLocation="' . htmlspecialchars($schema, ENT_QUOTES | ENT_XML1) . '"/>'
        . '<xs:element name="keyTest" type="n:TSIdNFSe"/></xs:schema>';
    $xml = new DOMDocument();
    $xml->loadXML('<keyTest xmlns="http://www.sped.fazenda.gov.br/nfse">NFS' . htmlspecialchars($key, ENT_QUOTES | ENT_XML1) . '</keyTest>');
    $old = libxml_use_internal_errors(true);
    try { return $xml->schemaValidateSource($wrapper); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
}

$alpha = keyNote(74, '1');
$numeric = nationalNote(50, $nationalTaxId, '11144477735', '1');
nationalCheck(keyXsdAccepts($alpha['access_key'], 'production-20261208', '1.02')
    && keyXsdAccepts($alpha['access_key'], '20261208', '1.02'), 'código aleatório alfanumérico aceito pelo tipo oficial TSIdNFSe nos dois ambientes');
nationalCheck(keyXsdAccepts($numeric['access_key'], '20260209', '1.01'), 'chave numérica histórica continua no contrato oficial');
nationalCheck((new NfseDocument($alpha['xml']))->accessKey() === $alpha['access_key'], 'leitor aceita sem reescrever a chave oficial com código aleatório alfanumérico');
foreach (['ABCD', 'ZZZZ', '0000', '9Z0A'] as $random) {
    $item = keyNote(74, '1', $random);
    nationalCheck((new NfseDocument($item['xml']))->accessKey() === $item['access_key'], 'quatro posições alfanuméricas preservadas: ' . $random);
}
$cnpjAlpha = substr_replace($alpha['access_key'], 'AB12CD34000190', 9, 14);
nationalCheck(keyXsdAccepts($cnpjAlpha, 'production-20261208', '1.02'), 'formato com CNPJ alfanumérico e código aleatório segue o XSD');
nationalCheck((new NfseDocument(str_replace($alpha['access_key'], $cnpjAlpha, $alpha['xml'])))->accessKey() === $cnpjAlpha, 'leitor estrutural conserva suporte ao segmento alfanumérico de inscrição');

$invalidKeys = [substr($alpha['access_key'], 1), $alpha['access_key'] . '0', strtolower($alpha['access_key']),
    substr_replace($alpha['access_key'], '-', 45, 1), substr_replace($alpha['access_key'], 'A', 0, 1),
    substr_replace($alpha['access_key'], 'A', 23, 1), substr_replace($alpha['access_key'], 'A', 44, 1),
    substr_replace($alpha['access_key'], 'A', 49, 1), $alpha['access_key'] . "\n"];
foreach ($invalidKeys as $badKey) {
    nationalReject(fn() => new NfseDocument(str_replace($alpha['access_key'], $badKey, $alpha['xml'])), 'comprimento, maiúsculas e posições exclusivamente numéricas continuam protegidos');
}
nationalCheck(!keyXsdAccepts($invalidKeys[5], 'production-20261208', '1.02'), 'letra no número da nota também é rejeitada pelo XSD oficial');

foreach (['1', '2'] as $env) {
    $db = new NationalFixtureDatabase(); $m = new NationalFixtureModel($db, $nationalTaxId, $pfx);
    $m->configuration['environment'] = $env;
    $m->configuration['integration_layout'] = '1.01'; // Receiving a mixed archive is independent of new-issue settings.
    $settingsBefore = $m->configuration;
    $responses = []; $requests = []; $apiEvents = [];
    $clientFactory = static function ($environment, $cert) use (&$responses, &$requests, &$apiEvents) {
        return new DistributionClient($environment, $cert, static function ($method, $url) use (&$responses, &$requests) {
            $requests[] = [$method, $url];
            if ($responses === []) { throw new RuntimeException('Unexpected transport call'); }
            return array_shift($responses);
        }, static function ($event) use (&$apiEvents) { $apiEvents[] = $event; });
    };
    $sync = new NationalService($m, $clientFactory); $repo = new NationalRepository($m);
    $original = nationalNote(50, $nationalTaxId, '11144477735', $env);
    $responses[] = keyResponse([$original], $env); $sync->sync($env);
    $existing = $db->tables[db_prefix() . 'nfse_nacional_national_documents'];
    $batch = [];
    for ($nsu = 51; $nsu <= 73; ++$nsu) { $batch[] = nationalNote($nsu, $nationalTaxId, '11144477735', $env); }
    $batch[] = keyNote(74, $env);
    nationalCheck($repo->state($env)['last_nsu'] === '50', 'cursor confirmado inicial mantido no ambiente ' . $env);

    $invalid = $batch;
    $badKey = substr_replace($invalid[23]['access_key'], 'A', 23, 1);
    $invalid[23]['xml'] = str_replace($invalid[23]['access_key'], $badKey, $invalid[23]['xml']);
    $invalid[23]['access_key'] = $badKey;
    $responses[] = keyResponse($invalid, $env);
    try { $sync->sync($env); throw new LogicException('Chave inválida foi aceita'); }
    catch (SyncFailure $error) {
        nationalCheck(($error->diagnostics()['reason'] ?? '') === 'SYNC_ACCESS_KEY'
            && $error->diagnostics()['batch_item_index'] === 24 && $error->diagnostics()['distribution_nsu'] === '74', 'chave malformada bloqueia o item exato com diagnóstico preservado');
    }
    nationalCheck($repo->state($env)['last_nsu'] === '50' && $db->tables[db_prefix() . 'nfse_nacional_national_documents'] === $existing, 'falha no último item preserva notas anteriores e NSU 50');

    $mismatch = $batch; $mismatch[23]['access_key'] = substr_replace($mismatch[23]['access_key'], 'BBBB', 45, 4);
    $responses[] = keyResponse($mismatch, $env);
    nationalReject(fn() => $sync->sync($env), 'chave do envelope diferente do XML continua recusada');
    nationalCheck($repo->state($env)['last_nsu'] === '50', 'divergência entre envelope e XML não avança cursor');

    $responses[] = keyResponse($batch, $env); $db->failWriteAfter = 5;
    try { $sync->sync($env); throw new LogicException('Falha de banco deveria interromper o lote'); }
    catch (SyncFailure $error) { nationalCheck($error->stage === 'persistence', 'lote compatível chega à gravação, com rollback em falha injetada'); }
    nationalCheck($repo->state($env)['last_nsu'] === '50' && $db->tables[db_prefix() . 'nfse_nacional_national_documents'] === $existing, 'rollback não perde notas nem altera o cursor confirmado');

    $responses[] = keyResponse($batch, $env); $result = $sync->sync($env);
    nationalCheck($result['imported'] === 24 && $result['processed'] === 24 && $result['state']['last_nsu'] === '74', 'retomada arquiva os 24 itens e só então confirma o NSU 74');
    nationalCheck($repo->list('issued', ['environment' => $env])['total'] === 25 && $repo->xml(1) === $original['xml'], 'acervo anterior preservado e notas do lote disponíveis');
    foreach ($batch as $index => $item) { nationalCheck($repo->xml($index + 2) === $item['xml'], 'XML original arquivado byte a byte, NSU ' . $item['nsu']); }
    nationalCheck(str_starts_with($sync->pdf(25), '%PDF-'), 'DANFSe da chave alfanumérica abre pelo leitor corrigido');
    nationalCheck($m->configuration === $settingsBefore, 'sincronização não muda ambiente nem versão escolhida para emissão');
    foreach (array_slice($requests, 1) as [$method, $url]) {
        nationalCheck($method === 'GET' && str_contains($url, '/DFe/50?'), 'tentativas partem do NSU confirmado, sem salto nem reinício');
    }
    $repeated = $batch[23]; $repeated['nsu'] = '75'; $responses[] = keyResponse([$repeated], $env);
    $result = $sync->sync($env);
    nationalCheck($result['imported'] === 0 && $result['ignored'] === 1 && $repo->list('issued', ['environment' => $env])['total'] === 25, 'repetição é idempotente e não duplica a nota');
    $responses[] = keyResponse([], $env); $result = $sync->sync($env);
    nationalCheck(!$result['has_more'] && $result['state']['last_nsu'] === '75', 'fim confirmado pelo ADN preserva o último NSU persistido');
}
echo 'OK: ' . $checks . " verificações acumuladas; chave 1.02, lote 51–74, rollback, XML original, DANFSe e retomada nos dois ambientes.\n";
