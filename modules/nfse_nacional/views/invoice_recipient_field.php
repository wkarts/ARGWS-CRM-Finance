<?php

defined('BASEPATH') or exit('No direct script access allowed');
$nfseRecipientEscape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<template id="nfse-invoice-recipient-template" data-nfse-invoice-form-template data-nfse-options-url="<?php echo $nfseRecipientEscape($recipient_options_url ?? ''); ?>" data-nfse-company-scope="<?php echo $nfseRecipientEscape($recipient_company_scope ?? ''); ?>">
    <div class="form-group" data-nfse-invoice-recipient-field>
        <label for="nfse_nacional_recipient" class="control-label">Tomador da NFS-e</label>
        <select name="nfse_nacional_recipient" id="nfse_nacional_recipient" class="selectpicker" data-width="100%" data-live-search="true" data-nfse-invoice-recipient aria-describedby="nfse-invoice-recipient-status" disabled>
            <option value="">Usar padrão do cliente</option>
        </select>
        <?php if (nfse_nacional_can('transmit') && (($invoice_automation['created']['mode'] ?? 'disabled') !== 'disabled' || ($invoice_automation['paid']['mode'] ?? 'disabled') !== 'disabled')): ?>
        <div data-nfse-invoice-automation-options>
        <label for="nfse_nacional_automation_trigger">Quando emitir a NFS-e</label>
        <select class="form-control" id="nfse_nacional_automation_trigger" name="nfse_nacional_automation_trigger" data-nfse-invoice-trigger data-created-delay="<?php echo (int) ($invoice_automation['created']['delay_minutes'] ?? 30); ?>" data-paid-delay="<?php echo (int) ($invoice_automation['paid']['delay_minutes'] ?? 0); ?>" required disabled>
            <option value="" disabled>Selecione quando emitir</option>
            <option value="inherit">Usar regra do cliente/tomador</option>
            <option value="created"<?php echo ($invoice_automation['created']['mode'] ?? 'disabled') !== 'disabled' ? '' : ' disabled'; ?>>Após criar a fatura</option>
            <option value="paid"<?php echo ($invoice_automation['paid']['mode'] ?? 'disabled') !== 'disabled' ? '' : ' disabled'; ?>>Após pagamento integral</option>
            <option value="disabled">Não emitir automaticamente</option>
        </select>
        <p class="help-block">Escolha um único momento de emissão. A recorrência mantém esta escolha e o tomador nas novas faturas.</p></div>
        <?php endif; ?>
        <div class="checkbox checkbox-primary mtop10">
            <input type="hidden" name="nfse_nacional_only" value="0" data-nfse-only-hidden disabled>
            <input type="checkbox" id="nfse_nacional_only" name="nfse_nacional_only" value="1" data-nfse-only disabled>
            <label for="nfse_nacional_only">Somente NFS-e — sem cobrança</label>
        </div>
        <p class="help-block small" data-nfse-only-hint hidden>Saldo a cobrar zero, com desconto financeiro de 100%. A NFS-e mantém o valor integral dos serviços. Não registra pagamento e não utiliza PIX ou boleto. Para automação, escolha após criação.</p>
        <p class="help-block" data-nfse-automation-summary>Selecione o cliente e tomador para conferir as automações aplicáveis.</p>
        <input type="hidden" name="nfse_nacional_recipient_scope" value="<?php echo $nfseRecipientEscape($recipient_company_scope ?? ''); ?>" data-nfse-invoice-recipient-scope disabled>
        <p class="help-block" id="nfse-invoice-recipient-status" data-nfse-invoice-recipient-status role="status" aria-live="polite">Selecione o cliente para definir quem receberá a NFS-e.</p>
    </div>
</template>
