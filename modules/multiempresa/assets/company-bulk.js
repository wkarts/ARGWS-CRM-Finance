(function () {
  'use strict';
  var ui = window.MultiempresaUI;
  var panel = document.getElementById('pme-company-bulk');
  if (!ui || !panel) return;

  function find(id) { return panel.querySelector('#' + id); }
  var form = find('pme-company-bulk-form');
  var operation = form.elements.operation;
  var role = form.elements.role_id;
  var message = find('pme-bulk-message');
  var all = find('pme-bulk-all-companies');
  var companiesSearch = find('pme-bulk-company-search');
  var staffSearch = find('pme-bulk-staff-search');
  var roleSearch = find('pme-bulk-role-search');
  var companies = [];
  var selectedCompanies = new Set();
  var selectedStaff = new Map();
  var displayedStaff = [];
  var current;
  var loading = false;
  var pollTimer;
  var initialized = false;
  var confirm = find('pme-bulk-confirm');
  var retry = find('pme-bulk-retry');
  var accept = find('pme-bulk-accept').querySelector('input');
  var companyOptions = find('pme-bulk-company-options');
  var staffOptions = find('pme-bulk-staff-options');
  var names = {
    waiting: 'Aguardando', ready: 'Apta', review: 'Requer conferência',
    done: 'Concluída', failed: 'Falha'
  };
  var operations = {
    promote: 'Tornar administradores', demote: 'Revogar perfil de administrador',
    role: 'Compartilhar função', currency: 'Definir BRL (R$) como moeda padrão'
  };
  var guidance = {
    promote: 'O lote concede acesso e marca Administrador nas empresas da organização de cada colaborador. Na empresa principal, essa opção também concede administração global.',
    demote: 'A revogação mantém o acesso e a função existente. Na empresa principal, ela também retira a administração global.',
    role: 'A associação concede os acessos necessários e substitui a função e as permissões individuais nos destinos. Deixe a seleção de colaboradores vazia para copiar somente a função.',
    currency: 'Novas empresas já vêm com BRL (R$). A prévia identifica empresas cuja moeda padrão está vinculada ao histórico.'
  };

  function normalized(value) {
    return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  }

  function entry(label, checked, change) {
    var wrapper = document.createElement('label');
    wrapper.className = 'list-group-item pme-check';
    var checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.checked = checked;
    var text = document.createElement('span');
    text.textContent = label;
    checkbox.addEventListener('change', function () { change(checkbox.checked); });
    wrapper.append(checkbox, text);
    return wrapper;
  }

  function companyCount() {
    var total = all.checked ? companies.filter(function (company) { return company.id !== 'installation'; }).length
      + Number(selectedCompanies.has('installation')) : selectedCompanies.size;
    find('pme-bulk-company-count').textContent = total + ' empresa(s) selecionada(s)';
  }

  function renderCompanies() {
    var query = normalized(companiesSearch.value.trim());
    var matches = companies.filter(function (company) {
      if (company.id === 'installation') return true;
      return !all.checked && normalized((company.organization || '') + ' ' + company.name).includes(query);
    });
    var items = matches.map(function (company) {
      var label = company.name + (company.organization ? ' · ' + company.organization : '');
      return entry(label, selectedCompanies.has(company.id), function (checked) {
        if (checked) selectedCompanies.add(company.id);
        else selectedCompanies.delete(company.id);
        companyCount();
      });
    });
    companyOptions.replaceChildren(...items);
    if (!items.length) companyOptions.textContent = 'Nenhuma empresa encontrada.';
    companyCount();
  }

  function renderStaff() {
    var selected = find('pme-bulk-staff-selected');
    var buttons = [];
    selectedStaff.forEach(function (label, id) {
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-default btn-xs';
      button.textContent = label + ' ×';
      button.setAttribute('aria-label', 'Remover ' + label + ' da seleção');
      button.addEventListener('click', function () {
        selectedStaff.delete(id);
        renderStaff();
        staffSearch.focus();
      });
      buttons.push(button);
    });
    selected.replaceChildren(...buttons);

    var items = displayedStaff.map(function (person) {
      var label = (person.firstname + ' ' + person.lastname).trim() + ' · ' + person.email;
      return entry(label, selectedStaff.has(String(person.id)), function (checked) {
        if (checked && selectedStaff.size < 100) selectedStaff.set(String(person.id), label);
        if (!checked) selectedStaff.delete(String(person.id));
        renderStaff();
        var index = displayedStaff.indexOf(person);
        var control = staffOptions.querySelectorAll('input')[index];
        if (control) control.focus();
      });
    });
    staffOptions.replaceChildren(...items);
    if (!items.length) staffOptions.textContent = 'Nenhum colaborador encontrado.';
  }

  function search(kind, field, render) {
    var timer;
    var generation = 0;
    function schedule(immediate) {
      var query = field.value.trim();
      var requestId = ++generation;
      clearTimeout(timer);
      timer = setTimeout(async function () {
        try {
          var results = await ui.request('bulk_choices', {kind: kind, q: query});
          if (requestId === generation) render(results);
        } catch (error) {
          if (requestId === generation) ui.message(message, error.message, true);
        }
      }, immediate ? 0 : 250);
    }
    field.addEventListener('input', function () { schedule(false); });
    return function () { schedule(true); };
  }

  var loadStaff = search('staff', staffSearch, function (results) {
    displayedStaff = results;
    renderStaff();
  });
  var loadRoles = search('roles', roleSearch, function (results) {
    var currentValue = role.value;
    var selected = role.selectedOptions[0];
    var options = results.map(function (item) { return new Option(item.name, item.id); });
    if (currentValue && !results.some(function (item) { return String(item.id) === currentValue; })) {
      options.unshift(new Option(selected.text, currentValue));
    }
    role.replaceChildren(new Option('Selecione uma função', ''), ...options);
    role.value = currentValue;
  });

  function updateOperation() {
    var value = operation.value;
    find('pme-bulk-staff').hidden = value === 'currency';
    find('pme-bulk-role').hidden = value !== 'role';
    role.required = value === 'role';
    find('pme-bulk-policy').textContent = guidance[value];
    if (value === 'role') loadRoles();
  }

  function render(value, resetAcceptance) {
    if (!value) return;
    current = value;
    clearTimeout(pollTimer);
    var running = value.status === 'pending' || value.status === 'running';
    var preview = value.phase === 'preview';
    var rows = value.targets;
    var ready = rows.filter(function (target) { return target.status === 'ready'; }).length;
    var failed = rows.filter(function (target) { return target.status === 'failed'; }).length;
    var review = rows.filter(function (target) { return target.status === 'review'; }).length;
    var pending = rows.filter(function (target) { return target.status === 'waiting'; }).length;
    var total = preview ? rows.length : rows.length - review;
    var complete = total - (preview ? pending : ready);
    var percent = total ? Math.floor(100 * complete / total) : 0;
    var progress = find('pme-bulk-progress');
    progress.style.width = percent + '%';
    progress.textContent = percent + '%';
    progress.setAttribute('aria-valuenow', percent);
    find('pme-bulk-result').hidden = false;
    var label = operations[value.operation] + (value.role ? ' · ' + value.role : '');
    if (value.staff.length) label += ' · ' + value.staff.join(', ');
    find('pme-bulk-job-label').textContent = label;
    find('pme-bulk-rows').replaceChildren(...rows.map(function (row) {
      var tr = document.createElement('tr');
      [row.name, names[row.status] || row.status, row.detail].forEach(function (value) {
        tr.insertCell().textContent = value;
      });
      if (row.eligible_names.length) {
        var detail = document.createElement('details');
        var summary = document.createElement('summary');
        summary.textContent = 'Colaboradores no escopo';
        var people = document.createElement('small');
        people.textContent = row.eligible_names.join(', ');
        detail.append(summary, people);
        tr.cells[2].append(detail);
      }
      return tr;
    }));

    var canConfirm = value.status === 'draft' && ready > 0;
    if (resetAcceptance) accept.checked = false;
    confirm.hidden = !canConfirm;
    confirm.disabled = !canConfirm || !accept.checked || loading;
    accept.closest('label').hidden = !canConfirm;
    retry.hidden = value.status !== 'failed' || preview || failed === 0 || !!value.error;
    retry.disabled = loading;
    form.querySelector('button[type="submit"]').disabled = running || loading;
    var text = value.error || (running ? (preview ? 'Analisando as empresas selecionadas…' : 'Aplicando as alterações em segundo plano…')
      : preview ? 'Prévia concluída. ' + ready + ' empresa(s) apta(s) e ' + review + ' para conferência.'
        : 'Lote encerrado. ' + (complete - failed) + ' concluída(s), ' + failed + ' com falha e ' + review + ' para conferência.');
    ui.message(message, text, !!value.error || value.status === 'failed');
    if (running) pollTimer = setTimeout(refresh, 1800);
  }

  async function refresh() {
    var id = current ? current.id : '';
    try {
      var status = await ui.request('bulk_status', {id: id});
      if (!loading && (!current || current.id === id)) render(status, false);
    } catch (error) {
      if (loading || (current && current.id !== id)) return;
      ui.message(message, 'Não foi possível consultar o andamento. Verificando novamente…', true);
      pollTimer = setTimeout(refresh, 5000);
    }
  }

  async function submit(data) {
    if (loading) return;
    loading = true;
    clearTimeout(pollTimer);
    form.querySelector('button[type="submit"]').disabled = true;
    confirm.disabled = true;
    retry.disabled = true;
    try {
      var result = await ui.mutate('bulk_start', data);
      loading = false;
      render(result, true);
    } catch (error) {
      loading = false;
      if (current) render(current, false);
      else form.querySelector('button[type="submit"]').disabled = false;
      ui.message(message, error.message, true);
    }
  }

  panel.addEventListener('toggle', async function () {
    if (!panel.open || initialized) return;
    initialized = true;
    updateOperation();
    loadStaff();
    refresh();
    try {
      companies = await ui.request('bulk_choices', {kind: 'targets'});
      renderCompanies();
    } catch (error) {
      initialized = false;
      ui.message(message, error.message, true);
    }
  });
  companiesSearch.addEventListener('input', renderCompanies);
  all.addEventListener('change', renderCompanies);
  operation.addEventListener('change', updateOperation);
  accept.addEventListener('change', function () { confirm.disabled = !accept.checked; });
  confirm.addEventListener('click', function () { if (accept.checked && current) submit({command: 'confirm', id: current.id}); });
  retry.addEventListener('click', function () { if (current) submit({command: 'retry', id: current.id}); });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    submit({
      command: 'preview',
      operation: operation.value,
      all_companies: all.checked ? '1' : '0',
      company_ids: Array.from(selectedCompanies).join(','),
      staff_ids: Array.from(selectedStaff.keys()).join(','),
      role_id: role.value
    });
  });
})();
