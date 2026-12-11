<?php
defined('BASEPATH') or exit('No direct script access allowed');
$schemaLabels = ['bundled' => ['Local disponível', 'default'], 'current' => ['Atualizado', 'success'], 'historical' => ['Histórico local', 'default'],
    'pending' => ['Compatibilização pendente', 'warning'], 'failed' => ['Falha ao atualizar', 'warning']];
$schemaCheckedAt = static function ($value): string {
    if (!is_string($value) || $value === '') { return '—'; }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) { return '—'; }
    return $date->setTimezone(new DateTimeZone('America/Bahia'))->format('d/m/Y H:i');
};
?>
<section class="nfse-resource-panel" aria-labelledby="nfse-schema-title">
    <div class="nfse-resource-heading">
        <h4 id="nfse-schema-title">Esquemas XML</h4>
        <?php $nfseCheckbox('settings[schema_auto_update]', 'Atualizar automaticamente a cada 24 h', (string) ($settings['schema_auto_update'] ?? '1') === '1'); ?>
    </div>
    <p class="nfse-resource-note">1.01: somente histórico a partir de 01/01/2027. Horários de Brasília.</p>
    <div class="nfse-resource-table-wrap" role="region" aria-label="Esquemas por ambiente e leiaute" tabindex="0">
    <table class="table nfse-resource-table">
        <thead><tr><th scope="col">Ambiente</th><th scope="col">Leiaute</th><th scope="col">Situação</th><th scope="col">Verificação</th><th scope="col">Ações</th></tr></thead>
        <?php foreach (['1' => ['1', '1.01', 'Produção'], '1-1.02' => ['1', '1.02', 'Produção'], '2-1.01' => ['2', '1.01', 'Homologação'], '2' => ['2', '1.02', 'Homologação']] as $schemaKey => [$schemaEnv, $schemaVersion, $schemaLabel]):
            $schemaState = $nfseArray($schema_status[$schemaKey] ?? []);
            $schemaStatus = is_string($schemaState['state'] ?? null) ? $schemaState['state'] : 'bundled';
            [$schemaStatusLabel, $schemaStatusClass] = $schemaLabels[$schemaStatus] ?? ['Consultar detalhes', 'default'];
            $schemaDetailId = 'nfse-schema-details-' . $schemaEnv . '-' . str_replace('.', '-', $schemaVersion);
            $schemaRetired = $schemaVersion === '1.01' && !\NfseNacional\IntegrationProfile::legacyEmissionAvailable();
            $schemaHistorical = $schemaRetired || ($schemaEnv === '2' && $schemaVersion === '1.01');
        ?>
        <tbody data-nfse-schema>
            <tr>
                <th scope="row"><?php echo $e($schemaLabel); ?></th>
                <td><span data-nfse-schema-field="version"><?php echo $e($schemaState['version'] ?? $schemaVersion); ?></span><?php if ($schemaHistorical): ?><small class="nfse-resource-history">Histórico</small><?php endif; ?></td>
                <td><span class="label label-<?php echo $e($schemaStatusClass); ?>" data-nfse-schema-status><?php echo $e($schemaStatusLabel); ?></span><span class="sr-only" role="status" aria-live="polite" data-nfse-schema-feedback></span></td>
                <td class="nfse-resource-date" data-nfse-schema-field="checked_at"><?php echo $e($schemaCheckedAt($schemaState['checked_at'] ?? null)); ?></td>
                <td><div class="nfse-resource-actions">
                    <button type="button" class="btn btn-default btn-sm" data-nfse-schema-refresh data-nfse-url="<?php echo $e(admin_url('nfse_nacional/schema_refresh/' . $schemaEnv . '/' . $schemaVersion)); ?>" aria-label="<?php echo $e('Atualizar XSDs: ' . $schemaLabel . ' ' . $schemaVersion); ?>"<?php echo $schemaRetired ? ' disabled title="Pacote preservado para histórico"' : ''; ?>>Atualizar</button>
                    <button type="button" class="btn btn-link btn-sm" data-nfse-schema-details aria-expanded="false" aria-controls="<?php echo $e($schemaDetailId); ?>" aria-label="<?php echo $e('Detalhes: ' . $schemaLabel . ' ' . $schemaVersion); ?>">Detalhes</button>
                </div></td>
            </tr>
            <tr id="<?php echo $e($schemaDetailId); ?>" data-nfse-schema-detail-row hidden><td colspan="5">
                <div class="nfse-resource-metadata">
                    <?php foreach (['origin' => 'Origem', 'package' => 'Pacote ativo', 'pending_package' => 'Aguardando compatibilização'] as $field => $label): ?>
                    <dl><dt><?php echo $e($label); ?></dt><dd data-nfse-schema-field="<?php echo $e($field); ?>"><?php echo $e($schemaState[$field] ?? '—'); ?></dd></dl>
                    <?php endforeach; ?>
                </div>
                <p class="nfse-resource-message" data-nfse-schema-field="message"><?php echo $e($schemaState['message'] ?? 'Esquemas incluídos no módulo disponíveis para validação local.'); ?></p>
                <a href="<?php echo $e(\NfseNacional\SchemaManager::page((string) $schemaEnv)); ?>" target="_blank" rel="noopener noreferrer">Documentação oficial</a>
            </td></tr>
        </tbody>
        <?php endforeach; ?>
    </table>
    </div>
    <details class="nfse-resource-details">
        <summary>Como funciona a atualização</summary>
        <p class="help-block">O cron do CRM verifica os pacotes no Portal Nacional. Salve para aplicar a opção automática. Abrir esta guia ou emitir utiliza os arquivos locais.</p>
        <p class="help-block">Cada combinação de ambiente e leiaute mantém seu pacote. Alterações no contrato XML aguardam compatibilização; falhas de download preservam o pacote anterior. A versão dos novos documentos é definida na guia Autenticação API e vale para ambos os ambientes.</p>
    </details>
</section>
