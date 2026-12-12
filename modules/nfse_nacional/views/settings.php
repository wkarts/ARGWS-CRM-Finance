<?php
defined('BASEPATH') or exit('No direct script access allowed');
require __DIR__ . '/_ui_helpers.php';
$settings = $nfseArray($settings ?? []);
$provider = $nfseArray($settings['provider'] ?? []);
$service = $nfseArray($settings['service'] ?? []);
$tax = $nfseArray($settings['tax'] ?? []);
$fixedIssRate = (string) ($tax['iss_rate'] ?? '');
$fixedSimpleRate = (string) ($tax['simple_rate'] ?? '');
$rateMonth = (string) ($rate_month ?? (new DateTimeImmutable('now', new DateTimeZone('America/Bahia')))->format('Y-m'));
$monthlyIssRate = is_array($monthly_iss_rate ?? null) ? $monthly_iss_rate : null;
$monthlyRate = is_array($monthly_rate ?? null) ? $monthly_rate : null;
if (($settings['variable_simple_rate'] ?? '0') === '1') { $tax['simple_rate'] = (string) ($monthlyRate['rate'] ?? ''); }
if (($settings['variable_iss_rate'] ?? '0') === '1') { $tax['iss_rate'] = (string) ((($settings['variable_iss_rate_source'] ?? 'iss') === 'simple' ? $monthlyRate : $monthlyIssRate)['rate'] ?? ''); }

$ibscbs = $nfseArray($settings['ibscbs'] ?? []);
$closing = array_replace(\NfseNacional\MonthlySchedule::defaults(), $nfseArray($settings['monthly_closing'] ?? []));
$accountingRecipients = array_values($nfseArray($settings['accounting_recipients'] ?? []));
$certificate = $nfseArray($certificate ?? []);
$localCertificate = $nfseArray($local_certificate ?? []);
$certificateState = $nfseArray($certificate_state ?? []);
$authState = $nfseArray($auth_state ?? []);
$certificateAvailable = !empty($certificateState['available']);
$useLocalCertificate = (string) ($settings['use_local_certificate'] ?? '0') === '1';
$diagnostics = $nfseArray($diagnostics ?? []);
$diagnosticWarnings = 0;
foreach ($diagnostics as $diagnostic) { if (!is_array($diagnostic) || empty($diagnostic['ok'])) { ++$diagnosticWarnings; } }
$certificateName = $certificate['name'] ?? $certificate['subject'] ?? '';
$certificateExpiry = $certificate['valid_to'] ?? $certificate['valid_until'] ?? $certificate['expires_at'] ?? '';
?>
<div class="nfse-root nfse-settings" data-nfse-rate-url="<?php echo $e(admin_url('nfse_nacional/competence_rate_lookup')); ?>" data-nfse-rate-month="<?php echo $e($rateMonth); ?>" data-nfse-monthly-rate="<?php echo $e($monthlyRate['rate'] ?? ''); ?>" data-nfse-fixed-rate="<?php echo $e($fixedSimpleRate); ?>" data-nfse-monthly-iss-rate="<?php echo $e($monthlyIssRate['rate'] ?? ''); ?>" data-nfse-fixed-iss-rate="<?php echo $e($fixedIssRate); ?>" data-nfse-settings data-nfse-url="<?php echo $e(admin_url('nfse_nacional/settings')); ?>" data-reload="1"<?php echo $nfseCsrfAttributes(); ?>>
    <p class="text-muted mbot20">Configure a emissão de NFS-e para esta empresa. Os dados salvos serão utilizados nos novos rascunhos.</p>
    <div class="nfse-feedback" role="status" aria-live="polite" hidden></div>
    <ul class="nav nav-tabs" role="tablist" aria-label="Configurações da NFS-e">
        <li role="presentation" class="active"><a id="nfse-settings-issuer-tab" href="#nfse-settings-issuer" aria-controls="nfse-settings-issuer" role="tab" data-toggle="tab">Emitente</a></li>
        <li role="presentation"><a id="nfse-settings-emission-tab" href="#nfse-settings-emission" aria-controls="nfse-settings-emission" role="tab" data-toggle="tab">Emissão</a></li>
        <li role="presentation"><a id="nfse-settings-service-tab" href="#nfse-settings-service" aria-controls="nfse-settings-service" role="tab" data-toggle="tab">Serviço e tributos</a></li>
        <li role="presentation"><a id="nfse-settings-ibpt-tab" href="#nfse-settings-ibpt" aria-controls="nfse-settings-ibpt" role="tab" data-toggle="tab">IBPT e esquemas XML</a></li>
        <li role="presentation"><a id="nfse-settings-certificate-tab" href="#nfse-settings-certificate" aria-controls="nfse-settings-certificate" role="tab" data-toggle="tab">Autenticação API</a></li>
        <li role="presentation"><a id="nfse-settings-accounting-tab" href="#nfse-settings-accounting" aria-controls="nfse-settings-accounting" role="tab" data-toggle="tab">Contabilidade</a></li>
    </ul>
    <div class="tab-content mtop20">
        <div role="tabpanel" class="tab-pane active" id="nfse-settings-issuer" aria-labelledby="nfse-settings-issuer-tab">
            <h4 class="no-margin">Dados do emitente</h4>
            <p class="text-muted mtop5 mbot20">Confira o cadastro da empresa responsável pela prestação do serviço.</p>
            <div class="row"><div class="col-sm-6"><?php $nfseInput('settings[provider][tax_id]', 'CPF / CNPJ do emitente', $provider['tax_id'] ?? '', ['maxlength' => 20, 'required' => true, 'lookup' => 'cnpj', 'lookup_prefix' => 'settings[provider]']); ?></div><div class="col-sm-6"><?php $nfseInput('settings[provider][name]', 'Nome / razão social', $provider['name'] ?? '', ['maxlength' => 150, 'required' => true]); ?></div></div>
            <p class="help-block">Consultar atualiza os dados cadastrais disponíveis para o CNPJ informado. Confira a inscrição municipal e o enquadramento tributário antes de salvar.</p>
            <div class="row">
                <div class="col-sm-4"><?php $nfseInput('settings[provider][municipal_registration]', 'Inscrição municipal', $provider['municipal_registration'] ?? '', ['maxlength' => 15]); ?></div>
                <div class="col-sm-4"><?php $nfseInput('settings[provider][email]', 'E-mail do emitente', $provider['email'] ?? '', ['type' => 'email', 'maxlength' => 80]); ?></div>
                <div class="col-sm-4"><?php $nfseInput('settings[provider][phone]', 'Telefone', $provider['phone'] ?? '', ['maxlength' => 20]); ?></div>
            </div>
            <?php $nfseCheckbox('settings[provider][send_municipal_registration]', 'Enviar inscrição municipal do emitente na DPS', ($provider['send_municipal_registration'] ?? '0') === '1'); ?>
            <p class="help-block">Desmarque quando o ambiente nacional rejeitar a inscrição com E0120 (sem cadastro complementar no CNC). A inscrição permanece no cadastro; apenas a tag IM deixa de ser enviada. Desativado por padrão para novos rascunhos e automações. Nos rascunhos existentes, revise a opção na guia Tributação e salve.</p>
            <hr>
            <section aria-labelledby="nfse-settings-address-title">
                <h4 id="nfse-settings-address-title" class="no-margin">Endereço do estabelecimento</h4>
                <p class="text-muted mtop5 mbot20">Informe o endereço da empresa emitente. Consulte o CNPJ ou o CEP para preencher os dados disponíveis e confira antes de salvar.</p>
                <div class="row">
                    <div class="col-sm-4"><?php $nfseInput('settings[provider][zip]', 'CEP', $provider['zip'] ?? '', ['maxlength' => 9, 'pattern' => '[0-9]{5}-?[0-9]{3}', 'inputmode' => 'numeric', 'lookup' => 'cep', 'lookup_prefix' => 'settings[provider]']); ?></div>
                    <div class="col-sm-8"><?php $nfseInput('settings[provider][street]', 'Logradouro', $provider['street'] ?? '', ['maxlength' => 255]); ?></div>
                </div>
                <div class="row">
                    <div class="col-sm-3"><?php $nfseInput('settings[provider][number]', 'Número', $provider['number'] ?? '', ['maxlength' => 60, 'placeholder' => 'Número ou S/N']); ?></div>
                    <div class="col-sm-5"><?php $nfseInput('settings[provider][complement]', 'Complemento', $provider['complement'] ?? '', ['maxlength' => 156]); ?></div>
                    <div class="col-sm-4"><?php $nfseInput('settings[provider][district]', 'Bairro', $provider['district'] ?? '', ['maxlength' => 60]); ?></div>
                </div>
                <div class="row">
                    <div class="col-sm-6"><?php $nfseInput('settings[provider][city]', 'Município', $provider['city'] ?? '', ['maxlength' => 100]); ?></div>
                    <div class="col-sm-2"><?php $nfseSelect('settings[provider][state]', 'UF', $provider['state'] ?? '', array_combine(array_merge([''], explode(' ', 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO')), array_merge(['Selecione'], explode(' ', 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO')))); ?></div>
                    <div class="col-sm-4"><?php $nfseInput('settings[provider][municipality_code]', 'Código IBGE do município emissor', $provider['municipality_code'] ?? '', ['maxlength' => 7, 'pattern' => '[0-9]{7}', 'inputmode' => 'numeric']); ?></div>
                </div>
                <p class="help-block">O endereço salvo será usado nos novos rascunhos e nas prévias. O DANFSe autorizado utiliza os dados oficiais retornados pelo ambiente nacional.</p>
            </section>
        </div>
        <div role="tabpanel" class="tab-pane nfse-settings-organized" id="nfse-settings-emission" aria-labelledby="nfse-settings-emission-tab">
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-emission-options-title">
                <div class="nfse-resource-heading"><h4 id="nfse-emission-options-title">Emissão e numeração</h4></div>
                <div data-nfse-production-note class="alert alert-warning"<?php echo (string) ($settings['environment'] ?? '2') === '1' ? '' : ' hidden'; ?>>As notas autorizadas em produção têm validade fiscal. Confira emitente, tomador e tributação antes de transmitir.</div>
                <?php $nfseCheckbox('settings[production_enabled]', 'Habilitar transmissão em produção', (string) ($settings['production_enabled'] ?? '0') === '1'); ?>
                <div class="row">
                    <div class="col-sm-6"><?php $nfseSelect('settings[draft_competence_default]', 'Competência sugerida', $settings['draft_competence_default'] ?? 'invoice_date', ['invoice_date' => 'Data do documento (fatura)', 'emission_date' => 'Data da emissão (dia da preparação)']); ?></div>
                    <div class="col-sm-3"><?php $nfseInput('settings[series]', 'Série da DPS', $settings['series'] ?? '1', ['type' => 'number', 'min' => 1, 'max' => 49999, 'step' => 1, 'required' => true]); ?></div>
                    <div class="col-sm-3"><?php $nfseInput('settings[next_number]', 'Número inicial da DPS', $settings['next_number'] ?? '1', ['maxlength' => 15, 'inputmode' => 'numeric', 'pattern' => '[1-9][0-9]{0,14}', 'required' => true]); ?></div>
                </div>
                <input type="hidden" name="settings[auto_correct_numbering]" value="0">
                <div class="checkbox"><input type="checkbox" id="nfse_auto_correct_numbering" name="settings[auto_correct_numbering]" value="1"<?php echo ($settings['auto_correct_numbering'] ?? '0') === '1' ? ' checked' : ''; ?>><label for="nfse_auto_correct_numbering">Avançar quando a numeração estiver comprovadamente ocupada</label></div>
                <details class="nfse-resource-details"><summary>Regras de competência e numeração</summary>
                    <p class="help-block">A competência sugerida vale para novos rascunhos, na emissão manual e automática, quando não for informada a competência real do serviço. Na automação, a data da emissão é o dia em que o cron inicia a preparação, não o dia do agendamento ou pagamento. Documentos existentes são preservados.</p>
                    <p class="help-block">A numeração inicial é usada ao iniciar a sequência; números reservados são preservados. O avanço automático consulta até cinco números da mesma série e exige XML oficial que comprove outra operação. Se a nota corresponder ao documento, ela é recuperada. Timeout, E2404 isolado ou HTTP 400 sem motivo não alteram a numeração.</p>
                </details>
            </section>
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-emission-automation-title">
                <div class="nfse-resource-heading"><h4 id="nfse-emission-automation-title">Automações de emissão</h4>
                    <?php if (\NfseNacional\AutomationPolicy::enabled($settings)): ?><a class="btn btn-default btn-sm" href="<?php echo $e(admin_url('nfse_nacional/automation')); ?>">Gerenciar automações e selecionados</a><?php endif; ?>
                </div>
                <div class="nfse-settings-pair">
                    <?php foreach (['paid' => 'Após o pagamento integral', 'created' => 'Após a criação da fatura'] as $event => $label): $rule = $settings['automations'][$event]; ?>
                    <div class="nfse-settings-subgroup"><h5><?php echo $e($label); ?></h5>
                        <?php $nfseSelect('settings[automations][' . $event . '][mode]', 'Clientes e tomadores', $rule['mode'], ['disabled' => 'Desabilitado', 'all' => 'Habilitado para todos', 'selected' => 'Habilitado para selecionados']); ?>
                        <?php $nfseInput('settings[automations][' . $event . '][delay_minutes]', 'Espera em minutos (0 = imediatamente)', $rule['delay_minutes'], ['type' => 'number', 'min' => 0, 'max' => 43200, 'step' => 1]); ?>
                    </div><?php endforeach; ?>
                </div>
                <details class="nfse-resource-details"><summary>Quando a emissão será executada</summary>
                    <p class="help-block">Cada fatura utiliza um único momento de emissão e gera uma única NFS-e. O padrão após criação é 30 minutos. O cron processa os agendamentos na primeira execução após o prazo, inclusive os imediatos.</p>
                </details>
            </section>
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-emission-sync-title">
                <div class="nfse-resource-heading"><h4 id="nfse-emission-sync-title">Sincronização de NFS-e</h4></div>
                <div class="row">
                    <div class="col-sm-6"><?php $nfseSelect('settings[national_sync_schedule][enabled]', 'Consulta automática de notas emitidas e recebidas', $settings['national_sync_schedule']['enabled'] ?? '0', ['0' => 'Desabilitada', '1' => 'Habilitada']); ?></div>
                    <div class="col-sm-6"><?php $nfseInput('settings[national_sync_schedule][interval_minutes]', 'Intervalo entre consultas (minutos)', $settings['national_sync_schedule']['interval_minutes'] ?? '60', ['type' => 'number', 'min' => 1, 'max' => 10080, 'step' => 1]); ?></div>
                </div>
                <details class="nfse-resource-details"><summary>Funcionamento da sincronização</summary>
                    <p class="help-block">O cron consulta no intervalo configurado e no ambiente ativo da empresa. Pausas solicitadas pelo serviço nacional prevalecem. Histórico e cursor confirmado são preservados. A consulta não depende da tabela IBPT.</p>
                </details>
            </section>
            <details class="nfse-resource-panel nfse-settings-disclosure"><summary>Listagem de faturas</summary>
                <?php $nfseSelect('settings[invoice_column_position]', 'Posição da coluna NFS-e', $settings['invoice_column_position'] ?? 'last', function_exists('nfse_nacional_invoice_position_options') ? nfse_nacional_invoice_position_options() : ['last' => 'No final da listagem (padrão)', 'after:0' => 'Após Fatura #']); ?>
                <p class="help-block">Define a posição dos ícones NFS-e, preservando as colunas financeiras. Aplicado ao reabrir a listagem.</p>
            </details>
        </div>
        <div role="tabpanel" class="tab-pane nfse-settings-organized" id="nfse-settings-service" aria-labelledby="nfse-settings-service-tab">
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-default-service-title">
                <div class="nfse-resource-heading"><h4 id="nfse-default-service-title">Serviço padrão</h4></div>
                <p class="nfse-resource-note">Aplicado quando o tomador não possui um serviço próprio. Revise a prestação no rascunho.</p>
                <?php $nfseServiceFields('settings[service]', $service, true, true); ?>
            </section>
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-tax-regime-title">
                <div class="nfse-resource-heading"><h4 id="nfse-tax-regime-title">Regime tributário</h4></div>
                <div class="row">
                    <div class="col-sm-6"><?php $nfseSelect('settings[provider][simple_status]', 'Enquadramento no Simples Nacional', $provider['simple_status'] ?? '1', ['1' => 'Não optante', '2' => 'Optante — MEI', '3' => 'Optante — ME / EPP']); ?></div>
                    <div class="col-sm-6"><?php $nfseSelect('settings[provider][special_regime]', 'Regime especial de tributação', $provider['special_regime'] ?? '0', ['0' => 'Nenhum', '1' => 'Ato cooperado', '2' => 'Estimativa', '3' => 'Microempresa municipal', '4' => 'Notário ou registrador', '5' => 'Profissional autônomo', '6' => 'Sociedade de profissionais']); ?></div>
                </div>
                <?php $nfseSelect('settings[provider][simple_apportionment]', 'Apuração de tributos pelo Simples (quando aplicável)', $provider['simple_apportionment'] ?? '', ['' => 'Não informar', '1' => 'Tributos federais e ISSQN pelo Simples', '2' => 'Tributos federais pelo Simples e ISSQN fora do Simples', '3' => 'Tributos federais e ISSQN fora do Simples']); ?>
            </section>
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-iss-defaults-title">
                <div class="nfse-resource-heading"><h4 id="nfse-iss-defaults-title">ISSQN e tributos aproximados</h4></div>
                <?php $nfseTaxFields('settings[tax]', $tax); ?>
                <details class="nfse-resource-details" data-nfse-rate-options<?php echo \NfseNacional\CompetenceRate::enabled($settings) ? ' open' : ''; ?>><summary>Alíquotas variáveis por competência</summary>
            <?php $nfseCheckbox('settings[variable_simple_rate]', 'Usar alíquota cheia variável do Simples Nacional por competência', ($settings['variable_simple_rate'] ?? '0') === '1', ['data-nfse-variable-rate' => true]); ?>
            <?php $nfseCheckbox('settings[variable_iss_rate]', 'Usar alíquota variável do ISSQN por competência', ($settings['variable_iss_rate'] ?? '0') === '1', ['data-nfse-variable-iss-rate' => true]); ?>
            <div class="checkbox checkbox-primary"><input type="hidden" name="settings[variable_iss_rate_source]" value="iss"><input type="checkbox" name="settings[variable_iss_rate_source]" id="nfse_shared_monthly_rate" value="simple" data-nfse-shared-rate<?php echo ($settings['variable_iss_rate_source'] ?? 'iss') === 'simple' ? ' checked' : ''; ?>><label for="nfse_shared_monthly_rate">Utilizar no ISSQN a mesma alíquota cadastrada para o Simples Nacional</label></div>
            <p class="help-block">Ative Simples e ISSQN individualmente ou em conjunto. Para percentuais separados, deixe o compartilhamento desmarcado e cadastre cada guia em Alíquotas por competência. O mês fiscal do documento determina o percentual; um mês necessário sem cadastro impede a emissão.</p>
            <p class="help-block">O compartilhamento utiliza o valor integral, sem conversão. As validações fiscais do ISSQN permanecem aplicáveis; um percentual acima de 5% exige cadastro separado de ISSQN.</p>
            <?php if (nfse_nacional_can('rates_view')): ?><a href="<?php echo $e(admin_url('nfse_nacional/competence_rates')); ?>" class="btn btn-default btn-sm mbot15" data-nfse-rate-manage<?php echo \NfseNacional\CompetenceRate::enabled($settings) ? '' : ' hidden'; ?>>Cadastrar alíquotas por competência</a><?php endif; ?>
            <div data-nfse-rate-consult<?php echo \NfseNacional\CompetenceRate::enabled($settings) ? '' : ' hidden'; ?>>
                <div class="row"><div class="col-sm-4"><?php $nfseInput('rate_competence_display', 'Competência consultada', $rateMonth, ['type' => 'month', 'data-nfse-settings-rate-month' => true]); ?></div></div>
                <p class="help-block" data-nfse-settings-rate-status role="status"></p>
            </div>
                </details>
                <p class="nfse-resource-note">Padrões personalizáveis por tomador e no rascunho. O ISSQN é calculado conforme a base e a alíquota da emissão.</p>
            </section>
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-ibs-defaults-title">
                <div class="nfse-resource-heading"><h4 id="nfse-ibs-defaults-title">IBS e CBS</h4></div>
                <?php $nfseIbsFields('settings[ibscbs]', $ibscbs); ?>
            </section>
        </div>
        <div role="tabpanel" class="tab-pane" id="nfse-settings-ibpt" aria-labelledby="nfse-settings-ibpt-tab">
            <?php require __DIR__ . '/ibpt_table.php'; ?>
            <?php require __DIR__ . '/schema_manager.php'; ?>
        </div>
        <div role="tabpanel" class="tab-pane nfse-settings-organized" id="nfse-settings-certificate" aria-labelledby="nfse-settings-certificate-tab">
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-api-profile-title">
                <div class="nfse-resource-heading"><h4 id="nfse-api-profile-title">Ambiente e versão</h4></div>
                <div class="row">
                    <div class="col-sm-6"><?php $nfseSelect('settings[environment]', 'Ambiente de emissão', $settings['environment'] ?? '2', ['2' => 'Produção restrita (homologação) — sem validade fiscal', '1' => 'Produção — validade fiscal'], ['data-nfse-environment' => true]); ?></div>
            <?php $legacyEmissionAvailable = \NfseNacional\IntegrationProfile::legacyEmissionAvailable();
                $selectedLayout = $settings['integration_layout'] ?? \NfseNacional\Config::merge($settings)['integration_layout']; ?>
            <div class="col-sm-6"><div class="form-group">
                <label for="nfse_settings_integration_layout_">Versão do leiaute — produção e homologação</label>
                <select class="form-control" id="nfse_settings_integration_layout_" name="settings[integration_layout]" required aria-describedby="nfse-layout-policy">
                    <?php if (!$legacyEmissionAvailable && $selectedLayout === '1.01'): ?><option value="" selected>Selecione a versão para novas emissões</option><?php endif; ?>
                    <?php foreach (['1.01' => $legacyEmissionAvailable ? '1.01 — emissão até 31/12/2026' : '1.01 — somente histórico', '1.02' => '1.02 (NT009)', 'latest' => 'Mais recente suportada — atualmente 1.02'] as $layoutOption => $layoutLabel): ?>
                    <option value="<?php echo $e($layoutOption); ?>"<?php echo $layoutOption === '1.01' && !$legacyEmissionAvailable ? ' disabled' : ($selectedLayout === $layoutOption ? ' selected' : ''); ?>><?php echo $e($layoutLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </div></div>
                </div>
                <p class="nfse-resource-note">Uma versão e o mesmo certificado para os dois ambientes.</p>
                <details class="nfse-resource-details"><summary>Regras do leiaute e identificação do ambiente</summary>
                    <p class="help-block" id="nfse-layout-policy">A partir de 01/01/2027, novas emissões e reenvios no módulo exigem 1.02; a 1.01 fica para histórico. Documentos existentes conservam o XML original. Atualizar schemas não muda a seleção.</p>
                    <?php $nfseCheckbox('settings[show_production_environment]', 'Exibir indicador de produção nas telas', $settings['show_production_environment'] ?? '0'); ?>
                    <p class="help-block">O indicador de produção fica oculto por padrão; homologação permanece identificada. Esta opção não altera o ambiente nem os documentos.</p>
                </details>
            </section>
            <section class="nfse-resource-panel nfse-settings-card" aria-labelledby="nfse-api-certificate-title">
                <div class="nfse-resource-heading"><h4 id="nfse-api-certificate-title">Autenticação e certificado A1</h4>
                    <span class="label <?php echo $certificateAvailable ? 'label-success' : 'label-warning'; ?>"><?php echo $certificateAvailable ? 'Certificado disponível' : 'Certificado indisponível'; ?></span>
                </div>
                <div class="row">
                    <div class="col-sm-6"><?php $nfseSelect('settings[auth_method]', 'Método de autenticação', $settings['auth_method'] ?? 'certificate', ['certificate' => 'Certificado digital A1', 'username_password' => 'Usuário e senha — indisponível na API nacional']); ?></div>
                    <div class="col-sm-6"><?php $nfseSelect('settings[certificate_role]', 'Atuação do certificado', $settings['certificate_role'] ?? 'issuer', ['issuer' => 'Certificado do próprio emitente', 'representative' => 'Representante ou procurador']); ?></div>
                </div>
                <p class="help-block">A atuação escolhida vale para produção e homologação. Representante ou procurador utiliza seu A1 para a empresa da guia Emitente, mediante procuração vigente ou vínculo reconhecido pela Receita Federal.</p>
                <?php if (($settings['certificate_role'] ?? 'issuer') === 'representative'): ?><p><strong>Empresa representada:</strong> <?php echo $e($settings['provider']['tax_id'] ?? ''); ?></p><?php endif; ?>
                <?php if (!empty($certificateState['message'])): ?><p class="help-block"><?php echo $e($certificateState['message']); ?></p><?php endif; ?>
                <?php if ($certificateAvailable && $certificate): ?><div class="nfse-resource-metadata">
                    <?php if (is_scalar($certificateName) && $certificateName !== ''): ?><dl><dt>Titular</dt><dd class="nfse-preserve-text"><?php echo $e($certificateName); ?></dd></dl><?php endif; ?>
                    <?php if (!empty($certificate['tax_id']) && is_scalar($certificate['tax_id'])): ?><dl><dt>CPF / CNPJ</dt><dd><?php echo $e($certificate['tax_id']); ?></dd></dl><?php endif; ?>
                    <?php if (is_scalar($certificateExpiry) && $certificateExpiry !== ''): ?><dl><dt>Válido até</dt><dd><?php echo $e($nfseDate($certificateExpiry)); ?></dd></dl><?php endif; ?>
                </div><?php endif; ?>
                <?php if (($settings['auth_certificate_conflict'] ?? '0') === '1'): ?><p class="text-warning">Há certificados anteriores diferentes. Escolha o certificado compartilhado ou envie um novo A1. Os anteriores serão preservados.</p><?php endif; ?>
                <details class="nfse-resource-details" data-nfse-certificate-options<?php echo !$certificateAvailable || ($settings['auth_certificate_conflict'] ?? '0') === '1' ? ' open' : ''; ?>><summary>Instalar ou substituir certificado A1</summary>
            <?php $savedCertificates = ['' => 'Manter cadastro atual']; foreach (['2' => 'A1 anteriormente usado em produção restrita', '1' => 'A1 anteriormente usado em produção'] as $env => $label) { if (!empty($authState[$env]['certificate_available'])) { $savedCertificates[$env] = $label; } } if ($localCertificate) { $savedCertificates['local'] = 'A1 local já cadastrado'; } if (count($savedCertificates) > 1) { $nfseSelect('auth_saved_certificate', 'Aproveitar certificado anterior', '', $savedCertificates); } ?>
                    <?php if ($localCertificate): ?><p><span class="label label-info">A1 local cadastrado</span></p><?php endif; ?>
            <fieldset id="nfse-local-certificate-fields" data-nfse-local-certificate-fields>
                <div class="row"><div class="col-sm-6"><?php $nfseInput('certificate', $localCertificate ? 'Substituir certificado (.pfx / .p12)' : 'Arquivo do certificado (.pfx / .p12)', '', ['type' => 'file', 'accept' => '.pfx,.p12', 'data-nfse-certificate' => true]); ?></div><div class="col-sm-6"><?php $nfseInput('certificate_password', 'Senha do arquivo selecionado', '', ['type' => 'password', 'autocomplete' => 'new-password', 'maxlength' => 1024]); ?></div></div>
                <p class="help-block">Selecione o A1 do emitente ou do representante, conforme a atuação escolhida, com até 4 MB. Informe a senha ao selecionar um arquivo. Ela não será exibida novamente.</p>
            </fieldset>
                    <p class="help-block">O A1 local tem prioridade nos dois ambientes. Sem A1 local, o certificado da empresa é aproveitado automaticamente.</p>
                    <?php if ($localCertificate): ?><button type="button" class="btn btn-link text-danger nfse-action" data-nfse-url="<?php echo $e(admin_url('nfse_nacional/remove_certificate')); ?>" data-nfse-confirm="Remover o certificado A1 local cadastrado? A disponibilidade para novas emissões será verificada novamente." data-reload="1">Remover certificado A1 local</button><?php endif; ?>
                </details>
                <input type="hidden" name="settings[use_local_certificate]" value="1">
                <?php if (nfse_nacional_can('national_view')): ?>
                <div class="mtop10"><button type="button" class="btn btn-default nfse-action" data-nfse-access-check data-nfse-url="<?php echo $e(admin_url('nfse_nacional/check_national_access')); ?>">Verificar acesso ao ADN</button></div>
                <p class="help-block">Salve antes de verificar. Consulta com a configuração salva, sem emitir, importar notas ou alterar o NSU confirmado. A permissão de emissão é conferida pela SEFIN na transmissão.</p>
                <?php endif; ?>
            </section>
            <details class="nfse-resource-panel nfse-settings-disclosure" data-nfse-login-options<?php echo ($settings['auth_method'] ?? 'certificate') === 'username_password' ? ' open' : ''; ?>><summary>Usuário e senha — cadastro legado</summary>
                <p class="help-block">Usuário e senha permitem acesso ao Portal Web. As APIs SEFIN/ADN usadas pelo módulo exigem certificado digital; selecionar senha bloqueia essas operações. As credenciais anteriores são preservadas protegidas.</p>
                <p><a href="https://www.nfse.gov.br/EmissorNacional/Login" target="_blank" rel="noopener noreferrer">Abrir Portal Nacional</a> · <a href="https://servicos.receitafederal.gov.br/" target="_blank" rel="noopener noreferrer">Gerenciar procuração na Receita Federal</a></p>
            <div class="row"><div class="col-sm-6"><?php $nfseInput('auth_username', 'Usuário', '', ['maxlength' => 200, 'autocomplete' => 'off', 'placeholder' => 'Deixe em branco para preservar']); ?></div><div class="col-sm-6"><?php $nfseInput('auth_password', 'Senha', '', ['type' => 'password', 'maxlength' => 1024, 'autocomplete' => 'new-password', 'placeholder' => 'Deixe em branco para preservar']); ?></div></div>
            <?php $savedLogins = ['' => 'Manter cadastro atual']; foreach (['2' => 'Credenciais anteriores de produção restrita', '1' => 'Credenciais anteriores de produção'] as $env => $label) { if (!empty($authState[$env]['legacy_login_configured'])) { $savedLogins[$env] = $label; } } if (count($savedLogins) > 1) { $nfseSelect('auth_saved_login', 'Aproveitar credenciais anteriores', '', $savedLogins); } ?>
            <?php $nfseCheckbox('auth_clear_login', 'Excluir usuário e senha cadastrados', false); ?>
                <?php if (!empty($authState['legacy_profiles_differ'])): ?><p class="help-block">Os métodos anteriores por ambiente foram preservados no histórico protegido. O método do ambiente ativo foi adotado no cadastro único; confira a escolha antes de salvar.</p><?php endif; ?>
            </details>
        </div>
        <div role="tabpanel" class="tab-pane" id="nfse-settings-accounting" aria-labelledby="nfse-settings-accounting-tab">
            <section aria-labelledby="nfse-closing-report-title">
                <h4 id="nfse-closing-report-title" class="no-margin">Relatório de fechamento</h4>
                <div class="row mtop10"><div class="col-sm-6"><?php $nfseSelect('settings[closing_report]', 'Modelo padrão', $settings['closing_report'] ?? 'synthetic', \NfseNacional\ClosingReportGroups::TYPES); ?></div></div>
                <p class="help-block">Usado na geração manual e no envio mensal automático. Na tela Pacote mensal, você pode escolher outro modelo antes de conferir os documentos. As notas são agrupadas por situação, código de serviço e retenção, com subtotais; canceladas ficam fora da apuração. A série exibida é a da DPS no XML.</p>
            </section><hr>

            <section aria-labelledby="nfse-package-delivery-title">
                <h4 id="nfse-package-delivery-title" class="no-margin">Entrega do pacote mensal</h4>
                <div class="row mtop10">
                    <div class="col-sm-6"><?php $nfseSelect('settings[package_delivery]', 'Enviar por', $settings['package_delivery'] ?? 'link', ['link'=>'Link para download (recomendado)', 'attachment'=>'Anexos no e-mail']); ?></div>
                    <div class="col-sm-6"><?php $nfseInput('settings[package_link_days]', 'Validade do link em dias', $settings['package_link_days'] ?? '30', ['type'=>'number','min'=>1,'max'=>365,'step'=>1]); ?></div>
                </div>
                <p class="help-block small">Vale para envio manual e automático. O prazo começa quando o link é disponibilizado. Os arquivos temporários são removidos pelo cron após o vencimento; as notas originais permanecem no acervo. Alterações valem para novos pacotes.</p>
            </section>
            <hr>
            <section aria-labelledby="nfse-monthly-closing-title">
                <h4 id="nfse-monthly-closing-title" class="no-margin">Fechamento mensal automático</h4>
                <p class="help-block">Envia à contabilidade os documentos do mês anterior, com o relatório de fechamento e apuração. Canceladas permanecem separadas dos totais das autorizadas.</p>
                <div class="row">
                    <div class="col-sm-4"><?php $nfseSelect('settings[monthly_closing][enabled]', 'Envio mensal automático', $closing['enabled'], ['0'=>'Desabilitado','1'=>'Habilitado']); ?></div>
                    <div class="col-sm-4"><?php $nfseInput('settings[monthly_closing][day]', 'Dia do mês para enviar', $closing['day'], ['type'=>'number','min'=>1,'max'=>31,'step'=>1]); ?></div>
                    <div class="col-sm-4"><?php $nfseInput('settings[monthly_closing][time]', 'Horário do envio', $closing['time'], ['type'=>'time']); ?></div>
                </div>
                <div class="row">
                    <div class="col-sm-4"><?php $zones=['America/Bahia'=>'Bahia','America/Sao_Paulo'=>'Brasília / São Paulo','America/Fortaleza'=>'Fortaleza','America/Cuiaba'=>'Cuiabá','America/Manaus'=>'Manaus','America/Rio_Branco'=>'Rio Branco']; if(!isset($zones[$closing['timezone']])){$zones[$closing['timezone']]=$closing['timezone'];} $nfseSelect('settings[monthly_closing][timezone]', 'Fuso horário', $closing['timezone'], $zones); ?></div>
                    <div class="col-sm-4"><?php $nfseSelect('settings[monthly_closing][direction]', 'Documentos e organização do envio', $closing['direction'], ['issued'=>'Somente emitidas','received'=>'Somente recebidas','both'=>'Emitidas e recebidas no mesmo pacote','separate'=>'Emitidas e recebidas em envios separados']); ?></div>
                    <div class="col-sm-4"><?php $nfseSelect('settings[monthly_closing][format]', 'Arquivos enviados', $closing['format'], ['xml'=>'Somente XML','both'=>'XML e DANFSe PDF','pdf'=>'Somente DANFSe PDF']); ?></div>
                </div>
                <?php $nfseCheckbox('settings[monthly_closing][sync_before]', 'Sincronizar as NFS-e nacionais antes de fechar e enviar', $closing['sync_before']==='1'); ?>
                <p class="help-block">O relatório de apuração em PDF acompanha todas as opções. Nos envios separados, cada grupo tem seu próprio ZIP e relatório, para os mesmos destinatários. Grupos sem documentos não geram e-mail.</p>
                <fieldset><legend class="small">Destinatários do fechamento automático</legend>
                    <input type="hidden" name="settings[monthly_closing][recipient_ids][]" value="">
                    <div class="row" data-nfse-monthly-recipients>
                    <?php foreach($accountingRecipients as $emailRecipient): $selected=in_array($emailRecipient['id'],$closing['recipient_ids'],true); ?>
                        <div class="col-sm-6"><div class="checkbox"><input type="checkbox" id="nfse_monthly_recipient_<?php echo $e($emailRecipient['id']); ?>" name="settings[monthly_closing][recipient_ids][]" value="<?php echo $e($emailRecipient['id']); ?>"<?php echo $selected?' checked':''; ?>><label for="nfse_monthly_recipient_<?php echo $e($emailRecipient['id']); ?>"><?php echo $e($emailRecipient['name'].' — '.$emailRecipient['email']); ?></label></div></div>
                    <?php endforeach; ?>
                    <?php if(!$accountingRecipients): ?><p class="text-muted col-sm-12">Cadastre os destinatários abaixo para selecioná-los aqui.</p><?php endif; ?>
                    </div>
                </fieldset>
                <p class="help-block">Salve as configurações para aplicar a programação e a seleção de e-mails. O cron do CRM executa no primeiro processamento após o dia e horário; em meses mais curtos, usa o último dia disponível. Se a sincronização estiver pendente, o envio aguardará sua conclusão. Tentativas SMTP sem confirmação não são repetidas automaticamente.</p>
                <p class="help-block">O ambiente ativo do módulo será vinculado à programação ao salvar. A automação usa o administrador que a configurou e exige que ele continue ativo.</p>
                <?php if(!empty($monthly_closing_history)): ?>
                <div class="table-responsive mtop15"><table class="table table-striped"><caption>Execuções do fechamento mensal automático</caption><thead><tr><th>Competência</th><th>Situação</th><th>Detalhes</th></tr></thead><tbody>
                <?php $states=['pending'=>'Agendado / em processamento','waiting'=>'Aguardando','completed'=>'Concluído','uncertain'=>'Envio sem confirmação','failed'=>'Falha na preparação','blocked'=>'Revisão necessária'];foreach($monthly_closing_history as $execution): ?>
                    <tr><td><?php echo $e(substr($execution['month'],5,2).'/'.substr($execution['month'],0,4)); ?></td><td><?php echo $e($states[$execution['status']]??$execution['status']); ?></td><td><?php echo $e($execution['last_error']?:'Consulte os envios no pacote mensal.'); ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
                <?php endif; ?>
                <a class="btn btn-default btn-sm" href="<?php echo $e(admin_url('nfse_nacional/accounting')); ?>">Consultar pacotes e histórico de envio</a>
            </section>
            <hr>
            <h4 class="no-margin">Destinatários de e-mail</h4>
            <p class="text-muted mtop5 mbot20">Cadastre os contatos que poderão receber os pacotes e relatórios. Inclua, edite ou remova cada destinatário na grid.</p>
            <div data-nfse-email-grid data-save-url="<?php echo $e(admin_url('nfse_nacional/email_recipient_save')); ?>" data-delete-url="<?php echo $e(admin_url('nfse_nacional/email_recipient_delete')); ?>">
                <div class="row mbot15"><div class="col-sm-6"><input class="form-control" type="search" placeholder="Pesquisar nome ou e-mail" aria-label="Pesquisar destinatários" data-nfse-email-search></div><div class="col-sm-6 text-right"><button type="button" class="btn btn-primary" data-nfse-email-add><i class="fa fa-plus" aria-hidden="true"></i> Novo destinatário</button></div></div>
                <div class="table-responsive"><table class="table table-striped table-hover"><thead><tr><th>Nome</th><th>E-mail</th><th>Ações</th></tr></thead><tbody data-nfse-email-body>
                <?php foreach ($accountingRecipients as $emailRecipient): ?>
                    <tr data-id="<?php echo $e($emailRecipient['id']); ?>"><td data-email-name><?php echo $e($emailRecipient['name']); ?></td><td data-email-address><?php echo $e($emailRecipient['email']); ?></td><td><button type="button" class="btn btn-default btn-sm" data-email-edit title="Editar destinatário"><i class="fa fa-pencil" aria-hidden="true"></i><span class="sr-only">Editar</span></button> <button type="button" class="btn btn-danger btn-sm" data-email-delete title="Remover destinatário"><i class="fa fa-trash" aria-hidden="true"></i><span class="sr-only">Remover</span></button></td></tr>
                <?php endforeach; ?>
                </tbody></table></div><div class="text-right mtop10"><button type="button" class="btn btn-default btn-sm" data-email-page-previous>Anterior</button> <span data-email-page-status class="text-muted" aria-live="polite"></span> <button type="button" class="btn btn-default btn-sm" data-email-page-next>Próxima</button></div>
                <p class="help-block" data-nfse-email-count><?php echo count($accountingRecipients); ?> destinatários cadastrados. As alterações desta grid são salvas individualmente.</p>
            </div>
        </div>
    </div>
    <hr>
    <details class="nfse-technical-details">
        <summary>Verificações da instalação<?php if ($diagnosticWarnings > 0): ?> <span class="text-warning">· <?php echo $diagnosticWarnings; ?> <?php echo $diagnosticWarnings === 1 ? 'item para revisar' : 'itens para revisar'; ?></span><?php endif; ?></summary>
        <?php if ($diagnostics): ?><div class="table-responsive mtop15"><table class="table table-condensed"><caption class="sr-only">Requisitos e versão do módulo de NFS-e desta empresa</caption><thead><tr><th scope="col">Verificação</th><th scope="col">Resultado</th></tr></thead><tbody>
            <?php foreach ($diagnostics as $diagnosticKey => $diagnostic):
                $diagnostic = is_array($diagnostic) ? $diagnostic : ['label' => is_string($diagnosticKey) ? $diagnosticKey : 'Verificação', 'message' => (string) $diagnostic];
                $ok = !empty($diagnostic['ok']); ?>
            <tr class="<?php echo $ok ? 'nfse-diagnostic-ok' : 'nfse-diagnostic-attention'; ?>"><td><i class="fa <?php echo $ok ? 'fa-check-circle text-success' : 'fa-exclamation-circle text-warning'; ?>" aria-hidden="true"></i> <?php echo $e($diagnostic['label'] ?? 'Verificação'); ?></td><td><?php echo $e($diagnostic['message'] ?? ($ok ? 'Disponível' : 'Verifique a configuração.')); ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
        <div class="mtop15"><button type="button" class="btn btn-default btn-sm nfse-action" data-nfse-url="<?php echo $e(admin_url('nfse_nacional/municipality')); ?>" data-nfse-result="municipality">Consultar convênio do município</button>
            <?php if (nfse_nacional_can('logs')): ?><a class="btn btn-default btn-sm" href="<?php echo $e(admin_url('nfse_nacional/logs')); ?>">Ver logs</a><?php endif; ?>
            <p class="help-block">A consulta usa as configurações já salvas.</p></div>
        <pre id="nfse-municipality-result" class="nfse-json-result" hidden></pre>
    </details>
</div>
