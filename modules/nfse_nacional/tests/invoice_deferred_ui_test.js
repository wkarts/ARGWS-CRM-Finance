'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),script=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const fixture=String.raw`
define('BASEPATH',__DIR__);
function nfse_nacional_can($cap){return true;}
function nfse_nacional_scope(){return [];}
function nfse_nacional_invoice_allowed($id){return true;}
function admin_url($path){return 'https://crm.example.test/admin/'.$path;}
require $argv[1].'/helpers/nfse_nacional_integration_helper.php';
echo '<div id="wrapper"><div id="invoice"><div id="native-financial"><a id="native-number" href="#101">FAT-101</a><span>Pago — R$238,00</span></div>';
nfse_nacional_render_invoice_panel_placeholder((object)['id'=>101]);
echo '</div></div>';
`;
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
const pause=()=>new Promise(r=>setTimeout(r,25));
(async()=>{
 const dom=new JSDOM(html,{url:'https://crm.example.test/admin/invoices#101',runScripts:'outside-only'}),w=dom.window,d=w.document;
 let n=0,requests=[],nativeClicks=0,timeout;
 function check(ok,label){if(!ok)throw Error(label);n++;}
 const timer=w.setTimeout.bind(w);
 w.setTimeout=(cb,delay)=>{if(delay===30000){timeout=cb;return 99999;}return timer(cb,delay);};
 w.fetch=(url,options)=>new Promise((resolve,reject)=>{
  requests.push({url,options,resolve,reject});
  options.signal.addEventListener('abort',()=>reject(new Error('timeout')));
 });
 const financial=d.querySelector('#native-financial'),original=financial.innerHTML;
 d.querySelector('#native-number').addEventListener('click',e=>{e.preventDefault();nativeClicks++;});
 w.eval(script);d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();
 const shell=d.querySelector('[data-nfse-invoice-deferred]'),shellHtml=shell.outerHTML;
 function reply(request,id){request.resolve({ok:true,json:async()=>({ok:true,data:{html:`<section class="nfse-root nfse-invoice-panel" data-nfse-invoice-id="${id}" id="nfse-invoice-panel-${id}"><p>Dados fiscais ${id}</p></section>`}})});}
 check(requests.length===1&&requests[0].options.method==='GET'&&requests[0].url.endsWith('/invoice_context/101'),'painel abre só uma consulta própria sem transmissão');
 check(financial.innerHTML===original&&financial.isConnected,'fatura financeira já permanece disponível enquanto o fiscal está pendente');
 d.querySelector('#native-number').click();check(nativeClicks===1,'clique nativo da fatura não é interceptado pelo módulo');
 timeout();await pause();
 check(!shell.querySelector('[data-nfse-retry-invoice]').hidden&&shell.textContent.includes('Não foi possível carregar'),'timeout mostra aviso e botão no bloco fiscal');
 check(financial.innerHTML===original&&financial.isConnected,'timeout fiscal preserva pagamentos e número da fatura');
 shell.querySelector('[data-nfse-retry-invoice]').click();await pause();
 check(requests.length===2,'retentativa é explícita, sem repetição automática');
 reply(requests[1],999);await pause();
 check(shell.isConnected&&shell.textContent.includes('Não foi possível carregar'),'resposta de outra fatura não substitui o painel');
 shell.querySelector('[data-nfse-retry-invoice]').click();await pause();reply(requests[2],101);await pause();
 check(!shell.isConnected&&d.querySelector('#nfse-invoice-panel-101').textContent.includes('Dados fiscais 101'),'resposta válida substitui somente o bloco fiscal');
 check(financial===d.querySelector('#native-financial')&&financial.innerHTML===original,'identidade e conteúdo financeiros não foram recriados');
 const old=d.createElement('div');old.innerHTML=shellHtml;d.querySelector('#invoice').append(old.firstElementChild);await pause();
 const detached=d.querySelector('[data-nfse-invoice-deferred]');detached.remove();
 const next=d.createElement('div');next.innerHTML=shellHtml.replaceAll('101','202');d.querySelector('#invoice').append(next.firstElementChild);await pause();
 reply(requests[3],101);await pause();
 check(requests.length===5,'nova fatura inicia a própria consulta após finalizar a consulta anterior');
 check(!d.querySelector('#invoice [data-nfse-invoice-deferred][data-nfse-invoice-id="101"]'),'retorno atrasado da fatura removida é descartado');
 requests[4].resolve({ok:false,json:async()=>({ok:false,message:'Acesso negado'})});await pause();
 const current=d.querySelector('[data-nfse-invoice-deferred][data-nfse-invoice-id="202"]');
 check(current&&!current.querySelector('[data-nfse-retry-invoice]').hidden&&financial.isConnected,'falha de permissão fica no bloco da nova fatura');
 check(requests.every(r=>r.options.method==='GET'&&!/transmit|emit_invoice|prepare/.test(r.url)),'carregamento, falhas e retentativas não emitem nem preparam notas');
 dom.window.close();console.log(`OK: ${n} verificações de isolamento do painel financeiro, timeout, retentativa e troca de fatura.`);
})().catch(e=>{console.error(e);process.exit(1);});
