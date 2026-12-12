'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),assert=require('assert'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
const original=fs.readFileSync(path.join(__dirname,'accounting_ui_test.js'),'utf8').match(/const phpFixture = String.raw`([\s\S]*?)`;/)[1];
const fixture=original.replace('$can_send = true; $history = [];', '$can_send = true; $history = []; $report = null; $prepare_available = true; $package_jobs = [];');
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
assert(!/Warning:|Fatal error:/.test(html));
const dom=new JSDOM(html,{url:'https://crm.example.invalid/empresa-a/admin/nfse_nacional/accounting',runScripts:'outside-only'});
const w=dom.window,d=w.document;w.HTMLElement.prototype.scrollIntoView=function(){};w.confirm=()=>true;
let timers=new Map(),seq=0,calls=[],phase='start',fail=false;
w.setTimeout=(fn,ms)=>{timers.set(++seq,{fn,ms});return seq;};w.clearTimeout=id=>timers.delete(id);
const id='a'.repeat(32),parts=[{part_number:1,byte_size:5100000,document_count:600,status:'ready'},{part_number:2,byte_size:1100000,document_count:501,status:'ready'}];
function data(status){return {id,status,documents:1101,prepared:status==='national'?0:1101,sent:status==='sent'?2:0,error:null,parts:status==='national'?[]:parts};}
w.fetch=async(url,opts)=>{calls.push({url:String(url),method:opts.method,body:opts.body});if(fail)throw Error('Conexão encerrada');let status='ready';if(String(url).endsWith('/package_start'))status='national';if(String(url).endsWith('/package_send'))status='sending';if(String(url).endsWith('/package_process')&&phase==='sending'){status='sent';}return {ok:true,status:200,json:async()=>({ok:true,data:data(status),csrf:{name:'fixture_csrf',hash:'next-token'}})};};
w.eval(fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8'));d.dispatchEvent(new w.Event('DOMContentLoaded'));
const settle=async()=>{for(let i=0;i<15;i++)await Promise.resolve();};
async function tick(){const entry=[...timers].find(([,v])=>v.ms===300&&v.fn.name==='process');assert(entry,'etapa agendada');timers.delete(entry[0]);await entry[1].fn();await settle();}
(async()=>{
 const start=d.querySelector('.nfse-package-start'),send=d.querySelector('.nfse-package-send');
 assert.equal(calls.length,0,'abrir seleção não prepara nem envia automaticamente');
 start.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await settle();
 assert.equal(calls.length,1);assert.equal(calls[0].method,'POST');assert.equal(calls[0].body.get('fixture_csrf'),'fixture-token');
 await tick();assert(calls[1].url.endsWith('/package_process'));assert.equal(calls[1].body.get('job_id'),id);assert.equal(calls[1].body.get('fixture_csrf'),'next-token');
 const links=[...d.querySelectorAll('[data-package-parts] a')];assert.equal(links.length,2);assert(links.every(a=>a.href.includes('/package_download?job_id='+id)&&a.hasAttribute('download')),'download autenticado por parte, sem Blob gigante');
 assert.equal(send.querySelector('button').disabled,false);assert(![...timers.values()].some(t=>t.ms===300&&t.fn.name==='process'),'preparação pronta para o polling');
 send.querySelector('[name="recipient_ids[]"]').checked=true;phase='sending';send.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await settle();await settle();
 assert(calls.some(c=>c.url.endsWith('/package_send')&&c.body.getAll('recipient_ids[]').length===1),'envio usa seleção explícita');
 await tick();assert(d.querySelector('[data-package-progress]').textContent.includes('2/2'),'progresso confirma partes aceitas');
 const count=calls.length;assert(![...timers.values()].some(t=>t.ms===300&&t.fn.name==='process'),'envio concluído não repete automaticamente');
 const fresh=start.querySelector('[name="new_package"]');start.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:fresh}));await settle();assert.equal(calls[count].body.get('new_package'),'1');
 fail=true;await tick();assert(d.querySelector('[data-package-progress]').textContent.includes('etapa salva'),'falha mantém retomada explícita');assert(![...timers.values()].some(t=>t.ms===300&&t.fn.name==='process'),'rede com erro não cria loop de tentativas');
 dom.window.close();console.log('OK: pacote em etapas, CSRF renovado, links por parte, confirmação de envio, retomada e parada após falha.');
})().catch(e=>{dom.window.close();console.error(e);process.exitCode=1;});
