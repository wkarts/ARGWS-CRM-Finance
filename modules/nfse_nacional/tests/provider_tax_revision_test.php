<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Synthetic A1 and in-memory CRM only; production signer, validator and API parser remain real.
ob_start(); require __DIR__ . '/service_test.php'; ob_end_clean();
use NfseNacional\{ApiClient, ApiException, DpsBuilder, DraftPreviewDocument, FiscalStatus, ProviderTax, Service, XmlSigner};
$start = $checks;
$oldDraft = $draft;
$oldDraft['provider']['simple_status'] = '1';
$oldDraft['provider']['simple_apportionment'] = '';
$oldDraft['provider']['send_municipal_registration'] = '0';
$oldDraft['ibscbs']['enabled'] = '0';
$taxInput = ['simple_status'=>'3', 'simple_apportionment'=>'1', 'special_regime'=>'0'];

function taxFixture(array $draft, string $pfx, bool $lateAuthorization = false): array {
    $model = new ServiceMemoryModel($draft, $pfx, 'only-in-memory');
    $wire = (object) ['methods'=>[], 'payloads'=>[], 'late'=>$lateAuthorization];
    $service = new Service($model, static function ($environment, $certificate) use ($wire) {
        return new ApiClient($environment, $certificate, static function ($method, $url, $body) use ($wire) {
            $wire->methods[] = $method;
            if ($method === 'GET') {
                if ($wire->late && count($wire->payloads) === 1 && count($wire->methods) > 2) {
                    return ['status'=>200, 'body'=>json_encode(authorizedResponse($wire->payloads[0]))];
                }
                return ['status'=>404, 'body'=>'{"tipoAmbiente":0,"erros":[{"codigo":"E2404","descricao":"Não foi gerada uma NFS-e com o identificador de DPS informado"}]}'];
            }
            if ($method !== 'POST') { throw new RuntimeException('Unexpected API operation'); }
            $wire->payloads[] = gzdecode(base64_decode(json_decode($body, true)['dpsXmlGZipB64']));
            if (count($wire->payloads) === 1) {
                return ['status'=>400, 'body'=>'{"tipoAmbiente":2,"erros":[{"codigo":"E0039","descricao":"Município deve estar parametrizado para emissores públicos nacionais"}]}'];
            }
            return ['status'=>201, 'body'=>json_encode(authorizedResponse(end($wire->payloads)))];
        });
    });
    return [$model, $service, $wire];
}
function rejectTaxFixture(Service $service): void {
    expectFailure(fn()=>$service->transmit(1), 'Rejeição E0039 da SEFIN é preservada',
        fn($e)=>$e instanceof ApiException && $e->httpStatus() === 400 && !$e->isUncertain());
}
function taxFiscalContents(string $xml): string {
    $dom = XmlSigner::loadSafe($xml); $xp = new DOMXPath($dom); $xp->registerNamespace('n', XmlSigner::NFSE_NS);
    foreach ($xp->query('/n:DPS/n:infDPS/n:prest/n:regTrib') as $node) { $node->parentNode->removeChild($node); }
    return $xp->query('/n:DPS/n:infDPS')->item(0)->C14N();
}

[$model, $service, $wire] = taxFixture($oldDraft, $pfx);
rejectTaxFixture($service);
$originalDocument = $model->doc; $originalXml = $wire->payloads[0];
assertion($model->doc['status'] === 'rejected' && str_contains($originalXml, '<opSimpNac>1</opSimpNac>'), 'Primeira tentativa usa o enquadramento real da DPS, sem converter E0039 em opção pelo Simples');
$model->config['provider'] = array_replace($model->config['provider'], $taxInput);
assertion(ProviderTax::differs($service->currentDraft($model->doc)['provider'], $model->config['provider']), 'Divergência entre parâmetros atuais e DPS anterior é detectada sem alterar o documento');
assertion($service->currentDraft($model->doc)['provider']['simple_status'] === '1' && $wire->methods === ['POST','GET'], 'Configuração geral não reescreve dados de uma tentativa anterior nem transmite');
foreach ([null, '3', ['tax_id'=>'11144477735'], ['municipality_code'=>'3304557'], ['simple_status'=>3], ['simple_status'=>['3']], ['special_regime'=>'99']] as $badInput) {
    $before = $model->doc;
    expectFailure(fn()=>$service->saveDraft(1, ['provider_tax'=>$badInput], $model->doc['draft_hash'], false), 'Revisão inválida ou tentativa de mudar identidade é rejeitada');
    assertion($model->doc === $before && count($wire->payloads) === 1, 'Entrada inválida não persiste nem chama a SEFIN');
}
$service->saveDraft(1, ['provider_tax'=>$taxInput], $model->doc['draft_hash'], false);
$revised = Nfse_nacional_model::decode($model->doc['draft_json']);
assertion(!ProviderTax::differs($revised['provider'], $model->config['provider']), 'Revisão compatível elimina a divergência com o cadastro');
assertion($revised['provider']['simple_status'] === '3' && $revised['provider']['simple_apportionment'] === '1' && $model->doc['status'] === 'draft', 'Gravação explícita revisa somente o enquadramento desta nota rejeitada');
foreach (['dps_id','dps_series','dps_number','attempts'] as $field) { assertion($model->doc[$field] === $originalDocument[$field], 'Revisão preserva ' . $field); }
assertion($revised['provider']['tax_id'] === $oldDraft['provider']['tax_id'] && $revised['provider']['municipality_code'] === $oldDraft['provider']['municipality_code'] && $revised['competence'] === $oldDraft['competence'], 'Emitente, município e competência originais são preservados');
assertion($model->doc['request_enc'] === null && $service->submittedDps(1) === $originalXml && XmlSigner::verify($originalXml), 'XML assinado da tentativa anterior continua disponível byte a byte após salvar');
assertion(!isset($service->publicDocument($model->doc)['fiscal_meta_json']), 'Arquivo criptografado de transmissão não é exposto na resposta pública');
$service->saveDraft(1, ['provider_tax'=>$taxInput], $model->doc['draft_hash'], false);
assertion($service->submittedDps(1) === $originalXml && $wire->methods === ['POST','GET'], 'Salvar novamente preserva a evidência original e não chama API');
$preview = new DraftPreviewDocument($revised, $model->doc);
assertion($preview->dpsText('prest/regTrib/opSimpNac') === '3', 'Prévia reflete o enquadramento gravado na revisão');
$service->validate(1);
assertion($model->doc['status'] === 'ready' && count($wire->payloads) === 1, 'Validação da revisão é local e não emite');
assertion($service->transmit(1)['status'] === 'authorized' && $wire->methods === ['POST','GET','GET','POST'], 'Reenvio explícito consulta a DPS antes de usar o enquadramento revisado');
assertion(str_contains($wire->payloads[1], '<opSimpNac>3</opSimpNac>') && str_contains($wire->payloads[1], '<regApTribSN>1</regApTribSN>') && XmlSigner::verify($wire->payloads[1]), 'Segundo envio contém as opções escolhidas, assinado e validado no XSD');
assertion(taxFiscalContents($originalXml) === taxFiscalContents($wire->payloads[1]), 'Todos os demais campos, atributos e valores da DPS permanecem idênticos');
assertion($service->submittedDps(1) === $wire->payloads[1] && $model->reservations === 1, 'Exportação passa a devolver a última DPS efetivamente enviada, sem reservar outro número');
$service->transmit(1);
assertion(count($wire->payloads) === 2, 'Documento autorizado não gera transmissão duplicada');
foreach (['authorized','cancelled','uncertain','processing'] as $state) {
    $model->doc['status'] = $state; $before = $model->doc;
    expectFailure(fn()=>$service->saveDraft(1, ['provider_tax'=>['simple_status'=>'1']], $model->doc['draft_hash'], false), $state . ': enquadramento bloqueado');
    assertion($model->doc === $before && count($wire->payloads) === 2, $state . ': XML e registro intactos');
}

// Late authorization must be compared with the original submitted XML, not the saved correction.
foreach (['transmit','correctNumbering'] as $operation) {
    foreach (['0','1'] as $autoNumbering) {
        [$model, $service, $wire] = taxFixture($oldDraft, $pfx, true);
        rejectTaxFixture($service);
        $oldXml = $wire->payloads[0];
        $service->saveDraft(1, ['provider_tax'=>$taxInput], $model->doc['draft_hash'], false);
        $model->config['auto_correct_numbering'] = $autoNumbering;
        assertion($service->{$operation}(1)['status'] === 'authorized' && count($wire->payloads) === 1 && $model->doc['dps_number'] === '1', $operation . '/' . $autoNumbering . ': autorização tardia original recuperada sem novo POST ou numeração');
        assertion($service->submittedDps(1) === $oldXml, 'Recuperação preserva os bytes da DPS realmente autorizada');
    }
}

[$model, $service, $wire] = taxFixture($oldDraft, $pfx);
rejectTaxFixture($service);
$service->saveDraft(1, ['provider_tax'=>['simple_status'=>'3','simple_apportionment'=>'']], $model->doc['draft_hash'], false);
expectFailure(fn()=>$service->transmit(1), 'ME/EPP sem apuração continua bloqueada pela validação fiscal');
assertion(count($wire->payloads) === 1 && $model->reservations === 1, 'Não presume regime de apuração nem transmite dados incompletos');

// Never-submitted drafts still refresh inherited settings; an old form cannot put them back.
$fresh = $oldDraft; $fresh['defaults_snapshot'] = array_intersect_key($fresh, array_flip(['provider','recipient','service','values','ibscbs']));
$model = new ServiceMemoryModel($fresh, $pfx, 'only-in-memory');
$model->config['provider'] = array_replace($model->config['provider'], $taxInput);
$service = new Service($model, static function () { throw new RuntimeException('No API allowed on save'); });
$service->saveDraft(1, ['provider_tax'=>['simple_status'=>'1','simple_apportionment'=>'','special_regime'=>'0']], $model->doc['draft_hash'], false);
assertion(Nfse_nacional_model::decode($model->doc['draft_json'])['provider']['simple_status'] === '3', 'Formulário antigo não desfaz o padrão atualizado de um rascunho nunca enviado');
echo 'OK: ' . ($checks - $start) . " verificações de revisão do emitente e preservação da DPS; sem SEFIN real.\n";
