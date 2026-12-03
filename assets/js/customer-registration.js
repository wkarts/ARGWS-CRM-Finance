(function () {
  'use strict';
  document.querySelectorAll('[data-customer-registry]').forEach(function (box) {
    if (box.dataset.ready) return;
    box.dataset.ready = '1';
    var form = box.closest('form');
    var status = box.querySelector('[role=status]');
    var preview = box.querySelector('[data-registry-preview]');
    var labels = {company: 'Razão social', trade_name: 'Nome fantasia', address: 'Logradouro',
      address_number: 'Número', address_complement: 'Complemento', address_district: 'Bairro',
      city: 'Cidade', state: 'UF', zip: 'CEP', phonenumber: 'Telefone'};
    var request = 0;
    box.querySelectorAll('[data-registry-kind]').forEach(function (button) {
      button.addEventListener('click', function () {
        var sequence = ++request;
        var kind = button.dataset.registryKind;
        var source = form.elements.namedItem(kind === 'cnpj' ? 'vat' : 'zip');
        var value = source.value.trim();
        preview.replaceChildren();
        if (!value) {
          status.textContent = 'Informe o ' + kind.toUpperCase() + ' antes de consultar.';
          source.focus();
          return;
        }
        status.textContent = 'Consultando…';
        var query = {kind: kind, value: value};
        var token = form.querySelector('input[type=hidden][name*=csrf]');
        if (token) query[token.name] = token.value;
        window.jQuery.ajax({url: box.dataset.customerRegistry, type: 'POST', dataType: 'json', data: query})
          .done(function (response) {
            if (sequence !== request) return;
            if (source.value.trim() !== value) {
              status.textContent = 'O documento foi alterado. Consulte novamente.';
              return;
            }
            var choices = [];
            Object.keys(labels).forEach(function (key) {
              var input = form.elements.namedItem(key);
              var next = response.fields[key];
              if (!input || !next || next === input.value || (input.maxLength > 0 && next.length > input.maxLength)) return;
              var row = document.createElement('div');
              var label = document.createElement('label');
              var check = document.createElement('input');
              check.type = 'checkbox';
              check.checked = !input.value.trim();
              label.append(check, ' ' + labels[key] + ' — ' + next);
              row.append(label);
              preview.append(row);
              choices.push({input: input, check: check, next: next, original: input.value});
            });
            if (!choices.length) {
              status.textContent = 'A consulta não retornou campos novos para aplicar.';
              return;
            }
            status.textContent = 'Confira os dados. Campos já preenchidos começam desmarcados.';
            var apply = document.createElement('button');
            apply.type = 'button';
            apply.className = 'btn btn-default';
            apply.textContent = 'Aplicar selecionados';
            preview.append(apply);
            apply.addEventListener('click', function () {
              if (source.value.trim() !== value) {
                status.textContent = 'O documento foi alterado. Consulte novamente.';
              } else {
                choices.forEach(function (choice) {
                  if (choice.check.checked && choice.input.value === choice.original) {
                    choice.input.value = choice.next;
                    choice.input.dispatchEvent(new Event('change', {bubbles: true}));
                  }
                });
                status.textContent = 'Revise o cadastro e clique em Salvar para concluir.';
              }
              preview.replaceChildren();
            });
          })
          .fail(function (xhr) {
            if (sequence === request) status.textContent = xhr.responseJSON && xhr.responseJSON.error ||
              'Consulta indisponível. Você pode preencher os campos manualmente.';
          });
      });
    });
  });
})();
