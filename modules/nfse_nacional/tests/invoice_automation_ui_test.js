'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),script=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const fixture=String.raw`
define('BASEPATH',__DIR__);require $argv[1].'/autoload.php';
function nfse_nacional_can($cap){return true;}
$recipient_company_scope=str_repeat('a',64);$recipient_options_url='https://crm.example.test/admin/nfse_nacional/invoice_recipient_options';
$invoice_automation=['created'=>['mode'=>'selected','delay_minutes'=>'30'],'paid'=>['mode'=>'selected','delay_minutes'=>'0']];
 echo '<form id="invoice-form" method="post" action="https://crm.example.test/admin/invoices/invoice/101"><div class="f_client_id"><select id="clientid" name="clientid"><option value="9" selected>Cliente A</option><option value="10">Cliente B</option><option value="11">Legado</option></select></div><button type="submit">Salvar</button></form>';
require $argv[1].'/views/invoice_recipient_field.php';
`;
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
const pause=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 const dom=new JSDOM(html,{url:'https://crm.example.test/admin/invoices/invoice/101',runScripts:'outside-only'}),w=dom.window,d=w.document;let n=0,calls=[];
 function check(ok,label){if(!ok)throw Error(label);n++;}
 w.fetch=async url=>{
  const u=new URL(url),client=u.searchParams.get('client_id');calls.push(u.href);
  return {ok:true,json:async()=>({ok:true,data:{client_id:client,invoice_id:101,company_scope:'a'.repeat(64),selection:client==='9'?'recipient:11':'',
   automation_modes:client==='11'?{created:'enabled',paid:'enabled'}:{created:'inherit',paid:'inherit'},automation_trigger:client==='9'?'paid':(client==='11'?'':'inherit'),
   options:[{value:'',label:'Padrão',automation_summary:'Regra do cliente.',automation_events:client==='9'?['created','paid']:[]},{value:'recipient:11',label:'Tomador A',automation_events:['created'],automation_summary:'Após criação.'}]}})};
 };
 w.eval(script);d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();
 const trigger=d.querySelector('[name="nfse_nacional_automation_trigger"]');
 check(trigger&&!trigger.disabled&&!d.querySelector('[name="nfse_nacional_automation_created"], [name="nfse_nacional_automation_paid"]'),'um único seletor substitui os dois controles');
 check(trigger.value==='paid','a escolha salva após pagamento é restaurada');
 check(d.querySelector('[name="nfse_nacional_recipient"]').value==='recipient:11','tomador específico é restaurado sem usar padrão de outro dependente');
 const data=new w.FormData(d.querySelector('form'));
 check(data.get('nfse_nacional_automation_trigger')==='paid'&&!data.has('nfse_nacional_automation_created')&&!data.has('nfse_nacional_automation_paid'),'POST contém somente o gatilho exclusivo');
 trigger.value='disabled';trigger.dispatchEvent(new w.Event('change',{bubbles:true}));
 check(d.querySelector('[data-nfse-automation-summary]').textContent.includes('desabilitada'),'resumo acompanha desabilitação');
 const client=d.querySelector('#clientid');client.value='10';client.dispatchEvent(new w.Event('change',{bubbles:true}));await pause();
 check(trigger.value==='inherit'&&d.querySelector('[name="nfse_nacional_recipient"]').value==='','troca do cliente não reaproveita tomador ou automação anterior');
 check(calls.length===2&&calls.every(url=>url.includes('invoice_id=101')),'interface consulta apenas opções autorizadas; não cria ou transmite NFS-e');
 check(d.querySelector('[data-nfse-invoice-automation-options]').textContent.includes('recorrência mantém'),'interface informa a herança para novas recorrências');
 client.value='9';client.dispatchEvent(new w.Event('change',{bubbles:true}));await pause();
 const recipient=d.querySelector('[name="nfse_nacional_recipient"]');recipient.value='';recipient.dispatchEvent(new w.Event('change',{bubbles:true}));
 trigger.value='inherit';trigger.dispatchEvent(new w.Event('change',{bubbles:true}));check(!trigger.checkValidity(),'herança de duas regras exige escolha explícita');
 trigger.value='created';trigger.dispatchEvent(new w.Event('change',{bubbles:true}));check(trigger.checkValidity()&&d.querySelector('[data-nfse-automation-summary]').textContent.includes('30 minutos'),'escolha criação é exclusiva e informa seu prazo');
 client.value='11';client.dispatchEvent(new w.Event('change',{bubbles:true}));await pause();check(trigger.value===''&&!trigger.checkValidity(),'preferência antiga ambígua não é sobrescrita ou escolhida silenciosamente');
 trigger.querySelector('option[value="paid"]').disabled=true;client.value='9';client.dispatchEvent(new w.Event('change',{bubbles:true}));await pause();
 check(trigger.value===''&&!trigger.checkValidity(),'gatilho salvo desabilitado globalmente exige revisão sem escolher outro');
 dom.window.close();console.log(`OK: ${n} verificações da interface de regras por fatura e recorrência.`);
})().catch(e=>{console.error(e);process.exit(1);});
