<?php
defined('BASEPATH') or exit('No direct script access allowed');
if (!nfse_nacional_can('national_view')) { return; }
require __DIR__ . '/_ui_helpers.php';
$document_tab = 'accounting';
$filters = $nfseArray($filters ?? []);
$recipients = array_values($nfseArray($recipients ?? []));
$history = $nfseArray($history ?? []);
$hasReport = is_array($report ?? null);
$report = $nfseArray($report ?? []);
$canSend = !empty($can_send) && nfse_nacional_can('accounting_send');
$environment = in_array((string) ($filters['environment'] ?? ''), ['1', '2'], true) ? (string) $filters['environment'] : '2';
$month = isset($filters['month']) && is_string($filters['month']) && preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $filters['month']) ? $filters['month'] : '';
$direction = in_array((string) ($filters['direction'] ?? ''), ['issued', 'received', 'both'], true) ? (string) $filters['direction'] : 'both';
$format = in_array((string) ($filters['format'] ?? ''), ['xml', 'pdf', 'both'], true) ? (string) $filters['format'] : 'both';
$reportType = is_string($filters['report_type'] ?? null) && isset(\NfseNacional\ClosingReportGroups::TYPES[$filters['report_type']]) ? $filters['report_type'] : 'synthetic';
$reportLabels = \NfseNacional\ClosingReportGroups::TYPES;
$filters['environment'] = $environment;
$environmentLabel = $environment === '1' ? 'Produção' : 'Produção restrita (homologação)';
$directionLabels = ['both' => 'Emitidas e recebidas', 'issued' => 'Somente emitidas', 'received' => 'Somente recebidas'];
$formatLabels = ['both' => 'XML e DANFSe PDF', 'xml' => 'Somente XML', 'pdf' => 'Somente DANFSe PDF'];
$fingerprint = is_string($report['fingerprint'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $report['fingerprint']) ? $report['fingerprint'] : '';
$total = max(0, (int) ($report['total'] ?? 0));
$savedPackage = !empty($report['saved_package']);
$packageReady = $hasReport && $total > 0 && $month !== '' && ($fingerprint !== '' || $savedPackage);
// Qualify the admin controller so MX cannot select the public Package_download controller.
$zipEndpoint = admin_url('nfse_nacional/nfse_nacional/package_download');
$pdfEndpoint = admin_url('nfse_nacional/nfse_nacional/package_report');
$savedDownload = $savedReport = '';
if ($savedPackage && $packageReady && !empty($package_jobs[0]['id']) && nfse_nacional_can('report_export')) {
    $query = 'job_id=' . rawurlencode($package_jobs[0]['id']);
    $savedDownload = $zipEndpoint . (str_contains($zipEndpoint, '?') ? '&' : '?') . $query;
    $savedReport = $pdfEndpoint . (str_contains($pdfEndpoint, '?') ? '&' : '?') . $query;
}
$selectedFilters = ['environment' => $environment, 'month' => $month, 'direction' => $direction, 'format' => $format, 'report_type' => $reportType, 'fingerprint' => $fingerprint];
$hiddenPackageFields = static function () use ($selectedFilters, $e): void {
    foreach ($selectedFilters as $name => $value) { echo '<input type="hidden" name="' . $e($name) . '" value="' . $e($value) . '">'; }
};
$monthLabel = static function ($value): string {
    return is_scalar($value) && preg_match('/^([0-9]{4})-(0[1-9]|1[0-2])$/D', (string) $value, $match) ? $match[2] . '/' . $match[1] : '—';
};
$historyDate = static function ($value) use ($nfseDate): string {
    if (!is_scalar($value) || trim((string) $value) === '') { return '—'; }
    try { $value = (new DateTimeImmutable((string) $value))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'); }
    catch (Throwable $error) { return '—'; }
    return $nfseDate($value, true);
};
$historyLabels = ['pending' => 'Pendente', 'sending' => 'Enviando', 'sent' => 'Aceito pelo servidor de e-mail', 'failed' => 'Falha no envio', 'uncertain' => 'Envio em verificação'];
$historyClasses = ['pending' => 'label-default', 'sending' => 'label-info', 'sent' => 'label-success', 'failed' => 'label-danger', 'uncertain' => 'label-warning'];
$confirmation = 'Enviar os arquivos fiscais da competência ' . $monthLabel($month) . ', ambiente ' . $environmentLabel . ', com relatório ' . mb_strtolower($reportLabels[$reportType]) . ', aos destinatários selecionados?';
init_head();
?>
<div id="wrapper"><div class="content nfse-root nfse-documents-page"<?php echo $nfseCsrfAttributes(); ?>>
<div class="row"><div class="col-md-12">
    <h4 class="no-mtop">Documentos</h4>
    <p class="text-muted mbot20">Prepare o pacote mensal de NFS-e para a contabilidade.</p>
    <?php require __DIR__ . '/_document_tabs.php'; ?>
    <div class="nfse-feedback" role="status" aria-live="polite" hidden></div>
    <?php if (!empty($page_error)): ?><div class="alert alert-warning"><?php echo $e($page_error); ?></div><?php endif; ?>
    <div class="panel_s"><div class="panel-body">
        <h5 class="no-mtop">Selecionar documentos</h5>
        <form action="<?php echo $e(admin_url('nfse_nacional/accounting')); ?>" method="get" aria-label="Seleção do pacote mensal" class="nfse-document-filters">
            <div class="row">
                <div class="col-sm-6 col-md-3"><?php $nfseInput('month', 'Competência', $month, ['type' => 'month', 'required' => true]); ?></div>
                <div class="col-sm-6 col-md-3"><?php $nfseSelect('environment', 'Ambiente', $environment, ['2' => 'Produção restrita (homologação)', '1' => 'Produção']); ?></div>
                <div class="col-sm-6 col-md-3"><?php $nfseSelect('direction', 'Documentos', $direction, $directionLabels); ?></div>
                <div class="col-sm-6 col-md-3"><?php $nfseSelect('format', 'Arquivos do pacote', $format, $formatLabels); ?></div>
            </div>
            <div class="row"><div class="col-sm-6 col-md-4"><?php $nfseSelect('report_type', 'Relatório de fechamento', $reportType, $reportLabels); ?></div>
                <div class="col-sm-6 col-md-8"><p class="help-block small mtop25">Sintético: listagem compacta e resumos. Analítico: acrescenta bases, descontos e detalhamento dos tributos. Os dois modelos agrupam por situação, serviço e retenção e incluem o anexo de retenções quando houver.</p></div></div>
            <div class="text-right"><button type="submit" class="btn btn-default btn-sm"><i class="fa fa-search" aria-hidden="true"></i> Conferir documentos</button></div>
        </form>
        <p class="help-block small mtop10 no-mbot">A competência seleciona os documentos do pacote e não bloqueia lançamentos. Rascunhos não entram no pacote. Todo pacote inclui o relatório de fechamento em PDF, junto aos arquivos selecionados.</p>
        <p class="help-block small no-mbot">O pacote usa os XMLs já arquivados no CRM, inclusive os sincronizados anteriormente. Não consulta o ADN nem inicia sincronização.</p>
    </div></div>

    <?php if (!empty($prepare_available)): ?>
    <div class="panel_s"><div class="panel-body" data-nfse-package
        data-auto-prepare="1"
        data-can-download="<?php echo nfse_nacional_can('report_export') ? '1' : '0'; ?>"
        data-process-url="<?php echo $e(admin_url('nfse_nacional/package_process')); ?>"
        data-progress-url="<?php echo $e(admin_url('nfse_nacional/package_progress')); ?>"
        data-download-url="<?php echo $e($zipEndpoint); ?>"
        data-report-url="<?php echo $e($pdfEndpoint); ?>"
        data-job-id="<?php echo $e($package_jobs[0]['id'] ?? ''); ?>">
        <h5 class="no-mtop">Pacote mensal — <?php echo $e($monthLabel($month)); ?></h5>
        <p class="help-block small">O pacote é preparado uma vez e reaproveitado ao reabrir esta seleção ou reenviar por e-mail, durante sua validade. Use Refazer pacote para atualizar os arquivos e incluir alterações posteriores.</p>
        <?php if ($canSend): ?>
        <?php if ($recipients): ?>
        <?php echo form_open(admin_url('nfse_nacional/package_email'), ['class' => 'nfse-package-email', 'aria-label' => 'Enviar pacote mensal à contabilidade', 'data-confirm' => $confirmation]); ?>
            <?php $hiddenPackageFields(); ?>
            <fieldset><legend class="h5">Selecione os destinatários</legend><div class="row">
                <?php foreach ($recipients as $recipientIndex => $recipient): ?>
                <div class="col-sm-6"><div class="checkbox checkbox-primary">
                    <input type="checkbox" name="recipient_ids[]" id="package-recipient-<?php echo (int) $recipientIndex; ?>" value="<?php echo $e($recipient['id']); ?>">
                    <label for="package-recipient-<?php echo (int) $recipientIndex; ?>"><?php echo $e($recipient['name']); ?><br><span class="text-muted small"><?php echo $e($recipient['email']); ?></span></label>
                </div></div>
                <?php endforeach; ?>
            </div></fieldset>
            <p class="help-block small">Usa as notas já armazenadas no CRM. <?php if (($package_delivery ?? 'link') === 'link'): ?>O e-mail contém um link para baixar todos os arquivos, válido por <?php echo (int) ($package_link_days ?? 30); ?> dias após a disponibilização.<?php else: ?>O pacote é enviado como anexo; seleções grandes são divididas em e-mails numerados.<?php endif; ?></p>
            <button class="btn btn-primary" type="submit"><i class="fa fa-envelope" aria-hidden="true"></i> <span data-package-send-label>Enviar pacote</span></button>
        <?php echo form_close(); ?>
        <?php else: ?><p class="text-muted">Cadastre os destinatários nas configurações da NFS-e para habilitar o envio.</p><?php endif; ?>
        <?php endif; ?>
        <p class="mtop15 no-mbot" data-package-progress role="status" aria-live="polite"></p>
        <p class="text-warning mtop10" data-package-error hidden></p>
        <div data-package-parts class="mtop10">
            <?php if ($savedDownload !== ''): ?>
            <a class="btn btn-default btn-sm" download data-package-file="zip" href="<?php echo $e($savedDownload); ?>">Baixar pacote</a>
            <span class="text-muted small"><?php echo $total; ?> notas</span>
            <?php endif; ?>
        </div>
        <details class="mtop15"><summary>Preparação manual (opcional)</summary>
            <p class="help-block small mtop10">Use Preparar pacote para retomar a preparação ou Refazer pacote para gerar os arquivos novamente.</p>
            <?php echo form_open(admin_url('nfse_nacional/package_start'), ['class' => 'nfse-package-start']); ?>
                <?php $hiddenPackageFields(); ?>
                <button class="btn btn-default" type="submit">Preparar pacote</button>
                <button class="btn btn-default" type="submit" name="new_package" value="1">Refazer pacote</button>
            <?php echo form_close(); ?>
        </details>
    </div></div>
    <?php endif; ?>

    <?php if ($hasReport || !empty($prepare_available)): ?>
    <div class="panel_s"><div class="panel-body" data-package-summary>
        <h5 class="no-mtop">Conferência do pacote — <?php echo $e($monthLabel($month)); ?></h5>
        <p class="text-muted"><?php if ($nfseEnvironmentText($environment) !== ''): ?><?php echo $e($nfseEnvironmentText($environment)); ?> ·<?php endif; ?> <?php echo $e($directionLabels[$direction]); ?> · <?php echo $e($formatLabels[$format]); ?> · Relatório <?php echo $e(mb_strtolower($reportLabels[$reportType])); ?></p>
        <div class="row">
            <?php foreach (['total' => 'Documentos no pacote', 'issued' => 'Emitidas', 'received' => 'Recebidas', 'cancelled' => 'Canceladas'] as $summaryKey => $summaryLabel): ?>
            <div class="col-xs-6 col-sm-3"><dl class="mbot15"><dt class="text-muted"><?php echo $e($summaryLabel); ?></dt><dd><strong data-package-count="<?php echo $e($summaryKey); ?>"><?php echo $hasReport ? max(0, (int) ($report[$summaryKey] ?? 0)) : '—'; ?></strong></dd></dl></div>
            <?php endforeach; ?>
        </div>
        <p class="text-muted small">Documentos do CRM: <span data-package-count="local"><?php echo $hasReport ? max(0, (int) ($report['local'] ?? 0)) : '—'; ?></span> · Documentos do ambiente nacional: <span data-package-count="national"><?php echo $hasReport ? max(0, (int) ($report['national'] ?? 0)) : '—'; ?></span></p>
        <?php if (!empty($use_resumable)): ?>
        <p class="text-muted small" data-package-summary-status><?php if (!$savedPackage): ?>Conferindo os documentos da seleção.<?php endif; ?></p>
        <div data-package-reports>
            <?php if ($savedDownload !== ''): ?>
            <a class="btn btn-default" download data-package-file="pdf" href="<?php echo $e($savedReport); ?>">Baixar relatório de fechamento</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ((int) ($report['missing_competence'] ?? 0) > 0): ?><div class="alert alert-warning" role="status"><?php echo max(0, (int) $report['missing_competence']); ?> <?php echo (int) $report['missing_competence'] === 1 ? 'documento sem competência registrada não foi incluído' : 'documentos sem competência registrada não foram incluídos'; ?>. Confira os documentos antes de encaminhar à contabilidade.</div><?php endif; ?>
        <?php if ($hasReport && $total === 0): ?><p class="text-muted">Nenhum documento encontrado no histórico disponível para esta competência e estes filtros.</p><?php elseif ($hasReport && !$packageReady): ?><div class="alert alert-warning" role="status">Confira novamente os documentos para preparar o pacote.</div><?php endif; ?>
        <?php if (empty($use_resumable)): ?>
        <?php echo form_open(admin_url('nfse_nacional/accounting_download'), ['class' => 'nfse-accounting-download', 'aria-label' => 'Baixar pacote mensal']); ?>
            <?php $hiddenPackageFields(); ?>
            <button type="submit" class="btn btn-default"<?php echo $packageReady && nfse_nacional_can('report_export') ? '' : ' disabled aria-disabled="true"'; ?>><i class="fa fa-download" aria-hidden="true"></i> Baixar pacote</button>
        <?php echo form_close(); ?>

        <?php endif; ?>
        <?php if ($savedPackage): ?>
        <p class="text-muted small">Para incluir notas posteriores à preparação, use Refazer pacote.</p>
        <?php elseif ($hasReport): ?>
        <div data-package-original-report>
        <?php echo form_open(admin_url('nfse_nacional/accounting_closing'), ['class' => 'nfse-accounting-download mtop10', 'data-download-kind' => 'pdf', 'aria-label' => 'Relatório de fechamento mensal']); ?>
            <?php $hiddenPackageFields(); ?>
            <button type="submit" class="btn btn-default"<?php echo !empty($report['fingerprint']) && nfse_nacional_can('report_export') ? '' : ' disabled aria-disabled="true"'; ?>><i class="fa fa-file-pdf-o" aria-hidden="true"></i> Baixar relatório de fechamento</button>
        <?php echo form_close(); ?>
        </div>
        <?php endif; ?>
        <?php if ($canSend && empty($use_resumable)): ?>
        <hr>
        <h5 class="no-mtop">Enviar à contabilidade</h5>
        <?php if (!$recipients): ?>
        <p class="text-muted">Cadastre os destinatários da contabilidade nas configurações da NFS-e para habilitar o envio.<?php if (nfse_nacional_can('settings')): ?> <a href="<?php echo $e(nfse_nacional_settings_url()); ?>">Abrir configurações da NFS-e</a>.<?php endif; ?></p>
        <?php else: ?>
        <?php echo form_open(admin_url('nfse_nacional/accounting_send'), ['data-nfse-form' => 'accounting-send', 'data-reload' => '1', 'data-confirm' => $confirmation, 'aria-label' => 'Enviar pacote mensal à contabilidade']); ?>
            <?php $hiddenPackageFields(); ?>
            <fieldset>
                <legend class="h5">Selecione os destinatários</legend>
                <div class="row">
                <?php foreach ($recipients as $recipientIndex => $recipient):
                    $recipient = $nfseArray($recipient);
                    $recipientId = isset($recipient['id']) && is_scalar($recipient['id']) ? (string) $recipient['id'] : '';
                    if ($recipientId === '') { continue; }
                    ?>
                    <div class="col-sm-6"><div class="checkbox checkbox-primary">
                        <input type="checkbox" id="nfse-accounting-recipient-<?php echo $recipientIndex; ?>" name="recipient_ids[]" value="<?php echo $e($recipientId); ?>"<?php echo $packageReady ? '' : ' disabled'; ?>>
                        <label for="nfse-accounting-recipient-<?php echo $recipientIndex; ?>"><?php echo $e($recipient['name'] ?? ''); ?><br><span class="text-muted small"><?php echo $e($recipient['email'] ?? ''); ?></span></label>
                    </div></div>
                <?php endforeach; ?>
                </div>
            </fieldset>
            <p class="help-block">O pacote será enviado aos destinatários selecionados acima. Confira a competência, o ambiente e os arquivos antes de confirmar.</p>
            <button type="submit" class="btn btn-primary"<?php echo $packageReady && nfse_nacional_can('report_export') ? '' : ' disabled aria-disabled="true"'; ?>><i class="fa fa-envelope" aria-hidden="true"></i> Enviar pacote</button>
        <?php echo form_close(); ?>
        <?php endif; ?>
        <?php endif; ?>
    </div></div>
    <?php endif; ?>

    <div class="panel_s"><div class="panel-body">
        <h5 class="no-mtop">Histórico de envio</h5>
        <?php if (!$history): ?><p class="text-muted no-mbot">Nenhum envio registrado para esta consulta.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-hover" aria-label="Histórico de envio à contabilidade">
            <thead><tr><th>Competência</th><th>Documentos / arquivos</th><th>Destinatários</th><th>Situação</th><th>Data e hora</th></tr></thead>
            <tbody>
            <?php foreach ($history as $historyItem):
                $historyItem = $nfseArray($historyItem);
                $historyStatus = (string) ($historyItem['status'] ?? '');
                ?>
                <tr>
                    <td><?php echo $e($monthLabel($historyItem['month'] ?? '')); ?></td>
                    <td><?php echo $e($directionLabels[$historyItem['direction'] ?? ''] ?? '—'); ?><div class="small text-muted mtop5"><?php echo $e($formatLabels[$historyItem['format'] ?? ''] ?? '—'); ?><?php if(isset($reportLabels[$historyItem['report_type']??''])): ?> · <?php echo $e($reportLabels[$historyItem['report_type']]); ?><?php endif; ?></div></td>
                    <td style="max-width:320px;overflow-wrap:anywhere"><?php echo $e($historyItem['recipient_label'] ?? ''); ?></td>
                    <td><span class="label <?php echo $e($historyClasses[$historyStatus] ?? 'label-default'); ?>"><?php echo $e($historyLabels[$historyStatus] ?? 'Situação a conferir'); ?></span><?php if (($historyItem['delivery_mode'] ?? '') === 'link'): ?><div class="small text-muted mtop5">Link válido até <?php echo $e($historyDate($historyItem['link_expires_at'] ?? '')); ?></div><?php endif; ?></td>
                    <td class="text-nowrap"><?php echo $e($historyDate($historyItem['sent_at'] ?? $historyItem['created_at'] ?? '')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="help-block no-mbot">A aceitação pelo servidor de e-mail registra o envio, mas não confirma a entrega na caixa do destinatário.</p>
        <?php endif; ?>
    </div></div>
</div></div>
</div></div>
<?php init_tail(); ?>
</body></html>
