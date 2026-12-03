<?php
defined('BASEPATH') or exit('No direct script access allowed');
$documentFilterOpen = !empty($filters['status']) || !empty($filters['date_from']) || !empty($filters['date_to']);
?>
<form action="<?php echo $e($documentFilterAction); ?>" method="get" aria-label="<?php echo $e($documentFilterLabel); ?>" class="nfse-document-filters">
    <?php if (isset($collection)): ?><input type="hidden" name="collection" value="<?php echo $e($collection); ?>"><?php endif; ?>
    <div class="nfse-doc-toolbar">
        <div class="input-group input-group-sm nfse-doc-search">
            <label class="sr-only" for="nfse-document-search"><?php echo $e($documentSearchLabel); ?></label>
            <span class="input-group-btn"><button type="submit" class="btn btn-default" title="Pesquisar documentos" aria-label="Pesquisar documentos"><i class="fa fa-search" aria-hidden="true"></i></button></span>
            <input type="search" class="form-control" id="nfse-document-search" name="search" value="<?php echo $e($filters['search'] ?? ''); ?>" placeholder="Procurar:" title="<?php echo $e($documentSearchLabel); ?>" maxlength="<?php echo $documentNationalFilters ? 150 : 100; ?>">
        </div>
        <button type="button" class="btn btn-default btn-sm" data-toggle="collapse" data-target="#nfse-document-filter-fields" aria-controls="nfse-document-filter-fields" aria-expanded="<?php echo $documentFilterOpen ? 'true' : 'false'; ?>"><i class="fa fa-filter" aria-hidden="true"></i> Filtros</button>
        <a class="btn btn-default btn-sm" href="<?php echo $e($documentFilterReset); ?>" title="Limpar filtros" aria-label="Limpar filtros"><i class="fa fa-times" aria-hidden="true"></i></a>
    </div>
    <div id="nfse-document-filter-fields" class="collapse<?php echo $documentFilterOpen ? ' in' : ''; ?>">
        <div class="row mtop10">
            <div class="col-sm-6 col-md-3"><?php $nfseSelect('environment', 'Ambiente', $filters['environment'] ?? '', $documentNationalFilters ? ['2' => 'Homologação', '1' => 'Produção'] : ['' => 'Todos', '2' => 'Homologação', '1' => 'Produção']); ?></div>
            <div class="col-sm-6 col-md-3"><?php $nfseSelect('status', 'Situação', array_key_exists($filters['status'] ?? '', $documentStatusOptions) ? ($filters['status'] ?? '') : '', $documentStatusOptions); ?></div>
            <?php if ($documentNationalFilters): ?>
            <div class="col-sm-6 col-md-3"><?php $nfseInput('date_from', 'Emissão a partir de', $filters['date_from'] ?? '', ['type' => 'date']); ?></div>
            <div class="col-sm-6 col-md-3"><?php $nfseInput('date_to', 'Emissão até', $filters['date_to'] ?? '', ['type' => 'date']); ?></div>
            <?php endif; ?>
        </div>
        <div class="text-right mbot10"><button type="submit" class="btn btn-default btn-sm"><i class="fa fa-check" aria-hidden="true"></i> Aplicar filtros</button></div>
    </div>
</form>
