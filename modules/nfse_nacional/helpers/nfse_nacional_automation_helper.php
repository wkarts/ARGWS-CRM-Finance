<?php
defined('BASEPATH') or exit('No direct script access allowed');

function nfse_nacional_automation_cron($manually = false)
{
    try {
        // Runs only in the company selected by Perfex/Multiempresa's cron dispatcher.
        nfse_nacional_scope();
        $model = nfse_nacional_model();
        if (!$model->db->table_exists($model->table('automation_jobs'))) { return; }
        (new \NfseNacional\Automation($model))->run();
    } catch (Throwable $error) {
        if (function_exists('log_message')) { log_message('error', 'NFS-e: verifique a configuração e a fila de automação da empresa.'); }
    }
}
function nfse_nacional_automation_created($id)
{
    $state = &nfse_nacional_automation_form_state();
    $depth = nfse_nacional_invoice_recipient_creation_depth();
    $pending = $state[$depth] ?? null;
    unset($state[$depth]);
    if ($pending !== null && !hash_equals($pending['scope'], nfse_nacional_scope())) { return; }
    try {
        $model = nfse_nacional_model();
        $model->inheritRecurringInvoicePreferences((int) $id);
        if (!isset($pending['modes']) && !empty($pending['selected'])) { $pending['modes'] = \NfseNacional\AutomationPolicy::modesForTrigger('created'); }
        if (isset($pending['modes'])) {
            $invoice = $model->invoice((int) $id);
            $model->saveInvoiceAutomationModes((int) $id, (int) $invoice->clientid, $pending['modes']);
        }
    } catch (Throwable $error) {
        if ($pending !== null) { nfse_nacional_invoice_recipient_reject($error, true); }
        if (function_exists('log_message')) { log_message('error', 'NFS-e: preferência da recorrência não foi copiada; emissão automática não agendada.'); }
        return;
    }
    nfse_nacional_automation_enqueue((int) $id, 'created', !empty($pending['selected']));
}

/** Current native Perfex hook: original_invoice + new_invoice_id. Only the native row resolves ancestry. */
function nfse_nacional_automation_recurring_created($payload)
{
    $id = is_array($payload) ? nfse_nacional_invoice_recipient_id($payload['new_invoice_id'] ?? null) : 0;
    if (!$id) { return; }
    try { nfse_nacional_model()->inheritRecurringInvoicePreferences($id); }
    catch (Throwable $error) { if (function_exists('log_message')) { log_message('error', 'NFS-e: revise a preferência fiscal da nova fatura recorrente.'); } return; }
    nfse_nacional_automation_enqueue($id, 'created');
    nfse_nacional_automation_enqueue($id, 'paid');
}

function nfse_nacional_invoice_automation_extract(&$hook, $updating = false)
{
    $wrapped = isset($hook['data']) && is_array($hook['data']);
    $data = $wrapped ? $hook['data'] : $hook;
    $hasTrigger = array_key_exists('nfse_nacional_automation_trigger', $data);
    if (!$hasTrigger && !array_key_exists('nfse_nacional_automation_created', $data) && !array_key_exists('nfse_nacional_automation_paid', $data)) { return null; }
    $trigger = $hasTrigger ? $data['nfse_nacional_automation_trigger'] : null;
    unset($data['nfse_nacional_automation_trigger'], $hook['nfse_nacional_automation_trigger']);
    $modes = [];
    foreach (['created', 'paid'] as $event) {
        $key = 'nfse_nacional_automation_' . $event; $modes[$event] = $data[$key] ?? 'inherit'; unset($data[$key], $hook[$key]);
    }
    if ($wrapped) { $hook['data'] = $data; } else { $hook = $data; }
    $modes = \NfseNacional\AutomationPolicy::invoiceModes($modes);
    if ($hasTrigger) { $modes = \NfseNacional\AutomationPolicy::modesForTrigger($trigger); }
    \NfseNacional\AutomationPolicy::assertExclusive($modes);
    if (!nfse_nacional_can('transmit') || !nfse_nacional_invoice_recipient_can_write($updating)) { throw new RuntimeException('Sem permissão para definir as automações da fatura.'); }
    if (!is_string($data['nfse_nacional_recipient_scope'] ?? null) || !hash_equals(nfse_nacional_scope(), $data['nfse_nacional_recipient_scope'])) { throw new RuntimeException('A empresa da fatura mudou. Reabra o formulário.'); }
    $model = nfse_nacional_model();
    $table = $model->table('invoice_preferences');
    if (!$model->db->table_exists($table) || (method_exists($model->db, 'field_exists') && !$model->db->field_exists('automation_json', $table))) { throw new RuntimeException('Atualize o banco do módulo antes de definir as automações da fatura.'); }
    foreach ($modes as $event => $mode) {
        if ($mode === 'enabled' && \NfseNacional\AutomationPolicy::rule($model->settings(), $event)['mode'] === 'disabled') { throw new RuntimeException('Esta automação está desabilitada nas configurações do módulo.'); }
    }
    if ($hasTrigger && $trigger === 'inherit') {
        $clientId = nfse_nacional_invoice_recipient_id($data['clientid'] ?? null);
        if (!$clientId) { throw new RuntimeException('Selecione o cliente antes de definir a automação da fatura.'); }
        $selection = $data['nfse_nacional_recipient'] ?? '';
        if (!is_string($selection)) { throw new RuntimeException('Tomador inválido.'); }
        $selection = $model->validateInvoiceRecipientSelection($clientId, $selection);
        $events=(new \NfseNacional\Automation($model))->applicableEvents($clientId, $selection);
        if (\NfseNacional\InvoiceBilling::isFiscalOnly($data) && in_array('paid',$events,true)) { throw new RuntimeException('Somente NFS-e não possui recebimento. Escolha após criação ou emissão manual.'); }
        if (count($events) > 1) {
            throw new RuntimeException('As regras do cliente/tomador se sobrepõem. Escolha criação ou pagamento integral nesta fatura.');
        }
    }
    return $modes;
}
function &nfse_nacional_automation_form_state()
{
    static $state = []; return $state;
}
function nfse_nacional_automation_before_added($hook)
{
    if (!is_array($hook)) { return $hook; }
    $state = &nfse_nacional_automation_form_state();
    $depth = nfse_nacional_invoice_recipient_creation_depth(); unset($state[$depth]);
    $modes = nfse_nacional_invoice_automation_extract($hook);
    $wrapped = isset($hook['data']) && is_array($hook['data']);
    $data = $wrapped ? $hook['data'] : $hook;
    $flag = $data['nfse_nacional_automatic'] ?? '0';
    unset($data['nfse_nacional_automatic']);
    if ($wrapped) { $hook['data'] = $data; unset($hook['nfse_nacional_automatic']); } else { $hook = $data; }
    if (!in_array($flag, ['0', '1'], true)) { throw new RuntimeException('Opção de emissão automática inválida.'); }
    if ($flag === '1') {
        if (\NfseNacional\AutomationPolicy::rule(nfse_nacional_model()->settings(), 'created')['mode'] === 'disabled') { throw new RuntimeException('A emissão após criação está desabilitada.'); }
        if (!nfse_nacional_can('transmit') || !nfse_nacional_invoice_recipient_can_write(false)) { throw new RuntimeException('Sem permissão para selecionar a emissão automática.'); }
        if (!is_string($data['nfse_nacional_recipient_scope'] ?? null) || !hash_equals(nfse_nacional_scope(), $data['nfse_nacional_recipient_scope'])) { throw new RuntimeException('A empresa da fatura mudou. Reabra o formulário.'); }
    }
    if ($modes !== null || $flag === '1') {
        $state[$depth] = ['scope' => nfse_nacional_scope(), 'selected' => $flag === '1'];
        if ($modes !== null) { $state[$depth]['modes'] = $modes; }
    }
    return $hook;
}
function nfse_nacional_automation_payment($id)
{
    $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) { return; }
    $row = get_instance()->db->select('invoiceid')->where('id', $id)->get(db_prefix() . 'invoicepaymentrecords')->row_array();
    if ($row) { nfse_nacional_automation_enqueue((int) $row['invoiceid'], 'paid'); }
}
function nfse_nacional_automation_enqueue($invoiceId, $event, $explicit = false)
{
    try { (new \NfseNacional\Automation(nfse_nacional_model()))->enqueue($invoiceId, $event, $explicit); }
    catch (Throwable $error) { if (function_exists('log_message')) { log_message('error', 'NFS-e: não foi possível agendar a fatura. Consulte a automação.'); } }
}
function nfse_nacional_automation_cancel($id)
{
    try { (new \NfseNacional\Automation(nfse_nacional_model()))->cancelInvoice((int) $id); }
    catch (Throwable $error) { /* The worker rechecks deletion/cancellation immediately before issuance. */ }
}

function nfse_nacional_sync_cron($manually = false)
{
    try {
        nfse_nacional_scope(); $model = nfse_nacional_model();
        if (!$model->db->table_exists(db_prefix() . 'nfse_nacional_sync_runs')) { return; }
        $queue = new \NfseNacional\SyncQueue($model);
        $queue->schedule();
        $queue->run();
    } catch (Throwable $error) {
        if (function_exists('log_message')) { log_message('error', 'NFS-e: verifique a fila de sincronização nacional e os logs.'); }
    }
}

/** Native cron resumes only existing pending transmissions, including manual emissions. */
function nfse_nacional_recovery_cron($manually = false)
{
    try { nfse_nacional_scope(); (new \NfseNacional\Recovery(nfse_nacional_model()))->run(); }
    catch (Throwable $error) { if (function_exists('log_message')) { log_message('error', 'NFS-e: consulta automática pendente; confira os documentos.'); } }
}

/** Sends only the saved monthly delegation for the company selected by the native cron. */
function nfse_nacional_monthly_cron($manually = false)
{
    try {
        nfse_nacional_scope(); $model = nfse_nacional_model();
        if (!$model->db->table_exists(db_prefix() . 'nfse_nacional_monthly_closings')) { return; }
        (new \NfseNacional\MonthlyAutomation($model))->run();
    } catch (Throwable $error) {
        if (function_exists('log_message')) { log_message('error', 'NFS-e: revise o fechamento mensal automático e o histórico de envio da empresa.'); }
    }
}

/** Public metadata maintenance. No fiscal POST and no dependency on the selected IBPT UF. */
function nfse_nacional_schema_cron($manually = false)
{
    try {
        nfse_nacional_scope();
        $settings = nfse_nacional_model()->settings();
        if (($settings['schema_auto_update'] ?? '1') !== '1') { return; }
        $manager = \NfseNacional\SchemaManager::current();
        if (\NfseNacional\IntegrationProfile::legacyEmissionAvailable()) { $manager->refresh('1', false, '1.01'); }
        $manager->refresh('2', false, '1.02');
        $manager->refresh('1', false, '1.02');
        if (\NfseNacional\IntegrationProfile::legacyEmissionAvailable() && \NfseNacional\IntegrationProfile::selected($settings, '2') === '1.01') { $manager->refresh('2', false, '1.01'); }
    } catch (Throwable $error) {
        if (function_exists('log_message')) { log_message('error', 'NFS-e: atualização dos esquemas pendente. Confira Configurações, IBPT e esquemas XML.'); }
    }
}

/** Bounded continuation of explicitly prepared accounting packages. */
function nfse_nacional_package_cron($manually = false)
{
    try {
        nfse_nacional_scope(); $model = nfse_nacional_model();
        if (!$model->db->table_exists(db_prefix() . 'nfse_nacional_package_jobs')) { return; }
        (new \NfseNacional\PackageQueue($model))->cron();
    } catch (Throwable $error) {
        if (function_exists('log_message')) { log_message('error', 'NFS-e: confira o processamento dos pacotes mensais em partes.'); }
    }
}
