<?php

defined('BASEPATH') or exit('No direct script access allowed');

function nfse_nacional_settings_url()
{
    return admin_url('settings?group=nfse_nacional');
}

/** The native Settings controller keeps its own access boundary. */
function nfse_nacional_settings_allowed()
{
    return nfse_nacional_can('settings')
        && ((function_exists('is_admin') && is_admin()) || nfse_nacional_native_can('settings', 'view'));
}

/** Keep old navigation links working without replaying submitted settings. */
function nfse_nacional_redirect_legacy_settings()
{
    $ci = &get_instance();
    if (!isset($ci->input, $ci->uri) || $ci->input->get('group') !== 'settings_group'
        || preg_match('~(?:^|/)admin/settings/?$~', (string) $ci->uri->uri_string()) !== 1
        || !in_array(strtoupper((string) $ci->input->method()), ['GET', 'HEAD'], true)
        || !nfse_nacional_settings_allowed()) {
        return false;
    }
    redirect(nfse_nacional_settings_url(), 'location', 302);
    return true;
}

/** Register inside Setup > Settings; never create a configuration submenu in operations. */
function nfse_nacional_register_settings()
{
    if (!nfse_nacional_settings_allowed()) { return false; }
    $ci = &get_instance();
    $tab = [
        'slug' => 'nfse_nacional', 'name' => 'NFS-e Nacional',
        // Modern Perfex derives the group from the view basename. Keep it equal
        // to the public slug so the native menu and module assets use one URL.
        'view' => 'nfse_nacional/nfse_nacional', 'position' => 1,
        'icon' => 'fa-solid fa-file-invoice',
    ];
    if (isset($ci->app) && method_exists($ci->app, 'add_settings_section') && is_callable([$ci->app, 'add_settings_section'])) {
        $ci->app->add_settings_section('documentos_fiscais', [
            'slug' => 'documentos_fiscais', 'name' => 'Documentos Fiscais',
            'title' => 'Documentos Fiscais', 'position' => 65, 'children' => [$tab],
        ]);
        return true;
    }
    // Public module API before the settings sections introduced in Perfex 3.2.
    if (isset($ci->app_tabs) && method_exists($ci->app_tabs, 'add_settings_tab') && is_callable([$ci->app_tabs, 'add_settings_tab'])) {
        $tab['position'] = 65;
        $ci->app_tabs->add_settings_tab('nfse_nacional', $tab);
        return true;
    }
    if (function_exists('log_message')) { log_message('error', 'NFS-e Nacional: API nativa de seções de Configurações indisponível.'); }
    return false;
}

/** Administrative preview hook. The hook payload supplies only an ID, never trusted fiscal data. */
function nfse_nacional_preview_invoice_id($invoice = null)
{
    if (!is_object($invoice) || !isset($invoice->id)
        || filter_var($invoice->id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        return 0;
    }
    $invoiceId = (int) $invoice->id;
    try {
        if (!nfse_nacional_can('view')) { return 0; }
        nfse_nacional_scope();
        return nfse_nacional_invoice_allowed($invoiceId) ? $invoiceId : 0;
    } catch (Throwable $error) { return 0; }
}

/** Native invoice More menu; also supports themes lacking the final preview hook. */
function nfse_nacional_render_invoice_shortcut($invoice = null)
{
    $invoiceId = nfse_nacional_preview_invoice_id($invoice);
    if (!$invoiceId) { return; }
    $url = htmlspecialchars(admin_url('nfse_nacional/invoice_context/' . $invoiceId), ENT_QUOTES, 'UTF-8');
    echo '<li><a href="#nfse-invoice-panel-' . $invoiceId . '" data-nfse-open-invoice="' . $invoiceId
        . '" data-nfse-context-url="' . $url . '"><i class="fa fa-file-text" aria-hidden="true"></i> NFS-e Nacional</a></li>';
}

/** Display positions follow the native invoice columns; custom fields follow them. */
function nfse_nacional_invoice_position_options(): array
{
    $labels = ['Fatura #', 'Quantia', 'Total Imposto', 'Data', 'Cliente', 'Projeto', 'Tags', 'Data de Vencimento', 'Status'];
    if (function_exists('get_custom_fields')) {
        foreach (get_custom_fields('invoice', ['show_on_table' => 1]) as $field) {
            if (isset($field['name']) && count($labels) < 500) { $labels[] = trim(strip_tags((string) $field['name'])); }
        }
    }
    $options = ['last' => 'No final da listagem (padrão)'];
    foreach ($labels as $index => $label) { $options['after:' . $index] = 'Após ' . $label; }
    return $options;
}

/** Append a native action column; existing financial indexes remain unchanged. */
function nfse_nacional_invoice_table_columns($columns)
{
    if (!is_array($columns) || !nfse_nacional_can('view')) { return $columns; }
    foreach ($columns as $column) {
        if (is_array($column) && isset($column['th_attrs']['data-nfse-invoice-column'])) { return $columns; }
    }
    $position = 'last';
    try { $candidate = nfse_nacional_model()->settings()['invoice_column_position'] ?? 'last';
        if (is_string($candidate) && preg_match('/^(?:last|after:(?:0|[1-9][0-9]{0,2}))$/D', $candidate)) { $position = $candidate; }
    } catch (Throwable $error) { /* Default display does not require settings to be available. */ }
    $columns[] = ['name' => 'NFS-e', 'th_attrs' => ['class' => 'not-export not-sortable nfse-grid-column',
        'data-nfse-invoice-column' => '1', 'data-nfse-column-position' => $position, 'data-orderable' => 'false', 'data-searchable' => 'false']];
    return $columns;
}

/** The row and header hooks always add one cell, including inaccessible rows. */
function nfse_nacional_invoice_table_row($row, $invoiceRow)
{
    if (!is_array($row) || !nfse_nacional_can('view')) { return $row; }
    foreach ($row as $html) {
        if (is_string($html) && str_contains($html, 'data-nfse-grid-cell=')) { return $row; }
    }
    $blank = '<span data-nfse-grid-cell="1"></span>';
    if (!is_array($invoiceRow) || !isset($invoiceRow['id'])
        || filter_var($invoiceRow['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        $row[] = $blank; return $row;
    }
    $invoiceId = (int) $invoiceRow['id'];
    try {
        nfse_nacional_scope();
        if (!nfse_nacional_invoice_allowed($invoiceId)) { $row[] = $blank; return $row; }
    } catch (Throwable $error) { $row[] = $blank; return $row; }

    $canEmit = nfse_nacional_can('create') && nfse_nacional_can('transmit')
        && !in_array((int) ($invoiceRow['status'] ?? 0), [5, 6], true);
    $document = null;
    try { $document = nfse_nacional_model()->invoiceGridDocument($invoiceId); }
    catch (Throwable $error) { /* The context action remains available if fiscal metadata cannot be read. */ }
    $official = is_array($document) && (int) ($document['id'] ?? 0) > 0
        && (int) ($document['invoice_id'] ?? 0) === $invoiceId
        && in_array((string) ($document['status'] ?? ''), ['authorized', 'cancelled'], true)
        && !empty($document['access_key']);
    $linked = is_array($document) && (int) ($document['id'] ?? 0) > 0 && (int) ($document['invoice_id'] ?? 0) === $invoiceId;
    $label = $linked || !$canEmit ? 'Consultar NFS-e' : 'Emitir NFS-e';
    $escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $icon = static function (string $url, string $label, string $symbol, string $attributes = '') use ($escape): string {
        return '<a class="btn btn-default btn-xs nfse-grid-icon" href="' . $escape($url)
            . '" title="' . $escape($label) . '" aria-label="' . $escape($label) . '" ' . $attributes
            . '><i class="fa ' . $symbol . '" aria-hidden="true"></i></a>';
    };
    $contextUrl = $escape(admin_url('nfse_nacional/invoice_context/' . $invoiceId));
    $html = '<span class="nfse-invoice-grid-actions" data-nfse-grid-cell="1" role="group" aria-label="Ações da NFS-e">';
    $html .= $icon(admin_url('invoices/list_invoices/' . $invoiceId) . '#nfse-invoice-panel-' . $invoiceId, $label, 'fa-file-text',
        'data-nfse-grid-action="' . $invoiceId . '" data-nfse-open-invoice="' . $invoiceId
        . '" data-nfse-context-url="' . $contextUrl . '" aria-haspopup="dialog"');
    if ($official) {
        $id = (int) $document['id'];
        $suffix = $document['status'] === 'cancelled' ? ' — cancelada' : '';
        $html .= $icon(admin_url('nfse_nacional/preview/' . $id), 'Visualizar DANFSe' . $suffix, 'fa-eye', 'target="_blank" rel="noopener noreferrer"');
        $html .= $icon(admin_url('nfse_nacional/download/' . $id . '/pdf'), 'Baixar DANFSe em PDF' . $suffix, 'fa-download');
        $html .= $icon(admin_url('nfse_nacional/print_document/' . $id), 'Imprimir DANFSe' . $suffix, 'fa-print', 'target="_blank" rel="noopener noreferrer"');
    } elseif ($linked && in_array((string) ($document['status'] ?? ''), ['draft', 'ready', 'rejected'], true)) {
        $html .= $icon(admin_url('nfse_nacional/document/' . (int) $document['id']), 'Continuar rascunho da NFS-e', 'fa-pen-to-square', 'data-nfse-continue-draft="1"');
    }
    $row[] = $html . '</span>';
    return $row;
}

/** Native financial AJAX must not execute fiscal context queries or nested fiscal views. */
function nfse_nacional_render_invoice_panel_placeholder($invoice = null)
{
    $invoiceId = nfse_nacional_preview_invoice_id($invoice);
    if (!$invoiceId) { return; }
    $url = htmlspecialchars(admin_url('nfse_nacional/invoice_context/' . $invoiceId), ENT_QUOTES, 'UTF-8');
    echo '<section class="nfse-root nfse-invoice-panel panel_s mtop15" id="nfse-invoice-panel-' . $invoiceId
        . '" data-nfse-invoice-id="' . $invoiceId . '" data-nfse-context-url="' . $url
        . '" data-nfse-invoice-deferred="1" aria-label="NFS-e Nacional"><div class="panel-body">'
        . '<h4 class="no-margin">NFS-e Nacional</h4><p class="help-block" role="status" data-nfse-invoice-loading>'
        . 'Carregando os dados da NFS-e. A fatura permanece disponível.</p>'
        . '<button type="button" class="btn btn-default btn-sm" data-nfse-retry-invoice hidden>'
        . '<i class="fa fa-refresh" aria-hidden="true"></i> Tentar carregar NFS-e</button>'
        . '<noscript>Ative o JavaScript para consultar o painel da NFS-e.</noscript></div></section>';
}

/** Explicit fiscal partial renderer retained for integrations; not called by native invoice AJAX. */
function nfse_nacional_render_invoice_panel($invoice = null)
{
    $level = ob_get_level(); $html = ''; $loader = null; $vars = null;
    ob_start();
    try {
        $invoiceId = nfse_nacional_preview_invoice_id($invoice);
        if (!$invoiceId) { return; }
        $context = nfse_nacional_model()->invoiceContext($invoiceId);
        $current = $context['invoice'] ?? null;
        if (!is_object($current) || (int) ($current->id ?? 0) !== $invoiceId) { throw new RuntimeException('Contexto da fatura inválido.'); }
        $loader = get_instance()->load;
        if (method_exists($loader, 'get_vars')) { $vars = $loader->get_vars(); }
        $html = $loader->view('nfse_nacional/invoice_panel', $context, true);
        if (!is_string($html)) { throw new RuntimeException('O painel fiscal não retornou um conteúdo válido.'); }
    } catch (Throwable $error) {
        if (function_exists('log_message')) { log_message('error', 'NFS-e Nacional: painel da fatura indisponível (' . get_class($error) . ').'); }
        $html = '<div class="alert alert-warning mtop15">Não foi possível carregar os dados da NFS-e. A fatura permanece disponível. Atualize a página; se persistir, confira a instalação do módulo.</div>';
    } finally {
        while (ob_get_level() > $level) { ob_end_clean(); }
        if (is_array($vars) && $loader && method_exists($loader, 'clear_vars') && method_exists($loader, 'vars')) {
            $loader->clear_vars(); $loader->vars($vars);
        }
    }
    echo $html;
}
