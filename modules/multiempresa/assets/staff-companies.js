(function () {
  'use strict';

  function mount() {
    const panel = document.getElementById('pme-staff-companies');
    const picker = document.getElementById('pme-staff-company-picker');
    if (!panel || !picker || !window.jQuery) return;

    const $ = window.jQuery;
    const form = panel.closest('form');
    const permissionPane = panel.parentElement.closest('.tab-pane');
    const permissionTab = permissionPane?.id && Array.from(document.querySelectorAll('a[data-toggle="tab"]')).find(link =>
      (link.getAttribute('data-target') || link.getAttribute('href')) === '#' + permissionPane.id
    );
    const linked = panel.querySelector('[data-staff-linked]');
    const results = picker.querySelector('[data-staff-results]');
    const status = panel.querySelector('[data-staff-status]');
    const searchStatus = picker.querySelector('[data-staff-search-status]');
    const organization = panel.querySelector('[data-staff-organization]');
    const add = panel.querySelector('[data-staff-add]');
    const prev = panel.querySelector('[data-staff-prev]');
    const next = panel.querySelector('[data-staff-next]');
    const draftFields = panel.querySelector('[data-staff-draft]');
    const more = picker.querySelector('[data-staff-more]');
    const query = picker.querySelector('input[type=search]');
    const modal = $(picker);
    const draft = new Map();
    const isNew = !panel.dataset.staffId;
    let editable = false;
    let loaded = false, saving = false, linksPage = 1, choicePage = 1, linksRequest = 0, timer, searchRequest;
    document.body.appendChild(picker);

    async function request(fields, write = false, signal) {
      const url = new URL(panel.dataset.endpoint, location.href);
      const body = new URLSearchParams(fields);
      body.set('staff_id', panel.dataset.staffId || '');
      const options = {credentials:'same-origin',signal,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}};
      if (write) {
        body.set(panel.dataset.csrfName, panel.dataset.csrf);
        options.method = 'POST';
        options.body = body;
      } else {
        url.search = body.toString();
        options.cache = 'no-store';
      }
      const response = await fetch(url,options);
      const payload = await response.json();
      if (payload.csrf) {
        const {name,hash} = payload.csrf;
        panel.dataset.csrf = hash;
        panel.dataset.csrfName = name;
        if (form) Array.from(form.elements).filter(field => field.name === name).forEach(field => { field.value = hash; });
        if (window.csrfData) window.csrfData.hash = hash;
      }
      if (!response.ok || !payload.ok) throw new Error(payload.message || 'Não foi possível consultar os vínculos.');
      return payload.data;
    }

    function message(text, error = false) {
      status.hidden = !text;
      status.textContent = text;
      status.classList.toggle('alert-danger', error);
      status.classList.toggle('alert-info', !error);
    }

    function empty(table, text) {
      table.replaceChildren();
      const cell = table.insertRow().insertCell();
      cell.colSpan = 3;
      cell.className = 'text-center text-muted';
      cell.textContent = text;
    }

    function drawRow(table, company, catalog) {
      const row = table.insertRow();
      row.dataset.companyId = company.id;
      const name = row.insertCell();
      const title = document.createElement('strong');
      title.textContent = company.name;
      name.appendChild(title);
      if (company.slug || company.id === 'installation') {
        const detail = document.createElement('div');
        detail.className = 'text-muted small';
        detail.textContent = company.slug || 'Empresa principal';
        name.appendChild(detail);
      }
      const state = row.insertCell();
      const badge = document.createElement('span');
      badge.className = 'label label-' + (company.status === 'suspended' ? 'warning' : 'success');
      badge.textContent = company.status === 'suspended' ? 'Suspensa' : 'Ativa';
      state.appendChild(badge);

      const action = row.insertCell();
      action.className = 'text-right';
      if (!editable) return;
      if (company.protected) {
        action.textContent = 'Obrigatória';
        return;
      }
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-default btn-icon btn-sm';
      const label = (catalog ? 'Adicionar ' : 'Remover ') + company.name;
      button.setAttribute('aria-label',label);
      button.title = label;
      const icon = document.createElement('i');
      icon.className = 'fa ' + (catalog ? 'fa-plus' : 'fa-times');
      icon.setAttribute('aria-hidden','true');
      button.appendChild(icon);
      button.addEventListener('click', () => change(company,catalog,button));
      action.appendChild(button);
    }

    function renderLinked(rows) {
      if (!rows.length) {
        empty(linked,'Nenhuma empresa vinculada.');
        return;
      }
      linked.replaceChildren();
      rows.forEach(company => drawRow(linked,company,false));
    }

    function syncDraft() {
      draftFields.replaceChildren();
      const append = (name,value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        draftFields.appendChild(input);
      };
      append('multiempresa_access_present','1');
      draft.forEach(row => append('multiempresa_companies[]',row.id));
      renderLinked(Array.from(draft.values()));
    }

    async function loadLinked(page = 1) {
      if (isNew && loaded) return;
      const version = ++linksRequest;
      try {
        if (!loaded) empty(linked,'Carregando vínculos…');
        const data = await request({view:'linked',page});
        if (version !== linksRequest) return;
        editable = data.editable;
        linksPage = data.page;
        if (page > 1 && data.rows.length === 0) {
          return loadLinked(page-1);
        }
        loaded = true;
        organization.textContent = data.organization ? 'Organização do colaborador: ' + data.organization : '';
        add.hidden = !editable;
        prev.hidden = isNew || data.page === 1;
        next.hidden = isNew || !data.more;
        if (isNew && editable) {
          data.rows.forEach(row => draft.set(row.id,row));
          syncDraft();
        } else {
          renderLinked(data.rows);
        }
      } catch (error) {
        if (version !== linksRequest) return;
        empty(linked,'Vínculos indisponíveis.');
        message(error.message,true);
      }
    }

    async function search(page = 1) {
      if (searchRequest) searchRequest.abort();
      const controller = new AbortController();
      searchRequest = controller;
      more.hidden = true;
      if (page === 1) empty(results,'Buscando empresas…');
      try {
        const data = await request({view:'catalog',search:query.value.trim(),page},false,controller.signal);
        if (controller.signal.aborted) return;
        choicePage = data.page;
        if (page === 1 || !results.querySelector('[data-company-id]')) results.replaceChildren();
        data.rows.filter(row => !isNew || !draft.has(row.id)).forEach(row => drawRow(results,row,true));
        if (!results.rows.length) empty(results,'Nenhuma empresa disponível para vincular.');
        more.hidden = !data.more;
      } catch (error) {
        if (!controller.signal.aborted) empty(results,error.message);
      }
    }

    async function change(company, grant, button) {
      if (!editable || saving || company.protected) return;
      if (!grant && !isNew && !window.confirm('Remover o acesso deste colaborador a ' + company.name + '?')) return;
      if (isNew) {
        if (grant) draft.set(company.id,company);
        else draft.delete(company.id);
        syncDraft();
        if (grant) {
          button.closest('tr').remove();
          searchStatus.textContent = company.name + ' adicionada.';
        }
        return;
      }
      saving = true;
      button.disabled = true;
      try {
        await request({company_id:company.id,operation:grant ? 'grant' : 'revoke'},true);
        message(grant ? 'Empresa vinculada.' : 'Acesso removido.');
        if (grant && picker.classList.contains('in')) {
          searchStatus.textContent = company.name + ' vinculada.';
          search();
        }
        await loadLinked(grant ? 1 : linksPage);
      } catch (error) {
        if (grant) searchStatus.textContent = error.message;
        else message(error.message,true);
      } finally {
        button.disabled = false;
        saving = false;
      }
    }

    const permissionItem = permissionTab?.closest('li');
    if (permissionItem && permissionPane.parentElement.classList.contains('tab-content')) {
      if (form && !form.contains(permissionPane.parentElement)) form.appendChild(draftFields);
      const link = document.createElement('a');
      link.className = permissionTab.className;
      link.classList.remove('active');
      link.id = 'pme-staff-companies-tab';
      link.href = '#pme-staff-companies';
      link.dataset.toggle = 'tab';
      link.setAttribute('role','tab');
      link.setAttribute('aria-controls','pme-staff-companies');
      link.textContent = 'Empresas';
      const item = document.createElement('li');
      item.className = permissionItem.className;
      item.classList.remove('active');
      item.setAttribute('role','presentation');
      item.appendChild(link);
      permissionItem.after(item);
      permissionPane.parentElement.appendChild(panel);
      $(link).on('shown.bs.tab', () => loadLinked());
      if (location.hash === link.hash) $(link).tab('show');
    } else {
      panel.classList.remove('tab-pane');
      loadLinked();
    }

    add.addEventListener('click', () => {
      query.value = '';
      searchStatus.textContent = '';
      modal.modal('show');
      search();
    });
    modal.on('shown.bs.modal', () => query.focus());
    modal.on('hidden.bs.modal', () => {
      clearTimeout(timer);
      if (searchRequest) searchRequest.abort();
      add.focus();
    });
    query.addEventListener('input', () => {
      clearTimeout(timer);
      if (searchRequest) searchRequest.abort();
      timer = setTimeout(() => search(),200);
    });
    query.addEventListener('keydown', event => {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      clearTimeout(timer);
      search();
    });
    more.addEventListener('click', () => search(choicePage+1));
    prev.addEventListener('click', () => loadLinked(linksPage-1));
    next.addEventListener('click', () => loadLinked(linksPage+1));
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',mount);
  else mount();
})();
