<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<link rel="stylesheet" href="<?= $e($assets.'assets/selector.css?v='.$version) ?>">
<li id="pme-company-selector" class="pme-company-selector" data-current="<?= $e($current) ?>">
  <div class="dropdown">
    <button type="button" class="dropdown-toggle btn btn-default pme-company-toggle" data-toggle="dropdown" aria-expanded="false" aria-label="Empresa atual: <?= $e($name) ?>">
      <span class="pme-company-icon"><?= self::icon() ?></span>
      <span class="pme-company-title"><strong title="<?= $e($name) ?>"><?= $e($name) ?></strong><small class="text-muted">Empresa atual</small></span>
      <?= self::icon('chevron') ?>
    </button>
    <ul class="dropdown-menu" aria-label="Trocar empresa">
      <li class="dropdown-header"><?= $e($organization ?: 'Instalação atual') ?></li>
      <?php if ($primary): self::shortcut($primary, $current, $action, $csrfName, $csrf); endif; ?>
      <li class="dropdown-header" data-pme-recent-title<?= $recent ? '' : ' hidden' ?>>Últimas empresas</li>
      <?php foreach ($recent as $company): self::shortcut($company, $current, $action, $csrfName, $csrf); endforeach; ?>
      <template data-pme-recent-template><?php self::shortcut(['id'=>'','name'=>''], $current, $action, $csrfName, $csrf); ?></template>
      <li><button type="button" class="pme-company-option" data-pme-company-search aria-haspopup="dialog"><?= self::icon('search') ?><span>Buscar empresa</span><kbd hidden></kbd></button></li>
      <?php if ($central !== ''): ?>
        <li role="separator" class="divider"></li><li><a href="<?= $e($central) ?>">Administração central</a></li>
      <?php endif; ?>
      <?php if ($configuration): ?>
        <li role="separator" class="divider"></li>
        <li><a href="<?= $e(dirname(rtrim($assets, '/'), 2).'/admin/multiempresa?tab=settings#pme-installation-settings') ?>">Vincular esta instalação a uma organização</a></li>
      <?php endif; ?>
    </ul>
  </div>
  <div class="modal fade pme-company-dialog" id="pme-company-dialog" tabindex="-1" role="dialog" aria-labelledby="pme-company-dialog-title"
       data-search-url="<?= $e($searchUrl) ?>" data-shortcut-key="<?= $e(!empty($shortcut['shortcut_enabled']) ? $shortcut['shortcut_key'] : '') ?>"
       data-shortcut-modifier="<?= $e($shortcut['shortcut_modifier'] ?? '') ?>">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
        <form action="<?= $e($action) ?>" method="post" data-pme-switch-form>
          <input type="hidden" name="<?= $e($csrfName) ?>" value="<?= $e($csrf) ?>" data-pme-csrf>
          <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title" id="pme-company-dialog-title">Trocar empresa</h4>
          </div>
          <div class="modal-body">
            <div class="form-group">
              <label for="pme-company-query" class="sr-only">Buscar empresa por nome, código ou CNPJ</label>
              <div class="input-group">
                <span class="input-group-addon"><?= self::icon('search') ?></span>
                <input type="search" class="form-control" id="pme-company-query" autocomplete="off" maxlength="100" placeholder="Buscar por nome, código ou CNPJ">
              </div>
            </div>
            <div class="list-group pme-company-results" aria-label="Empresas autorizadas">
              <?php if ($primary): $isCurrent = $current === $primary['id']; ?>
                <button type="submit" class="list-group-item pme-company-result" name="company_id" value="<?= $e($primary['id']) ?>"<?= $isCurrent ? ' disabled aria-current="true"' : '' ?>>
                  <span class="pme-company-result-icon"><?= self::icon() ?></span>
                  <span class="pme-company-result-text"><strong><?= $e($primary['name']) ?></strong><small class="text-muted">Empresa principal</small></span>
                  <?php if ($isCurrent): ?><span class="label label-default">Atual</span><?php else: ?><?= self::icon('next') ?><?php endif; ?>
                </button>
              <?php endif; ?>
              <div data-pme-company-results></div>
            </div>
            <div data-pme-company-status class="pme-company-status text-muted" role="status" aria-live="polite"></div>
            <button type="button" class="btn btn-default btn-sm" data-pme-company-more hidden>Carregar mais</button>
            <template data-pme-company-row>
              <button type="submit" class="list-group-item pme-company-result" name="company_id" value="">
                <span class="pme-company-result-icon"><?= self::icon() ?></span>
                <span class="pme-company-result-text"><strong></strong><small class="text-muted"></small></span>
                <span class="label label-default" hidden>Atual</span><?= self::icon('next') ?>
              </button>
            </template>
          </div>
        </form>
      </div>
    </div>
  </div>
</li>
<script src="<?= $e($assets.'assets/selector.js?v='.$version) ?>"></script>
