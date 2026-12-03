<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="col-md-12">
    <section class="alert alert-success" role="status">
        <h4 class="bold">CRM atualizado para a versão <?= html_escape(ARGWS_VERSION); ?></h4>
        <?php if ($notes !== '') { ?>
            <p><?= nl2br(html_escape($notes)); ?></p>
        <?php } ?>
        <?php if ($previousVersion < 406) { ?>
            <p>NFS-e Nacional e Multiempresa estão disponíveis em Recursos. Cada empresa pode usar seu próprio serviço de e-mail ou o SMTP definido nas configurações globais do Multiempresa.</p>
        <?php } ?>
        <p><a class="alert-link" href="<?= html_escape(ARGWS_RELEASES_URL . '/tag/v' . ARGWS_VERSION); ?>">Ver notas da versão <?= html_escape(ARGWS_VERSION); ?></a></p>
    </section>
</div>
