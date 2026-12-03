'use strict';
require('./ui_confirmation_autoaccept');
// Real Bootstrap 3 tab/modal handlers reproduce the global-ID collision.
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),script=fs.readFileSync(process.env.NFSE_UI_SCRIPT||path.join(root,'assets/nfse_nacional.js'),'utf8');
const fixture=String.raw`
define('BASEPATH',__DIR__);
function nfse_nacional_can($cap){return true;}
function nfse_nacional_invoice_allowed($id){return in_array($id,[101,202],true);}
function admin_url($p){return 'https://crm.example.test/admin/'.$p;}
function nfse_nacional_status_label($s){return $s;}
$ci=(object)['security'=>new class{function get_csrf_token_name(){return 'csrf';}function get_csrf_hash(){return 'token';}}];
function &get_instance(){return $GLOBALS['ci'];}
$out=[];
foreach([101,202] as $id){
 $invoice=['id'=>$id,'clientid'=>9,'status'=>2];$environment='1';$can=['view'=>true,'create'=>true,'transmit'=>true];$documents=[];
 $recipient_context=['invoice_id'=>$id,'client_id'=>9,'selection'=>'recipient:11','options'=>[['value'=>'','label'=>'Padrão'],['value'=>'recipient:11','label'=>'Tomador selecionado'],['value'=>'recipient:12','label'=>'Outro tomador']]];
 ob_start();require $argv[1].'/views/invoice_panel.php';$out[$id]=ob_get_clean();
}
echo json_encode($out);
`;
const panels=JSON.parse(cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'}));
const pause=()=>new Promise(r=>setTimeout(r,35));
const financial=`<div class="panel-body"><ul class="nav nav-tabs" role="tablist"><li class="active"><a data-toggle="tab" href="#tab_invoice">Fatura</a></li><li><a data-toggle="tab" href="#payments">Pagamentos</a></li></ul><div class="tab-content"><div class="tab-pane active" id="tab_invoice">Fatura original</div><div class="tab-pane" id="payments">Pagamento original</div></div><a data-nfse-open-invoice="101" data-nfse-context-url="https://crm.example.test/admin/nfse_nacional/invoice_context/101">NFS-e</a></div>`;
(async()=>{
 const dom=new JSDOM(`<style>.hide{display:none!important}.tab-pane{display:none}.tab-pane.active{display:block}.modal{display:none}</style><a id="grid" data-nfse-grid-action="101" data-nfse-open-invoice="101" data-nfse-context-url="https://crm.example.test/admin/nfse_nacional/invoice_context/101" href="#">Emitir NFS-e</a><div id="invoice">${financial}</div>`,{url:'https://crm.example.test/admin/invoices#101',runScripts:'outside-only'});
 const w=dom.window,d=w.document,invoice=d.querySelector('#invoice'),grid=d.querySelector('#grid');
 w.HTMLElement.prototype.scrollIntoView=function(){};
 w.HTMLElement.prototype.getClientRects=function(){return this.closest('.hide')?[]:[{width:600,height:350}];};
 w.jQuery=w.$=require('jquery')(w);
 w.eval(fs.readFileSync(require.resolve('bootstrap/dist/js/bootstrap.js'),'utf8'));
 w.jQuery.support.transition=false;
 const requests=[];
 w.fetch=(url,options)=>new Promise(resolve=>requests.push({url,options,resolve}));
 function reply(r,data,ok=true){r.resolve({ok,json:async()=>({ok,data})});}
 function context(r,id){reply(r,{html:panels[id]});}
 let checks=0;function check(ok,msg){if(!ok)throw Error(msg);checks++;}
 function idsUnique(){const ids=Array.from(d.querySelectorAll('[id]')).map(e=>e.id);return new Set(ids).size===ids.length;}
 function preparation(panel){return Array.from(panel.querySelectorAll('[data-nfse-invoice-subtabs] a')).find(a=>a.textContent==='Emissão e tomador');}
 function documents(panel){return Array.from(panel.querySelectorAll('[data-nfse-invoice-subtabs] a')).find(a=>a.textContent==='Documentos');}
 function target(link){return d.getElementById(link.getAttribute('aria-controls'));}
 w.eval(script);d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();w.jQuery.support.transition=false;
 d.querySelector('[data-nfse-native-tab="101"]').click();await pause();context(requests[0],101);await pause();
 const nativePanel=invoice.querySelector('[data-nfse-invoice-id="101"]');
 check(target(preparation(nativePanel)).classList.contains('active'),'fatura sem nota abre os controles de rascunho e emissão diretamente');
 documents(nativePanel).click();await pause();
 check(target(documents(nativePanel)).classList.contains('active'),'Bootstrap real alterna subguias nativas');
 const nativeBefore=nativePanel.innerHTML;
 invoice.classList.add('hide');grid.click();await pause();context(requests[1],101);await pause();
 let modal=d.querySelector('#nfse-invoice-modal'),panel=modal.querySelector('[data-nfse-invoice-id="101"]');
 check(w.jQuery(modal).hasClass('in')&&idsUnique(),'mesma fatura pré-selecionada abre modal com todos os IDs únicos');
 check(target(preparation(panel)).classList.contains('active')&&target(preparation(panel)).contains(panel.querySelector('[data-nfse-use-recipient]')),'modal abre com ações acessíveis sem navegar para subguia vazia');
 documents(panel).click();await pause();preparation(panel).click();await pause();
 check(target(preparation(panel)).classList.contains('active')&&!target(documents(panel)).classList.contains('active'),'Bootstrap real mostra a preparação do próprio modal');
 check(nativePanel.innerHTML===nativeBefore,'trocar subguias do modal não altera o painel escondido');
 const recipient=panel.querySelector('[data-nfse-prepare-recipient]'),competence=panel.querySelector('[data-nfse-prepare-competence]');
 check(panel.querySelector('label[for="'+recipient.id+'"]')&&panel.querySelector('label[for="'+competence.id+'"]')&&panel.querySelector('[id="'+recipient.getAttribute('aria-describedby')+'"]'),'labels e descrições apontam para os controles dentro do modal');
 recipient.value='recipient:12';competence.value='2026-11-25';
 const draft=panel.querySelector('[data-nfse-url$="/prepare/101"]');draft.click();await pause();
 let post=requests[2];
 check(post.options.method==='POST'&&post.url.endsWith('/prepare/101')&&post.options.body.get('recipient_selection')==='recipient:12'&&post.options.body.get('fiscal_competence')==='2026-11-25'&&post.options.body.get('csrf')==='token','rascunho envia fatura, tomador, competência e CSRF do modal');
 reply(post,{});await pause();
 panel.querySelector('[data-nfse-url$="/emit_invoice/101"]').click();await pause();post=requests[3];
 check(post.options.method==='POST'&&post.url.endsWith('/emit_invoice/101')&&post.options.body.get('recipient_selection')==='recipient:12'&&post.options.body.get('fiscal_competence')==='2026-11-25','emissão utiliza os campos do modal, sem ler a seleção do painel escondido');
 reply(post,{});await pause();check(requests[4].options.method==='GET','retorno da emissão atualiza o contexto fiscal');
 context(requests[4],101);await pause();panel=modal.querySelector('[data-nfse-invoice-id="101"]');
 documents(panel).click();await pause();preparation(panel).click();await pause();
 check(idsUnique()&&target(preparation(panel)).classList.contains('active')&&nativePanel.innerHTML===nativeBefore,'atualização após ação preserva isolamento e funcionamento das subguias');
 w.jQuery(modal).modal('hide');await pause();grid.click();await pause();context(requests[5],101);await pause();
 panel=modal.querySelector('[data-nfse-invoice-id="101"]');documents(panel).click();await pause();preparation(panel).click();await pause();
 check(idsUnique()&&target(preparation(panel)).classList.contains('active'),'fechar e reabrir a mesma fatura não recupera IDs conflitantes');
 w.jQuery(modal).modal('hide');await pause();grid.dataset.nfseOpenInvoice='202';grid.dataset.nfseContextUrl='https://crm.example.test/admin/nfse_nacional/invoice_context/202';grid.click();await pause();context(requests[6],202);await pause();
 check(modal.querySelector('[data-nfse-invoice-id="202"]')&&!modal.querySelector('[data-nfse-invoice-id="101"]')&&idsUnique(),'outra fatura recebe somente seus próprios controles');
 w.jQuery(modal).modal('hide');await pause();invoice.classList.remove('hide');grid.dataset.nfseOpenInvoice='101';grid.dataset.nfseContextUrl='https://crm.example.test/admin/nfse_nacional/invoice_context/101';grid.click();await pause();
 check(!w.jQuery(modal).hasClass('in')&&invoice.querySelector('[data-nfse-native-pane="101"]').classList.contains('active'),'painel expandido continua usando a guia nativa');
 dom.window.close();console.log(`OK: ${checks} verificações com Bootstrap real: fatura pré-selecionada, IDs, subguias, rascunho/emissão simulados, atualização e reabertura.`);
})().catch(e=>{console.error(e);process.exit(1);});
