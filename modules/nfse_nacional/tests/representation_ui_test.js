'use strict';
const fs=require('fs'),path=require('path'),cp=require('child_process'),assert=require('assert'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
const fixture=String.raw`
define('BASEPATH',__DIR__);require $argv[1].'/autoload.php';
function admin_url($p=''){return 'https://crm.example.test/admin/'.$p;}
function nfse_nacional_can($cap){return true;}
function &get_instance(){static $ci;return $ci??=(object)['security'=>new class{function get_csrf_token_name(){return 'csrf';}function get_csrf_hash(){return 'one';}}];}
$settings=\NfseNacional\Config::defaults();$settings['auth_unified']='1';$settings['certificate_role']='representative';$settings['provider']['tax_id']='11222333000181';
$certificate=['tax_id'=>'11144477735','subject'=>'Representante sintético'];$certificate_state=['available'=>true];
echo '<!doctype html><html><body><form>';require $argv[1].'/views/settings.php';echo '</form></body></html>';
`;
const html=cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'});
const dom=new JSDOM(html,{url:'https://crm.example.test/admin/settings',runScripts:'outside-only'}),w=dom.window,d=w.document;
w.HTMLElement.prototype.scrollIntoView=function(){};
const calls=[];let reject=false;
w.fetch=async(url,opts)=>{calls.push({url,opts});return {ok:!reject,status:reject?422:200,json:async()=>reject?{ok:false,message:'Consulta recusada.',errors:[{code:'E2245',message:'Procuração ausente.'}],csrf:{name:'csrf',hash:'three'}}:{ok:true,message:'Consulta ao ADN concluída. Modalidade: procuração. NSU preservado.',data:{query_type:'Procuracao'},csrf:{name:'csrf',hash:'two'}}};};
w.eval(fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8'));d.dispatchEvent(new w.Event('DOMContentLoaded'));
const pause=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 assert.equal(calls.length,0,'abrir configurações não chama API');
 assert.equal(d.querySelectorAll('[name="settings[certificate_role]"]').length,1);
 assert.equal(d.querySelector('[name="settings[certificate_role]"]').value,'representative');
 const tab=d.querySelector('#nfse-settings-certificate');assert(tab.textContent.includes('11222333000181')&&tab.textContent.includes('11144477735'),'representado e titular distintos visíveis');
 const button=d.querySelector('[data-nfse-access-check]');button.click();button.click();await pause();
 assert.equal(calls.length,1,'duplo clique não duplica teste');assert.equal(calls[0].opts.method,'POST');assert.equal(calls[0].opts.body.get('csrf'),'one');
 assert(calls[0].url.endsWith('/check_national_access'));assert.equal(calls[0].opts.body.get('settings[certificate_role]'),null,'teste usa configuração salva');
 assert(!d.querySelector('.nfse-confirm-modal'),'consulta de acesso não abre confirmação de emissão');
 assert(d.querySelector('.nfse-feedback').textContent.includes('NSU preservado'));
 reject=true;button.click();await pause();assert.equal(calls.length,2);assert.equal(calls[1].opts.body.get('csrf'),'two');
 assert(d.querySelector('.nfse-feedback').textContent.includes('E2245'));assert(!button.disabled);
 assert.equal(d.querySelector('[name="settings[certificate_role]"]').value,'representative','erro não muda configuração');
 dom.window.close();console.log('OK: seleção única, identidades distintas, teste explícito sem emissão, CSRF, duplo clique e recusa de procuração.');
})().catch(e=>{dom.window.close();console.error(e);process.exitCode=1;});
