<?php
defined('BASEPATH') or exit('No direct script access allowed');
$diagnostic = is_array($diagnostic ?? null) ? $diagnostic : [];
$diagnosticEntry = \NfseNacional\ApiErrorCatalog::entryFor($diagnostic);
if (!$diagnosticEntry) { return; }
?>
<section class="alert alert-warning nfse-api-diagnostic" role="status" style="overflow-wrap:anywhere">
    <strong><?php echo $e($diagnosticHeading ?? 'Diagnóstico da API'); ?> · <?php echo $e($diagnosticEntry['title']); ?></strong>
    <p class="mtop5"><?php echo $e($diagnosticEntry['action']); ?></p>
    <?php foreach (\NfseNacional\ApiErrorCatalog::suggestions($diagnostic['errors'] ?? []) as $suggestion): ?><p><strong>Sugestão de correção:</strong> <?php echo $e($suggestion); ?></p><?php endforeach; ?>
    <?php foreach (['' => 'Retorno', 'submission' => 'Envio da DPS', 'lookup' => 'Consulta posterior da DPS'] as $diagnosticStage => $diagnosticLabel): ?>
        <?php $diagnosticPart = $diagnosticStage === '' ? $diagnostic : ($diagnostic[$diagnosticStage] ?? []);
        if (!is_array($diagnosticPart) || (!$diagnosticPart && $diagnosticStage !== '')) { continue; }
        if ($diagnosticStage === '' && (!empty($diagnostic['submission']) || !empty($diagnostic['lookup']))) { continue; }
        $diagnosticErrors = is_array($diagnosticPart['errors'] ?? null) ? $diagnosticPart['errors'] : [];
        $diagnosticHttp = (int) ($diagnosticPart['http_status'] ?? 0); ?>
        <p class="mtop5"><strong><?php echo $e($diagnosticLabel); ?>:</strong> <?php echo $diagnosticHttp > 0 ? 'HTTP ' . $diagnosticHttp : 'Sem resposta HTTP conclusiva'; ?></p>
        <?php if ($diagnosticErrors): ?><ul><?php foreach (array_slice($diagnosticErrors, 0, 10) as $diagnosticError): ?>
            <?php if (is_array($diagnosticError) && is_string($diagnosticError['message'] ?? null)): ?><?php $diagnosticCode = is_string($diagnosticError['code'] ?? null) ? $diagnosticError['code'] : ''; ?><li><?php echo $e(($diagnosticCode !== '' && strpos($diagnosticError['message'], $diagnosticCode . ':') !== 0 ? $diagnosticCode . ': ' : '') . $diagnosticError['message']); ?></li><?php endif; ?>
        <?php endforeach; ?></ul><?php endif; ?>
    <?php endforeach; ?>
</section>
