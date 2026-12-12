<?php
declare(strict_types=1);
namespace NfseNacional;

/** Local operational categories; never replace or invent a SEFIN rejection code. */
final class ApiErrorCatalog
{
    private const CATEGORIES = [
        'dps_not_found' => ['DPS consultada sem NFS-e localizada', 'A consulta não gerou nota. Confira a DPS original; o reenvio explícito deve consultar novamente e conservar o mesmo XML, série e número.'],
        'document_not_found' => ['Documento não localizado', 'Confira a identificação consultada e o ambiente. Esta ausência não é uma autorização fiscal.'],
        'environment_mismatch' => ['Ambiente divergente na resposta', 'A resposta identifica outro ambiente ou um valor inválido. Confira o ambiente configurado e consulte novamente, preservando a DPS.'],
        'authorization' => ['Acesso à API não autorizado', 'Confira o certificado A1, a validade e a autorização do contribuinte para esta operação. Login do portal não substitui a autenticação da API.'],
        'throttled' => ['Limite de consultas atingido', 'Aguarde o prazo do serviço antes de consultar novamente. Cliques repetidos não antecipam a liberação.'],
        'timeout' => ['Comunicação sem conclusão no prazo', 'Consulte a DPS original antes de qualquer reenvio. A falta de resposta não comprova rejeição nem autorização.'],
        'service_unavailable' => ['Serviço temporariamente indisponível', 'Aguarde e consulte a situação da DPS original. Preserve sua numeração até obter resposta conclusiva.'],
        'route_or_resource' => ['Consulta sem resposta fiscal conclusiva', 'O HTTP recebido não comprova ausência fiscal. Confira o diagnóstico da API e consulte novamente antes de reenviar.'],
        'fiscal_rejection' => ['Solicitação rejeitada pelo serviço', 'Confira os códigos e descrições originais abaixo, corrija os dados indicados e valide o rascunho antes de transmitir.'],
        'recovery_pending' => ['Envio rejeitado e consulta posterior inconclusiva', 'Confira separadamente a rejeição do envio e a falha da consulta. Consulte a DPS original antes de alterar ou reenviar.'],
        'transport' => ['Falha de comunicação com a API', 'Confira a conectividade HTTPS do servidor e o certificado. Consulte a DPS antes de repetir uma transmissão.'],
        'inconclusive_response' => ['Resposta da API não confirmada', 'O retorno não comprova autorização. Consulte a DPS original e confira o diagnóstico antes de reenviar.'],
        'numbering_conflict' => ['Numeração da DPS ocupada por outra operação', 'Use Verificar/corrigir numeração para conferir o XML oficial e reservar o próximo número disponível. Uma nota correspondente deve ser recuperada, sem nova emissão.'],
        'numbering_review' => ['Numeração exige conferência', 'A consulta não comprovou um conflito que permita avanço automático. Confira a DPS e o XML localizado; a numeração foi preservada.'],
        'municipality_not_enabled' => ['Habilitação municipal para o emissor nacional', 'Confira o código IBGE, o enquadramento do emitente gravado nesta DPS e a competência do documento. O cadastro geral pode divergir de uma DPS já tentada; revise na guia Tributação, sem presumir que a alteração do parâmetro mudou o XML enviado. Se os dados estiverem corretos, confira com a prefeitura ou o suporte do Sistema Nacional a habilitação aplicável ao contribuinte na competência. Alterar a numeração não resolve esta rejeição.'],
    ];

    public static function entry(string $category): array
    {
        if (!isset(self::CATEGORIES[$category])) { return []; }
        return ['category' => $category, 'title' => self::CATEGORIES[$category][0], 'action' => self::CATEGORIES[$category][1]];
    }

    public static function options(): array
    {
        $result = [];
        foreach (self::CATEGORIES as $key => $entry) { $result[$key] = $entry[0]; }
        return $result;
    }

    /** Present already-stored diagnostics with the current catalogue, without rewriting history. */
    public static function entryFor(array $diagnostic): array
    {
        $codes = array_column(is_array($diagnostic['errors'] ?? null) ? $diagnostic['errors'] : [], 'code');
        $uncertain = $diagnostic['uncertain'] ?? (($diagnostic['operation_status'] ?? '') !== 'error');
        if ((int) ($diagnostic['http_status'] ?? 0) === 400 && $uncertain === false && in_array('E0039', $codes, true)) {
            return self::entry('municipality_not_enabled');
        }
        return self::entry((string) ($diagnostic['category'] ?? ''));
    }

    public static function describe(ApiException $error, string $operation = ''): array
    {
        $category = $error->diagnosticCategory();
        $status = $error->httpStatus();
        $errors = OperationalLog::sanitize(['errors' => $error->errors()])['errors'] ?? [];
        $codes = array_values(array_unique(array_filter(array_column($errors, 'code'))));
        if (!isset(self::CATEGORIES[$category])) {
            if ($status === 404 && !$error->isUncertain()) {
                $category = in_array('E2404', $codes, true) && in_array($operation, ['api.find_dps', 'document.retry', 'document.reconcile', 'document.transmit'], true) ? 'dps_not_found' : 'document_not_found';
            } elseif ($status === 400 && !$error->isUncertain() && in_array('E0039', $codes, true)) { $category = 'municipality_not_enabled'; }
            elseif (in_array($status, [401, 403], true)) { $category = 'authorization'; }
            elseif ($status === 429) { $category = 'throttled'; }
            elseif (in_array($status, [408, 504], true) || preg_match('/cURL\s+28\b|timeout/iu', $error->getMessage())) { $category = 'timeout'; }
            elseif ($status >= 500) { $category = 'service_unavailable'; }
            elseif ($status === 0) { $category = 'transport'; }
            elseif (in_array($status, [404, 405], true)) { $category = 'route_or_resource'; }
            elseif (!$error->isUncertain() && $errors) { $category = 'fiscal_rejection'; }
            else { $category = 'inconclusive_response'; }
        }
        $result = self::entry($category) + ['http_status' => $status, 'uncertain' => $error->isUncertain(), 'error_codes' => $codes, 'errors' => $errors];
        $result['suggestions'] = self::suggestions($errors);
        foreach (['submission', 'lookup'] as $stage) {
            $related = $error->relatedErrors()[$stage] ?? null;
            if (is_array($related)) { $result[$stage] = OperationalLog::sanitize($related); }
        }
        return $result;
    }

    /** Suggestions keyed by published codes; they do not change the fiscal result or number. */
    public static function suggestions(array $errors): array
    {
        $rules = [
            'E0008' => 'A SEFIN informou que dhEmi está à frente do horário aceito. Confira a sincronização NTP e o fuso do servidor do CRM. Compare o horário da DPS enviada com o horário de envio no diagnóstico. Não altere competência nem numeração para contornar o erro; após corrigir o relógio e consultar a DPS, repita explicitamente o envio.',
            'E0039' => 'Confira primeiro o enquadramento gravado nesta DPS e a competência. Verifique com a prefeitura ou o suporte do Sistema Nacional a regra de uso do emissor aplicável ao contribuinte, incluindo a regra nacional para ME/EPP optantes, além da parametrização e suas datas de vigência. Não mude município, regime, competência ou número apenas para contornar a rejeição.',
            'E0120' => 'A inscrição municipal não está ausente: a SEFIN exige omitir a tag IM do prestador neste município. Desative Enviar inscrição municipal do emitente na DPS nos parâmetros da empresa e revise o documento antes de reenviar. A inscrição cadastrada e a numeração devem ser preservadas.',
            'E0010' => 'Confira a série da DPS: integrações por API utilizam a faixa de 1 a 49999. Consulte a DPS antes de corrigir uma tentativa existente.',
            'E1235' => 'Confira o campo e o detalhe da falha do esquema XML indicados pelo serviço. Corrija o rascunho após confirmar que a DPS não foi autorizada.',
            'E1225' => 'Confira a compactação GZip e a codificação Base64 do XML. Alterar a numeração não corrige uma falha de descompactação.',
            'E1228' => 'Confira a declaração de namespaces do XML. Este retorno não indica que a numeração está ocupada.',
            'E1229' => 'Confira a codificação UTF-8 do XML. Preserve a numeração enquanto consulta a situação da DPS.',
            'E1200' => 'Confira a validade, a cadeia e o titular do certificado utilizado na transmissão.',
            'E0718' => 'Confira o titular do A1 e o emitente desta DPS. Para atuar por terceiro, selecione Representante ou procurador e verifique a procuração vigente para NFS-e ou o vínculo legal na Receita Federal. A seleção local não concede poderes. Preserve a DPS e consulte sua situação antes de reenviar.',
            'E2245' => 'O ADN recusou a procuração para a empresa consultada. Confira o titular do A1, a empresa ativa e a vigência e os serviços da autorização na Receita Federal. Regularize o vínculo e retome a consulta a partir do NSU confirmado.',
            'E1634' => 'Confira se o certificado digital atende ao padrão exigido pelo serviço.',
        ];
        $result = [];
        foreach (array_slice($errors, 0, 10) as $error) {
            $code = (string) ($error['code'] ?? '');
            if (isset($rules[$code])) { $result[$code] = $code . ': ' . $rules[$code]; }
        }
        return array_values($result);
    }
}
