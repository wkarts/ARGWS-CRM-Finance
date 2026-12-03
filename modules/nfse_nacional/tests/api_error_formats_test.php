<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/sdk_test.php';
use NfseNacional\{ApiClient, ApiException, ApiErrorCatalog};
$before = $checks;
foreach ([
    ['erro' => [['codigo' => 'E0010', 'descricao' => 'Série fora da faixa']]],
    ['Erros' => [['Codigo' => 'E1235', 'Descricao' => 'Falha de esquema', 'Complemento' => 'Confira campo de teste']]],
    ['erros' => ['codigo' => 'E1225', 'descricao' => 'Falha na compactação']],
    ['Erro' => ['Code' => 'E1229', 'Message' => 'Codificação incorreta']],
] as $data) {
    $events = []; $api = new ApiClient('2', $certificate, fn() => ['status' => 400, 'body' => json_encode($data)], function($event) use (&$events) { $events[] = $event; });
    throws(fn() => $api->submit($signed), 'formato de erro mantém código e sugestão', fn($e) => $e instanceof ApiException && $e->httpStatus() === 400 && !$e->isUncertain() && count(ApiErrorCatalog::describe($e)['suggestions']) === 1);
    check(count($events[0]['error_codes']) === 1 && $events[0]['response_error_format'] !== 'unknown', 'código reconhecido também é registrado no log HTTP');
}
foreach ([['message' => 'Requisição inválida'], ['title' => 'Falha de validação', 'errors' => ['campo' => ['Campo de teste obrigatório']]], ['erro' => [['codigo' => 'E1235']]], ['erros' => [['codigo' => 'E1235', 'descricao' => 'Falha'], false]]] as $data) {
    $api = new ApiClient('2', $certificate, fn() => ['status' => 400, 'body' => json_encode($data)]);
    throws(fn() => $api->submit($signed), 'mensagem genérica ou coleção incompleta permanece inconclusiva', fn($e) => $e instanceof ApiException && $e->isUncertain() && $e->errors() !== []);
}
$api = new ApiClient('2', $certificate, fn() => ['status' => 404, 'body' => '{"Erros":[{"Codigo":"E2404","Descricao":"Não foi gerada uma NFS-e com o identificador de DPS informado"}],"tipoAmbiente":0}']);
throws(fn() => $api->findByDps($id), 'normalização diagnóstica não amplia reconhecimento de ausência fiscal', fn($e) => $e instanceof ApiException && $e->isUncertain());
check(ApiErrorCatalog::suggestions([['code' => 'UNKNOWN'], ['code' => 'E2404']]) === [], 'não inventa sugestão de numeração para código desconhecido ou E2404');
echo 'OK: ' . ($checks - $before) . " verificações de formatos de erro e sugestões.\n";
