(function () {
  'use strict';
  const ui = window.MultiempresaUI;
  const modal = document.getElementById('pme-company-import');
  if (!ui || !modal) return;

  const form = modal.querySelector('form');
  const organization = form.elements.organization_id;
  const provision = form.elements.provision;
  const activate = form.elements.activate_modules;
  const notice = modal.querySelector('#pme-import-notice');
  const progress = modal.querySelector('#pme-import-progress');
  const bar = modal.querySelector('#pme-import-bar');
  const rows = modal.querySelector('#pme-import-rows');
  const help = modal.querySelector('#pme-import-provision-help');
  const submit = form.querySelector('[type=submit]');
  const latest = modal.querySelector('#pme-import-latest');
  const labels = {
    pending:'Na fila', running:'Em andamento', ready:'Pronta para uso',
    draft:'Cadastro pendente', duplicate:'Já cadastrado', failed:'Requer atenção'
  };
  let id = null, timer, generation = 0, busy = false, posting = false;

  function configure() {
    const automatic = ui.boot.provisioning.operation === 'automatic';
    const eligible = automatic && !!organization.value && organization.value === ui.boot.actorOrganization;
    provision.disabled = !eligible || busy || posting;
    if (!eligible) provision.checked = false;
    const canActivate = eligible && provision.checked && ui.boot.provisioning.default_modules.length > 0;
    activate.disabled = !canActivate || busy || posting;
    if (!canActivate) activate.checked = false;
    help.textContent = eligible
      ? 'Usa o banco automático, os parâmetros globais e sua conta como administrador inicial das empresas.'
      : (!automatic ? 'Com banco manual, os dados ficam salvos para você indicar o destino depois.'
        : 'A implantação automática usa sua conta e está disponível na organização à qual ela pertence.');
    submit.disabled = busy || posting;
    organization.disabled = busy || posting;
    form.elements.cnpjs.disabled = busy || posting;
    latest.disabled = !organization.value || posting;
  }

  function addCell(row, value) {
    const cell = row.insertCell();
    cell.textContent = value || '';
    return cell;
  }

  function render(job) {
    id = job.id;
    organization.value = job.organization_id;
    busy = ['pending','running'].includes(job.status);
    progress.hidden = false;
    rows.replaceChildren();
    const done = job.rows.filter(row => !['pending','running'].includes(row.status)).length;
    const percent = Math.floor(done * 100 / job.rows.length);
    bar.style.width = percent + '%';
    bar.textContent = percent + '%';
    bar.setAttribute('aria-valuenow', String(percent));
    bar.classList.toggle('progress-bar-danger', job.status === 'failed');
    job.rows.forEach(entry => {
      const row = rows.insertRow();
      addCell(row, entry.cnpj);
      const company = addCell(row, entry.name);
      if (entry.company_id && entry.name && !['pending','running'].includes(entry.status)) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link pme-action-link';
        button.textContent = entry.name;
        button.addEventListener('click', () => ui.edit(entry.company_id));
        company.replaceChildren(button);
      }
      addCell(row, labels[entry.status] || 'Aguardando');
      addCell(row, entry.detail);
    });
    ui.message(notice, job.detail || (done + ' de ' + job.rows.length + ' CNPJs processados.'), job.status === 'failed');
    configure();
    if (!busy) {
      ui.loadGrid();
      if (Array.isArray(job.selector)) {
        document.dispatchEvent(new CustomEvent('pme:selector-changed', {detail:job.selector}));
      }
    }
  }

  async function refresh(params, current) {
    try {
      const job = await ui.request('company_import_status', params);
      if (generation !== current) return;
      if (!job) {
        ui.message(notice, 'Nenhum lote encontrado para esta organização.');
        return;
      }
      render(job);
      remember(job.id);
      if (busy) timer = setTimeout(() => refresh({id}, current), 2000);
    } catch (error) {
      if (generation !== current) return;
      ui.message(notice, error.message, true);
      if (busy && error.code === 'network') timer = setTimeout(() => refresh({id}, current), 4000);
    }
  }

  function remember(jobId) {
    const url = new URL(location.href);
    url.searchParams.set('company_import', jobId);
    history.replaceState(history.state, '', url);
  }

  function watch(params) {
    clearTimeout(timer);
    refresh(params, ++generation);
  }

  organization.addEventListener('change', configure);
  provision.addEventListener('change', configure);
  latest.addEventListener('click', () => watch({organization_id:organization.value}));
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || posting || !form.reportValidity()) return;
    const data = {
      organization_id:organization.value, cnpjs:form.elements.cnpjs.value,
      provision:provision.checked && !provision.disabled ? '1' : '0',
      activate_modules:activate.checked && !activate.disabled ? '1' : '0'
    };
    posting = true;
    configure();
    try {
      const job = await ui.mutate('start_company_import', data);
      form.elements.cnpjs.value = '';
      render(job);
      remember(job.id);
      if (modal.classList.contains('in')) watch({id:job.id});
    } catch (error) {
      ui.message(notice, error.message, true);
    } finally {
      posting = false;
      configure();
    }
  });

  window.jQuery(modal).on('hidden.bs.modal', () => {
    clearTimeout(timer);
    generation++;
  });
  document.getElementById('pme-import-open').addEventListener('click', () => {
    ui.show(modal);
    if (id) watch({id});
  });
  if (ui.boot.actorOrganization) organization.value = ui.boot.actorOrganization;
  provision.checked = ui.boot.userPolicies.initial_admin === 'current';
  configure();
  const saved = new URL(location.href).searchParams.get('company_import');
  if (saved && /^[a-f0-9]{32}$/.test(saved)) {
    ui.show(modal);
    watch({id:saved});
  }
})();
