<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="modal fade" id="pme-company-import" tabindex="-1" role="dialog" aria-labelledby="pme-import-title">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title" id="pme-import-title">Cadastro de empresas em massa</h4>
      </div>
      <form id="pme-import-form">
        <div class="modal-body">
          <label class="form-group pme-field">Organização
            <select class="form-control" name="organization_id" required>
              <option value="">Selecione uma organização</option>
              <?php foreach ($orgs as $organization): if (!(int)$organization['active']) { continue; } ?>
                <option value="<?= $e($organization['id']) ?>"><?= $e($organization['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="form-group pme-field">CNPJs
            <textarea class="form-control" name="cnpjs" rows="5" maxlength="<?= \Multiempresa\Application\CompanyImport::LIMIT * 80 ?>" required
                      aria-describedby="pme-import-help" placeholder="Cole aqui a coluna de CNPJs da sua planilha"></textarea>
            <small id="pme-import-help">Até <?= \Multiempresa\Application\CompanyImport::LIMIT ?> CNPJs por lote. Cole um por linha ou separe por vírgulas.</small>
          </label>
          <label class="pme-check pme-option-box">
            <input name="provision" type="checkbox">
            <span><strong>Cadastrar e preparar para uso</strong><small id="pme-import-provision-help"></small></span>
          </label>
          <label class="pme-check">
            <input name="activate_modules" type="checkbox" disabled>
            <span>Ativar os módulos padrão configurados</span>
          </label>
          <div id="pme-import-notice" class="alert alert-info pme-alert" role="status" hidden></div>
          <section id="pme-import-progress" aria-label="Progresso do lote" hidden>
            <div class="progress">
              <div class="progress-bar" id="pme-import-bar" role="progressbar" aria-label="CNPJs processados" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
            </div>
            <div class="table-responsive">
              <table class="table table-striped">
                <thead><tr><th>CNPJ</th><th>Empresa</th><th>Situação</th><th>Detalhes</th></tr></thead>
                <tbody id="pme-import-rows"></tbody>
              </table>
            </div>
          </section>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-default pull-left" id="pme-import-latest">Último lote</button>
          <button type="button" class="btn btn-default" data-dismiss="modal">Fechar</button>
          <button type="submit" class="btn btn-primary">Iniciar lote</button>
        </div>
      </form>
    </div>
  </div>
</div>
