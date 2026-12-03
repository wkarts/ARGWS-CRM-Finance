'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),script=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const fixture=String.raw`
define('BASEPATH',__DIR__);function nfse_nacional_can($cap){return true;}
function nfse_nacional_scope(){return [];}
function nfse_nacional_invoice_allowed($id){return $id===101;}
function admin_url($p){return 'https://crm.example.test/admin/'.$p;}
require $argv[1].'/helpers/nfse_nacional_integration_helper.php';
$cells=nfse_nacional_invoice_table_row(['<a id="number" href="#101" onclick="init_invoice(101);return false;">FAT-101</a>'],['id'=>101,'status'=>1]);
echo '<div id="wrapper"><button id="toggle">Alternar Tabela</button><div id="small-table">'.$cells[0].$cells[1].'</div><div id="invoice"><h4>FAT-101</h4><p>Pago R$238,00</p></div></div>';
`;
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
const pause=()=>new Promise(r=>setTimeout(r,25));
(async()=>{
 const dom=new JSDOM(html,{url:'https://crm.example.test/admin/invoices#101',runScripts:'outside-only'}),w=dom.window,d=w.document;
 w.HTMLElement.prototype.scrollIntoView=function(){};
 let checks=0,requests=[],opened=0,nativeCalls=0;
 function check(ok,label){if(!ok)throw Error(label);checks++;}
 const financial=d.querySelector('#invoice'),initial=financial.innerHTML;
 w.toggle_small_view=()=>{financial.classList.toggle('hide');d.body.classList.toggle('small-table');};
 w.init_invoice=id=>{nativeCalls++;financial.classList.remove('hide');financial.dataset.invoiceId=id;};
 const toggle=w.toggle_small_view,initInvoice=w.init_invoice;
 d.querySelector('#toggle').addEventListener('click',toggle);
 d.querySelector('#number').addEventListener('click',e=>{e.preventDefault();w.init_invoice(101);});
 w.jQuery=target=>{
  if(typeof target==='function'){target();return;}
  const api={on:()=>api,modal:()=>{opened++;return api;}};return api;
 };
 w.fetch=async(url,options)=>{
  requests.push({url,options});return {ok:true,json:async()=>({ok:true,data:{html:'<section class="nfse-root nfse-invoice-panel" data-nfse-invoice-id="101" id="nfse-invoice-panel-101"><h4>NFS-e Nacional</h4><p>Tomador da NFS-e</p></section>'}})};
 };
 w.eval(script);d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();
 check(requests.length===0&&!financial.querySelector('.nfse-root'),'abrir fatura não consulta nem injeta parâmetros fiscais no preview');
 check(w.toggle_small_view===toggle&&w.init_invoice===initInvoice,'funções nativas de alternar tabela e abrir fatura permanecem intactas');
 d.querySelector('#toggle').click();check(financial.classList.contains('hide'),'alternador nativo recolhe o painel sem interferência');
 d.querySelector('#number').click();await pause();
 check(nativeCalls===1&&!financial.classList.contains('hide')&&financial.innerHTML===initial,'seleção nativa reabre a mesma fatura financeira');
 check(requests.length===0,'alternar e selecionar fatura não inicia consulta NFS-e');
 d.querySelector('[data-nfse-grid-action]').click();await pause();
 check(opened===1&&requests.length===1&&requests[0].url.endsWith('/invoice_context/101'),'botão fiscal abre modal próprio e consulta apenas depois do clique');
 check(d.querySelector('#nfse-invoice-modal [data-nfse-invoice-id="101"]')&&!financial.querySelector('.nfse-root'),'tomador e controles fiscais aparecem no modal, fora do preview financeiro');
 check(financial.innerHTML===initial&&requests.every(r=>r.options.method==='GET'),'abrir atendimento fiscal preserva a fatura e não emite nota');
 dom.window.close();console.log(`OK: ${checks} verificações do preview nativo, alternador e atendimento fiscal explícito.`);
})().catch(e=>{console.error(e);process.exit(1);});
