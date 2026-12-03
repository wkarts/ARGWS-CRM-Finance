'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),script=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const fixture=String.raw`
define('BASEPATH',__DIR__);
function nfse_nacional_can($cap){return true;}
function nfse_nacional_invoice_allowed($id){return in_array($id,[101,202],true);}
function nfse_nacional_status_label($s){return $s;}
function admin_url($p){return 'https://crm.example.test/admin/'.$p;}
$ci=(object)['security'=>new class {function get_csrf_token_name(){return 'csrf';}function get_csrf_hash(){return 'test-token';}}];
function &get_instance(){return $GLOBALS['ci'];}
$out=[];
foreach([101,202] as $id){
 $invoice=['id'=>$id,'clientid'=>9,'status'=>2];$environment='1';$can=['view'=>true,'create'=>true,'transmit'=>true];
 $documents=$id===101?[['id'=>701,'invoice_id'=>101,'client_id'=>9,'environment'=>'1','status'=>'authorized','nfse_number'=>'1001','recipient_name'=>'Tomador A','access_key'=>'synthetic-key'],['id'=>999,'invoice_id'=>101,'client_id'=>10,'environment'=>'1','status'=>'authorized','nfse_number'=>'foreign']]:[];
 $recipient_context=['invoice_id'=>$id,'client_id'=>9,'selection'=>'recipient:11','options'=>[['value'=>'','label'=>'Padrão'],['value'=>'recipient:11','label'=>'Tomador B']]];
 ob_start();require $argv[1].'/views/invoice_panel.php';$out[$id]=ob_get_clean();
}
echo json_encode($out);
`;
const panels=JSON.parse(cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'}));
const pause=()=>new Promise(r=>setTimeout(r,25));
function nativeInvoice(id,allowed=true){return `<div class="panel-body"><ul class="nav nav-tabs" role="tablist"><li class="active"><a role="tab" data-toggle="tab" href="#tab_invoice" aria-controls="tab_invoice">Fatura</a></li><li><a role="tab" data-toggle="tab" href="#invoice_payments_received" aria-controls="invoice_payments_received">Pagamentos</a></li></ul><div class="tab-content"><div class="tab-pane active" id="tab_invoice"><h4>FAT-${id}</h4><p>Pago</p></div><div class="tab-pane" id="invoice_payments_received">Pagamento existente</div></div><ul class="dropdown-menu">${allowed?`<li><a href="#" data-nfse-open-invoice="${id}" data-nfse-context-url="https://crm.example.test/admin/nfse_nacional/invoice_context/${id}">NFS-e Nacional</a></li>`:''}</ul></div>`;}
(async()=>{
 const dom=new JSDOM(`<div id="wrapper"><a id="grid" data-nfse-grid-action="101" data-nfse-open-invoice="101" data-nfse-context-url="https://crm.example.test/admin/nfse_nacional/invoice_context/101" href="#">Emitir NFS-e</a><div id="invoice">${nativeInvoice(101)}</div></div>`,{url:'https://crm.example.test/admin/invoices#101',runScripts:'outside-only'}),w=dom.window,d=w.document;
 w.HTMLElement.prototype.scrollIntoView=function(){};
 w.HTMLElement.prototype.getClientRects=function(){return this.closest('[data-test-no-layout]')?[]:[{width:500,height:300}];};
 let n=0,requests=[],shown=[];function check(ok,label){if(!ok)throw Error(label);n++;}
 const invoice=d.querySelector('#invoice'),financial=d.querySelector('#tab_invoice'),original=financial.innerHTML;
 function activate(link){
  const ul=link.closest('ul'),li=link.closest('li'),pane=d.getElementById(link.getAttribute('aria-controls'));
  if(!ul||!li||!pane)return;
  [...ul.children].forEach(x=>x.classList.remove('active'));li.classList.add('active');
  [...pane.parentElement.children].forEach(x=>x.classList.remove('active'));pane.classList.add('active');
  shown.filter(x=>link.matches(x.selector)).forEach(x=>x.callback.call(link));
 }
 w.jQuery=target=>{
  if(typeof target==='function'){target();return;}
  const api={on:(name,selector,callback)=>{if(name.includes('shown.bs.tab')&&typeof callback==='function')shown.push({selector,callback});return api;},modal:()=>{target.classList.add('in');return api;},tab:()=>{activate(target);return api;}};return api;
 };
 w.jQuery.fn={tab:function(){}};
 d.addEventListener('click',e=>{const a=e.target.closest('a[data-toggle="tab"]');if(a){e.preventDefault();activate(a);}});
 w.fetch=(url,options)=>new Promise((resolve,reject)=>requests.push({url,options,resolve,reject}));
 function reply(r,id){r.resolve({ok:true,json:async()=>({ok:true,data:{html:panels[id]}})});}
 w.eval(script);d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();
 let tab=d.querySelector('[data-nfse-native-tab="101"]');
 check(tab&&d.querySelectorAll('[data-nfse-native-tab]').length===1&&requests.length===0,'uma guia fiscal criada sem consultar ao abrir a fatura');
 check(financial.classList.contains('active')&&financial.innerHTML===original,'guia Fatura e seu conteúdo permanecem ativos e preservados');
 tab.click();tab.click();await pause();check(requests.length===1,'cliques e evento Bootstrap concorrentes iniciam uma única consulta');
 reply(requests[0],101);await pause();
 let panel=d.querySelector('[data-nfse-native-pane="101"] [data-nfse-invoice-id="101"]');
 check(panel&&panel.querySelector('#nfse-invoice-documents-101').classList.contains('active'),'documentos vinculados aparecem na guia fiscal');
 check(panel.querySelector('a[href$="/download/701/xml"]')&&panel.querySelector('a[href$="/download/701/pdf"]')&&!panel.textContent.includes('foreign'),'XML e PDF do autorizado disponíveis; documento de outro cliente não aparece');
 panel.querySelector('[aria-controls="nfse-invoice-preparation-101"]').click();
 check(panel.querySelector('#nfse-invoice-preparation-101').classList.contains('active')&&panel.closest('[data-nfse-native-pane]').classList.contains('active'),'subguia de emissão não altera seleção da guia principal');
 d.querySelector('[aria-controls="invoice_payments_received"]').click();check(d.querySelector('#invoice_payments_received').classList.contains('active')&&financial.innerHTML===original,'Pagamentos permanece operacional após usar a NFS-e');
 d.querySelector('#grid').click();await pause();
 check(d.querySelector('[data-nfse-native-pane="101"]').classList.contains('active')&&!d.querySelector('#nfse-invoice-modal')&&requests.length===1,'botão da grade abre a guia da fatura já carregada e reutiliza a consulta');
 d.querySelector('[data-nfse-refresh-native]').click();await pause();requests[1].resolve({ok:false,json:async()=>({ok:false})});await pause();
 check(d.querySelector('[data-nfse-native-pane] .alert-warning')&&financial.isConnected,'falha fiscal oferece atualização sem retirar a fatura financeira');
 d.querySelector('[data-nfse-refresh-native]').click();await pause();invoice.innerHTML=nativeInvoice(202);await pause();
 tab=d.querySelector('[data-nfse-native-tab="202"]');check(tab&&d.querySelectorAll('[data-nfse-native-tab]').length===1&&requests.length===3,'troca de fatura recria apenas sua guia, sem consulta antecipada');
 tab.click();await pause();reply(requests[2],101);await pause();
 check(requests.length===4&&!invoice.textContent.includes('Tomador A'),'retorno atrasado da fatura anterior não é exibido na atual');
 reply(requests[3],101);await pause();check(d.querySelector('[data-nfse-native-pane="202"] .alert-warning'),'ID divergente é recusado');
 d.querySelector('[data-nfse-refresh-native]').click();await pause();reply(requests[4],202);await pause();
 check(d.querySelector('#nfse-prepare-recipient-202').value==='recipient:11'&&invoice.textContent.includes('Nenhuma NFS-e vinculada'),'tomador e ausência de documento da nova fatura correspondem ao contexto atual');
 invoice.appendChild(d.createElement('span'));await pause();check(d.querySelectorAll('[data-nfse-native-tab]').length===1,'atualizações DOM não duplicam a guia');
 const grid=d.querySelector('#grid');grid.dataset.nfseOpenInvoice='202';grid.dataset.nfseContextUrl='https://crm.example.test/admin/nfse_nacional/invoice_context/202';
 for(const hiddenState of ['display','ancestor','visibility','hidden','no-layout']){
  const wrapper=d.querySelector('#wrapper');
  if(hiddenState==='display')invoice.style.display='none';
  if(hiddenState==='ancestor')wrapper.style.display='none';
  if(hiddenState==='visibility')invoice.style.visibility='hidden';
  if(hiddenState==='hidden')invoice.hidden=true;
  if(hiddenState==='no-layout')invoice.dataset.testNoLayout='1';
  const before=requests.length;grid.click();await pause();
  check(d.querySelector('#nfse-invoice-modal.in')&&requests.length===before+1,'painel recolhido abre modal mesmo com fatura e contexto já carregados: '+hiddenState);
  reply(requests[before],202);await pause();
  check(d.querySelector('#nfse-invoice-modal [data-nfse-invoice-id="202"]'),'modal recebe exclusivamente o contexto solicitado: '+hiddenState);
  d.querySelector('#nfse-invoice-modal').remove();invoice.style.display='';wrapper.style.display='';invoice.style.visibility='';invoice.hidden=false;delete invoice.dataset.testNoLayout;
 }
 const beforeVisible=requests.length;grid.click();await pause();
 check(!d.querySelector('#nfse-invoice-modal')&&requests.length===beforeVisible&&d.querySelector('[data-nfse-native-pane="202"]').classList.contains('active'),'ao expandir novamente, botão volta à guia visível sem abrir modal');
 invoice.innerHTML=nativeInvoice(303,false);await pause();check(!d.querySelector('[data-nfse-native-tab]'),'sem metadado autorizado não é criada guia fiscal');
 check(requests.every(r=>r.options.method==='GET'&&!/transmit|emit_invoice|prepare/.test(r.url)),'abrir, atualizar e alternar guias nunca prepara nem transmite DPS');
 dom.window.close();console.log(`OK: ${n} verificações da guia NFS-e, subguias, documentos, permissões, retentativa e isolamento na troca de fatura.`);
})().catch(e=>{console.error(e);process.exit(1);});
