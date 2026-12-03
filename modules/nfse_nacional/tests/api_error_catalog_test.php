<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
require dirname(__DIR__) . '/autoload.php';
use NfseNacional\ApiErrorCatalog;
use NfseNacional\ApiException;
use NfseNacional\OperationalLog;
$checks = 0;
function diagnosticCheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FALHOU: ' . $label); }
    ++$GLOBALS['checks'];
}
foreach ([
    [401, false, [], '', 'authorization'], [403, true, [], '', 'authorization'],
    [429, true, [], '', 'throttled'], [408, true, [], '', 'timeout'], [504, true, [], '', 'timeout'],
    [500, true, [], '', 'service_unavailable'], [0, true, [], '', 'transport'],
    [404, true, [], '', 'route_or_resource'], [200, true, [], '', 'inconclusive_response'],
    [400, false, [['code' => 'FISCAL_TEST', 'message' => 'Campo de teste rejeitado']], '', 'fiscal_rejection'],
    [404, false, [['code' => 'E2404', 'message' => 'DPS não localizada']], '', 'dps_not_found'],
    [404, true, [['code' => 'E2404', 'message' => 'DPS não localizada']], 'environment_mismatch', 'environment_mismatch'],
] as [$status, $uncertain, $errors, $hint, $expected]) {
    $d = ApiErrorCatalog::describe(new ApiException('Mensagem sintética', $status, $uncertain, $errors, null, $hint), 'api.find_dps');
    diagnosticCheck($d['category'] === $expected && $d['http_status'] === $status && $d['uncertain'] === $uncertain
        && $d['title'] !== '' && $d['action'] !== '', 'categoria conserva HTTP e incerteza: ' . $expected);
}
$private = new ApiException('Erro', 404, true, [['code' => 'UNKNOWN', 'message' => 'senha=SECRET; CPF 52998224725']], null, 'recovery_pending', [
    'submission' => ['http_status' => 400, 'errors' => [['code' => 'ORIGINAL', 'message' => 'Campo recusado']], 'password' => 'SECRET'],
    'lookup' => ['http_status' => 404, 'errors' => [['code' => 'E2404', 'message' => 'Resposta não confirmada']]],
]);
$d = ApiErrorCatalog::describe($private, 'document.retry');
diagnosticCheck($d['submission']['http_status'] === 400 && $d['submission']['errors'][0]['code'] === 'ORIGINAL'
    && $d['lookup']['http_status'] === 404 && $d['lookup']['errors'][0]['code'] === 'E2404', 'envio e consulta permanecem separados');
diagnosticCheck(!str_contains(json_encode($d), 'SECRET') && !str_contains(json_encode($d), '52998224725') && !isset($d['submission']['password']), 'diagnóstico não inclui credenciais ou CPF');
$clean = OperationalLog::sanitize(['error_category' => 'recovery_pending', 'response_environment' => 0, 'response_environment_status' => 'unspecified', 'submission' => $d['submission'], 'lookup' => $d['lookup']]);
diagnosticCheck($clean['error_category'] === 'recovery_pending' && $clean['response_environment'] === 0 && $clean['lookup']['http_status'] === 404, 'log preserva somente metadados permitidos');
diagnosticCheck(OperationalLog::sanitize(['error_category' => '<script>', 'response_environment' => 99, 'response_environment_status' => 'SECRET']) === [], 'categorias e ambientes arbitrários não são gravados');
diagnosticCheck(ApiErrorCatalog::entry('UNKNOWN') === [] && ApiErrorCatalog::describe(new ApiException('Erro desconhecido', 422, true, [], null, 'UNKNOWN'))['category'] === 'inconclusive_response', 'código ou categoria desconhecidos não recebem causa inventada');
$municipalError = new ApiException('E0039: Município não habilitado', 400, false, [['code' => 'E0039', 'message' => 'O município deve estar parametrizado para utilizar os emissores públicos nacionais.']]);
$municipal = ApiErrorCatalog::describe($municipalError, 'api.submit');
diagnosticCheck($municipal['category'] === 'municipality_not_enabled' && $municipal['http_status'] === 400 && $municipal['uncertain'] === false && count($municipal['suggestions']) === 1, 'E0039 tem classificação municipal e sugestão sem alterar rejeição original');
$stored = $municipal; $stored['category'] = 'fiscal_rejection'; $before = $stored;
diagnosticCheck(ApiErrorCatalog::entryFor($stored)['category'] === 'municipality_not_enabled' && $stored === $before, 'diagnóstico anterior é apresentado com orientação atual sem reescrever histórico');
diagnosticCheck(ApiErrorCatalog::describe(new ApiException('Serviço indisponível', 503, true, $municipalError->errors()))['category'] === 'service_unavailable', 'E0039 não converte erro de transporte em rejeição definitiva');
$diagnostic = $stored; $e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
ob_start(); require dirname(__DIR__) . '/views/_api_diagnostic.php'; $html = ob_get_clean();
diagnosticCheck(str_contains($html, 'Habilitação municipal para o emissor nacional') && str_contains($html, 'Sugestão de correção:') && str_contains($html, 'E0039') && str_contains($html, 'prefeitura'), 'view real apresenta a causa municipal e a sugestão no diagnóstico anterior');
echo 'OK: ' . $checks . " verificações do catálogo de diagnóstico.\n";
