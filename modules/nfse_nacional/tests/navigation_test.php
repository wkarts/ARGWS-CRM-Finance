<?php
declare(strict_types=1);
define('BASEPATH',__DIR__);
require dirname(__DIR__).'/autoload.php';
use NfseNacional\Navigation;
use NfseNacional\Config;
$base='https://crm.example.test/company-a/admin/';$checks=0;
function navCheck($ok,$label){if(!$ok)throw new RuntimeException($label);++$GLOBALS['checks'];}
foreach(['invoices#143','invoices?status=2#143','clients/client/7?group=nfse_nacional#nfse-client-documents','nfse_nacional','nfse_nacional/reports','nfse_nacional/national/received','nfse_nacional/logs?correlation_id=test'] as $path){$url=$base.$path;navCheck(Navigation::safeReturn($url,$base)===$url,'retain local consultation URL with query/hash');}
foreach(['https://evil.example/admin/invoices','https://crm.example.test/company-b/admin/invoices','https://user@crm.example.test/company-a/admin/invoices',$base.'../admin/invoices',$base.'%2e%2e/invoices',$base.'invoices/delete/7',$base.'nfse_nacional/transmit/7','javascript:alert(1)',$base."invoices\r\nX:1",['invalid']] as $bad){navCheck(Navigation::safeReturn($bad,$base)===null,'reject foreign company, external origin, mutation routes or malformed input');}
$fromInvoices=Navigation::destination([$base.'invoices#143'],$base,143);
navCheck($fromInvoices['label']==='Voltar às faturas'&&str_ends_with($fromInvoices['url'],'#143'),'invoice origin preserves selected invoice');
navCheck(Navigation::destination([$base.'clients/client/7?group=nfse_nacional'],$base,143)['label']==='Voltar ao cliente','client origin has appropriate label');
navCheck(Navigation::destination([],$base,143)['url']===$base.'invoices#143','direct access falls back to invoice list');
navCheck(Navigation::destination([$base.'nfse_nacional/document/77'],$base,143,$base.'nfse_nacional/document/77')['url']===$base.'invoices#143','current document cannot become its own return destination');
navCheck(Config::merge([])['invoice_column_position']==='last','default grid position is last');
foreach(['last','after:0','after:8','after:499'] as $position){navCheck(Config::sanitize(['invoice_column_position'=>$position])['invoice_column_position']===$position,'accept valid display position');}
foreach(['before:0','after:-1','after:500','after:01','after:1<script>',[]] as $position){$failed=false;try{Config::sanitize(['invoice_column_position'=>$position]);}catch(InvalidArgumentException $e){$failed=true;}navCheck($failed,'reject malformed position');}
echo "OK: $checks verificações de retorno seguro e preferência de posição.\n";
