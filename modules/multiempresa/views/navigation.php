<?php defined('BASEPATH') or exit('No direct script access allowed');
$sections = [
    'companies' => 'Empresas',
    'organizations' => 'Organizações',
    'settings' => 'Configurações globais',
    'logs' => 'Logs',
    'access' => 'Usuários e acessos',
    'modules' => 'Módulos',
    'integrations' => 'Integrações',
    'events' => 'Eventos',
    'updates' => 'Atualizações e backups',
    'audit' => 'Auditoria',
];
$currentSection = $tab ?? 'companies';
?>
<nav class="pme-navigation" aria-label="Seções do painel de empresas">
  <ul class="nav nav-tabs">
    <?php foreach ($sections as $key => $label): ?>
      <li class="<?= $key === $currentSection ? 'active' : '' ?>">
        <a href="?tab=<?= $key ?>" <?= $key === $currentSection ? 'aria-current="page"' : '' ?>><?= $label ?></a>
      </li>
    <?php endforeach; ?>
  </ul>
  <form class="pme-section-picker" method="get">
    <label class="sr-only" for="pme-section">Seção do painel</label>
    <select id="pme-section" class="form-control" name="tab">
      <?php foreach ($sections as $key => $label): ?>
        <option value="<?= $key ?>" <?= $key === $currentSection ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-default">Abrir</button>
  </form>
</nav>
