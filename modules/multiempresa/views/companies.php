<?php
defined('BASEPATH') or exit('No direct script access allowed');
$manager=new \Multiempresa\Application\CompanyManager($app);
$orgs=$manager->organizations($actor);
$canCreate=is_admin() || staff_can('create','multiempresa');
$canEdit=is_admin() || staff_can('edit','multiempresa');
$canDelete=is_admin() || staff_can('delete','multiempresa');
$e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$languages=$manager->languages();$timezones=\DateTimeZone::listIdentifiers();
$global=(new \Multiempresa\Application\GlobalSettings($app))->get(true);
$bootstrap=['actorOrganization'=>$app->catalog->organizationFor($actor['id']),'userPolicies'=>$global['users'],'page'=>$tab??'companies','organizations'=>$orgs,'provisioning'=>['operation'=>$global['database']['operation'],'isolation'=>$global['database']['isolation'],'native_prefix'=>$app->config['native_prefix'],'dns_enabled'=>\Multiempresa\Application\GlobalSettings::customDns($global['dns']),'address_mode'=>$global['dns']['address_mode'],'base_domain'=>$global['dns']['base_domain'],'per_organization_target'=>$global['dns']['per_organization_target'],'default_modules'=>$global['modules']['defaults']],'url'=>admin_url('multiempresa/'),'csrf'=>['name'=>get_instance()->security->get_csrf_token_name(),'hash'=>get_instance()->security->get_csrf_hash()],'canCreate'=>$canCreate,'canCreateOrganization'=>(bool)$actor['platform_admin'],'canEdit'=>$canEdit,'canDelete'=>$canDelete,'modules'=>$manager->modules()];
$initialGrid = null;
if (in_array($bootstrap['page'], ['companies','modules'], true)) {
    try {
        $initialGrid = $manager->grid($actor, []);
        $bootstrap['initialGrid'] = $initialGrid;
    } catch (\Throwable $error) {
        log_message('error', 'Multiempresa initial companies: '.get_class($error));
    }
}
$counts = $initialGrid['summary'] ?? [];
$metrics = [
    'total' => array_sum(array_diff_key($counts, ['removed'=>true])),
    'active' => $counts['active'] ?? 0,
    'suspended' => $counts['suspended'] ?? 0,
    'attention' => array_sum(array_intersect_key($counts, array_flip(['provisioning','maintenance','failed','draft']))),
];
$statuses = ['draft'=>'Cadastro pendente','active'=>'Ativa','suspended'=>'Suspensa','provisioning'=>'Provisionando','maintenance'=>'Em manutenção','failed'=>'Requer atenção','interrupted'=>'Interrompida'];
$statusClasses = ['active'=>'success','provisioning'=>'info','maintenance'=>'warning','failed'=>'danger','interrupted'=>'danger'];
?>
<div class="multiempresa-panel pme-companies" id="pme-companies">
  <?php include __DIR__.'/navigation.php'; ?>
  <div id="multiempresa-routing" data-health="<?= $e(\Multiempresa\Http\Entry::url($app,$app->config['base_url'].'/__health')) ?>"></div>
  <?php if($notice): ?><div class="alert alert-info pme-alert" role="status"><?= $e($notice) ?></div><?php endif; ?>
  <div id="pme-message" class="alert alert-info pme-alert" role="status" hidden></div>
  <div id="pme-company-page"><div class="pme-page-heading">
    <div><h1><?= $tab==='modules'?'Módulos por empresa':'Empresas' ?></h1><?php if ($tab === 'modules'): ?><p class="text-muted">Selecione uma empresa para gerenciar seus módulos.</p><?php endif; ?></div>
    <div class="pme-heading-actions">
      <?php if($orgs || (int)$actor['platform_admin']): ?><button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-page="organizations"><i class="fa fa-sitemap" aria-hidden="true"></i> Organizações</button><?php endif; ?>
      <?php if($canCreate): ?><button type="button" class="btn btn-default pme-btn" id="pme-import-open"><i class="fa fa-list" aria-hidden="true"></i> Cadastro em massa</button><button type="button" class="btn btn-primary pme-btn" id="pme-new"><i class="fa fa-plus" aria-hidden="true"></i> Nova empresa</button><?php endif; ?>
    </div>
  </div>
  <section class="pme-metrics" aria-label="Resumo das empresas">
    <?php foreach(['total'=>['Cadastradas','fa-building'],'active'=>['Ativas','fa-check-circle'],'suspended'=>['Suspensas','fa-pause-circle'],'attention'=>['Em implantação ou atenção','fa-clock-o']] as $key=>[$label,$icon]): ?>
      <div class="pme-metric"><span><i class="fa <?= $icon ?>" aria-hidden="true"></i> <?= $label ?></span><strong data-metric="<?= $key ?>"><?= $initialGrid !== null ? (int)$metrics[$key] : '—' ?></strong></div>
    <?php endforeach; ?>
  </section>
  <section class="pme-grid-card" aria-label="Lista de empresas">
    <div class="pme-grid-toolbar">
      <label class="pme-search"><i class="fa fa-search" aria-hidden="true"></i><span class="sr-only">Pesquisar por nome, identificador ou organização</span><input class="form-control" id="pme-search" type="search" placeholder="Pesquisar empresas…" autocomplete="off"></label>
      <label><span class="sr-only">Filtrar organização</span><select class="form-control" id="pme-org-filter"><option value="">Organização</option><?php foreach($orgs as $org): ?><option value="<?= $e($org['id']) ?>"><?= $e($org['name']) ?></option><?php endforeach; ?></select></label>
      <label><span class="sr-only">Filtrar situação</span><select class="form-control" id="pme-status-filter"><option value="">Situação</option><option value="draft">Cadastro pendente</option><option value="active">Ativa</option><option value="suspended">Suspensa</option><option value="provisioning">Provisionando</option><option value="maintenance">Em manutenção</option><option value="failed">Requer atenção</option></select></label>
      <button type="button" class="btn btn-default pme-btn pme-btn-icon pme-btn-secondary" id="pme-refresh" aria-label="Atualizar lista"><i class="fa fa-refresh" aria-hidden="true"></i></button>
    </div>
    <div class="pme-mobile-sort">
      <label class="sr-only" for="pme-company-sort">Ordenar empresas</label>
      <select class="form-control" id="pme-company-sort">
        <option value="name:asc">Empresa de A a Z</option><option value="name:desc">Empresa de Z a A</option>
        <option value="organization:asc">Organização de A a Z</option><option value="organization:desc">Organização de Z a A</option>
        <option value="status:asc">Situação crescente</option><option value="status:desc">Situação decrescente</option>
      </select>
    </div>
    <div class="pme-table-scroll"><table class="table table-striped table-hover pme-grid pme-stack-grid" id="pme-grid" role="table"><caption class="sr-only">Empresas e ações disponíveis</caption><thead role="rowgroup"><tr role="row">
      <th role="columnheader" aria-sort="ascending"><button type="button" data-sort="name">Empresa <i class="fa fa-sort" aria-hidden="true"></i></button></th>
      <th role="columnheader"><button type="button" data-sort="organization">Organização <i class="fa fa-sort" aria-hidden="true"></i></button></th>
      <th role="columnheader">Armazenamento</th><th role="columnheader">Módulos</th><th role="columnheader"><button type="button" data-sort="status">Situação <i class="fa fa-sort" aria-hidden="true"></i></button></th><th class="pme-actions-heading" role="columnheader">Ações</th>
    </tr></thead><tbody id="pme-grid-body" role="rowgroup">
    <?php foreach ($initialGrid['rows'] ?? [] as $row):
        $status = $row['status'];
        $progress = $row['onboarding_id'] && !in_array($row['onboarding_status'], ['draft','done','cancelled'], true);
        if ($row['onboarding_status'] === 'interrupted') {
            $status = 'interrupted';
        } elseif ($progress && !in_array($status, ['failed','draft'], true)) {
            $status = 'provisioning';
        }
        $storage = ['database'=>'Banco exclusivo','prefix'=>'Banco compartilhado'][$row['mode']] ?? $row['mode'];
    ?>
      <tr role="row">
        <td role="cell"><span class="pme-cell-label">Empresa</span><div class="pme-cell-value"><strong><?= $e($row['name']) ?></strong><small><?= $e($row['slug']) ?></small></div></td>
        <td role="cell"><span class="pme-cell-label">Organização</span><div class="pme-cell-value"><?= $e($row['organization_name']) ?></div></td>
        <td role="cell"><span class="pme-cell-label">Armazenamento</span><div class="pme-cell-value"><?= $e($storage) ?><small><?= $e($row['table_prefix'] ?: ($row['mode'] === 'database' ? 'Sem prefixo' : '')) ?></small></div></td>
        <td role="cell"><span class="pme-cell-label">Módulos</span><div class="pme-cell-value"><strong><?= (int)$row['module_count'] ?></strong> disponíveis<small><?= (int)$row['active_module_count'] ?> ativos</small></div></td>
        <td role="cell"><span class="pme-cell-label">Situação</span><div class="pme-cell-value"><span class="label label-<?= $e($statusClasses[$status] ?? 'default') ?>"><?= $e($statuses[$status] ?? $status) ?></span></div></td>
        <td role="cell"><span class="pme-cell-label">Ações</span><div class="pme-cell-value"><div class="pme-row-actions">
          <?php if ($row['open_url']): ?><?= \Multiempresa\Http\GridAction::render('Abrir empresa', 'external-link', ['href'=>$row['open_url']], 'a') ?><?php endif; ?>
          <?php if ($row['managed']): ?>
            <?= \Multiempresa\Http\GridAction::render('Ver logs','list-alt',['data-company-logs'=>$row['id']]) ?>
            <?= \Multiempresa\Http\GridAction::render($tab === 'modules' ? 'Gerenciar módulos' : ($canEdit ? 'Editar empresa' : 'Consultar empresa'), $tab === 'modules' ? 'cubes' : ($canEdit ? 'pencil' : 'eye'), ['data-edit'=>$row['id']]) ?>
            <?php if ($canCreate && $row['onboarding_status'] === 'draft'): ?><?= \Multiempresa\Http\GridAction::render('Provisionar empresa','rocket',['data-start-draft'=>$row['id']]) ?><?php endif; ?>
            <?php if ($progress): ?><?= \Multiempresa\Http\GridAction::render('Ver andamento','tasks',['data-resume'=>$row['onboarding_id']]) ?><?php endif; ?>
            <?php if ($canEdit && (!$row['onboarding_id'] || $row['onboarding_status'] === 'done') && in_array($row['status'], ['active','suspended'], true)): ?>
              <?= \Multiempresa\Http\GridAction::render($row['status'] === 'active' ? 'Suspender empresa' : 'Reativar empresa', $row['status'] === 'active' ? 'pause' : 'play', ['data-company-status'=>$row['id']]) ?>
            <?php endif; ?>
            <?php if ($canEdit && !$progress && in_array($row['status'], ['active','suspended'], true)): ?><?= \Multiempresa\Http\GridAction::render('Fazer backup agora','archive',['data-backup'=>$row['id']]) ?><?php endif; ?>
            <?php if ($canEdit && $row['onboarding_status'] !== 'draft'):
                $retry = $row['onboarding_status'] && $row['onboarding_status'] !== 'done';
            ?><?= \Multiempresa\Http\GridAction::render($retry?'Retomar provisionamento':'Reprovisionar empresa','repeat',['data-impact'=>$retry?'retry':'reprovision','data-target'=>$row['id']]) ?><?php endif; ?>
            <?php if ($canDelete): ?><?= \Multiempresa\Http\GridAction::render('Remover empresa','trash',['data-impact'=>'delete_company','data-target'=>$row['id']],'button',true) ?><?php endif; ?>
          <?php endif; ?>
        </div></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($initialGrid['rows'])): ?><tr role="row"><td role="cell" colspan="6" class="pme-empty"><?= $initialGrid !== null ? 'Nenhuma empresa cadastrada' : 'Carregando empresas…' ?></td></tr><?php endif; ?>
    </tbody></table></div>
    <footer class="pme-grid-footer"><span id="pme-grid-count" aria-live="polite"><?php if ($initialGrid === null): ?>Consultando registros<?php elseif (!$initialGrid['total']): ?>Nenhuma empresa<?php else: ?>1–<?= count($initialGrid['rows']) ?> de <?= (int)$initialGrid['total'] ?> empresas<?php endif; ?></span><div><label>Por página <select class="form-control" id="pme-size"><option>10</option><option selected>20</option><option>50</option><option>100</option></select></label><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-prev" aria-label="Página anterior" disabled>‹</button><span id="pme-page">1 / <?= (int)($initialGrid['pages'] ?? 1) ?></span><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-next" aria-label="Próxima página" <?= ($initialGrid['pages'] ?? 1) <= 1 ? 'disabled' : '' ?>>›</button></div></footer>
  </section>
  <noscript><div class="alert alert-info pme-alert">Ative o JavaScript para usar a grid e o assistente de empresas.</div></noscript>

  </div>
  <?php include __DIR__.'/administration.php'; ?>
  <div id="pme-wizard" tabindex="-1" role="dialog" class="modal fade pme-dialog pme-wizard" aria-labelledby="pme-wizard-title"><div class="modal-dialog modal-lg" role="document"><div class="modal-content">
    <div class="modal-header"><h4 class="modal-title" id="pme-wizard-title">Nova empresa</h4></div>
    <form id="pme-wizard-form" data-database-validator="2" class="pme-wizard-layout" autocomplete="off">
      <aside class="pme-steps"><ol><?php foreach(['Dados da empresa','Conexão e destino','Módulos','Revisão','Provisionamento'] as $i=>$label): ?><li data-step-label="<?= $i ?>"><span><?= $i+1 ?></span><div><button type="button" data-go-step="<?= $i ?>" disabled><?= $label ?></button><small><?= ['Identificação e preferências','Onde os dados ficarão','Recursos para este ambiente','Confira antes de iniciar','Execução e conclusão'][$i] ?></small></div></li><?php endforeach; ?></ol><p><i class="fa fa-shield" aria-hidden="true"></i> Seus dados ficam isolados por empresa.</p></aside>
      <div class="modal-body pme-wizard-content">
        <div id="pme-wizard-error" class="alert alert-info pme-alert pme-alert-error" role="alert" hidden></div>
        <input type="hidden" name="company_id"><section data-step="0"><h3>Vamos identificar a empresa</h3><p class="text-muted pme-help">Informe os dados básicos. Você pode salvar o cadastro e preparar o ambiente depois.</p>
          <div class="pme-form-grid">
            <label class="form-group pme-field pme-span-2">Nome da empresa <input class="form-control" name="name" required maxlength="190" placeholder="Ex.: Empresa Serviços"></label>
            <label class="form-group pme-field">Organização <select class="form-control" name="organization_id" required><option value="">Selecione</option><?php foreach($orgs as $org): if(!(int)$org['active'])continue; ?><option value="<?= $e($org['id']) ?>"><?= $e($org['name']) ?></option><?php endforeach; ?></select></label>
            <label class="form-group pme-field">Identificador na URL <input class="form-control" name="slug" required maxlength="63" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="empresa-servicos"><small>Letras minúsculas, números e hífen. Não poderá ser alterado após a criação.</small></label>
            <label class="form-group pme-field">Idioma <select class="form-control" name="language"><?php foreach($languages as $key=>$label): ?><option value="<?= $e($key) ?>" <?= $key==='portuguese_br'?'selected':'' ?>><?= $e($label) ?></option><?php endforeach; ?></select></label>
            <label class="form-group pme-field">Fuso horário <select class="form-control" name="timezone"><?php foreach($timezones as $zone): ?><option <?= $zone==='America/Bahia'?'selected':'' ?>><?= $e($zone) ?></option><?php endforeach; ?></select></label>
          </div>
          <?php include __DIR__.'/company_profile.php'; ?>
          <section id="pme-initial-administrator" class="pme-settings-card"><h3>Administrador inicial da empresa</h3><p class="text-muted">Este acesso pertence à nova empresa. Administrar a central não concede acesso automático às bases empresariais.</p><label class="form-group pme-field">Administrador<select class="form-control" name="admin_mode"><option value="new">Criar administrador desta empresa</option><option value="current">Usar meu usuário (autorizar vínculo)</option></select></label>
          <p id="pme-admin-scope-note" class="alert alert-info" hidden>Seu usuário não pertence à organização selecionada. Cadastre um administrador próprio para esta empresa; seu usuário não será vinculado.</p><div id="pme-new-administrator" class="pme-form-grid"><label class="form-group pme-field">Nome<input class="form-control" name="admin_name" autocomplete="off"></label><label class="form-group pme-field">E-mail de acesso<input class="form-control" name="admin_email" type="email" autocomplete="off"><small>Use um e-mail de colaborador ainda não cadastrado. Contatos de clientes permanecem independentes.</small></label><label class="form-group pme-field pme-span-2">Senha inicial<input class="form-control" name="admin_password" type="password" minlength="12" maxlength="72" autocomplete="new-password"><small>De 12 a 72 caracteres. A senha não será exibida novamente.</small></label><label class="pme-check pme-span-2"><input type="checkbox" name="grant_creator" value="1"><span>Também autorizar meu usuário como administrador desta empresa</span></label></div></section>
          <?php if (!empty($actor['platform_admin'])): ?>
          <label class="pme-check pme-option-box" id="pme-create-from-backup"><input type="checkbox" name="create_from_backup" value="1"><span><strong>Criar a partir de um backup SQL</strong><small>Importe os dados em um banco exclusivo e revise a empresa antes de ativá-la.</small></span></label>
          <?php endif; ?>
          <label class="pme-check pme-option-box"><input type="checkbox" name="adopt" value="1"><span><strong>Vincular uma instalação existente</strong><small>Use apenas se esta empresa já possui um banco Perfex. Os dados existentes serão preservados.</small></span></label>
        </section>
        <section data-step="1" hidden><h3>Defina o destino dos dados</h3><p class="text-muted pme-help">O assistente aplica as regras globais. No modo automático, o banco e a credencial da aplicação serão criados para esta empresa.</p>
          <div class="alert alert-info pme-alert" id="pme-global-summary"></div><div class="pme-form-grid pme-storage-fields">
            <label class="form-group pme-field">Armazenamento <select class="form-control" name="mode"><?php foreach($app->storageNames() as $mode): ?><option value="<?= $e($mode) ?>"><?= $e(['database'=>'Banco exclusivo','prefix'=>'Banco compartilhado / prefixo exclusivo'][$mode]??$mode) ?></option><?php endforeach; ?></select></label>
            <label class="form-group pme-field">Prefixo das tabelas <input class="form-control" name="prefix" maxlength="16" pattern="[a-zA-Z][a-zA-Z0-9_]*" placeholder="Automático"><small>Banco compartilhado: até 16 caracteres; no automático, deixe vazio para gerar. Ao vincular uma base existente, informe o prefixo original ou deixe vazio se ela não usa prefixo.</small></label>
            </div><div class="pme-form-grid pme-db-credentials"><label class="form-group pme-field">Servidor MySQL <input class="form-control" name="host" required placeholder="mysql.exemplo.com"></label><label class="form-group pme-field">Porta <input class="form-control" type="number" name="port" required min="1" max="65535" value="3306"></label>
            <label class="form-group pme-field">Banco de dados <input class="form-control" name="database" required maxlength="64" spellcheck="false" autocapitalize="none" placeholder="crm-empresa"></label><label class="form-group pme-field">Usuário do banco <input class="form-control" name="username" required autocomplete="off" spellcheck="false" autocapitalize="none" placeholder="usuario-empresa"></label>
            <label class="form-group pme-field pme-span-2">Senha do banco <input class="form-control" name="db_password" type="password" autocomplete="new-password"><small>A senha será armazenada com criptografia e não será exibida novamente.</small></label>
          </div>
          <details class="pme-advanced pme-tls-settings"><summary>Conexão segura (TLS)</summary><label class="form-group pme-field">Certificado CA <input class="form-control" name="ssl_ca" placeholder="Caminho do certificado no servidor"><small>Opcional. Use quando o servidor MySQL exigir certificado.</small></label></details>
          <div id="pme-adopt-fields" class="pme-form-grid" hidden>
            <label class="form-group pme-field">Chave original APP_ENC_KEY <input class="form-control" name="encryption_key" type="password" minlength="32" maxlength="32" autocomplete="new-password"></label><label class="form-group pme-field">ID do administrador local <input class="form-control" name="local_staff_id" type="number" min="1"><small>Deve estar ativo e ter o mesmo e-mail do usuário atual.</small></label>
            <label class="form-group pme-field">Diretório de uploads <input class="form-control" name="uploads_dir"></label><label class="form-group pme-field">Diretório de mídia <input class="form-control" name="media_dir"></label>
          </div>
          <?php if (!empty($actor['platform_admin'])): ?>
          <fieldset id="pme-restore-source" class="pme-form-grid" hidden disabled>
            <label class="form-group pme-field">Backup SQL ou ZIP <input name="external_sql" type="file" class="form-control" accept=".sql,.zip" required></label>
            <label class="form-group pme-field">APP_ENC_KEY da origem (opcional) <input name="source_encryption_key" type="password" class="form-control" minlength="32" maxlength="32" autocomplete="new-password"></label>
          </fieldset>
          <?php endif; ?>
          <div class="pme-connection-check"><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-check-connection"><i class="fa fa-plug" aria-hidden="true"></i> Testar conexão</button><div id="pme-connection-result" class="alert pme-connection-result" role="status" aria-live="polite" aria-atomic="true" hidden></div></div>
        </section>
        <section data-step="2" hidden><h3>Escolha os módulos da empresa</h3><p class="text-muted pme-help">Os módulos selecionados ficarão disponíveis e desativados. Marque Ativar agora somente nos que deseja habilitar durante o provisionamento. A primeira ativação prepara as tabelas automaticamente.</p>
          <div class="pme-included"><i class="fa fa-check-circle" aria-hidden="true"></i><span><strong>CRM da empresa</strong><small>O módulo Multiempresa permanece exclusivamente na central</small></span><span class="pme-chip pme-chip-success">Incluído</span></div>
          <div class="pme-bulk"><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-select-all">Selecionar todos</button><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-unselect-all">Desmarcar todos</button><span id="pme-selected-count" aria-live="polite"></span></div><label class="form-group pme-field"><span class="sr-only">Pesquisar módulos</span><input class="form-control" id="pme-module-search" type="search" placeholder="Pesquisar módulo…"></label><div id="pme-module-options" class="pme-module-list"></div>
          <div class="pme-bulk"><button type="button" class="btn btn-default" id="pme-activate-selected">Ativar selecionados</button><button type="button" class="btn btn-default" id="pme-keep-inactive">Manter desativados</button></div>
          <label class="pme-check" id="pme-module-review"><input type="checkbox" name="modules_reviewed" value="1"><span>Conferi a compatibilidade dos módulos selecionados com os bancos, arquivos e integrações de cada empresa.</span></label>
        </section>
        <section data-step="3" hidden><h3>Confira antes de provisionar</h3><p class="text-muted pme-help">A empresa será liberada somente após a conclusão de todas as etapas.</p><dl id="pme-review" class="pme-review"></dl><div class="alert alert-info pme-alert">O identificador, a organização e o destino dos dados ficam fixos após o provisionamento. Nome, idioma, fuso, situação e módulos poderão ser editados.</div><label class="pme-check"><input type="checkbox" name="confirmed" required><span>Conferi os dados e autorizo a criação ou o vínculo desta empresa.</span></label></section>
        <section data-step="4" hidden><div class="pme-progress-heading"><span id="pme-progress-icon" class="pme-progress-icon"><i class="fa fa-cog" aria-hidden="true"></i></span><h3 id="pme-progress-title">Preparando o ambiente</h3><p id="pme-progress-subtitle" class="text-muted pme-help" aria-live="polite">Registrando a solicitação…</p></div><div class="pme-progress-summary"><span id="pme-progress-current">Preparando etapas…</span><strong id="pme-progress-percent" aria-hidden="true">0%</strong></div><div class="progress pme-progress-track"><div id="pme-progress-fill" class="progress-bar not-dynamic no-percent-text" data-percent="0" style="width:0%" role="progressbar" aria-label="Etapas concluídas" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div></div><ol id="pme-progress-steps" class="pme-execution-steps"></ol></section>
        </div>
      <div class="modal-footer pme-wizard-footer">
        <div class="pme-wizard-meta"><span id="pme-step-counter" class="text-muted">Etapa 1 de 5</span><button type="button" class="btn btn-default" id="pme-save-draft">Salvar cadastro</button></div>
        <div id="pme-wizard-navigation" class="pme-wizard-navigation"><button type="button" class="btn btn-default" id="pme-cancel" data-close>Cancelar</button><button type="button" class="btn btn-default" id="pme-back" disabled>Voltar</button><button type="submit" class="btn btn-primary" id="pme-forward">Continuar <i class="fa fa-arrow-right" aria-hidden="true"></i></button></div>
        <div id="pme-completion-actions" class="pme-completion-actions" hidden></div>
      </div>
    </form>
  </div></div></div>

  <div id="pme-editor" tabindex="-1" role="dialog" class="modal fade pme-dialog" aria-labelledby="pme-editor-title"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-close aria-label="Fechar edição"><span aria-hidden="true">×</span></button><h4 class="modal-title" id="pme-editor-title">Editar empresa</h4></div>
    <div class="modal-body pme-editor-body"><div id="pme-editor-message" class="alert alert-info pme-alert" role="status" hidden></div><nav class="pme-editor-tabs" aria-label="Configurações da empresa"><button type="button" data-edit-tab="general" class="is-active">Dados gerais</button><button type="button" data-edit-tab="modules">Módulos</button><button type="button" data-edit-tab="connection">Destino dos dados</button></nav>
      <form id="pme-edit-form" data-edit-panel="general"><div class="pme-form-grid"><label class="form-group pme-field pme-span-2">Nome da empresa <input class="form-control" name="name" required maxlength="190"></label><label class="form-group pme-field">Situação <select class="form-control" name="status"><option value="active">Ativa</option><option value="suspended">Suspensa</option></select></label><label class="form-group pme-field">Idioma <select class="form-control" name="language"><?php foreach($languages as $key=>$label): ?><option value="<?= $e($key) ?>"><?= $e($label) ?></option><?php endforeach; ?></select></label><label class="form-group pme-field pme-span-2">Fuso horário <select class="form-control" name="timezone"><?php foreach($timezones as $zone): ?><option><?= $e($zone) ?></option><?php endforeach; ?></select></label></div><?php include __DIR__.'/company_profile.php'; ?><p class="text-muted pme-help">Salvar dados cadastrais não reprovisiona a empresa. Selecione um novo certificado para substituir o atual.</p><footer class="modal-footer pme-form-footer"><button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-close>Cancelar</button><button class="btn btn-primary pme-btn" id="pme-save">Salvar alterações</button></footer></form>
      <section data-edit-panel="modules" hidden><p class="text-muted pme-help">Ative ou desative recursos somente nesta empresa. A desativação mantém os dados do módulo.</p><div class="pme-bulk"><button type="button" class="btn btn-default" id="pme-edit-available-all">Disponibilizar todos</button><button type="button" class="btn btn-default" id="pme-edit-withdraw-all">Retirar disponibilidade de todos</button><button type="button" class="btn btn-default" id="pme-edit-activate-all">Ativar todos</button><button type="button" class="btn btn-default" id="pme-edit-deactivate-all">Desativar todos</button><span id="pme-edit-batch-status" class="text-muted" role="status" aria-live="polite"></span></div><div id="pme-edit-modules" class="pme-module-list"></div><label class="pme-check"><input type="checkbox" id="pme-edit-module-reviewed"><span>Compatibilidade dos módulos a disponibilizar ou ativar conferida para este ambiente.</span></label><div class="modal-footer"><button type="button" class="btn btn-default" data-close>Fechar</button></div></section>
      <section data-edit-panel="connection" hidden><div class="alert alert-info pme-alert">Destino definido no provisionamento. Para migrar dados, utilize a restauração em destino vazio em Atualizações e backups.</div><dl id="pme-edit-connection" class="pme-review"></dl></section>
    </div>
  </div></div></div>
  <div class="modal fade pme-dialog" id="pme-company-status" tabindex="-1" role="dialog" aria-labelledby="pme-company-status-title">
    <div class="modal-dialog modal-sm" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <button type="button" class="close" data-close aria-label="Fechar"><span aria-hidden="true">×</span></button>
          <h4 class="modal-title" id="pme-company-status-title">Situação da empresa</h4>
        </div>
        <div class="modal-body">
          <p><strong id="pme-company-status-name"></strong></p>
          <p id="pme-company-status-help"></p>
          <div id="pme-company-status-message" class="alert alert-danger" role="alert" hidden></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-close>Cancelar</button>
          <button type="button" class="btn btn-primary" id="pme-company-status-confirm">Confirmar</button>
        </div>
      </div>
    </div>
  </div>
  <?php if ($canCreate): include __DIR__.'/company_import.php'; endif; ?>
  <script type="application/json" id="pme-bootstrap"><?= json_encode($bootstrap,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
</div>
