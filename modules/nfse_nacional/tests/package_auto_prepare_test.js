'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),assert=require('assert'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),source=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const fixture=fs.readFileSync(path.join(__dirname,'accounting_ui_test.js'),'utf8').match(/const phpFixture = String.raw`([\s\S]*?)`;/)[1];
const baseUrl='https://crm.example.invalid/empresa-a/admin/nfse_nacional/';
const settle=async()=>{for(let n=0;n<50;n++)await Promise.resolve();};
const deferred=()=>{let resolve;const promise=new Promise(yes=>resolve=yes);return {resolve,promise};};
const jobId='b'.repeat(32);
function job(status,options={}) {
 return {id:jobId,status,documents:23,prepared:status==='ready'?23:0,rendered:23,sent:0,email_requested:false,error:null,
  summary:['national','local'].includes(status)?null:{total:23,issued:22,received:1,cancelled:0,local:0,national:23},
  filters:{format:'both'},parts:status==='ready'?[{part_number:1,byte_size:4500000,document_count:23,status:'ready'}]:[],...options};
}
function reply(data,hash='next-token',status=200) {return {ok:status===200,status,json:async()=>({ok:status===200,data,csrf:{name:'fixture_csrf',hash},message:status===200?'':'Falha de teste'})};}
async function page(options={}) {
 const extra='$prepare_available = '+(options.initial?'false':'true')+'; $use_resumable = true; $package_jobs = '+(options.existing?'[["id"=>"'+jobId+'"]]':'[]')+';'
  +(options.saved?'$report=["total"=>23,"saved_package"=>true];':'')
  +(options.noRecipients?'$recipients=[];':'')+(options.noSend?'$can_send=false;':'')+(options.large?'$report=null;':'');
 const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture.replace('$can_send = true; $history = [];','$can_send = true; $history = []; '+extra).replace("'report_export'], true)",options.noExport?"'disabled_export'], true)":"'report_export'], true)"),root],{encoding:'utf8'});
 assert(!/Warning:|Fatal error:/.test(html));
 const dom=new JSDOM(options.queryRoute?html.replaceAll(baseUrl, 'https://crm.example.invalid/entry?__pme_route=/empresa-a/admin/nfse_nacional/'):html,{url:baseUrl+'accounting',runScripts:'outside-only'}),w=dom.window,d=w.document;
 w.HTMLElement.prototype.scrollIntoView=function(){};w.confirm=()=>true;
 const timers=new Map(),calls=[];let seq=0;
 w.setTimeout=(fn,ms)=>{timers.set(++seq,{fn,ms});return seq;};w.clearTimeout=id=>timers.delete(id);
 const env={dom,w,d,timers,calls,handler:options.handler||((url)=>reply(job(url.endsWith('/package_start')?'national':'ready')))};
 w.fetch=async(url,opts)=>{calls.push({url:String(url),method:opts.method,body:opts.body});return env.handler(String(url),opts);};
 w.eval(source);d.dispatchEvent(new w.Event('DOMContentLoaded'));await settle();
 env.tick=async()=>{const item=[...timers].find(([,v])=>v.fn.name==='process');assert(item,'continuação agendada');timers.delete(item[0]);const running=item[1].fn();await settle();return running;};
 env.submit=(form,button)=>form.dispatchEvent(new w.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button}));
 return env;
}
function localOnly(env) {assert(env.calls.every(c=>/\/package_(start|process|progress|email)(\?|$)/.test(c.url)),'nenhuma consulta ao ADN/sincronização');}
const pages=[];
(async()=>{
 // Reproduces the reported screen: a report exists, but no e-mail recipients.
 let env=await page({noRecipients:true});pages.push(env);
 assert(!env.d.querySelector('.nfse-package-email'));
 assert.equal(env.calls.length,1);let call=env.calls[0];assert(call.url.endsWith('/package_start'));assert.equal(call.method,'POST');
 for(const [name,value] of Object.entries({month:'2026-11',environment:'1',direction:'both',format:'both',report_type:'analytical',fixture_csrf:'fixture-token'}))assert.equal(call.body.get(name),value,name);
 assert.equal(call.body.get('new_package'),null);assert.equal(call.body.getAll('recipient_ids[]').length,0);
 env.handler=()=>reply(job('building'),'build-token');await env.tick();
 assert(env.d.querySelector('[data-package-progress]').textContent.includes('23 DANFSe prontos'));
 env.handler=()=>reply(job('ready'));await env.tick();
 let link=env.d.querySelector('[data-package-parts] a');assert(link);assert.equal(link.textContent,'Baixar pacote');assert(!link.closest('details'),'download visível sem abrir preparação manual');
 assert.equal(link.href,baseUrl+'nfse_nacional/package_download?job_id='+jobId);
 assert.equal(env.d.querySelector('[data-package-reports] a').textContent,'Baixar relatório de fechamento');
 assert.equal(env.d.querySelector('[data-package-file="pdf"]').href,baseUrl+'nfse_nacional/package_report?job_id='+jobId);
 assert(env.d.querySelector('[data-package-original-report]').hidden,'evita duplicar relatório quando o pacote está pronto');
 assert(![...env.timers.values()].some(t=>t.fn.name==='process'),'para ao concluir o ZIP');
 assert(!env.calls.some(c=>c.url.endsWith('/package_email')),'conferir não autoriza e-mail');localOnly(env);
 const form=env.d.querySelector('.nfse-package-start'),fresh=form.querySelector('[name="new_package"]');
 env.submit(form,fresh);await settle();assert.equal(env.calls.at(-1).body.get('new_package'),'1','refazer manual continua disponível');

 // Large selection has no eager report, but automatically starts the same package worker.
 env=await page({noSend:true,large:true});pages.push(env);assert.equal(env.calls.length,1);assert(env.calls[0].url.endsWith('/package_start'));
 assert(!env.d.querySelector('.nfse-package-email'));await env.tick();assert(env.d.querySelector('[data-package-parts] a'));localOnly(env);

 // The original four cards remain visible for large selections; one complete download replaces every internal e-mail part.
 env=await page({large:true,noRecipients:true});pages.push(env);
 assert.deepEqual([...env.d.querySelectorAll('.panel-body > h5')].map(el=>el.textContent.trim()),['Selecionar documentos','Pacote mensal — 11/2026','Conferência do pacote — 11/2026','Histórico de envio']);
 assert.equal(env.d.querySelector('[data-package-count="total"]').textContent,'—');
 assert(!env.d.querySelector('[data-package-summary]').textContent.includes('Nenhum documento'));
 const part={part_number:1,byte_size:4500000,document_count:125,status:'ready'};
 const summary={total:164,issued:160,received:4,cancelled:2,local:10,national:154};
 env.handler=()=>reply(job('building',{documents:164,prepared:125,rendered:164,parts:[part],summary}));await env.tick();
 for(const [key,value] of Object.entries(summary))assert.equal(env.d.querySelector('[data-package-count="'+key+'"]').textContent,String(value));
 assert(!env.d.querySelector('[data-package-parts] a'),'não oferece ZIP parcial como pacote completo');
 let reportLink=env.d.querySelector('[data-package-reports] a');assert.equal(reportLink.textContent,'Baixar relatório de fechamento');assert.equal(reportLink.href,baseUrl+'nfse_nacional/package_report?job_id='+jobId);assert(!reportLink.href.includes('part='),'relatório cobre toda a seleção');
 assert(env.d.querySelector('[data-package-summary-status]').textContent.includes('pacote completo em andamento'));
 const parts=[part,{...part,part_number:2,document_count:39}];
 env.handler=()=>reply(job('ready',{documents:164,prepared:164,parts,summary}));await env.tick();
 assert.deepEqual([...env.d.querySelectorAll('[data-package-parts] a')].map(el=>el.textContent),['Baixar pacote']);
 assert.equal(env.d.querySelectorAll('[data-package-reports] a').length,1);
 assert(!env.d.querySelector('[data-package-summary]').textContent.includes('parte 1'));
 assert(!env.d.querySelector('[data-package-parts] a').href.includes('part='));
 localOnly(env);
 // Refreshing progress does not retain totals from an older selection.
 env.handler=()=>reply(job('national'));
 env.submit(env.d.querySelector('.nfse-package-start'),env.d.querySelector('[name="new_package"]'));await settle();
 assert.equal(env.d.querySelector('[data-package-count="total"]').textContent,'—');
 assert(!env.d.querySelector('[data-package-reports] a'));
 // Failed preparation never presents partial files as a complete package; export permission is also respected by the interface.
 env=await page({large:true,handler:()=>reply(job('failed',{error:'Preparação interrompida',parts:[part],summary}))});pages.push(env);
 assert(!env.d.querySelector('[data-package-parts] a'));assert(!env.d.querySelector('[data-package-reports] a'));
 env=await page({large:true,noExport:true,handler:()=>reply(job('ready',{parts,summary}))});pages.push(env);
 assert(!env.d.querySelector('[data-package-parts] a'));assert(!env.d.querySelector('[data-package-reports] a'));
 assert.equal(env.d.querySelector('[data-package-count="total"]').textContent,'164');

 // Opening the initial filters does not produce a package before choosing a competence.
 env=await page({initial:true,large:true});pages.push(env);assert.equal(env.calls.length,0);assert(!env.d.querySelector('[data-nfse-package]'));

 // A conferred page reads the retained job, without starting or rebuilding it.
 env=await page({existing:true,handler:()=>reply(job('ready'))});pages.push(env);
 assert.equal(env.calls.length,1);assert(env.calls[0].url.includes('/package_progress?'));assert.equal(env.calls[0].method,'GET');
 assert(env.d.querySelector('[data-package-parts] a'));assert(![...env.timers.values()].some(t=>t.fn.name==='process'));
 env.d.dispatchEvent(new env.w.Event('DOMContentLoaded'));await settle();assert.equal(env.calls.length,1,'inicialização repetida não duplica preparação');

 // A send click while a preparation POST is pending waits for it and uses its fresh CSRF.
 const pending=deferred();
 env=await page();pages.push(env);env.handler=(url)=>url.endsWith('/package_process')?pending.promise:reply(job('sending',{email_requested:true}),'email-token');
 const active=env.tick();await settle();assert.equal(env.calls.length,2);
 let email=env.d.querySelector('.nfse-package-email');email.querySelector('[name="recipient_ids[]"]').checked=true;
 env.submit(email);await settle();assert.equal(env.calls.length,2,'envio aguarda POST anterior');
 pending.resolve(reply(job('building'),'after-preparation'));await active;await settle();
 assert.equal(env.calls.length,3,'clique de envio não foi descartado');assert(env.calls[2].url.endsWith('/package_email'));
 assert.equal(env.calls[2].body.get('fixture_csrf'),'after-preparation');
 assert.equal(env.calls[2].body.getAll('recipient_ids[]').length,1);localOnly(env);

 // Cancelling the confirmation resumes preparation; it never adds e-mail intent.
 env=await page();pages.push(env);env.w.confirm=()=>false;
 email=env.d.querySelector('.nfse-package-email');email.querySelector('[name="recipient_ids[]"]').checked=true;env.submit(email);await settle();
 assert.equal(env.calls.length,1);await env.tick();assert(env.d.querySelector('[data-package-parts] a'));
 assert(!env.calls.some(c=>c.url.endsWith('/package_email')));

 // Empty and failed selections never claim a ZIP is ready or repeatedly create jobs.
 env=await page({noRecipients:true,handler:()=>reply(job('ready',{documents:0,prepared:0,parts:[]}))});pages.push(env);
 assert(!env.d.querySelector('[data-package-parts] a'));assert(env.d.querySelector('[data-package-progress]').textContent.includes('Nenhuma nota local'));
 env=await page({noRecipients:true,handler:()=>reply(null,'failed-token',403)});pages.push(env);
 assert.equal(env.calls.length,1);assert(!env.d.querySelector('[data-package-parts] a'));assert(!env.d.querySelector('.nfse-package-start button').disabled);
 assert(![...env.timers.values()].some(t=>t.fn.name==='process'));

 // A public gateway route retains its company query parameter when querying/downloading.
 env=await page({existing:true,queryRoute:true,handler:()=>reply(job('ready'))});pages.push(env);
 assert(env.calls[0].url.includes('?__pme_route=/empresa-a/admin/nfse_nacional/package_progress&job_id='));
 assert(env.d.querySelector('[data-package-parts] a').href.includes('/nfse_nacional/nfse_nacional/package_download&job_id='));
 assert(env.d.querySelector('[data-package-reports] a').href.includes('/nfse_nacional/nfse_nacional/package_report&job_id='+jobId));
 assert(env.calls.every(c=>c.method==='GET'),'reabrir pacote pronto não gera POST');

 // A saved package is downloadable even when the progress call fails.
 for(const noExport of [false,true]){
  env=await page({saved:true,existing:true,noExport,handler:()=>reply(null,'next-token',503)});pages.push(env);
  const anchors=[...env.d.querySelectorAll('[data-package-parts] a, [data-package-reports] a')];
  assert.equal(anchors.length,noExport?0:2);
  if(!noExport){
   assert.equal(anchors[0].href,baseUrl+'nfse_nacional/package_download?job_id='+jobId);
   assert.equal(anchors[1].href,baseUrl+'nfse_nacional/package_report?job_id='+jobId);
  }
  assert(!env.d.querySelector('[data-package-original-report]'));
 }

 // Every explicit resend has its own idempotency key, while using the same prepared job.
 env=await page({existing:true,handler:()=>reply(job('sent',{prepared:23,parts:[{part_number:1,byte_size:4500000,document_count:23,status:'sent'}]}))});pages.push(env);
 email=env.d.querySelector('.nfse-package-email');assert.equal(email.querySelector('button').textContent.trim(),'Reenviar pacote');
 assert(email.querySelector('button .fa-envelope'),'preserva o ícone original ao atualizar o rótulo');
 email.querySelector('[name="recipient_ids[]"]').checked=true;
 env.submit(email);await settle();let send1=env.calls.at(-1);
 assert(send1.url.endsWith('/package_email'));assert.match(send1.body.get('mail_request_id'),/^[a-f0-9]{32}$/);assert.equal(send1.body.get('job_id'),jobId);
 env.submit(email);await settle();let send2=env.calls.at(-1);
 assert.notEqual(send1.body.get('mail_request_id'),send2.body.get('mail_request_id'));
 assert.equal(send2.body.get('job_id'),jobId);assert(!env.calls.some(c=>c.url.endsWith('/package_start')),'reenviar não prepara novamente');

 console.log('OK: ZIP automático após conferir, sem destinatário/sem envio, grandes seleções, reutilização, download único e fechamento completo, envio durante preparação, cancelamento e estados vazios/falhos.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>pages.forEach(env=>env.dom.window.close()));
