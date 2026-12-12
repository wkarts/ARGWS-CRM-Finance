'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),assert=require('assert'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
const original=fs.readFileSync(path.join(__dirname,'accounting_ui_test.js'),'utf8').match(/const phpFixture = String.raw`([\s\S]*?)`;/)[1];
const fixture=original.replace('$can_send = true; $history = [];', '$can_send = true; $history = []; $report = null; $prepare_available = true; $package_jobs = []; $use_resumable=true;');
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
assert(!/Warning:|Fatal error:/.test(html));
const dom=new JSDOM(html,{url:'https://crm.example.invalid/empresa-a/admin/nfse_nacional/accounting',runScripts:'outside-only'});
const w=dom.window,d=w.document;w.HTMLElement.prototype.scrollIntoView=function(){};w.confirm=()=>true;
let timers=new Map(),seq=0,calls=[],phase='building',fail=false,requested=false;
w.setTimeout=(fn,ms)=>{timers.set(++seq,{fn,ms});return seq;};w.clearTimeout=id=>timers.delete(id);
const id='a'.repeat(32),parts=[{part_number:1,byte_size:5100000,document_count:600,status:'ready'},{part_number:2,byte_size:1100000,document_count:501,status:'ready'}];
function data(status){return {id,status,documents:1101,prepared:['national','building'].includes(status)?0:1101,sent:status==='sent'?2:0,email_requested:requested,error:null,parts:status==='national'?[]:parts};}
w.fetch=async(url,opts)=>{
 calls.push({url:String(url),method:opts.method,body:opts.body});
 if(fail && opts.method==='POST'){fail=false;return {ok:false,status:502,json:async()=>{throw new Error('HTML from gateway');}};}
 let status=phase;
 if(String(url).endsWith('/package_start')){requested=false;status='national';}
 if(String(url).endsWith('/package_email')){requested=true;status='national';}
 return {ok:true,status:200,json:async()=>({ok:true,data:data(status),csrf:{name:'fixture_csrf',hash:opts.method==='GET'?'recovered-token':'next-token'}})};
};
w.eval(fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8'));d.dispatchEvent(new w.Event('DOMContentLoaded'));
const settle=async()=>{for(let i=0;i<25;i++)await Promise.resolve();};
async function tick(ms=300){const entry=[...timers].find(([,v])=>v.ms===ms&&v.fn.name==='process');assert(entry,'etapa agendada '+ms);timers.delete(entry[0]);await entry[1].fn();await settle();}
(async()=>{
 const start=d.querySelector('.nfse-package-start'),email=d.querySelector('.nfse-package-email');
 await settle();assert.equal(calls.length,1,'seleção conferida inicia preparação automaticamente');assert(calls[0].url.endsWith('/package_start'));
 assert.equal(calls[0].body.get('fixture_csrf'),'fixture-token');assert.equal(calls[0].body.get('new_package'),null,'reutiliza preparação existente');
 assert(!email.querySelector('button').disabled,'Enviar disponível sem preparar');
 assert(!email.textContent.includes('Enviar partes'));assert(d.body.textContent.includes('Não consulta o ADN nem inicia sincronização'));
 email.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await settle();assert.equal(calls.length,1,'destinatário obrigatório somente para enviar');
 email.querySelector('[name="recipient_ids[]"]').checked=true;
 email.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await settle();await settle();
 assert.equal(calls.length,2);assert(calls[1].url.endsWith('/package_email'));assert.equal(calls[1].body.getAll('recipient_ids[]').length,1);assert.equal(calls[1].body.get('fixture_csrf'),'next-token');
 assert(email.querySelector('button').disabled,'cliques duplicados bloqueados durante envio');
 await tick();assert(calls[2].url.endsWith('/package_process'));assert.equal(calls[2].body.get('job_id'),id);assert.equal(calls[2].body.get('fixture_csrf'),'next-token');
 phase='sending';await tick();
 assert.equal(calls.filter(c=>c.url.endsWith('/package_start')).length,1,'envio usa a preparação automática');assert(!calls.some(c=>c.url.endsWith('/package_send')),'não exige segundo comando de envio');
 fail=true;await tick();assert(d.querySelector('[data-package-progress]').textContent.includes('continuar automaticamente'));
 const failedCount=calls.length;phase='sent';await tick(1500);
 assert.equal(calls.length,failedCount+1);assert.equal(calls.at(-1).method,'GET','lê confirmação persistida antes de repetir POST');
 assert(d.querySelector('[data-package-progress]').textContent.includes('2/2 e-mails aceitos'));
 assert(![...timers.values()].some(t=>t.fn.name==='process'),'envio concluído para o processamento');
 assert.equal(d.querySelectorAll('[data-package-file="zip"]').length,1);
 assert.equal(d.querySelectorAll('[data-package-file="pdf"]').length,1);
 assert(d.querySelector('[data-package-file="pdf"]').href.endsWith('/nfse_nacional/nfse_nacional/package_report?job_id='+id));
 const links=[...d.querySelectorAll('[data-package-parts] a')];assert.equal(links.length,1);assert.equal(links[0].textContent,'Baixar pacote');assert(!links[0].href.includes('part='));assert(links.every(a=>a.href.includes('/nfse_nacional/nfse_nacional/package_download?job_id='+id)&&a.hasAttribute('download')));
 const fresh=start.querySelector('[name="new_package"]');phase='ready';start.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:fresh}));await settle();assert.equal(calls.at(-1).body.get('new_package'),'1');assert.equal(calls.at(-1).body.get('fixture_csrf'),'recovered-token');
 await tick();assert(![...timers.values()].some(t=>t.fn.name==='process'),'download não inicia e-mail');
 assert(calls.every(c=>!c.url.includes('national_sync')&&!c.url.includes('adn.')),'composição usa acervo local');
 w.fetch=async()=>({ok:true,status:200,json:async()=>({ok:true,data:{...data('sent'),delivery_mode:'link',sent:1},csrf:{name:'fixture_csrf',hash:'link-csrf'}})});
 email.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await settle();await settle();
 assert(d.querySelector('[data-package-progress]').textContent.includes('1/1 e-mail com link aceito'),'várias partes correspondem a um único e-mail com link');
 assert.deepEqual([...d.querySelectorAll('[data-package-parts] a')].map(a=>a.textContent),['Baixar pacote']);
 assert(!d.querySelector('[data-package-parts] a').href.includes('part='),'um único download para toda a seleção enviada por link');

 dom.window.close();console.log('OK: envio direto, seleção e confirmação únicas, preparação automática, recuperação de resposta perdida sem duplicidade e downloads preservados.');
})().catch(e=>{dom.window.close();console.error(e);process.exitCode=1;});
