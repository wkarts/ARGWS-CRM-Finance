<?php defined('BASEPATH') or exit('No direct script access allowed');
$fields = [
    'trade_name' => ['Nome fantasia', 191], 'rg' => ['RG (opcional)', 30],
    'state_registration' => ['Inscrição estadual', 30], 'address_number' => ['Número', 30],
    'address_complement' => ['Complemento', 191], 'address_district' => ['Bairro', 100],
];
?>
<div class="form-group">
    <label>Tipo de pessoa
        <select class="form-control" name="person_type">
            <?php foreach (['' => 'Não informado', 'pf' => 'Pessoa física', 'pj' => 'Pessoa jurídica'] as $value => $label) { ?>
            <option value="<?= $value ?>" <?= ($record->person_type ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php } ?>
        </select>
    </label>
</div>
<div class="row">
    <?php foreach ($fields as $name => [$label, $limit]) { ?>
    <div class="col-md-6 form-group">
        <label><?= $label ?>
            <input class="form-control" name="<?= $name ?>" maxlength="<?= $limit ?>" value="<?= e($record->{$name} ?? '') ?>">
        </label>
    </div>
    <?php } ?>
</div>
<?php if ($record ? staff_can('edit', 'customers') || is_customer_admin($record->userid) : staff_can('create', 'customers')) { ?>
<div data-customer-registry="<?= e(admin_url('clients/registration_lookup/' . ($record->userid ?? ''))) ?>">
    <?php if (get_option('company_requires_vat_number_field') == 1) { ?>
    <button type="button" class="btn btn-default" data-registry-kind="cnpj">Consultar CNPJ</button>
    <?php } ?>
    <button type="button" class="btn btn-default" data-registry-kind="cep">Consultar CEP</button>
    <p class="text-muted">O CNPJ é consultado na ReceitaWS e o CEP no ViaCEP. Revise os campos antes de aplicar.</p>
    <p role="status" aria-live="polite"></p>
    <div data-registry-preview></div>
</div>
<script src="<?= e(base_url('assets/js/customer-registration.js')) ?>" defer></script>
<?php } ?>
