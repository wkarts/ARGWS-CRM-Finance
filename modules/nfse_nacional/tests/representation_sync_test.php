<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/national_service_test.php';
use NfseNacional\{Certificate,CertificateAccess,CertificateResolver,Config,DistributionClient,EnvironmentAuth,NationalRepository,NationalService,OperationalLog,ApiException};

function representationResponse(array $items, string $environment, string $type = 'Procuracao', ?string $error = null): array
{
    $lote = [];
    foreach ($items as $item) {
        $lote[] = ['NSU' => $item['nsu'], 'ChaveAcesso' => $item['access_key'], 'TipoDocumento' => 'NFSE',
            'ArquivoXml' => base64_encode(gzencode($item['xml'])), 'DataHoraGeracao' => null];
    }
    return ['status' => $error ? 400 : 200, 'headers' => [], 'body' => json_encode([
        'StatusProcessamento' => $error ? 'REJEICAO' : ($lote ? 'DOCUMENTOS_LOCALIZADOS' : 'NENHUM_DOCUMENTO_LOCALIZADO'),
        'TipoAmbiente' => $environment === '1' ? 'PRODUCAO' : 'HOMOLOGACAO', 'TipoConsulta' => $type,
        'LoteDFe' => $lote, 'Erros' => $error ? [['Codigo' => $error, 'Descricao' => 'Dado privado não deve ser exposto']] : [], 'Alertas' => [],
    ], JSON_THROW_ON_ERROR)];
}

nationalCheck(Config::merge([])['certificate_role'] === 'issuer', 'instalação e atualização preservam modo próprio');
nationalReject(fn() => Config::sanitize(['certificate_role' => 'any']), 'modo desconhecido não pode ser salvo');
$procurador = '11144477735'; $repPfx = nationalPfx($procurador);
$plain = Certificate::fromPkcs12($repPfx, 'offline');
nationalReject(fn() => $plain->assertUsable($nationalTaxId), 'certificado comum continua rejeitando emitente diferente');
$bound = CertificateAccess::load($repPfx, 'offline', $nationalTaxId, ['certificate_role' => 'representative']);
$bound->assertUsable($nationalTaxId);
nationalCheck($plain->metadata() === $bound->metadata(), 'identidade do certificado não é reescrita');
nationalReject(fn() => $plain->assertUsable($nationalTaxId), 'vínculo não modifica objeto original');
nationalReject(fn() => $bound->assertUsable('11444777000161'), 'instância fica restrita a uma empresa representada');
nationalReject(fn() => $bound->forRepresentation('11444777000161'), 'instância vinculada não muda de empresa');
nationalReject(fn() => CertificateAccess::load($repPfx, 'errada', $nationalTaxId, ['certificate_role' => 'representative']), 'representação não ignora senha incorreta');
$material = EnvironmentAuth::prepareMaterial([], [], ['2' => ['bytes' => $repPfx, 'password' => 'offline']], $nationalTaxId, ['certificate_role' => 'representative']);
nationalCheck($material['2']['certificate']['metadata']['tax_id'] === $procurador, 'cadastro por ambiente preserva o titular procurador');
nationalReject(fn() => EnvironmentAuth::prepareMaterial([], [], ['2' => ['bytes' => $repPfx, 'password' => 'offline']], $nationalTaxId), 'cadastro sem opção continua exigindo emitente');

$nationalPermissions['settings'] = true;
foreach (['1', '2'] as $environment) {
    foreach ([$procurador => 'Procuracao', '11444777000161' => 'Procuracao', '11222333000262' => 'CnpjBase'] as $holder => $type) {
        $holder = (string) $holder;
        $db = new NationalFixtureDatabase(); $m = new NationalFixtureModel($db, $nationalTaxId, $holder === $procurador ? $repPfx : nationalPfx($holder));
        $m->configuration['environment'] = $environment;
        nationalReject(fn() => (new CertificateResolver($m))->resolve(), 'A1 diferente exige seleção explícita');
        $m->configuration['certificate_role'] = 'representative';
        $cert = (new CertificateResolver($m))->resolve();
        nationalCheck($cert->metadata()['tax_id'] === $holder, 'resolve e-CPF/e-CNPJ sem substituir o emitente');
        $responses = []; $requests = []; $events = []; $lastApi = null;
        $service = new NationalService($m, function ($env, $cert) use (&$responses, &$requests, &$events, &$lastApi) {
            return $lastApi = new DistributionClient($env, $cert, function ($method, $url, $body, $cert) use (&$responses, &$requests) {
                $requests[] = [$method, $url, $cert->metadata()['tax_id']];
                if (!$responses) { throw new LogicException('Unexpected API call'); }
                return array_shift($responses);
            }, function ($e) use (&$events) { $events[] = $e; });
        });
        $repo = new NationalRepository($m); $before = $db->tables; $stored = $m->row;
        $responses[] = representationResponse([], $environment, 'InscricaoCertificado', 'E2245');
        nationalReject(fn() => $service->checkAccess($environment), 'E2245 não confirma procuração');
        nationalCheck($lastApi->queryType() === null && $db->tables === $before, 'recusa não salva modalidade nem altera dados');
        $note = nationalNote(1, $nationalTaxId, '52998224725', $environment);
        $responses[] = representationResponse([$note], $environment, $type);
        $check = $service->checkAccess($environment);
        nationalCheck($check['query_type'] === $type && $db->tables === $before && $repo->state($environment)['last_nsu'] === '0', 'teste lê modalidade sem importar notas ou avançar cursor');
        nationalCheck(!str_contains(json_encode($check), $note['xml']) && !str_contains(json_encode($check), 'offline'), 'teste não devolve XML nem segredo');
        $responses[] = ['status' => 429, 'headers' => [], 'body' => 'limited'];
        nationalReject(fn() => $service->checkAccess($environment), 'limite de consulta não vira autorização');
        nationalCheck($lastApi->queryType() === null && $db->tables === $before, '429 não conserva modalidade de consulta anterior nem altera dados');
        $responses[] = representationResponse([$note], $environment, $type); $db->failWriteAfter = 0;
        nationalReject(fn() => $service->sync($environment), 'falha de gravação com procurador mantém rollback');
        nationalCheck($repo->state($environment)['last_nsu'] === '0' && $repo->list('issued', ['environment' => $environment])['total'] === 0, 'não confirma NSU nem perde nota em falha');
        $responses[] = representationResponse([$note], $environment, $type);
        $sync = $service->sync($environment);
        nationalCheck($sync['imported'] === 1 && $repo->state($environment)['last_nsu'] === '1' && $repo->xml(1) === $note['xml'], 'retomada com representante arquiva XML original e só então confirma NSU');
        nationalCheck($m->row === $stored && $m->configuration['provider']['tax_id'] === $nationalTaxId, 'certificado cifrado e emitente inalterados');
        foreach ($requests as [$method, $url, $actualHolder]) {
            nationalCheck($method === 'GET' && str_contains($url, 'cnpjConsulta=' . $nationalTaxId) && !str_contains($url, 'cpfConsulta=') && $actualHolder === $holder, 'consulta é da empresa; conexão usa titular selecionado');
        }
        nationalCheck(($events[1]['query_type'] ?? null) === $type, 'log recebe TipoConsulta informado pelo ADN');
        $responses[] = representationResponse([], $environment, 'InscricaoCertificado', 'E2245');
        nationalReject(fn() => $service->sync($environment), 'procuração recusada na sincronização não vira sucesso');
        nationalCheck($repo->state($environment)['last_nsu'] === '1'
            && $repo->list('issued', ['environment' => $environment])['total'] === 1 && $repo->xml(1) === $note['xml'],
            'recusa posterior preserva nota já arquivada, XML e NSU confirmado');
        $count = count($requests); $nationalPermissions['settings'] = false;
        nationalReject(fn() => $service->checkAccess($environment), 'sem permissão de configurações não há teste');
        $nationalPermissions['settings'] = true;
        nationalCheck(count($requests) === $count, 'permissão negada antes da rede');
    }
}
$representedCpf = '52998224725';
nationalCheck(str_contains(implode(' ', \NfseNacional\ApiErrorCatalog::suggestions([['code' => 'E2245']])), 'NSU confirmado'),
    'diagnóstico de procuração mantém a orientação de retomada pelo NSU confirmado');
foreach (['1', '2'] as $environment) {
    $certificate = CertificateAccess::load($repPfx, 'offline', $representedCpf, ['certificate_role' => 'representative']);
    $api = new DistributionClient($environment, $certificate, function ($method, $url) use ($representedCpf, $environment) {
        nationalCheck($method === 'GET' && str_contains($url, 'cpfConsulta=' . $representedCpf) && !str_contains($url, 'cnpjConsulta='),
            'pessoa física representada usa somente cpfConsulta');
        return representationResponse([], $environment);
    });
    nationalCheck($api->distribute('41', $representedCpf)['next_nsu'] === '41' && $api->queryType() === 'Procuracao',
        'consulta de CPF representado conserva cursor vazio e modalidade real');
}
echo 'OK: ' . $checks . " verificações acumuladas; representação, isolamento, ADN, recusa, NSU e rollback.\n";
