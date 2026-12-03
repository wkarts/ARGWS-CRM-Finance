<?php
declare(strict_types=1);
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
$mode=9;function get_option($key){return $key===NfseNacional\InvoiceBilling::OPTION?$GLOBALS['mode']:'';}
function nfse_nacional_scope(){return str_repeat('a',64);}function nfse_nacional_client_allowed($id){return $id===7;}function nfse_nacional_invoice_allowed($id){return $id===41;}
function nfse_nacional_invoice_recipient_can_write($update){return $GLOBALS['canWrite']??true;}function nfse_nacional_invoice_recipient_id($id){return (int)$id;}
function db_prefix(){return 'test_';}
$ci=(object)['db'=>new class{
 public array $conditions=[];public bool $hasReceipt=false,$hasDocument=false;public array $invoice=[];public int $writes=0;
 function where($k,$v){$this->conditions[$k]=$v;return $this;}function limit(...$v){return $this;}
 function get($table){$this->conditions=[]; $row=match($table){'test_payment_modes'=>['id'=>9,'active'=>1,'name'=>NfseNacional\InvoiceBilling::NAME],'test_invoices'=>$this->invoice,'test_invoicepaymentrecords'=>$this->hasReceipt?['id'=>1]:[],'test_nfse_nacional_documents'=>$this->hasDocument?['id'=>2]:[],'test_nfse_nacional_profiles'=>['profile_json'=>'{"default_payment_mode":"9"}'],default=>[]};return new class($row){function __construct(private array $row){}function row_array(){return $this->row;}};}
 function __call($name,$args){$this->writes++;throw new RuntimeException('Unexpected write: '.$name);}
}];function &get_instance(){return $GLOBALS['ci'];}
require dirname(__DIR__).'/helpers/nfse_nacional_billing_helper.php';
use NfseNacional\InvoiceBilling as B;use NfseNacional\AutomationPolicy as A;
$count=0;function check($ok,$label){if(!$ok){throw new RuntimeException($label);} $GLOBALS['count']++;}
function refuses($fn,$label){try{$fn();}catch(RuntimeException|InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException($label);}
$normal=['clientid'=>7,'allowed_payment_modes'=>['asaas'],'subtotal'=>'238.00','total'=>'238.00','discount_total'=>'0.00','discount_percent'=>'0','discount_type'=>'','adjustment'=>'0'];
check(nfse_nacional_billing_before_added($normal)===$normal,'ordinary invoice must be unchanged');
$f=$normal;$f['nfse_nacional_only']='1';$f=nfse_nacional_billing_before_added($f);
check($f['total']==='0.00'&&$f['subtotal']==='238.00'&&$f['discount_total']==='238.00'&&$f['discount_percent']==='100','financial balance zero and service subtotal retained');
check($f['allowed_payment_modes']===['9']&&!isset($f['nfse_nacional_only'])&&$f['cancel_overdue_reminders']===1,'only fiscal mode and reminder suppression, no module column leaked');
check(B::fiscalValues((object)$f)===['service_amount'=>'238.00','unconditional_discount'=>'0.00','conditional_discount'=>'0.00'],'finance allowance never becomes DPS discount');
$tax=$normal;$tax['total']='245.14';$tax['allowed_payment_modes']=serialize(['9']);$tax=nfse_nacional_billing_before_added(['data'=>$tax]);
check($tax['data']['total']==='0.00'&&$tax['data']['discount_total']==='245.14'&&B::modes($tax['data']['allowed_payment_modes'])===['9'],'native serialized payload including taxes stays zero');
check(B::fiscalValues((object)$tax['data'])['service_amount']==='238.00','tax-adjusted financial total does not inflate fiscal services');
$partial=$normal;$partial['allowed_payment_modes']=['9','asaas'];refuses(fn()=>nfse_nacional_billing_before_added($partial),'mixed collection mode must be rejected');
$api=$normal;unset($api['allowed_payment_modes']);$api=nfse_nacional_billing_before_added($api);check(B::isFiscalOnly($api)&&$api['total']==='0.00','missing API mode uses explicit customer preference');
$empty=$normal;$empty['allowed_payment_modes']=serialize([]);$empty=nfse_nacional_billing_before_added($empty);check(B::isFiscalOnly($empty),'native serialization of missing API modes still uses customer preference');
$paid=(object)($f+['status'=>2]);check(!A::eligible(['mode'=>'all','trigger'=>'paid'],$paid,true,'paid'),'zero balance is not a payment automation event');
check(A::eligible(['mode'=>'all','trigger'=>'created'],$paid,true,'created'),'created automation can handle fiscal-only invoice');
$bad=$f;$bad['total']='238';refuses(fn()=>B::fiscalValues((object)$bad),'DPS guard refuses a nonzero fiscal-only invoice');
$bad=$f;$bad['discount_percent']='99';refuses(fn()=>B::fiscalValues((object)$bad),'DPS guard refuses malformed allowance');
$ci->db->invoice=$normal+['id'=>41];$ci->db->hasReceipt=true;refuses(fn()=>nfse_nacional_billing_before_updated($f,41),'paid invoices cannot be converted');
$ci->db->hasReceipt=false;$ci->db->hasDocument=true;refuses(fn()=>nfse_nacional_billing_before_updated($f,41),'invoices with fiscal history cannot be converted');
$ci->db->hasDocument=false;$GLOBALS['canWrite']=false;refuses(fn()=>nfse_nacional_billing_before_added($f),'native/fiscal write permission required');$GLOBALS['canWrite']=true;
$mode=0;refuses(fn()=>nfse_nacional_billing_before_added($normal+['nfse_nacional_only'=>'1']),'missing installation fails before save');
check($ci->db->writes===0,'hooks never create receipts, charges, documents or alter existing rows');
echo "OK: $count verificações de Somente NFS-e, desconto financeiro, API, serialização, permissões e bloqueios.\n";
