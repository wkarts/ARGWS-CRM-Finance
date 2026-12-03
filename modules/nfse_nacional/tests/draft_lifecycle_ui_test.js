'use strict';
require('./ui_confirmation_autoaccept');
const fs = require('fs'), path = require('path'), cp = require('child_process'), {JSDOM} = require('jsdom');
const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'assets/nfse_nacional.js'), 'utf8');
const fixture = String.raw`
define('BASEPATH', __DIR__); require $argv[1].'/autoload.php';
function admin_url($v){return 'https://crm.example.test/admin/'.$v;}
function nfse_nacional_invoice_allowed($id){return $id===41;}
function nfse_nacional_can($cap){return true;}
function &get_instance(){static $ci;return $ci??=(object)['security'=>new class{function get_csrf_token_name(){return 'csrf';}function get_csrf_hash(){return 'one';}}];}
$invoice=['id'=>41,'clientid'=>7,'status'=>1];$environment='2';$can=['create'=>true,'transmit'=>true];
require $argv[1].'/views/invoice_panel.php';
`;
const html = cp.execFileSync(process.env.PHP_BIN || 'php', ['-r', fixture, root], {encoding:'utf8'});
const pause = () => new Promise(r => setTimeout(r, 30));
(async () => {
    const view = new JSDOM(html, {url:'https://crm.example.test/admin/invoices/41', runScripts:'outside-only'});
    const {window:w} = view, d = w.document, seen=[];
    w.HTMLElement.prototype.scrollIntoView=function(){};
    w.confirm=()=>true;
    w.fetch=async (url, init) => {
        seen.push([new URL(url).pathname,init.body.get('fiscal_competence')]);
        return {ok:true, json:async()=>({ok:true, data:{}})};
    };
    w.eval(source);
    d.dispatchEvent(new w.Event('DOMContentLoaded'));
    const input = d.querySelector('[data-nfse-prepare-competence]');
    const buttons = d.querySelectorAll('[data-nfse-use-competence]');
    if (buttons.length !== 2 || !input || input.type !== 'date' || input.required) throw Error('missing optional competence');
    input.value='2026-10-30';
    for (const button of buttons) { button.click(); await pause(); }
    input.value=''; buttons[0].click(); await pause();
    if (JSON.stringify(seen) !== JSON.stringify([['/admin/nfse_nacional/prepare/41','2026-10-30'], ['/admin/nfse_nacional/emit_invoice/41','2026-10-30'], ['/admin/nfse_nacional/prepare/41', null]])) {
        throw Error('explicit competence must reach both real browser actions; blank applies server default: '+JSON.stringify(seen));
    }
    view.window.close();
    console.log('OK: a escolha de competência da fatura chega às ações reais de rascunho e emissão; escolha vazia preserva a sugestão.');
})().catch(error=>{console.error(error);process.exit(1);});
