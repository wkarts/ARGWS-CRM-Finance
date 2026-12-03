'use strict';
const fs=require('fs'),path=require('path'),{JSDOM}=require('jsdom');
const source=fs.readFileSync(path.join(__dirname,'../assets/nfse_nacional.js'),'utf8');
let checks=0;function check(ok,msg){if(!ok)throw Error(msg);checks++;}
async function scenario(status,responses){
 const w=new JSDOM(`<div class="nfse-root" data-nfse-recovery-url="https://crm.example.test/company-a/admin/nfse_nacional/recovery_status/12" data-nfse-recovery-state="${status}" data-csrf-name="csrf" data-csrf-hash="token"></div>`,{url:'https://crm.example.test/company-a/admin/nfse_nacional/document/12',runScripts:'outside-only'}).window;
 const queue=[],calls=[];w.setTimeout=(fn,delay)=>{queue.push([fn,delay]);return queue.length;};
 w.fetch=async(url,opts)=>{calls.push([url,opts]);return {ok:true,status:200,json:async()=>({ok:true,data:{document:{status:responses.shift()||'uncertain'}}})};};
 await new Promise(resolve=>w.document.addEventListener('DOMContentLoaded',resolve,{once:true}));
 w.eval(source);
 for(let i=0;i<20&&queue.length;i++){const [fn]=queue.shift();await fn();for(let j=0;j<15;j++)await Promise.resolve();}
 return {w,calls,queue};
}
(async()=>{
 let r=await scenario('uncertain',['uncertain','rejected']);
 check(r.calls.length===2,'Consulta pendente automaticamente e encerra ao receber estado definitivo');
 check(r.calls.every(([url])=>url.endsWith('/recovery_status/12')),'Consulta não chama transmissão nem reenvio');
 check(r.calls.every(([,o])=>o.method==='POST'&&o.body.get('csrf')==='token'),'Consulta local conserva CSRF');r.w.close();
 r=await scenario('uncertain',[]);check(r.calls.length===10,'Consultas da tela têm limite; cron continua em segundo plano');r.w.close();
 r=await scenario('authorized',[]);check(r.calls.length===0,'Documento autorizado não é alterado ou consultado novamente pela tela');r.w.close();
 console.log(`OK: ${checks} verificações da consulta automática na interface.`);
})().catch(e=>{console.error(e);process.exitCode=1;});
