<?php
defined('BASEPATH') or exit('No direct script access allowed');

function nfse_nacional_billing_before_added($hook) { return nfse_nacional_billing_before_write($hook,0); }
function nfse_nacional_billing_before_updated($hook,$id=null) {
    return nfse_nacional_billing_before_write($hook,nfse_nacional_invoice_recipient_id($hook['id']??$hook['invoice_id']??$id));
}
function nfse_nacional_billing_before_write($hook,$invoiceId) {
    if (!is_array($hook)) { return $hook; }
    $wrapped=isset($hook['data'])&&is_array($hook['data']); $data=$wrapped?$hook['data']:$hook;
    $flag=$data['nfse_nacional_only']??null; unset($data['nfse_nacional_only'],$hook['nfse_nacional_only']);
    if (!\NfseNacional\InvoiceBilling::modeId()) { if($flag==='1'){throw new RuntimeException('Atualize o módulo antes de usar Somente NFS-e.');} if($wrapped){$hook['data']=$data;}else{$hook=$data;} return $hook; }
    $existing=$invoiceId ? get_instance()->db->where('id',$invoiceId)->get(db_prefix().'invoices')->row_array() : null;
    $hasModes=array_key_exists('allowed_payment_modes',$data);
    if (!$hasModes && $existing) { $data['allowed_payment_modes']=$existing['allowed_payment_modes']; }
    // Native API callers without a mode can use the saved customer preference.
    if ((!$hasModes || ($flag===null && \NfseNacional\InvoiceBilling::modes($data['allowed_payment_modes'])===[])) && !$existing && !empty($data['clientid']) && nfse_nacional_client_allowed((int)$data['clientid'])) {
        $row=get_instance()->db->where('client_id',(int)$data['clientid'])->get(db_prefix().'nfse_nacional_profiles')->row_array();
        $profile=json_decode($row['profile_json']??'{}',true); $default=$profile['default_payment_mode']??'';
        if (is_string($default)&&$default!=='') { $data['allowed_payment_modes']=serialize([$default]); }
    }
    if ($flag!==null && !in_array($flag,['0','1'],true)) { throw new RuntimeException('Opção Somente NFS-e inválida.'); }
    if ($flag==='1' && !\NfseNacional\InvoiceBilling::isFiscalOnly($data)) {
        $data['allowed_payment_modes']=is_array($data['allowed_payment_modes']??null)?[(string)\NfseNacional\InvoiceBilling::modeId()]:serialize([(string)\NfseNacional\InvoiceBilling::modeId()]);
    }
    if (\NfseNacional\InvoiceBilling::isFiscalOnly($data)) {
        $trustedRecurring=false;
        if (!$invoiceId && defined('APPPATH') && !empty($data['is_recurring_from'])) {
            foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,64) as $frame){
                if(strtolower((string)($frame['class']??''))==='cron_model' && realpath((new ReflectionClass($frame['class']))->getFileName())===realpath(APPPATH.'models/Cron_model.php')){
                    $parent=get_instance()->db->where('id',(int)$data['is_recurring_from'])->get(db_prefix().'invoices')->row_array();
                    $trustedRecurring=$parent && (int)$parent['clientid']===(int)($data['clientid']??0) && \NfseNacional\InvoiceBilling::isFiscalOnly($parent); break;
                }
            }
        }
        if ((!$trustedRecurring && !nfse_nacional_invoice_recipient_can_write($invoiceId>0)) || ($invoiceId && !nfse_nacional_invoice_allowed($invoiceId))) { throw new RuntimeException('Sem permissão para usar Somente NFS-e nesta fatura.'); }
        if ($invoiceId && !\NfseNacional\InvoiceBilling::isFiscalOnly($existing??[])) {
            $db=get_instance()->db;
            if ($db->where('invoiceid',$invoiceId)->limit(1)->get(db_prefix().'invoicepaymentrecords')->row_array() || $db->where('invoice_id',$invoiceId)->limit(1)->get(db_prefix().'nfse_nacional_documents')->row_array()) { throw new RuntimeException('Esta fatura já possui recebimento ou documento fiscal. Não é possível convertê-la em Somente NFS-e.'); }
        }
        $row=get_instance()->db->where('id',\NfseNacional\InvoiceBilling::modeId())->get(db_prefix().'payment_modes')->row_array();
        if (!$row || (empty($row['active']) && !\NfseNacional\InvoiceBilling::isFiscalOnly($existing??[]))) { throw new RuntimeException('O modo Somente NFS-e está indisponível. Confira os modos de pagamento.'); }
        $data=\NfseNacional\InvoiceBilling::financeData(array_replace($existing??[],$data));
        // Do not pass native row ID/date/other read-only fields back as update inputs.
        if ($existing) { $data=array_intersect_key($data,array_flip(array_unique(array_merge(array_keys($wrapped?$hook['data']:$hook),['allowed_payment_modes','discount_type','discount_percent','discount_total','adjustment','total','cancel_overdue_reminders'])))); unset($data['nfse_nacional_only']); }
        if (($data['nfse_nacional_automation_trigger']??'')==='paid' || ($data['nfse_nacional_automation_paid']??'')==='enabled') { throw new RuntimeException('Somente NFS-e não possui recebimento. Escolha emissão após criação ou emissão manual.'); }
    }
    if ($wrapped) { $hook['data']=$data; } else { $hook=$data; }
    return $hook;
}
