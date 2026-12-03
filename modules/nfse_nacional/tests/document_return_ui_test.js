'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),source=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const w=new JSDOM('<div class="nfse-root"><a id="draft" href="https://crm.example.test/company-a/admin/nfse_nacional/document/77">Continuar</a></div>',{url:'https://crm.example.test/company-a/admin/invoices?status=2#143',runScripts:'outside-only'}).window,d=w.document;
let checks=0;function check(ok,msg){if(!ok)throw Error(msg);checks++;}
w.eval(source);d.dispatchEvent(new w.Event('DOMContentLoaded'));
const a=d.querySelector('#draft');a.addEventListener('click',e=>e.preventDefault());
a.click();check(new URL(a.href).searchParams.get('return_to')===w.location.href,'rascunho da fatura leva origem com filtro e seleção');
w.history.replaceState(null,'','/company-a/admin/clients/client/7?group=nfse_nacional#nfse-client-documents');a.click();check(new URL(a.href).searchParams.get('return_to')===w.location.href,'rascunho do cliente leva origem e guia');
d.querySelector('.nfse-root').dataset.nfseReturnUrl='https://crm.example.test/company-a/admin/invoices#143';w.history.replaceState(null,'','/company-a/admin/nfse_nacional/document/77');a.click();check(new URL(a.href).searchParams.get('return_to').endsWith('/invoices#143'),'ações no documento preservam a origem inicial');
a.href='https://crm.example.test/company-b/admin/nfse_nacional/document/77';a.click();check(!new URL(a.href).searchParams.has('return_to'),'origem de outra empresa não é anexada');
a.href='https://external.example/admin/nfse_nacional/document/77';a.click();check(!new URL(a.href).searchParams.has('return_to'),'link externo não recebe origem interna');
w.close();console.log(`OK: ${checks} verificações de retorno contextual da navegação.`);
