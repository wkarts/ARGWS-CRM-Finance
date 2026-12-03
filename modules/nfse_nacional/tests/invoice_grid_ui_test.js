'use strict';
require('./ui_confirmation_autoaccept');
const fs=require('fs'),path=require('path'),cp=require('child_process'),{JSDOM}=require('jsdom');
const root=path.resolve(__dirname,'..');
const fixture=String.raw`
define('BASEPATH',__DIR__);
function nfse_nacional_can($c){return true;}
function nfse_nacional_scope(){return [];}
function nfse_nacional_invoice_allowed($id){return in_array($id,[101,102],true);}
function admin_url($p){return 'https://crm.example.test/admin/'.$p;}
function nfse_nacional_model(){return new class{function invoiceGridDocument($id){return $id===101?['id'=>77,'invoice_id'=>101,'status'=>'authorized','access_key'=>'test']:null;}};}
require $argv[1].'/helpers/nfse_nacional_integration_helper.php';
$headers=nfse_nacional_invoice_table_columns(['Fatura','Valor','Cliente','Campo personalizado']);
$rows=[];foreach([101,102] as $id){$rows[]=nfse_nacional_invoice_table_row(['<a href="#'.$id.'">FAT-'.$id.'</a>','R$ 100,00','Cliente','Conteúdo personalizado'],['id'=>$id,'status'=>2]);}
echo json_encode(['headers'=>$headers,'rows'=>$rows]);
`;
const data=JSON.parse(cp.execFileSync(process.env.PHP_BIN||'php',['-r',fixture,root],{encoding:'utf8'}));
const pause=()=>new Promise(r=>setTimeout(r,30));
(async()=>{
 const dom=new JSDOM('<table class="table-invoices"><thead><tr></tr></thead><tbody></tbody></table>',{url:'https://crm.example.test/admin/invoices',runScripts:'outside-only'}),w=dom.window,d=w.document;
 const $=require('jquery')(w);w.jQuery=w.$=$;w.eval(fs.readFileSync(require.resolve('datatables.net/js/jquery.dataTables.js'),'utf8'));
 let checks=0;function check(ok,msg){if(!ok)throw Error(msg);checks++;}
 for(const item of data.headers){const th=d.createElement('th');th.textContent=typeof item==='string'?item:item.name;if(typeof item==='object')for(const [k,v] of Object.entries(item.th_attrs))th.setAttribute(k,v);d.querySelector('thead tr').append(th);}
 const requests=[];const table=$('.table-invoices').DataTable({serverSide:true,ordering:true,searching:true,ajax:(q,done)=>{requests.push(q);done({draw:q.draw,recordsTotal:2,recordsFiltered:2,data:data.rows});}});
 w.eval(fs.readFileSync(path.join(root,'assets/nfse_nacional.js'),'utf8'));d.dispatchEvent(new w.Event('DOMContentLoaded'));
 await pause();
 check(d.querySelector('.table-invoices').parentElement.classList.contains('nfse-invoice-grid-scroll')&&d.querySelector('tbody tr:first-child td:last-child').classList.contains('nfse-grid-column'),'ações possuem rolagem e coluna fixada no painel reduzido');
 const nativeScroll=d.createElement('div');nativeScroll.className='table-responsive';const tableElement=d.querySelector('.table-invoices');tableElement.before(nativeScroll);nativeScroll.append(tableElement);await pause();
 check(d.querySelectorAll('.nfse-invoice-grid-scroll').length===1&&tableElement.parentElement===nativeScroll&&nativeScroll.classList.contains('nfse-invoice-grid-scroll'),'rolagem nativa criada depois da inicialização substitui contêiner temporário sem aninhamento');
 check(d.querySelectorAll('thead th').length===5&&d.querySelectorAll('tbody tr:first-child td').length===5,'DataTables real recebe cabeçalho e células alinhados');
 check(d.querySelector('tbody tr:first-child td:first-child').textContent==='FAT-101'&&!d.querySelector('tbody tr:first-child td:first-child [data-nfse-grid-action]'),'célula da fatura fica sem botão e mantém número');
 const cell=d.querySelector('tbody tr:first-child td:last-child');
 check(cell.querySelectorAll('a').length===4&&cell.textContent.trim()===''&&Array.from(cell.querySelectorAll('a')).every(a=>a.title&&a.getAttribute('aria-label')===a.title),'quatro ações usam somente ícones com title e nome acessível');
 check(cell.querySelector('a[href$="/preview/77"]')&&cell.querySelector('a[href$="/download/77/pdf"]')&&cell.querySelector('a[href$="/print_document/77"]'),'atalhos da nota autorizada apontam ao documento correto');
 check(d.querySelectorAll('tbody tr:last-child td:last-child a').length===1,'sem nota emitida há somente acesso à emissão/consulta');
 check(d.querySelector('tbody tr:first-child td:nth-child(4)').textContent==='Conteúdo personalizado','campo personalizado conserva sua posição e valor');
 table.order([1,'asc']).draw();await pause();
 check(requests.at(-1).order[0].column===1&&requests.at(-1).columns.length===5&&!requests.at(-1).columns[4].orderable,'ordenação de valor mantém índice financeiro e ações são não ordenáveis');
 table.search('Cliente').draw();await pause();
 check(requests.at(-1).search.value==='Cliente'&&d.querySelectorAll('[data-nfse-grid-action]').length===2&&d.querySelectorAll('[data-nfse-invoice-column]').length===1,'pesquisa/redraw não duplicam coluna nem ações');
 table.column(2).visible(false);table.column(2).visible(true);check(d.querySelectorAll('tbody tr:first-child td').length===5,'alternar visibilidade mantém alinhamento nativo');
 check(Array.from(cell.querySelectorAll('a')).every(a=>!a.href.includes('/emit_invoice/')&&!a.href.includes('/transmit/')),'atalhos da grade não transmitem documentos');
 const actionHeader=d.querySelector('[data-nfse-invoice-column]');
 actionHeader.dataset.nfseColumnPosition='after:0';table.draw(false);await pause();
 check(d.querySelector('thead tr').children[1]===actionHeader&&d.querySelector('tbody tr:first-child').children[1].querySelector('[data-nfse-grid-cell]'),'opção após Fatura move cabeçalho e células juntos');
 check(table.cell(0,1).data()==='R$ 100,00'&&table.column(1).header().textContent==='Valor','posição visual não altera índices e dados financeiros internos');
 table.order([1,'desc']).draw();await pause();check(requests.at(-1).order[0].column===1&&d.querySelector('thead tr').children[1]===actionHeader,'ordenação e redraw preservam posição escolhida sem mudar índice enviado ao servidor');
 actionHeader.dataset.nfseColumnPosition='after:2';table.draw(false);await pause();
 check(d.querySelector('thead tr').children[3]===actionHeader,'é possível posicionar após outra coluna');
 table.column(2).visible(false);await pause();check(d.querySelector('thead tr').children[2]===actionHeader,'coluna-alvo oculta posiciona após a anterior visível');
 table.column(2).visible(true);await pause();check(d.querySelector('thead tr').children[3]===actionHeader,'reexibir coluna-alvo restaura posição relativa');
 actionHeader.dataset.nfseColumnPosition='after:3';table.draw(false);await pause();check(d.querySelector('thead tr').lastElementChild===actionHeader,'campo personalizado também pode ser selecionado');
 actionHeader.dataset.nfseColumnPosition='after:499';table.draw(false);await pause();check(actionHeader.hasAttribute('data-nfse-position-last'),'alvo inexistente utiliza posição final segura');
 actionHeader.dataset.nfseColumnPosition='last';table.draw(false);await pause();check(d.querySelectorAll('[data-nfse-invoice-column]').length===1&&d.querySelector('thead tr').lastElementChild===actionHeader,'retorno ao padrão não duplica nem perde colunas');
 table.destroy();dom.window.close();console.log(`OK: ${checks} verificações da coluna NFS-e com DataTables real, ícones, dicas, links, pesquisa e ordenação.`);
})().catch(e=>{console.error(e);process.exit(1);});
