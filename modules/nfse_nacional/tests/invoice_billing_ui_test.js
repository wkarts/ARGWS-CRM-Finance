'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
const fixture=String.raw`
define('BASEPATH',__DIR__);require $argv[1].'/autoload.php';function nfse_nacional_can($c){return true;}
$recipient_company_scope=str_repeat('a',64);$recipient_options_url='https://crm.example.test/admin/nfse_nacional/invoice_recipient_options';$invoice_automation=['created'=>['mode'=>'all'],'paid'=>['mode'=>'all']];
echo '<form id="invoice-form" method="post" action="https://crm.example.test/admin/invoices/invoice"><div class="f_client_id"><select id="clientid" name="clientid"><option value="7" selected>Cliente</option><option value="8">Outro</option></select></div><select name="allowed_payment_modes[]" multiple><option value="asaas" selected>PIX/Boleto</option><option value="9">NFS-e</option></select><select name="discount_type"><option value=""></option><option value="after_tax"></option></select><input name="discount_percent" value="0"><input name="adjustment" value="0"><input name="cancel_overdue_reminders" type="checkbox"></form>';
require $argv[1].'/views/invoice_recipient_field.php';`;
(async()=>{
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
const dom=new JSDOM(html,{url:'https://crm.example.test/admin/invoices/invoice',runScripts:'outside-only'}),w=dom.window,d=w.document;let checks=0;
function check(ok,msg){if(!ok)throw Error(msg);checks++;}
w.fetch=async u=>({ok:true,json:async()=>({ok:true,data:{client_id:new URL(u).searchParams.get('client_id'),invoice_id:0,company_scope:'a'.repeat(64),selection:'',automation_trigger:'disabled',fiscal_only_mode_id:9,default_payment_mode:new URL(u).searchParams.get('client_id')==='7'?'9':'asaas',options:[{value:'',label:'Cliente',automation_events:[]}]}})});
w.eval(fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8'));d.dispatchEvent(new w.Event('DOMContentLoaded'));await new Promise(r=>setTimeout(r,35));
const box=d.querySelector('[data-nfse-only]'),modes=d.querySelector('[name="allowed_payment_modes[]"]'),percent=d.querySelector('[name="discount_percent"]'),trigger=d.querySelector('[data-nfse-invoice-trigger]');
check(box.checked&&!box.disabled&&modes.selectedOptions[0].value==='9','customer default selects only fiscal mode');
check(percent.value==='100'&&percent.readOnly&&d.querySelector('[name="discount_type"]').value==='after_tax','native financial discount is visible and locked');
check(d.querySelector('[name="cancel_overdue_reminders"]').checked&&!d.querySelector('[data-nfse-only-hint]').hidden,'fiscal-only hint and no overdue reminders');
check(Array.from(trigger.options).find(o=>o.value==='paid').disabled,'no artificial payment automation');
box.checked=false;box.dispatchEvent(new w.Event('change',{bubbles:true}));
check(percent.value==='0'&&!percent.readOnly,'turning off restores original financial fields');
Array.from(modes.options).forEach(o=>o.selected=o.value==='asaas');modes.dispatchEvent(new w.Event('change',{bubbles:true}));
box.checked=true;box.dispatchEvent(new w.Event('change',{bubbles:true}));check(modes.selectedOptions.length===1&&modes.value==='9','checkbox excludes online collection');
box.checked=false;box.dispatchEvent(new w.Event('change',{bubbles:true}));check(modes.value==='asaas','unchecking restores previous mode');
const client=d.querySelector('#clientid');client.value='8';client.dispatchEvent(new w.Event('change',{bubbles:true}));await new Promise(r=>setTimeout(r,35));
check(!box.checked&&modes.value==='asaas'&&percent.value==='0','changing client applies its own payment preference');
check(new w.FormData(d.querySelector('form')).get('nfse_nacional_only')==='0','inactive checkbox sends explicit no-financial-only value');
dom.window.close();console.log(`OK: ${checks} verificações da interface Somente NFS-e e preferência por cliente.`);
})().catch(e=>{console.error(e);process.exit(1);});
