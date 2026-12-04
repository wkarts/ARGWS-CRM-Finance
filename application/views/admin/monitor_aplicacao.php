<?php
defined('BASEPATH') or exit('No direct script access allowed');
init_head();
$labels = [
    'ok'=>'Operacional', 'falha'=>'Falha', 'aguardando'=>'Aguardando instalação', 'desativado'=>'Desativado',
    'active'=>'Ativa', 'suspended'=>'Suspensa', 'maintenance'=>'Em manutenção', 'draft'=>'Rascunho',
    'failed'=>'Falhou', 'running'=>'Em execução', 'pending'=>'Pendente', 'queued'=>'Na fila',
    'success'=>'Concluído', 'completed'=>'Concluído', 'done'=>'Concluído', 'interrupted'=>'Interrompido',
    'company_import'=>'Cadastro em massa', 'module_change'=>'Alteração de módulo', 'restore'=>'Restauração',
    'manutencao'=>'Manutenção do Multiempresa', 'provisionamento'=>'Provisionamento de bancos',
    'multiempresa'=>'Entrada no Multiempresa', 'aplicacao'=>'Aplicação', 'execucao'=>'Execução do Multiempresa',
];
$label = static fn($value) => $labels[$value] ?? ucfirst((string)$value);
$date = static fn($value) => $value ? date('d/m/Y H:i:s', (int)$value) : 'Sem registro';
$number = static fn($value) => is_numeric($value) ? number_format((float)$value, 0, ',', '.') : 'Indisponível';
$mysql = $report['mysql'];
?>
<div id="wrapper">
<div class="content">
<div class="panel_s"><div class="panel-body">
    <div class="pull-right">
        <a class="btn btn-default" href="<?= e(admin_url('monitor_aplicacao')); ?>">Atualizar</a>
        <a class="btn btn-primary" href="<?= e(admin_url('monitor_aplicacao/exportar')); ?>">Baixar diagnóstico</a>
    </div>
    <h4 class="no-margin"><?= e($title); ?></h4>
    <p class="text-muted mtop10">Coleta de <?= e($date(strtotime($report['collected_at']))); ?> (<?= e($report['timezone']); ?>)</p>
    <?php if ($report['unavailable']) { ?>
        <div class="alert alert-warning">Dados indisponíveis nesta coleta: <?= e(implode(', ', $report['unavailable'])); ?>.</div>
    <?php } ?>
    <ul class="nav nav-tabs" role="tablist">
    <?php foreach (['geral'=>'Visão geral', 'eventos'=>'Eventos', 'fila'=>'Lotes e filas', 'modulos'=>'Módulos', 'mysql'=>'Histórico MySQL'] as $id=>$name) { ?>
        <li role="presentation" class="<?= $id === 'geral' ? 'active' : ''; ?>"><a href="#<?= e($id); ?>" role="tab" data-toggle="tab"><?= e($name); ?></a></li>
    <?php } ?>
    </ul>
    <div class="tab-content mtop20">
    <div class="tab-pane active" id="geral" role="tabpanel">
        <div class="row"><div class="col-md-6">
            <h4>Aplicação</h4>
            <table class="table"><tbody>
            <?php foreach ([
                'Versão do CRM'=>$report['crm'], 'Migração aplicada'=>$report['schema'] ?? 'Indisponível',
                'PHP'=>$report['php'].' ('.$report['runtime'].')',
                'Ambiente'=>$report['docker'] ? 'Docker' : 'Instalação PHP',
                'Último cron do CRM'=>$date($report['last_cron']),
                'Espaço livre no disco de logs'=>isset($report['disk_free_bytes']) ? number_format($report['disk_free_bytes']/1073741824, 1, ',', '.').' GiB' : 'Indisponível',
            ] as $name=>$value) { ?><tr><th><?= e($name); ?></th><td><?= e($value); ?></td></tr><?php } ?>
            </tbody></table>
        </div><div class="col-md-6">
            <h4>Servidor MySQL</h4>
            <table class="table"><tbody>
            <?php foreach ([
                'Versão'=>$mysql['version'] ?? 'Indisponível', 'Conexões abertas'=>$number($mysql['Threads_connected'] ?? null),
                'Limite de conexões'=>$number($mysql['capacity'] ?? null),
                'Pico desde a inicialização'=>$number($mysql['Max_used_connections'] ?? null),
                'Conexões recusadas por limite'=>$number($mysql['Connection_errors_max_connections'] ?? null),
                'Servidor em execução desde'=>isset($mysql['Uptime']) ? $date(strtotime($report['collected_at']) - $mysql['Uptime']) : 'Indisponível',
            ] as $name=>$value) { ?><tr><th><?= e($name); ?></th><td><?= e($value); ?></td></tr><?php } ?>
            </tbody></table>
        </div></div>
        <h4>Serviços do Multiempresa</h4>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Serviço</th><th>Situação</th><th>Último sinal</th><th>Código</th></tr></thead><tbody>
        <?php foreach ($report['services'] as $key=>$service) { ?><tr><td><?= e($label($key)); ?></td><td><?= e($label($service['state'])); ?></td><td><?= e($date($service['last']['time'] ?? null)); ?></td><td><?= e(($service['last']['code'] ?? 0) ?: '—'); ?></td></tr><?php } ?>
        </tbody></table></div>
        <?php if ($report['docker']) { ?>
            <p class="text-muted">Se o painel ficar indisponível, os volumes do Compose de produção guardam o diagnóstico em <code>./storage/application_logs/monitor.php</code> e <code>./storage/company_provisioning/monitor.php</code>. O arquivo anterior em cada pasta se chama <code>monitor-anterior.php</code>.</p>
        <?php } ?>
    </div>
    <div class="tab-pane" id="eventos" role="tabpanel">
        <p>Até 250 eventos recentes da aplicação e do Multiempresa.</p>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Horário</th><th>Origem</th><th>Etapa ou motivo</th><th>Situação</th><th>Código</th><th>Empresa / execução</th></tr></thead><tbody>
        <?php foreach ($report['events'] as $event) { ?><tr><td><?= e($date($event['time'])); ?></td><td><?= e($label($event['source'])); ?></td><td><?= e(implode(' · ',array_filter([$event['reason'],$event['cause'] ?? '']))); ?></td><td><?= e($label($event['state'])); ?></td><td><?= e($event['code'] ?: '—'); ?></td><td><?= e(implode(' / ',array_filter([$event['company'] ?? '',$event['execution'] ?? '']))); ?></td></tr><?php } ?>
        <?php if (!$report['events']) { ?><tr><td colspan="6">Nenhum evento registrado.</td></tr><?php } ?>
        </tbody></table></div>
    </div>
    <div class="tab-pane" id="fila" role="tabpanel">
        <?php if ($report['companies']) { ?><p><strong>Empresas por situação</strong> &nbsp; <?php foreach ($report['companies'] as $row) { ?><?= e($label($row['status']).' ('.$row['total'].')'); ?> &nbsp; <?php } ?></p><?php } ?>
        <h4>Últimas tarefas do Multiempresa</h4>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Tarefa</th><th>Situação</th><th>Criação</th><th>Início</th><th>Fim</th><th>Erro</th></tr></thead><tbody>
        <?php foreach ($report['jobs'] as $row) { ?><tr><td><?= e($label($row['type'])); ?><br><small><?= e($row['id']); ?></small></td><td><?= e($label($row['status'])); ?></td><td><?= e($date($row['created_at'])); ?></td><td><?= e($date($row['started_at'])); ?></td><td><?= e($date($row['finished_at'])); ?></td><td><?= e($row['error_code'] ?: '—'); ?></td></tr><?php } ?>
        <?php if (!$report['jobs']) { ?><tr><td colspan="6">Nenhuma tarefa registrada.</td></tr><?php } ?>
        </tbody></table></div>
    </div>
    <div class="tab-pane" id="modulos" role="tabpanel">
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Módulo</th><th>Versão instalada</th><th>Situação na empresa principal</th></tr></thead><tbody>
        <?php foreach ($report['modules'] as $row) { ?><tr><td><?= e($row['module_name']); ?></td><td><?= e($row['installed_version']); ?></td><td><?= $row['active'] ? 'Ativo' : 'Inativo'; ?></td></tr><?php } ?>
        <?php if (!$report['modules']) { ?><tr><td colspan="3">Nenhum módulo registrado.</td></tr><?php } ?>
        </tbody></table></div>
    </div>
    <div class="tab-pane" id="mysql" role="tabpanel">
        <p>As últimas 120 amostras da manutenção permitem acompanhar a ocupação e comparar o contador de recusas antes e depois de um lote.</p>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Horário</th><th>Conexões abertas</th><th>Limite</th><th>Recusadas desde a inicialização</th></tr></thead><tbody>
        <?php foreach ($report['samples'] as $row) { ?><tr><td><?= e($date($row['time'])); ?></td><td><?= e($number($row['connected'] ?? null)); ?></td><td><?= e($number($row['capacity'] ?? null)); ?></td><td><?= e($number($row['refused'] ?? null)); ?></td></tr><?php } ?>
        <?php if (!$report['samples']) { ?><tr><td colspan="4">Nenhuma amostra disponível.</td></tr><?php } ?>
        </tbody></table></div>
    </div>
    </div>
</div></div>
</div></div>
<?php init_tail(); ?>
</body></html>
