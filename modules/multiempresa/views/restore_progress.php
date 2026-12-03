<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="modal fade pme-dialog multiempresa-panel" id="pme-restore-progress" tabindex="-1" role="dialog" aria-labelledby="pme-restore-title"
  data-start="<?= html_escape(admin_url('multiempresa/restore_start')) ?>"
  data-status="<?= html_escape(admin_url('multiempresa/restore_status')) ?>"
  data-retry="<?= html_escape(admin_url('multiempresa/restore_retry')) ?>"
  data-history="<?= html_escape(admin_url('multiempresa?tab=updates')) ?>"
  data-csrf-name="<?= html_escape(get_instance()->security->get_csrf_token_name()) ?>"
  data-csrf="<?= html_escape(get_instance()->security->get_csrf_hash()) ?>">
  <div class="modal-dialog" role="document"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Fechar">&times;</button><h4 class="modal-title" id="pme-restore-title">Restauração de backup</h4></div>
    <div class="modal-body">
      <p data-restore-message role="status" aria-live="polite"></p>
      <div class="progress"><div class="progress-bar" data-restore-bar role="progressbar" aria-label="Progresso da restauração" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="width:0%">0%</div></div>
      <ol class="pme-execution-steps" data-restore-steps></ol>
    </div>
    <div class="modal-footer">
      <a class="btn btn-default" data-restore-history href="<?= html_escape(admin_url('multiempresa?tab=updates')) ?>" hidden>Ver histórico</a>
      <button type="button" class="btn btn-primary" data-restore-retry hidden>Retomar verificação</button>
      <button type="button" class="btn btn-default" data-dismiss="modal" data-restore-close>Continuar em segundo plano</button>
    </div>
  </div></div>
</div>
