<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<details class="pme-settings-group pme-settings-block" id="pme-company-bulk">
    <summary>Operações em massa</summary>
    <div class="pme-settings-body">
        <form id="pme-company-bulk-form">
            <div class="pme-form-grid">
                <label class="form-group pme-field pme-span-2">Operação
                    <select name="operation" class="form-control">
                        <option value="promote">Tornar administradores</option>
                        <option value="demote">Revogar perfil de administrador</option>
                        <option value="role">Compartilhar função da empresa principal</option>
                        <option value="currency">Definir BRL (R$) como moeda padrão</option>
                    </select>
                </label>
                <p id="pme-bulk-policy" class="pme-span-2 text-muted"></p>
                <div class="pme-field" id="pme-bulk-companies">
                    <label for="pme-bulk-company-search">Empresas</label>
                    <input id="pme-bulk-company-search" class="form-control" type="search" placeholder="Buscar empresa ou organização" autocomplete="off">
                    <label class="pme-check"><input id="pme-bulk-all-companies" type="checkbox"><span>Todas as empresas secundárias</span></label>
                    <div id="pme-bulk-company-options" class="pme-bulk-options list-group" role="group" aria-label="Empresas disponíveis"></div>
                    <small id="pme-bulk-company-count"></small>
                </div>
                <div class="pme-field" id="pme-bulk-staff">
                    <label for="pme-bulk-staff-search">Colaboradores</label>
                    <input id="pme-bulk-staff-search" class="form-control" type="search" placeholder="Buscar por nome ou e-mail" autocomplete="off">
                    <div id="pme-bulk-staff-selected" class="pme-bulk-selected" aria-label="Colaboradores selecionados"></div>
                    <div id="pme-bulk-staff-options" class="pme-bulk-options list-group" role="group" aria-label="Colaboradores disponíveis"></div>
                </div>
                <div class="pme-field pme-span-2" id="pme-bulk-role" hidden>
                    <label for="pme-bulk-role-search">Função da empresa principal</label>
                    <input id="pme-bulk-role-search" class="form-control" type="search" placeholder="Buscar por nome da função" autocomplete="off">
                    <select name="role_id" class="form-control" aria-label="Função para compartilhar"><option value="">Selecione uma função</option></select>
                </div>
            </div>
            <footer class="pme-form-actions"><button type="submit" class="btn btn-default">Gerar prévia</button></footer>
        </form>

        <div id="pme-bulk-message" class="alert alert-info pme-alert" role="status" hidden></div>
        <div id="pme-bulk-result" hidden>
            <h3>Andamento do lote</h3>
            <p id="pme-bulk-job-label" class="text-muted"></p>
            <div class="progress"><div id="pme-bulk-progress" class="progress-bar" role="progressbar" aria-label="Andamento do lote" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div></div>
            <div class="table-responsive pme-bulk-results">
                <table class="table table-striped">
                    <thead><tr><th scope="col">Empresa</th><th scope="col">Situação</th><th scope="col">Resultado</th></tr></thead>
                    <tbody id="pme-bulk-rows"></tbody>
                </table>
            </div>
            <div class="pme-form-actions">
                <label class="pme-check" id="pme-bulk-accept" hidden><input type="checkbox"><span>Revisei as alterações previstas para as empresas selecionadas.</span></label>
                <button type="button" class="btn btn-primary" id="pme-bulk-confirm" hidden disabled>Aplicar nas empresas aptas</button>
                <button type="button" class="btn btn-default" id="pme-bulk-retry" hidden>Retomar empresas com falha</button>
            </div>
        </div>
    </div>
</details>
