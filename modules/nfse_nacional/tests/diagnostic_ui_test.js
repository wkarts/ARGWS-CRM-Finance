'use strict';
require('./ui_confirmation_autoaccept');
const fs = require('fs'), path = require('path'), {JSDOM} = require('jsdom');
const pause = () => new Promise(resolve => setTimeout(resolve, 30));
let checks = 0;
const check = (ok, message) => { if (!ok) throw Error(message); checks++; };
(async () => {
    const dom = new JSDOM('<!doctype html><html><body><div class="nfse-root" data-csrf-name="csrf" data-csrf-hash="synthetic-token"><div class="nfse-feedback" hidden></div><button type="button" class="nfse-action" data-nfse-url="/empresa/admin/nfse_nacional/retry_same/3" data-nfse-emission="1" data-reload="1">Reenviar a mesma DPS</button></div></body></html>', {url:'https://crm.example.invalid/empresa/admin/nfse_nacional/document/3',runScripts:'outside-only'});
    const w=dom.window,d=w.document;let posts=0;w.HTMLElement.prototype.scrollIntoView=function(){};w.confirm=()=>true;
    w.fetch=async () => { posts++;return {ok:false,status:503,json:async()=>({ok:false,message:'Envio rejeitado; consulta não concluída.',data:{uncertain:true,
        errors:[{code:'ORIGINAL_TEST',message:'Campo recusado'}],
        diagnostic:{category:'recovery_pending',title:'Envio rejeitado e consulta inconclusiva',action:'Confira os retornos <img src=x onerror="unsafe()">',suggestions:['E1235: Confira o esquema XML.'],
            submission:{http_status:400,errors:[{code:'ORIGINAL_TEST',message:'Campo recusado'}]},lookup:{http_status:404,errors:[{code:'E2404',message:'DPS não localizada'}]}},
        log_url:'/empresa/admin/nfse_nacional/logs?correlation_id=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'}})};};
    w.eval(fs.readFileSync(path.join(__dirname,'../assets/nfse_nacional.js'),'utf8'));
    d.dispatchEvent(new w.Event('DOMContentLoaded'));await pause();
    d.querySelector('button').click();await pause();await pause();
    const feedback=d.querySelector('.nfse-feedback'),text=feedback.textContent;
    check(posts===1&&!feedback.hidden,'uma ação explícita mostra a falha sem nova tentativa automática');
    check(text.includes('Envio da DPS: HTTP 400')&&text.includes('Consulta posterior da DPS: HTTP 404'),'HTTP do envio e da consulta aparecem em etapas distintas');
    check((text.match(/ORIGINAL_TEST/g)||[]).length===1&&text.includes('E2404: DPS não localizada'),'código da rejeição original é exibido uma vez junto do código da consulta');
    check(text.includes('<img')&&feedback.querySelectorAll('img,script').length===0,'orientação é texto, sem HTML executável');
    check(text.includes('Sugestão de correção: E1235: Confira o esquema XML.'),'sugestão acompanha o código sem alterar a transmissão');
    check(feedback.querySelector('a').href.includes('/empresa/admin/nfse_nacional/logs?'),'detalhe mantém o contexto autenticado do CRM');
    check(w.location.pathname.endsWith('/document/3')&&!d.querySelector('button').disabled,'erro não navega como autorização e libera o controle');
    dom.window.close();console.log('OK: '+checks+' verificações da apresentação de erros por etapa.');
})().catch(error=>{console.error(error);process.exit(1);});
