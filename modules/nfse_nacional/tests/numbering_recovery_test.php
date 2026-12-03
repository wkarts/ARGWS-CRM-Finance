<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/service_test.php';
use NfseNacional\{ApiClient, ApiException, DpsBuilder, FiscalStatus, Service, XmlSigner};
$start = $checks;
// Reuse only synthetic fixtures and the in-memory CRM adapter from the emission suite.
$base = $draft; $base['environment'] = '2'; $base['ibscbs']['enabled'] = '0';
foreach (['recover', 'advance', 'absent', 'municipal_rejection', 'timeout', 'wrong_environment', 'ambiguous', 'limit'] as $case) {
    $model = new ServiceMemoryModel($base, $pfx, 'only-in-memory');
    $model->config['auto_correct_numbering'] = '1';
    $cert = (new Service($model))->certificate($base['provider']['tax_id'], '2');
    $model->reserve($model->doc, $base, $model->config);
    $signed = XmlSigner::sign((new DpsBuilder())->build(Nfse_nacional_model::decode($model->doc['draft_json']), '1', '1'), $cert);
    $model->doc['request_enc'] = $model->crypto()->encrypt($signed); $model->doc['status'] = 'uncertain'; $model->doc['attempts'] = 1;
    if ($case === 'municipal_rejection') { $model->doc['status'] = 'rejected'; $model->doc['fiscal_meta_json'] = json_encode(['transmission_diagnostic' => ['category' => 'fiscal_rejection', 'http_status' => 400, 'uncertain' => false, 'errors' => [['code' => 'E0039', 'message' => 'Município não habilitado']]]]); }
    $posts = 0; $gets = 0; $seenSigned = '';
    $service = new Service($model, function ($env, $certificate) use ($model, $case, $signed, &$posts, &$gets, &$seenSigned) {
        return new ApiClient($env, $certificate, function ($method, $url, $body) use ($model, $case, $signed, &$posts, &$gets, &$seenSigned) {
            if ($method === 'POST') { ++$posts; $seenSigned = gzdecode(base64_decode(json_decode($body, true)['dpsXmlGZipB64'])); return ['status' => 201, 'body' => json_encode(authorizedResponse($seenSigned))]; }
            ++$gets;
            if ($case === 'timeout') { throw new RuntimeException('synthetic timeout'); }
            if (in_array($case, ['absent', 'municipal_rejection'], true) || ((int) $model->doc['dps_number'] > 1 && $case !== 'limit')) { return ['status' => 404, 'body' => '{"tipoAmbiente":0,"erros":[{"codigo":"E2404","descricao":"Não foi gerada uma NFS-e com o identificador de DPS informado"}]}']; }
            $candidate = Nfse_nacional_model::decode($model->doc['draft_json']);
            if (in_array($case, ['advance', 'wrong_environment', 'limit'], true)) { $candidate['recipient']['tax_id'] = '11144477735'; }
            if ($case === 'ambiguous') { $candidate['issued_at'] = '2026-01-01T10:00:00-03:00'; }
            if ($case === 'wrong_environment') { $candidate['environment'] = '1'; }
            $xml = XmlSigner::sign((new DpsBuilder())->build($candidate, '1', $model->doc['dps_number']), (new Service($model))->certificate($candidate['provider']['tax_id'], '2'));
            return ['status' => 200, 'body' => json_encode(authorizedResponse($xml))];
        });
    });
    if (in_array($case, ['recover', 'advance'], true)) {
        $result = $service->correctNumbering(1);
        assertion($posts === 0 && $gets >= 1, $case . ': conferência não transmite');
        if ($case === 'recover') { assertion($result['status'] === 'authorized' && $model->doc['dps_number'] === '1', 'nota correspondente é recuperada sem incremento'); }
        else {
            $history = FiscalStatus::metadata($model->doc)['numbering_history'];
            assertion($model->doc['dps_number'] === '2' && $model->doc['status'] === 'draft' && $model->crypto()->decrypt($history[0]['archive_enc']) === $signed, 'conflito confirmado reserva próximo número e preserva XML anterior');
            $service->transmit(1);
            assertion($posts === 1 && str_contains($seenSigned, '<nDPS>2</nDPS>') && $model->doc['status'] === 'authorized', 'emissão posterior usa número livre uma única vez');
        }
    } else {
        $error = expectFailure(fn() => $service->correctNumbering(1), $case . ': ausência, incerteza ou limite bloqueiam correção sem prova');
        if ($case === 'municipal_rejection') { assertion(str_contains($error->getMessage(), 'E0039') && str_contains($error->getMessage(), 'habilitação municipal'), 'ação de numeração orienta a causa municipal já identificada'); }
        assertion($posts === 0, $case . ': nenhuma emissão durante conferência');
        if ($case !== 'limit') { assertion($model->doc['dps_number'] === '1' && $model->crypto()->decrypt($model->doc['request_enc']) === $signed, $case . ': número e XML originais intactos'); }
        else { assertion($gets === 5 && count(FiscalStatus::metadata($model->doc)['numbering_history']) === 4, 'busca de numeração é limitada e mantém histórico de cada reserva'); }
    }
}
$model = new ServiceMemoryModel($base, $pfx, 'only-in-memory'); $model->config['auto_correct_numbering'] = '1';
$calls = []; $service = new Service($model, function ($env, $certificate) use ($model, &$calls) {
    return new ApiClient($env, $certificate, function ($method, $url, $body) use ($model, $certificate, &$calls) {
        $calls[] = [$method, $model->doc['dps_number']];
        if ($method === 'POST') { return ['status' => 201, 'body' => json_encode(authorizedResponse(gzdecode(base64_decode(json_decode($body, true)['dpsXmlGZipB64']))))]; }
        if ($model->doc['dps_number'] === '2') { return ['status' => 404, 'body' => '{"erros":[{"codigo":"E2404","descricao":"Não foi gerada uma NFS-e com o identificador de DPS informado"}]}']; }
        $other = Nfse_nacional_model::decode($model->doc['draft_json']); $other['recipient']['tax_id'] = '11144477735';
        return ['status' => 200, 'body' => json_encode(authorizedResponse(XmlSigner::sign((new DpsBuilder())->build($other, '1', '1'), $certificate)))];
    });
});
assertion($service->transmit(1)['status'] === 'authorized' && $calls === [['GET', '1'], ['GET', '2'], ['POST', '2']], 'automação habilitada verifica ocupação e transmite uma vez somente com número livre');
echo 'OK: ' . ($checks - $start) . " verificações de recuperação/correção de numeração, sem SEFIN ou banco reais.\n";
