<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div data-customer-registry="<?= e(admin_url('clients/registration_lookup/' . ($record->userid ?? ''))) ?>">
    <div class="row">
        <div class="col-sm-5">
            <div class="form-group">
                <label class="control-label" for="person_type">Tipo de pessoa</label>
                <select class="form-control" id="person_type" name="person_type">
                    <?php foreach (['' => 'Identificar pelo CPF/CNPJ', 'pf' => 'Pessoa física', 'pj' => 'Pessoa jurídica'] as $value => $label) { ?>
                    <option value="<?= $value ?>" <?= ($record->person_type ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php } ?>
                </select>
            </div>
        </div>
        <?php if (get_option('company_requires_vat_number_field') == 1) { ?>
        <div class="col-sm-7">
            <?php $this->load->view('admin/clients/registration_lookup_field', ['record' => $record, 'kind' => 'cnpj', 'value' => $record->vat ?? '']); ?>
        </div>
        <?php } ?>
    </div>
    <?php if (empty($fromLead)) { hooks()->do_action('before_customer_profile_company_field', $record); } ?>
    <div class="form-group" app-field-wrapper="company">
        <label class="control-label" for="company"><span data-company-caption>Nome completo / Razão social</span></label>
        <input id="company" name="company" class="form-control" value="<?= e($record->company ?? $leadCompany ?? '') ?>">
    </div>
    <?php if (empty($fromLead)) { ?>
    <div id="company_exists_info" class="hide"></div>
    <?php hooks()->do_action('after_customer_profile_company_field', $record); } ?>
    <div class="row">
        <?php foreach ([
            'trade_name' => ['pj', 'Nome fantasia', 191], 'state_registration' => ['pj', 'Inscrição estadual (ou ISENTO)', 30],
            'rg' => ['pf', 'RG (opcional)', 30],
        ] as $name => [$type, $label, $limit]) { ?>
        <div class="col-sm-6" data-person-field="<?= $type ?>">
            <div class="form-group">
                <label class="control-label" for="<?= $name ?>"><?= $label ?></label>
                <input class="form-control" id="<?= $name ?>" name="<?= $name ?>" maxlength="<?= $limit ?>" value="<?= e($record->{$name} ?? '') ?>">
            </div>
        </div>
        <?php } ?>
    </div>
</div>
