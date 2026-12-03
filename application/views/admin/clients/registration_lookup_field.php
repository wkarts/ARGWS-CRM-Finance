<?php defined('BASEPATH') or exit('No direct script access allowed');
$isDocument = $kind === 'cnpj';
$name = $isDocument ? 'vat' : 'zip';
$label = $isDocument ? 'CPF/CNPJ' : 'CEP';
$canLookup = $record ? staff_can('edit', 'customers') || is_customer_admin($record->userid) : staff_can('create', 'customers');
?>
<div class="form-group" app-field-wrapper="<?= $name ?>" data-registry-field>
    <label class="control-label" for="<?= $name ?>"><span data-field-caption><?= $label ?></span></label>
    <div<?= $canLookup ? ' class="input-group"' : '' ?>>
        <input type="text" id="<?= $name ?>" name="<?= $name ?>" class="form-control" value="<?= e($value) ?>">
        <?php if ($canLookup) { ?>
        <span class="input-group-btn">
            <button type="button" class="btn btn-default" data-registry-kind="<?= $kind ?>"><?= $isDocument ? 'Consultar CNPJ' : 'Consultar CEP' ?></button>
        </span>
        <?php } ?>
    </div>
    <div role="status" aria-live="polite"></div>
    <div data-registry-preview></div>
</div>
