'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),{JSDOM}=require('jsdom');
const pause=()=>new Promise(r=>setTimeout(r,30));
(async()=>{
 const dom=new JSDOM(`<div class="nfse-root" data-csrf-name="csrf" data-csrf-hash="first"><div class="nfse-feedback" hidden></div><div class="nfse-title-line"><span class="nfse-status"></span></div><form id="nfse-document-form" data-nfse-form data-can-save="1" data-document-id="53" action="/admin/nfse_nacional/save/53"><input name="draft_hash" value="before-reservation"><button type="button" data-nfse-document-action="transmit" data-nfse-url="/admin/nfse_nacional/transmit/53">Transmitir</button></form></div>`,{url:'https://crm.example.test/admin/nfse_nacional/document/53',runScripts:'outside-only'});
 const w=dom.window,d=w.document,seen=[];let sends=0;
 w.HTMLElement.prototype.scrollIntoView=function(){};w.confirm=()=>true;
 w.fetch=async(url,init)=>{
  const save=new URL(url).pathname.includes('/save/');seen.push([save?'save':'send',init.body.get('draft_hash'),init.body.get('csrf')]);
  if(save){return {ok:true,status:200,json:async()=>({ok:true,data:{document:{id:53,status:sends?'rejected':'draft',draft_hash:sends?'after-reservation':'before-reservation'}}})};}
  sends++;return {ok:false,status:422,json:async()=>({ok:false,message:'Rejeição fiscal',data:{document:{id:53,status:'rejected',draft_hash:'after-reservation'},errors:[{code:'E0008',message:'Data futura'}]},csrf:{name:'csrf',hash:'rotated'}})};
 };
 w.eval(fs.readFileSync(path.join(__dirname,'../assets/nfse_nacional.js'),'utf8'));d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();
 const b=d.querySelector('button');b.click();await pause();await pause();
 if(d.querySelector('[name=draft_hash]').value!=='after-reservation')throw Error('hash não atualizado após rejeição');
 b.click();await pause();await pause();
 if(sends!==2||seen.length!==4||seen[2][1]!=='after-reservation'||seen[2][2]!=='rotated')throw Error('repetição usa hash/token antigos: '+JSON.stringify(seen));
 if(!d.querySelector('.nfse-status').textContent.includes('Rejeitada')||d.querySelector('.nfse-feedback').hidden||b.disabled)throw Error('estado visual incorreto após rejeição');
 dom.window.close();console.log('OK: mesma tela, dois cliques sem edição, hash e CSRF atualizados, um POST fiscal por clique.');
})().catch(e=>{console.error(e);process.exit(1);});
