<?php
defined('BASEPATH') or exit('No direct script access allowed');

$ibptTable = $nfseArray($ibpt_table ?? []);
$ibptText = static fn($value): string => is_scalar($value) && (string) $value !== '' ? (string) $value : '—';
$ibptDate = static function ($value): string {
    if (!is_string($value) || $value === '') { return '—'; }
    $isDay = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value) === 1;
    $format = $isDay ? '!Y-m-d' : '!Y-m-d\TH:i:s\Z';
    $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));
    if (!$date || $date->format($isDay ? 'Y-m-d' : 'Y-m-d\TH:i:s\Z') !== $value) { return '—'; }
    return $isDay ? $date->format('d/m/Y') : $date->setTimezone(new DateTimeZone('America/Bahia'))->format('d/m/Y H:i:s');
};
$ibptClasses = ['current' => 'label-success', 'expired' => 'label-warning', 'future' => 'label-info',
    'missing' => 'label-default', 'invalid' => 'label-warning', 'mixed' => 'label-warning'];
$ibptStatus = is_string($ibptTable['status'] ?? null) && isset($ibptClasses[$ibptTable['status']]) ? $ibptTable['status'] : 'missing';
$ibptUf = is_string($ibptTable['uf'] ?? null) && preg_match('/\A[A-Z]{2}\z/D', $ibptTable['uf']) ? $ibptTable['uf'] : '';
$ibptCanRefresh = $ibptUf !== '' && !empty($ibptTable['can_refresh']);
$ibptMessage = is_string($ibptTable['message'] ?? null) ? $ibptTable['message'] : 'Salve a UF do emitente para consultar a tabela.';
$ibptFields = ['acquisition_label' => 'Obtenção', 'key' => 'Chave da fonte', 'source' => 'Fonte', 'fetched_at' => 'Última atualização',
    'last_attempt_at' => 'Última tentativa de atualização', 'next_auto_check_at' => 'Renovação no próximo uso a partir de',
    'service_count' => 'Serviços por NBS disponíveis', 'key_origin_label' => 'Cadastro da chave IBPT'];
$ibptDates = ['valid_from', 'valid_to', 'fetched_at', 'last_attempt_at', 'next_auto_check_at'];
?>
<section class="nfse-resource-panel" aria-labelledby="nfse-ibpt-table-title" data-nfse-ibpt-manager
    data-nfse-ibpt-uf="<?php echo $e($ibptUf); ?>"
    data-nfse-ibpt-provider-state="<?php echo $e($provider['state'] ?? ''); ?>"
    data-nfse-ibpt-provider-municipality="<?php echo $e($provider['municipality_code'] ?? ''); ?>"
    data-nfse-ibpt-allow-older="<?php echo (string) ($settings['ibpt_allow_older_table'] ?? '0') === '1' ? '1' : '0'; ?>"
    data-nfse-ibpt-can-refresh="<?php echo $ibptCanRefresh ? '1' : '0'; ?>"
    data-nfse-ibpt-next-manual-at="<?php echo $e(is_string($ibptTable['next_manual_at'] ?? null) ? $ibptTable['next_manual_at'] : ''); ?>">
    <div class="nfse-resource-heading">
        <h4 id="nfse-ibpt-table-title">IBPT do emitente</h4>
        <button type="button" class="btn btn-default btn-sm" data-nfse-ibpt-refresh
            data-nfse-ibpt-refresh-url="<?php echo $e(admin_url('nfse_nacional/ibpt_refresh')); ?>"
            aria-controls="nfse-ibpt-update-feedback"<?php echo $ibptCanRefresh ? '' : ' disabled'; ?>>Atualizar tabela</button>
    </div>
    <div class="nfse-resource-summary">
        <dl><dt>UF</dt><dd data-nfse-ibpt-table-field="uf"><?php echo $e($ibptText($ibptUf)); ?></dd></dl>
        <dl><dt>Versão</dt><dd data-nfse-ibpt-table-field="version"><?php echo $e($ibptText($ibptTable['version'] ?? null)); ?></dd></dl>
        <dl><dt>Vigência</dt><dd><span data-nfse-ibpt-table-field="valid_from"><?php echo $e($ibptDate($ibptTable['valid_from'] ?? null)); ?></span> a <span data-nfse-ibpt-table-field="valid_to"><?php echo $e($ibptDate($ibptTable['valid_to'] ?? null)); ?></span></dd></dl>
        <dl><dt>Situação</dt><dd><span class="label <?php echo $ibptClasses[$ibptStatus]; ?>" data-nfse-ibpt-table-status><?php echo $e($ibptText($ibptTable['status_label'] ?? 'Ainda não obtida')); ?></span></dd></dl>
    </div>
    <p class="nfse-resource-note">Download por UF e renovação automática no uso, conforme as opções salvas.</p>
    <div class="alert alert-warning" role="status" data-nfse-ibpt-unsaved hidden>Salve as alterações da UF, município ou permissão de versões anteriores antes de atualizar/importar a tabela.</div>
    <p class="help-block" data-nfse-ibpt-manual-wait<?php echo $ibptCanRefresh ? ' hidden' : ''; ?>><?php echo $e($ibptUf === '' ? 'Confira e salve a UF do emitente na guia Emitente.' : 'Aguarde o intervalo entre atualizações antes de tentar novamente.'); ?></p>
    <div id="nfse-ibpt-update-feedback" class="alert" role="status" aria-live="polite" data-nfse-ibpt-update-feedback hidden></div>
    <details class="nfse-resource-details">
        <summary>Detalhes da tabela e atualização</summary>
        <div class="nfse-resource-metadata">
        <?php foreach ($ibptFields as $ibptField => $ibptLabel):
            $ibptValue = $ibptTable[$ibptField] ?? null;
            $ibptDisplay = in_array($ibptField, $ibptDates, true) ? $ibptDate($ibptValue) : $ibptText($ibptValue);
            if ($ibptField === 'next_auto_check_at' && $ibptDisplay === '—') { $ibptDisplay = !empty($ibptTable['auto_refresh_paused']) ? 'Suspensa para preservar a tabela anterior selecionada' : 'Na próxima emissão com IBPT, se necessário'; }
        ?>
        <dl><dt><?php echo $e($ibptLabel); ?></dt><dd class="nfse-preserve-text" data-nfse-ibpt-table-field="<?php echo $e($ibptField); ?>"><?php echo $e($ibptDisplay); ?></dd></dl>
        <?php endforeach; ?>
        </div>
        <p class="help-block" data-nfse-ibpt-table-message><?php echo $e($ibptMessage); ?></p>
        <p class="help-block" data-nfse-ibpt-auto-policy><?php echo $e((string) ($ibptTable['auto_policy'] ?? '')); ?></p>
        <p class="help-block">A tabela vigente é reutilizada nas emissões. Se ausente ou vencida, a renovação ocorre ao preparar ou salvar um rascunho com IBPT. Em caso de falha, a próxima tentativa ocorre no uso após uma hora. Abrir esta guia não inicia download.</p>
        <p class="help-block">UF do cadastro salvo do emitente. Horários de Brasília; a vigência é a declarada pela fonte. Tabela vencida permanece disponível sob responsabilidade do emitente.</p>
    </details>
    <details class="nfse-resource-details">
        <summary>Opções e importação CSV</summary>
        <?php $nfseCheckbox('settings[ibpt_show_expired_warning]', 'Avisar sobre IBPT vencida na tela Documentos', (string) ($settings['ibpt_show_expired_warning'] ?? '1') === '1'); ?>
        <p class="help-block">Controla somente o aviso; não altera cálculo, validação ou transmissão.</p>
        <?php $nfseCheckbox('settings[ibpt_allow_older_table]', 'Permitir versão anterior da tabela (API ou CSV)', (string) ($settings['ibpt_allow_older_table'] ?? '0') === '1', ['data-nfse-ibpt-allow-older-toggle' => true]); ?>
        <p class="help-block">Salve antes de atualizar ou importar. Uma versão anterior escolhida fica protegida contra substituição automática até a próxima atualização manual.</p>
    <div class="nfse-resource-import">
    <div class="form-group">
        <label for="nfse-ibpt-file">Arquivo da tabela IBPT (.csv)</label>
        <input type="file" id="nfse-ibpt-file" class="form-control" accept=".csv,text/csv" data-nfse-ibpt-file
            aria-describedby="nfse-ibpt-file-help nfse-ibpt-file-message"<?php echo $ibptUf === '' ? ' disabled' : ''; ?>>
        <p class="help-block" id="nfse-ibpt-file-help">Até 8 MB. UF conferida no conteúdo ou no nome original. Tabelas vencidas válidas podem ser importadas sob responsabilidade do emitente.</p>
        <p id="nfse-ibpt-file-message" class="help-block" data-nfse-ibpt-file-message hidden></p>
    </div>
    <div class="form-group">
        <label for="nfse-ibpt-import-key">Chave IBPT (se ausente no CSV)</label>
        <input type="text" id="nfse-ibpt-import-key" class="form-control" maxlength="32" autocomplete="off" spellcheck="false"
            data-nfse-ibpt-import-key aria-describedby="nfse-ibpt-key-help nfse-ibpt-key-message"<?php echo $ibptUf === '' ? ' disabled' : ''; ?>>
        <p id="nfse-ibpt-key-help" class="help-block">Se o arquivo não contiver chave, informe-a aqui. Vinculada à tabela, UF e versão importadas. Se o CSV já tiver chave, o valor deverá ser idêntico.</p>
        <p id="nfse-ibpt-key-message" class="help-block text-danger" data-nfse-ibpt-key-message hidden></p>
    </div>
    </div>
    <button type="button" class="btn btn-default" data-nfse-ibpt-import
        data-nfse-ibpt-import-url="<?php echo $e(admin_url('nfse_nacional/ibpt_import')); ?>"
        aria-controls="nfse-ibpt-update-feedback" disabled>Importar tabela</button>
    </details>
</section>
