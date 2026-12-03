'use strict';
// Unrelated UI regression suites auto-answer the real module component. Dedicated tests exercise each choice.
const jsdom=require('jsdom'), Original=jsdom.JSDOM;
jsdom.JSDOM=class extends Original {
 constructor(...args){super(...args);const w=this.window,d=w.document;
  new w.MutationObserver(()=>{
   const m=d.getElementById('nfse-confirm-modal');if(!m||m.dataset.fixtureAnswered)return;m.dataset.fixtureAnswered='1';
   let answer=true;const fn=w.confirm;
   if(typeof fn==='function'&&!String(fn).includes('notImplemented'))answer=fn(m.querySelector('#nfse-confirm-message').textContent)!==false;
   m.querySelector(answer?'[data-nfse-confirm-accept]':'[data-nfse-confirm-cancel]').click();
   if(m.isConnected&&w.jQuery)w.jQuery(m).trigger('hidden.bs.modal');
  }).observe(d,{childList:true,subtree:true});
 }
};
