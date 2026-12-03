(function () {
  'use strict';

  var labels = {
    company: 'Razão social', trade_name: 'Nome fantasia', address: 'Logradouro',
    address_number: 'Número', address_complement: 'Complemento', address_district: 'Bairro',
    city: 'Cidade', state: 'UF', zip: 'CEP', phonenumber: 'Telefone'
  };

  function init(box) {
    if (box.dataset.ready) return;
    box.dataset.ready = '1';
    var form = box.closest('form');
    var type = form.elements.namedItem('person_type');
    var vat = form.elements.namedItem('vat');

    function personType() {
      if (type.value) return type.value;
      var digits = vat ? vat.value.replace(/\D/g, '') : '';
      if (digits.length === 11) return 'pf';
      if (digits.length === 14) return 'pj';
      return '';
    }

    function updateIdentity() {
      var person = personType();
      box.querySelector('[data-company-caption]').textContent =
        {pf: 'Nome completo', pj: 'Razão social'}[person] || 'Nome completo / Razão social';
      if (vat) {
        box.querySelector('[data-field-caption]').textContent = {pf: 'CPF', pj: 'CNPJ'}[person] || 'CPF/CNPJ';
      }
      box.querySelectorAll('[data-person-field]').forEach(function (group) {
        var input = group.querySelector('input');
        var hidden = person ? person !== group.dataset.personField : !input.value.trim();
        group.classList.toggle('hide', hidden);
        input.disabled = hidden;
      });
      var cnpj = box.querySelector('[data-registry-kind="cnpj"]');
      if (cnpj) cnpj.parentElement.classList.toggle('hide', person === 'pf');
    }

    updateIdentity();
    type.addEventListener('change', updateIdentity);
    if (vat) vat.addEventListener('input', updateIdentity);

    form.querySelectorAll('[data-registry-kind]').forEach(function (button) {
      var kind = button.dataset.registryKind;
      var field = button.closest('[data-registry-field]');
      var source = field.querySelector('input');
      var status = field.querySelector('[role=status]');
      var preview = field.querySelector('[data-registry-preview]');
      var request = 0;

      function invalidate() {
        request++;
        status.textContent = '';
        preview.replaceChildren();
      }
      type.addEventListener('change', invalidate);
      source.addEventListener('input', invalidate);
      button.addEventListener('click', function () {
        invalidate();
        var sequence = request;
        var value = source.value.trim();
        var identity = personType();
        if (kind === 'cnpj' && identity === 'pf') return;
        if (!value) {
          status.textContent = 'Informe o ' + kind.toUpperCase() + ' antes de consultar.';
          source.focus();
          return;
        }
        function current() {
          return request === sequence && source.value.trim() === value && identity === personType();
        }
        var values = {};
        Object.keys(labels).forEach(function (key) {
          var input = form.elements.namedItem(key);
          if (input) values[key] = input.value;
        });
        status.textContent = 'Consultando ' + (kind === 'cnpj' ? 'a ReceitaWS…' : 'o ViaCEP…');
        var query = {kind: kind, value: value};
        var token = form.querySelector('input[type=hidden][name*=csrf]');
        if (token) query[token.name] = token.value;
        window.jQuery.ajax({url: box.dataset.customerRegistry, type: 'POST', dataType: 'json', data: query})
          .done(function (response) {
            if (!current()) return;
            var choices = [];
            Object.keys(labels).forEach(function (key) {
              var input = form.elements.namedItem(key);
              var next = response.fields[key];
              if (!input || input.disabled || !next || next === input.value) return;
              var row = document.createElement('div');
              row.className = 'form-group';
              var label = document.createElement('label');
              var check = document.createElement('input');
              check.type = 'checkbox';
              check.checked = !input.value.trim() && input.value === values[key];
              label.append(check, ' ' + labels[key]);
              var edit = document.createElement('input');
              edit.className = 'form-control';
              edit.setAttribute('aria-label', labels[key] + ' retornado pela consulta');
              if (input.maxLength > 0) edit.maxLength = input.maxLength;
              edit.value = next;
              row.append(label, edit);
              preview.append(row);
              choices.push({input: input, check: check, edit: edit, original: input.value});
            });
            if (!choices.length) {
              status.textContent = 'A consulta não retornou campos novos para aplicar.';
              return;
            }
            status.textContent = 'Revise os dados. Campos já preenchidos começam desmarcados.';
            function action(label, handler) {
              var element = document.createElement('button');
              element.type = 'button';
              element.className = 'btn btn-default';
              element.textContent = label;
              element.addEventListener('click', handler);
              preview.append(element, ' ');
            }
            action('Aplicar selecionados', function () {
              if (current()) {
                choices.forEach(function (choice) {
                  if (choice.check.checked && !choice.input.disabled && choice.input.value === choice.original &&
                      (choice.input.maxLength < 0 || choice.edit.value.length <= choice.input.maxLength)) {
                    choice.input.value = choice.edit.value;
                    choice.input.dispatchEvent(new Event('change', {bubbles: true}));
                  }
                });
                status.textContent = 'Revise o cadastro e clique em Salvar para concluir.';
              } else {
                status.textContent = 'Os dados da consulta mudaram. Consulte novamente.';
              }
              preview.replaceChildren();
            });
            action('Descartar', invalidate);
          })
          .fail(function (xhr) {
            if (current()) status.textContent = xhr.responseJSON && xhr.responseJSON.error ||
              'Consulta indisponível. Você pode preencher os campos manualmente.';
          });
      });
    });
  }

  document.querySelectorAll('[data-customer-registry]').forEach(init);
})();
