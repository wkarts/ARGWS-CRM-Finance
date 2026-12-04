<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<link rel="stylesheet" href="<?= $e($assets.'staff-companies.css?v='.$version) ?>">
<div id="pme-staff-companies" class="tab-pane" role="tabpanel" aria-labelledby="pme-staff-companies-tab"
     data-staff-id="<?= $e($staffId) ?>" data-endpoint="<?= $e($url) ?>" data-csrf-name="<?= $e($csrfName) ?>" data-csrf="<?= $e($csrf) ?>">
  <div class="clearfix tw-mb-3">
    <button type="button" class="btn btn-primary pull-right" data-staff-add hidden><i class="fa fa-plus" aria-hidden="true"></i> Adicionar empresa</button>
    <h4 class="tw-mt-0 tw-mb-1">Acesso às empresas</h4>
    <p class="text-muted" data-staff-organization></p>
  </div>
  <?php if ($staffId === ''): ?>
    <p class="text-muted">Os vínculos serão aplicados ao salvar o colaborador.</p>
  <?php endif; ?>
  <div class="alert alert-info" role="status" data-staff-status hidden></div>
  <div class="table-responsive">
    <table class="table table-striped" aria-label="Empresas vinculadas">
      <thead><tr><th>Empresa</th><th>Situação</th><th class="text-right">Ações</th></tr></thead>
      <tbody data-staff-linked></tbody>
    </table>
  </div>
  <div class="text-right">
    <button class="btn btn-default btn-sm" type="button" data-staff-prev hidden>Anterior</button>
    <button class="btn btn-default btn-sm" type="button" data-staff-next hidden>Próxima</button>
  </div>
  <div data-staff-draft></div>
</div>

<div id="pme-staff-company-picker" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="pme-staff-company-picker-title">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="pme-staff-company-picker-title">Adicionar empresa</h4>
      </div>
      <div class="modal-body">
        <label class="sr-only" for="pme-staff-company-query">Buscar empresa por nome, código ou CNPJ</label>
        <div class="form-group">
          <div class="input-group">
            <span class="input-group-addon"><i class="fa fa-search" aria-hidden="true"></i></span>
            <input class="form-control" id="pme-staff-company-query" type="search" maxlength="100" placeholder="Buscar por nome, código ou CNPJ" autocomplete="off">
          </div>
        </div>
        <div class="table-responsive">
          <table class="table table-striped" aria-label="Empresas disponíveis">
            <thead><tr><th>Empresa</th><th>Situação</th><th class="text-right">Ações</th></tr></thead>
            <tbody data-staff-results></tbody>
          </table>
        </div>
        <p class="text-muted" role="status" data-staff-search-status></p>
        <button type="button" class="btn btn-default btn-sm" data-staff-more hidden>Carregar mais</button>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Fechar</button></div>
    </div>
  </div>
</div>
<script src="<?= $e($assets.'staff-companies.js?v='.$version) ?>" defer></script>
