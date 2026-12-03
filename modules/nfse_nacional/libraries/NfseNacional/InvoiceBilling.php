<?php
declare(strict_types=1);
namespace NfseNacional;

/** Financial-only allowance. It must never become a discount in the DPS. */
final class InvoiceBilling
{
    public const OPTION = 'nfse_nacional_fiscal_only_payment_mode';
    public const NAME = 'NFS-e (sem cobrança)';
    public static function modeId(): int {
        $id=function_exists('get_option')?max(0,(int)get_option(self::OPTION)):0;
        if(!$id||!function_exists('get_instance')||!function_exists('db_prefix')){return 0;}
        static $verified=[];$key=db_prefix().':'.$id;
        if(!array_key_exists($key,$verified)){$ci=&get_instance();$row=$ci->db->where('id',$id)->get(db_prefix().'payment_modes')->row_array();$verified[$key]=$row&&(string)($row['name']??'')===self::NAME?$id:0;}
        return $verified[$key];
    }
    public static function modes($value): array
    {
        if (is_string($value)) {
            if (preg_match('/^a:\d+:/', $value)) { $value = @unserialize($value, ['allowed_classes'=>false]); }
            else { $value = json_decode($value, true); }
        }
        return is_array($value) ? array_values(array_filter(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $value), static fn($v) => $v !== '')) : [];
    }
    public static function isFiscalOnly($invoice): bool
    {
        $data = (array) $invoice; $id = self::modeId();
        return $id > 0 && in_array((string) $id, self::modes($data['allowed_payment_modes'] ?? []), true);
    }
    public static function install(): void
    {
        nfse_nacional_scope(); $ci = &get_instance();
        $id = self::modeId();
        if ($id && $ci->db->where('id',$id)->get(db_prefix().'payment_modes')->row_array()) { return; }
        $rows = $ci->db->where('name',self::NAME)->get(db_prefix().'payment_modes')->result_array();
        if (count($rows)>1) { throw new \RuntimeException('Há modos NFS-e duplicados. Revise os modos de pagamento antes de atualizar.'); }
        $id = (int) ($rows[0]['id'] ?? 0);
        if (!$id) {
            $ci->load->model('payment_modes_model');
            $ci->payment_modes_model->add(['name'=>self::NAME,'description'=>'Documento fiscal sem saldo a cobrar. O valor dos serviços permanece na NFS-e.','active'=>'on','invoices_only'=>'on']);
            // Perfex returns bool in some versions. Resolve the actual native row, never cast success to ID 1.
            $rows=$ci->db->where('name',self::NAME)->get(db_prefix().'payment_modes')->result_array();
            $id=count($rows)===1?(int)$rows[0]['id']:0;
        }
        if ($id<1) { throw new \RuntimeException('Não foi possível cadastrar o modo NFS-e sem cobrança.'); }
        update_option(self::OPTION,(string)$id);
        // Read the persisted value: Perfex may retain the old get_option cache in this request.
        $saved=$ci->db->select('value')->where('name',self::OPTION)->get(db_prefix().'options')->row_array();
        if ((int)($saved['value']??0)!==$id) { throw new \RuntimeException('Não foi possível vincular o modo de pagamento da NFS-e.'); }
    }
    public static function paymentChoices(): array
    {
        $ci=&get_instance(); $choices=[''=>'Usar padrão do CRM'];
        foreach ($ci->db->where('active',1)->where('expenses_only',0)->get(db_prefix().'payment_modes')->result_array() as $row) { $choices[(string)$row['id']] = (string)$row['name']; }
        $ci->load->model('payment_modes_model');
        if (method_exists($ci->payment_modes_model,'get_payment_gateways')) {
            foreach ($ci->payment_modes_model->get_payment_gateways(true) as $row) {
                if (is_array($row) && !empty($row['id']) && !empty($row['name']) && (!isset($row['active']) || $row['active'])) { $choices[(string)$row['id']]=(string)$row['name']; }
            }
        }
        return $choices;
    }
    public static function financeData(array $data): array
    {
        $id=self::modeId(); if (!$id) { throw new \RuntimeException('Atualize o módulo para habilitar Somente NFS-e.'); }
        $modes=self::modes($data['allowed_payment_modes'] ?? []);
        if (count($modes)>1) { throw new \RuntimeException('Somente NFS-e não pode ser combinado com PIX, boleto ou outro modo de pagamento.'); }
        $subtotal=Decimal::minor($data['subtotal'] ?? '0');
        $gross=max($subtotal,Decimal::minor($data['total'] ?? '0')+Decimal::minor($data['discount_total'] ?? '0')-Decimal::minor($data['adjustment'] ?? '0'));
        if ($subtotal<0 || $gross<0) { throw new \RuntimeException('Confira os valores dos serviços antes de salvar.'); }
        $data['allowed_payment_modes']=is_array($data['allowed_payment_modes'] ?? null) ? [(string)$id] : serialize([(string)$id]);
        $data['discount_type']='after_tax'; $data['discount_percent']='100'; $data['discount_total']=Decimal::fromMinor($gross);
        $data['adjustment']='0.00'; $data['total']='0.00'; $data['cancel_overdue_reminders']=1;
        return $data;
    }
    public static function fiscalValues(object $invoice): array
    {
        if (self::isFiscalOnly($invoice)) {
            if (count(self::modes($invoice->allowed_payment_modes))!==1 || Decimal::minor($invoice->total)!==0 || Decimal::normalize($invoice->discount_percent ?? '0')!=='100.00' || ($invoice->discount_type ?? '')!=='after_tax') {
                throw new \RuntimeException('A fatura Somente NFS-e precisa estar com desconto financeiro de 100% e saldo zero. Revise a fatura.');
            }
            return ['service_amount'=>Decimal::normalize($invoice->subtotal),'unconditional_discount'=>'0.00','conditional_discount'=>'0.00'];
        }
        return ['service_amount'=>Decimal::normalize($invoice->subtotal),'unconditional_discount'=>Decimal::normalize($invoice->discount_total ?? '0'),'conditional_discount'=>'0.00'];
    }
}
