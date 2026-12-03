<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php $this->load->view('admin/clients/registration_lookup_field', ['record' => $record, 'kind' => 'cep', 'value' => $addressRecord->zip ?? '']); ?>
<?= render_textarea('address', 'client_address', $addressRecord->address ?? ''); ?>
<div class="row">
    <?php foreach (['address_number' => ['Número', 30], 'address_complement' => ['Complemento', 191], 'address_district' => ['Bairro', 100]] as $name => [$label, $limit]) { ?>
    <div class="col-sm-4">
        <div class="form-group">
            <label class="control-label" for="<?= $name ?>"><?= $label ?></label>
            <input class="form-control" name="<?= $name ?>" id="<?= $name ?>" maxlength="<?= $limit ?>" value="<?= e($record->{$name} ?? '') ?>">
        </div>
    </div>
    <?php } ?>
</div>
<div class="row">
    <div class="col-sm-8"><?= render_input('city', 'client_city', $addressRecord->city ?? ''); ?></div>
    <div class="col-sm-4"><?= render_input('state', 'client_state', $addressRecord->state ?? ''); ?></div>
</div>
<script src="<?= e(base_url('assets/js/customer-registration.js?v=411')) ?>" defer></script>
