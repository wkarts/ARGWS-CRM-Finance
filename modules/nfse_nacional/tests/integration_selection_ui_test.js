'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const pause=()=>new Promise(r=>setTimeout(r,15));
(async()=>{
    const html=cp.execFileSync(process.env.PHP_BIN||'php',[path.join(__dirname,'fixtures/provider_address_view.php')],{encoding:'utf8'});
    const dom=new JSDOM(html,{url:'https://crm.example.invalid/empresa-a/admin/settings?group=nfse_nacional',runScripts:'outside-only',pretendToBeVisual:true});
    const w=dom.window,d=w.document;await new Promise(r=>d.addEventListener('DOMContentLoaded',r,{once:true}));
    w.HTMLElement.prototype.scrollIntoView=function(){};
    d.querySelector('[data-nfse-settings]').dataset.reload='0';
    const calls=[];w.fetch=async(url,options)=>{calls.push({url,fields:Array.from(options.body.entries())});return {ok:true,status:200,json:async()=>({ok:true,message:'Configuração salva',csrf:{name:'fixture_csrf',hash:'updated'}})};};
    w.eval(fs.readFileSync(path.join(__dirname,'../assets/nfse_nacional.js'),'utf8'));
    const form=d.getElementById('settings-form'),env=form.elements.namedItem('settings[environment]'),version=form.elements.namedItem('settings[integration_layout]');
    if(!version||d.querySelectorAll('[name="settings[integration_layout]"]').length!==1||form.elements.namedItem('settings[production_layout]')||form.elements.namedItem('settings[restricted_layout]'))throw Error('O formulário deve ter um único seletor de versão');
    for(const choice of ['1.01','1.02','latest']){
        version.value=choice;version.dispatchEvent(new w.Event('change',{bubbles:true}));
        for(const environment of ['1','2']){
            const before=calls.length;env.value=environment;env.dispatchEvent(new w.Event('change',{bubbles:true}));await pause();
            if(version.value!==choice||calls.length!==before)throw Error('Trocar ambiente alterou a versão ou provocou envio automático');
            form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));await pause();await pause();
            if(calls.length!==before+1)throw Error('Salvar deve gerar uma única requisição');
            const fields=new Map(calls.at(-1).fields);
            if(fields.get('settings[integration_layout]')!==choice||fields.get('settings[environment]')!==environment||fields.has('settings[production_layout]'))throw Error('Combinação de ambiente e versão não foi enviada corretamente');
        }
    }
    dom.window.close();
    const futureFixture=String.raw`namespace NfseNacional {function time():int{return \strtotime('2027-01-01T03:00:00Z');}} namespace {$fixture=$argv[1];unset($argv[1]);require $fixture;}`;
    const futureHtml=cp.execFileSync(process.env.PHP_BIN||'php',['-r',futureFixture,path.join(__dirname,'fixtures/provider_address_view.php')],{encoding:'utf8'});
    const future=new JSDOM(futureHtml),fd=future.window.document;
    const futureVersion=fd.querySelector('[name="settings[integration_layout]"]');
    if(!futureVersion.querySelector('[value="1.01"]').disabled||futureVersion.value!=='1.02'||futureVersion.querySelector('[value="1.02"]').disabled)throw Error('Após o corte, 1.01 deve ficar apenas no histórico e 1.02 disponível');
    const futureButtons=fd.querySelectorAll('[data-nfse-schema-refresh]');
    if(!futureButtons[0].disabled||futureButtons[1].disabled||!futureButtons[2].disabled||futureButtons[3].disabled)throw Error('Pacotes 1.01 históricos não devem oferecer atualização após o corte');
    future.window.close();console.log('OK: seletor único real, seis combinações, preservação de versão e corte de 2027 nos dois ambientes.');
})().catch(e=>{console.error(e);process.exit(1);});
