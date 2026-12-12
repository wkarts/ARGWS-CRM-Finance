<?php
declare(strict_types=1);
namespace NfseNacional;

/** Application-owned diagnostic; no upstream message or document content is exposed. */
final class SyncFailure extends \RuntimeException
{
    /** Exact application-owned messages only: arbitrary exception text is never exported. */
    private const REASONS = [
        'O XML da NFS-e está vazio ou ultrapassa o limite de 5 MB.' => ['SYNC_XML_SIZE', 'NFSe'],
        'XML vazio, muito grande ou com declaração de entidade não permitida.' => ['SYNC_XML_UNSAFE', 'NFSe'],
        'O XML fiscal não está bem formado.' => ['SYNC_XML_MALFORMED', 'NFSe'],
        'A resposta não contém uma NFS-e no padrão nacional.' => ['SYNC_XML_ROOT', 'NFSe'],
        'O XML contém grupos fiscais ausentes ou duplicados.' => ['SYNC_XML_GROUPS', 'NFSe.infNFSe.DPS.infDPS'],
        'A estrutura da NFS-e ou da DPS está inválida.' => ['SYNC_XML_STRUCTURE', 'NFSe.infNFSe.DPS.infDPS'],
        'A NFS-e não possui uma chave de acesso válida com 50 posições.' => ['SYNC_ACCESS_KEY', 'NFSe.infNFSe.Id'],
        'A NFS-e não possui um identificador de DPS válido.' => ['SYNC_DPS_ID', 'DPS.infDPS.Id'],
        'O ambiente da NFS-e não foi identificado.' => ['SYNC_ENVIRONMENT', 'DPS.infDPS.tpAmb'],
        'O número da NFS-e está ausente ou inválido.' => ['SYNC_NOTE_NUMBER', 'NFSe.infNFSe.nNFSe'],
        'O XML não contém uma situação de NFS-e gerada reconhecida pelo leiaute nacional.' => ['SYNC_NOTE_STATUS', 'NFSe.infNFSe.cStat'],
        'A data e hora de geração da NFS-e ou da DPS está inválida.' => ['SYNC_TIMESTAMP', 'dhProc_dhEmi'],
        'A série e o número da DPS não correspondem ao identificador retornado.' => ['SYNC_DPS_NUMBER', 'DPS.infDPS.serie_nDPS_Id'],
        'O XML contém um campo fiscal duplicado.' => ['SYNC_DUPLICATE_FIELD', 'NFSe'],
        'Um campo fiscal textual contém uma estrutura inesperada.' => ['SYNC_FIELD_STRUCTURE', 'NFSe'],
        'O lote contém documento fiscal ausente ou ilegível.' => ['SYNC_MISSING_XML', 'ArquivoXml'],
        'O lote contém sequência fiscal repetida ou fora de ordem.' => ['SYNC_NSU_ORDER', 'NSU'],
        'Identificador de sequência inválido.' => ['SYNC_NSU_INVALID', 'NSU'],
        'Identificador de sequência fora do intervalo permitido.' => ['SYNC_NSU_RANGE', 'NSU'],
        'A NFS-e distribuída não corresponde à chave ou ao ambiente consultado.' => ['SYNC_NOTE_MISMATCH', 'ChaveAcesso_tpAmb'],
        'O tipo de evento distribuído difere do seu XML.' => ['SYNC_EVENT_TYPE', 'TipoEvento'],
        'Um documento fiscal conhecido foi classificado incorretamente no lote.' => ['SYNC_DOCUMENT_KIND', 'TipoDocumento'],
        'O lote retornou tipo de documento não reconhecido.' => ['SYNC_DOCUMENT_KIND', 'TipoDocumento'],
        'O cursor retornado ultrapassa os documentos conferidos.' => ['SYNC_CURSOR_GAP', 'NSU'],
        'Uma consulta vazia não pode avançar a sequência fiscal.' => ['SYNC_EMPTY_CURSOR', 'NSU'],
        'O XML contém identificação duplicada do participante.' => ['SYNC_PARTICIPANT_DUPLICATE', 'CNPJ_CPF'],
        'O documento nacional contém CPF/CNPJ inválido.' => ['SYNC_PARTICIPANT_TAX_ID', 'CNPJ_CPF'],
        'A identificação do prestador não corresponde à DPS distribuída.' => ['SYNC_PROVIDER_DPS', 'prest_Id'],
        'A identificação do emitente não corresponde ao prestador da nota.' => ['SYNC_ISSUER_PROVIDER', 'emit_prest'],
        'O valor dos serviços da nota está inválido.' => ['SYNC_SERVICE_AMOUNT', 'valores.vServPrest.vServ'],
        'Informe um valor decimal válido.' => ['SYNC_DECIMAL_TYPE', 'valores.vServPrest.vServ'],
        'Formato monetário inválido.' => ['SYNC_DECIMAL_FORMAT', 'valores.vServPrest.vServ'],
        'Informe até 12 dígitos inteiros, sem notação científica.' => ['SYNC_DECIMAL_RANGE', 'valores.vServPrest.vServ'],
        'Há casas decimais excedentes; revise o valor sem arredondamento automático.' => ['SYNC_DECIMAL_SCALE', 'valores.vServPrest.vServ'],
        'A competência da nota está inválida.' => ['SYNC_COMPETENCE', 'DPS.infDPS.dCompet'],
        'A distribuição nacional retornou um lote inválido.' => ['SYNC_BATCH_FORMAT', 'lote'],
        'O limite de consulta retornou cursor inconsistente.' => ['SYNC_THROTTLED_CURSOR', 'NSU'],
        'A distribuição nacional retornou sequência inconsistente.' => ['SYNC_BATCH_SEQUENCE', 'NSU'],
    ];
    private array $context;

    public function __construct(public readonly string $stage, \Throwable $previous, array $context = [])
    {
        $messages = [
            'certificate' => 'Não foi possível utilizar o certificado A1 desta empresa na consulta nacional. Confira a disponibilidade e a autorização do certificado.',
            'request' => 'Não foi possível concluir a comunicação com o ADN. Consulte os logs da consulta.',
            'batch_validation' => 'O lote devolvido pelo ADN não passou na conferência de sequência. Consulte os logs antes de repetir.',
            'document_validation' => 'Um documento do lote não pôde ser conferido. Consulte os logs; nenhum documento nem NSU desse lote foi descartado.',
            'persistence' => 'Não foi possível confirmar a gravação do lote. Verifique o acesso ao banco e consulte os logs.',
        ];
        $known = in_array($stage, ['batch_validation', 'document_validation'], true)
            ? (self::REASONS[$previous->getMessage()] ?? null) : null;
        $reason = $known[0] ?? 'SYNC_' . strtoupper(isset($messages[$stage]) ? $stage : 'INTERNAL');
        $detail = $known ? $previous->getMessage() : 'A causa interna não corresponde a uma validação catalogada.';
        if ($previous instanceof NoteStatusException) { $context['document_status_code'] = $previous->statusCode; }
        $this->context = OperationalLog::sanitize([
            'stage' => isset($messages[$stage]) ? $stage : 'background',
            'exception_class' => get_class($previous), 'reason' => $reason,
            'error_codes' => [$reason], 'errors' => [['code' => $reason, 'message' => $detail]],
            'field_names' => $known ? [$known[1]] : [], 'operation_status' => 'failed',
        ] + array_intersect_key($context, array_flip(['batch_item_index', 'batch_items', 'distribution_nsu', 'document_type', 'document_xml_sha256', 'document_status_code'])));
        $message = $known ? 'A conferência do lote foi interrompida. ' . $detail . ' Código: ' . $reason . '.'
            : ($messages[$stage] ?? 'Não foi possível concluir a consulta nacional.');
        parent::__construct($message . ' O cursor confirmado e o acervo anterior foram preservados.', 0, $previous);
    }

    public function diagnostics(): array { return $this->context; }
}
