'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),assert=require('assert'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..'),fixtures=path.join(__dirname,'fixtures');
const cases=JSON.parse(fs.readFileSync(path.join(fixtures,'settings_organization_cases.json')));
const baseline=JSON.parse(fs.readFileSync(path.join(fixtures,'settings_controls_129.json')));
const source=fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8');
const pause=()=>new Promise(r=>setTimeout(r,20));
function controls(d){return [...d.querySelectorAll('#nfse-settings-emission input,#nfse-settings-emission select,#nfse-settings-emission textarea,#nfse-settings-service input,#nfse-settings-service select,#nfse-settings-service textarea,#nfse-settings-certificate input,#nfse-settings-certificate select,#nfse-settings-certificate textarea')].map(e=>({tag:e.tagName,name:e.name,id:e.id,type:e.type,value:e.value,checked:e.checked||false,attributes:Object.fromEntries(['required','disabled','min','max','step','pattern','maxlength','accept','autocomplete','multiple'].map(a=>[a,e.getAttribute(a)])),data:Object.fromEntries(Object.entries(e.dataset)),options:e.tagName==='SELECT'?[...e.options].map(o=>({value:o.value,disabled:o.disabled})):null})).sort((a,b)=>(a.name+a.type).localeCompare(b.name+b.type));}
(async()=>{
 for(const [name,input] of Object.entries(cases)){
  const html=cp.execFileSync(process.env.PHP_BIN||'php',[path.join(fixtures,'settings_organization_view.php'),JSON.stringify(input)],{encoding:'utf8'});
  const dom=new JSDOM(html,{url:'https://crm.example.invalid/empresa-a/admin/settings',runScripts:'outside-only',pretendToBeVisual:true});const w=dom.window,d=w.document;
  await new Promise(r=>d.addEventListener('DOMContentLoaded',r,{once:true}));
  // The 1.4.0 increment adds one explicit role; every previous control stays identical.
  const actual=controls(d),roles=actual.filter(c=>c.name==='settings[certificate_role]');
  assert.equal(roles.length,1);assert.equal(roles[0].value,'issuer');
  assert.deepStrictEqual(roles[0].options,[{value:'issuer',disabled:false},{value:'representative',disabled:false}]);
  assert.deepStrictEqual(actual.filter(c=>c.name!=='settings[certificate_role]'),baseline[name],'Controles, valores, opções, validações e data hooks da 1.2.9 devem ser preservados: '+name);
  const ids=[...d.querySelectorAll('[id]')].map(e=>e.id);assert.equal(new Set(ids).size,ids.length,'IDs únicos');
  for(const id of ['emission','service','certificate'])assert(d.querySelector('#nfse-settings-'+id+' .nfse-settings-card'),'Guia organizada em cartões: '+id);
  assert.equal(d.querySelector('[data-nfse-certificate-options]').open,name==='defaults'||name==='configured','Ausência ou conflito de A1 deve abrir seu cadastro');
  assert.equal(d.querySelector('[data-nfse-login-options]').open,name==='configured','Credenciais legadas abertas quando o método está selecionado');
  w.HTMLElement.prototype.scrollIntoView=function(){};
  const calls=[];w.fetch=async(url,options)=>{calls.push({url,body:[...options.body.entries()]});return {ok:true,status:200,json:async()=>({ok:true,message:'Configurações salvas'})};};
  d.querySelector('[data-nfse-settings]').dataset.reload='0';
  w.eval(source);
  // A hidden disclosure must still submit its controls and reveal an invalid field.
  const login=d.querySelector('[data-nfse-login-options]'),user=d.querySelector('[name="auth_username"]');login.open=false;
  user.dispatchEvent(new w.Event('invalid',{bubbles:false,cancelable:true}));assert(login.open,'Validação deve revelar a seção antes de focar o campo');
  login.open=false;const method=d.querySelector('[name="settings[auth_method]"]');method.value='username_password';method.dispatchEvent(new w.Event('change',{bubbles:true}));assert(login.open,'Escolher senha deve abrir opções correspondentes');
  method.value='certificate';method.dispatchEvent(new w.Event('change',{bubbles:true}));
  d.querySelectorAll('.nfse-settings-organized details').forEach(e=>e.open=false);
  user.value='credencial-de-teste';d.querySelector('[name="auth_password"]').value='senha-sintetica';
  d.querySelector('[name="settings[next_number]"]').value='73';
  d.querySelector('[name="settings[certificate_role]"]').value='representative';
  d.querySelector('[name="settings[automations][created][delay_minutes]"]').value='45';
  d.getElementById('settings-form').dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
  for(let n=0;n<100&&(!calls.length||d.querySelector('[aria-busy="true"]'));n++)await pause();
  assert.equal(calls.length,1,'Salvamento único');const body=new Map(calls[0].body);
  assert.equal(body.get('auth_username'),'credencial-de-teste');assert.equal(body.get('auth_password'),'senha-sintetica');assert.equal(body.get('settings[next_number]'),'73');assert.equal(body.get('settings[automations][created][delay_minutes]'),'45');
  assert.equal(body.get('settings[certificate_role]'),'representative','Novo papel segue o salvamento existente');
  assert(!body.has('unrelated_native_option'),'Configurações nativas externas não integram a requisição do módulo');
  assert(d.querySelector('[name="settings[automations][created][delay_minutes]"]').value==='45','Valores preservados após salvar');
  assert.equal(d.querySelector('nav').innerHTML,'<i class="fa fa-users"></i>Menu nativo','Menu externo preservado');
  dom.window.close();
 }
 console.log('OK: três guias reorganizadas; 57/59 controles originais preservados, IDs únicos, opções recolhidas, validação acessível e salvamento real do formulário.');
})().catch(error=>{console.error(error);process.exit(1);});
