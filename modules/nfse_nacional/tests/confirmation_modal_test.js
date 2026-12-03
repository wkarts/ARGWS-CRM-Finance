'use strict';
const fs=require('fs'),path=require('path'),{JSDOM}=require('jsdom');
const source=fs.readFileSync(path.join(__dirname,'../assets/nfse_nacional.js'),'utf8');
const wait=()=>new Promise(r=>setTimeout(r,20));
function check(ok,msg){if(!ok)throw Error(msg);}
(async()=>{
 for(const bootstrap of [false,true]){
  const dom=new JSDOM(`<style>.modal{z-index:100000!important}.modal-backdrop{z-index:99999!important}</style><div id="old-backdrop" class="modal-backdrop in" style="z-index:399990!important"></div><div id="foreign" class="modal in" style="display:block;z-index:700000!important"></div><div id="parent" class="modal in" style="display:block;z-index:400000!important"><div class="nfse-root"><div class="nfse-feedback" hidden></div><button id="delete" class="nfse-action" data-nfse-url="/admin/nfse_nacional/delete_draft/8" data-nfse-confirm="Excluir &lt;img src=x onerror=bad&gt;?">Excluir</button><form data-nfse-form="target-remove" action="/admin/nfse_nacional/automation_target"><button id="remove" type="submit">Remover</button></form><form id="nfse-document-form" data-nfse-form="document" data-can-save="1" action="/admin/nfse_nacional/save/8"><button id="emit" type="button" data-nfse-document-action="transmit" data-nfse-url="/admin/nfse_nacional/transmit/8">Emitir</button></form></div></div>`,{url:'https://crm.example.test/admin/nfse_nacional/document/8',runScripts:'outside-only'});
  const w=dom.window,d=w.document,posts=[];w.HTMLElement.prototype.scrollIntoView=function(){};
  w.confirm=()=>{throw Error('Browser confirmation forbidden');};w.alert=()=>{throw Error('Browser alert forbidden');};
  if(bootstrap){w.eval(fs.readFileSync(require.resolve('jquery'),'utf8'));w.eval(fs.readFileSync(require.resolve('bootstrap/dist/js/bootstrap.js'),'utf8'));w.jQuery.support.transition=false;w.jQuery(d).on('shown.bs.modal.themeFixture',function(e){e.target.style.setProperty('z-index','100050','important');});}
  w.fetch=async(url,opts)=>{posts.push(new URL(url).pathname);return {ok:true,json:async()=>({ok:true,message:'OK',data:{}})};};w.eval(source);d.dispatchEvent(new w.Event('DOMContentLoaded'));await wait();if(bootstrap)w.jQuery.support.transition=false;
  const origin=d.getElementById('delete');origin.click();origin.click();await wait();
  check(d.querySelectorAll('#nfse-confirm-modal').length===1&&posts.length===0,'one dialog and no POST before confirmation');
  const layer=e=>parseInt(w.getComputedStyle(e).zIndex,10);
  let confirmation=d.getElementById('nfse-confirm-modal'),shade=d.querySelector('.nfse-confirm-backdrop');
  check(layer(confirmation)>700000&&layer(shade)>700000&&layer(confirmation)>layer(shade),'confirmation and its backdrop must overlay every active modal despite theme handlers');
  d.getElementById('foreign').style.setProperty('z-index','900000','important');await wait();
  check(layer(confirmation)>900000&&layer(shade)>900000,'late changes to modal layers cannot cover confirmation');
  origin.focus();check(confirmation.contains(d.activeElement),'background modal cannot steal focus');
  check(!d.querySelector('#nfse-confirm-modal img')&&d.getElementById('nfse-confirm-message').textContent.includes('<img'),'confirmation message must be plain text');
  d.querySelector('[data-nfse-confirm-cancel]').click();await wait();check(posts.length===0&&!d.getElementById('nfse-confirm-modal'),'cancel does not write: '+JSON.stringify({bootstrap,posts,modal:!!d.getElementById('nfse-confirm-modal')}));
  check(d.body.classList.contains('modal-open')&&d.activeElement===origin,'nested modal and origin focus preserved');
  check(d.getElementById('parent').isConnected&&d.getElementById('old-backdrop').isConnected&&!d.getElementById('old-backdrop').classList.contains('nfse-confirm-backdrop')&&layer(d.getElementById('old-backdrop'))===399990,'underlying modal and backdrop must remain unchanged');
  origin.click();await wait();d.getElementById('nfse-confirm-modal').dispatchEvent(new w.KeyboardEvent('keydown',{key:'Escape',bubbles:true}));await wait();check(posts.length===0&&!d.getElementById('nfse-confirm-modal'),'Esc cancels');
  origin.click();await wait();d.querySelector('[data-nfse-confirm-accept]').click();await wait();check(posts.length===1&&posts[0].includes('delete_draft/8'),'confirm sends exactly one selected action');
  d.getElementById('remove').click();await wait();check(posts.length===1&&d.getElementById('nfse-confirm-modal'),'form mutations also use module dialog');d.querySelector('[data-nfse-confirm-cancel]').click();await wait();
  d.getElementById('emit').click();await wait();check(posts.length===1,'emission cannot save or transmit before confirmation');d.querySelector('[data-nfse-confirm-accept]').click();await wait();check(posts.length===3&&posts[1].includes('/save/8')&&posts[2].includes('/transmit/8'),'confirmed emission retains save-before-transmit flow');
  dom.window.close();
 }
 console.log('OK: Bootstrap and local modal, deduplication, cancellation, Esc, safe text, focus, nested modal, forms and one confirmed emission.');
})().catch(e=>{console.error(e);process.exitCode=1;});
