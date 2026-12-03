<?php
defined('BASEPATH') or exit('No direct script access allowed');
require __DIR__.'/_ui_helpers.php';
$filters=$nfseArray($filters??[]);$report=$nfseArray($report??[]);$rows=$report['rows']??[];$sources=\NfseNacional\Reports::sources();
$grouped=($filters['group']??'documents')!=='documents';
$url=static function(array $extra=[])use($filters):string{return admin_url('nfse_nacional/reports').'?'.http_build_query(array_merge(array_intersect_key($filters,array_flip(['source','environment','status','date_from','date_to','search','basis','group'])),$extra),'','&',PHP_QUERY_RFC3986);};
init_head();
?>
<div id="wrapper"><div class="content nfse-root nfse-documents-page">
<div class="row mbot15"><div class="col-sm-7"><h4 class="no-mtop">Relatórios da NFS-e</h4><p class="text-muted no-mbot">Consulte documentos, valores e situações por período, tomador e origem.</p></div><div class="col-sm-5 text-right nfse-no-print">
<?php if(nfse_nacional_can('report_package')): ?><a class="btn btn-default btn-sm" href="<?php echo $e(admin_url('nfse_nacional/accounting')); ?>">Pacote mensal</a><?php endif; ?>
<?php if(nfse_nacional_can('report_export')): ?><a class="btn btn-default btn-sm" href="<?php echo $e($url(['export'=>'csv'])); ?>"><i class="fa fa-download" aria-hidden="true"></i> Exportar CSV</a><?php endif; ?>
<?php if(nfse_nacional_can('report_export')): ?><a class="btn btn-default btn-sm" href="<?php echo $e($url(['export'=>'pdf'])); ?>" target="_blank" rel="noopener noreferrer"><i class="fa fa-file-pdf" aria-hidden="true"></i> Gerar PDF / imprimir</a><?php endif; ?></div></div>
<?php if(!empty($page_error)): ?><div class="alert alert-warning"><?php echo $e($page_error); ?></div><?php endif; ?>
<div class="panel_s nfse-no-print"><div class="panel-body">
<form action="<?php echo $e(admin_url('nfse_nacional/reports')); ?>" method="get" aria-label="Filtros do relatório NFS-e">
<div class="row">
<div class="col-sm-6 col-md-3"><?php $nfseSelect('source','Origem',$filters['source']??'', $sources); ?></div>
<div class="col-sm-6 col-md-3"><?php $nfseSelect('group','Relatório',$filters['group']??'documents',['documents'=>'Documentos detalhados','month'=>'Consolidado mensal','recipient'=>'Por tomador','status'=>'Por situação']); ?></div>
<div class="col-sm-6 col-md-3"><?php $nfseSelect('environment','Ambiente',$filters['environment']??'1',['1'=>'Produção','2'=>'Homologação']); ?></div>
<div class="col-sm-6 col-md-3"><?php $nfseSelect('status','Situação',$filters['status']??'',[''=>'Todas','authorized'=>'Autorizadas','cancelled'=>'Canceladas','draft'=>'Rascunhos','ready'=>'Validadas','rejected'=>'Rejeitadas','processing'=>'Em processamento','uncertain'=>'A consultar']); ?></div>
</div><div class="row">
<div class="col-sm-6 col-md-3"><?php $nfseSelect('basis','Período por',$filters['basis']??'competence',['competence'=>'Competência','emission'=>'Emissão / criação no CRM']); ?></div>
<div class="col-sm-6 col-md-3"><?php $nfseInput('date_from','Data inicial',$filters['date_from']??'',['type'=>'date']); ?></div>
<div class="col-sm-6 col-md-3"><?php $nfseInput('date_to','Data final',$filters['date_to']??'',['type'=>'date']); ?></div>
<div class="col-sm-6 col-md-3"><?php $nfseInput('search','Tomador, cliente ou documento',$filters['search']??'',['type'=>'search','placeholder'=>'Procurar:','maxlength'=>100]); ?></div>
</div><div class="text-right"><button type="submit" class="btn btn-default btn-sm"><i class="fa fa-search" aria-hidden="true"></i> Gerar relatório</button> <a class="btn btn-default btn-sm" href="<?php echo $e(admin_url('nfse_nacional/reports')); ?>">Limpar filtros</a></div>
</form></div></div>
<div class="row nfse-document-summary">
<?php foreach(['authorized'=>'Autorizadas','cancelled'=>'Canceladas','draft'=>'Rascunhos','rejected'=>'Rejeitadas'] as $key=>$label):$summary=$report['summary'][$key]??['count'=>0,'amount'=>0]; if($key==='draft'){ $label='Rascunhos / pendências';foreach(['ready','processing','uncertain'] as $pending){$summary['count']+=(int)($report['summary'][$pending]['count']??0);$summary['amount']+=(int)($report['summary'][$pending]['amount']??0);}} ?>
<div class="col-sm-6 col-md-3"><div class="panel_s"><div class="panel-body"><span class="text-muted"><?php echo $e($label); ?></span><strong class="pull-right"><?php echo (int)$summary['count']; ?></strong><div class="small mtop5"><?php echo $e($nfseMoney(\NfseNacional\Decimal::fromMinor((int)$summary['amount']))); ?></div></div></div></div>
<?php endforeach; ?></div>
<div class="panel_s"><div class="panel-body">
<p class="text-muted small"><?php echo $e($sources[$filters['source']??'']??''); ?> · <?php if ($nfseEnvironmentText($filters['environment']??'') !== ''): ?><?php echo $e($nfseEnvironmentText($filters['environment']??'')); ?> ·<?php endif; ?> <?php echo $e($nfseDate($filters['date_from']??'')); ?> a <?php echo $e($nfseDate($filters['date_to']??'')); ?> · <?php echo (int)($report['total']??0); ?> <?php echo (int)($report['total']??0) === 1 ? 'documento' : 'documentos'; ?> no filtro</p>
<?php if(!$rows): ?><p class="text-muted">Nenhum documento nesta consulta.</p><?php else: ?>
<div class="table-responsive"><table class="table table-hover" aria-label="Resultado do relatório NFS-e"><thead><tr>
<?php if($grouped): ?><th>Agrupamento</th><th class="text-right">Documentos</th><th class="text-right">Autorizadas</th><th class="text-right">Canceladas</th><th class="text-right">Pendentes</th>
<?php else: ?><th>Documento</th><th>Tomador / cliente / fatura</th><th>Data</th><th>Situação</th><th class="text-right">Serviços</th><?php endif; ?></tr></thead><tbody>
<?php foreach($rows as $row): ?>
<tr><?php if($grouped): ?><td><?php echo $e($row['label']); ?><div class="small text-muted"><?php echo $e($row['tax_id']); ?></div></td><td class="text-right"><?php echo (int)$row['count']; ?></td><?php foreach(['authorized','cancelled','pending'] as $amount): ?><td class="text-right nfse-amount"><?php echo $e($nfseMoney(\NfseNacional\Decimal::fromMinor($row[$amount]))); ?></td><?php endforeach; ?>
<?php else:$crm=($filters['source']??'')==='crm';$documentUrl=admin_url('nfse_nacional/'.($crm?'document/':'national_preview/').(int)$row['id']); ?>
<td><a href="<?php echo $e($documentUrl); ?>"<?php echo !$crm?' target="_blank" rel="noopener noreferrer"':''; ?>><?php echo !empty($row['nfse_number'])?'NFS-e '.$e($row['nfse_number']):'Rascunho #'.(int)$row['id']; ?></a></td>
<td><strong><?php echo $e($row['recipient_name']); ?></strong><?php if(!empty($row['recipient_tax_id'])): ?><div class="small text-muted"><?php echo $e($row['recipient_tax_id']); ?></div><?php endif; ?><?php if($crm): ?><div class="small text-muted">Cliente: <?php echo $e($row['client_name']??'Cadastro indisponível'); ?></div><div class="small text-muted">Fatura #<?php echo (int)($row['invoice_id']??0); ?></div><?php elseif(($filters['source']??'')==='received'): ?><div class="small text-muted">Prestador: <?php echo $e($row['provider_name']??''); ?></div><?php endif; ?></td>
<td><?php echo $e($nfseDate($row['report_date'])); ?></td><td><span class="label <?php echo $e($nfseStatusClass($row['status'])); ?>"><?php echo $e(nfse_nacional_status_label($row['status'])); ?></span></td><td class="text-right nfse-amount"><?php echo $e($nfseMoney($row['service_amount'])); ?></td>
<?php endif; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<nav class="text-right nfse-no-print" aria-label="Páginas do relatório"><ul class="pagination mbot0"><?php if(($report['page']??1)>1): ?><li><a href="<?php echo $e($url(['page'=>$report['page']-1])); ?>">Anterior</a></li><?php endif; ?><li class="active"><span><?php echo (int)($report['page']??1); ?> / <?php echo (int)($report['pages']??1); ?></span></li><?php if(($report['page']??1)<($report['pages']??1)): ?><li><a href="<?php echo $e($url(['page'=>$report['page']+1])); ?>">Próxima</a></li><?php endif; ?></ul></nav>
<p class="help-block small no-mbot">Valores fiscais separados por situação. Canceladas e rascunhos não integram o valor das autorizadas. Origens são consultadas separadamente para evitar dupla contagem entre CRM e acervo nacional. O PDF e o CSV incluem todos os registros da consulta filtrada.</p>
</div></div></div></div><?php init_tail(); ?>
