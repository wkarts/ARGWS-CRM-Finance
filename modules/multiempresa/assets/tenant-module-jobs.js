(function () {
  'use strict';
  var status = document.getElementById('pme-tenant-module-progress');
  if (!status) return;
  var buttons = Array.from(document.querySelectorAll('[data-module-toggle] button'));
  function show(text, failed) {
    status.hidden = false;
    status.className = 'alert alert-'+(failed?'warning':'info');
    status.textContent = text;
  }
  async function poll(id) {
    var url = new URL(status.dataset.statusUrl,location.href);
    url.searchParams.set('id',id);
    for (;;) {
      var response = await fetch(url,{credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
      if (!response.ok) throw new Error();
      var job = await response.json();
      if (job.status === 'done') {
        show(job.detail);
        location.reload();
        return;
      }
      if (['failed','interrupted','cancelled'].includes(job.status)) {
        show(job.detail,true);
        buttons.forEach(function (button) { button.disabled=false; });
        return;
      }
      show(job.detail);
      await new Promise(function (resolve) { setTimeout(resolve,1600); });
    }
  }
  document.querySelectorAll('[data-module-toggle]').forEach(function (form) {
    form.addEventListener('submit',async function (event) {
      event.preventDefault();
      var body = new FormData(form);
      buttons.forEach(function (button) { button.disabled=true; });
      show('Agendando alteração de módulo…');
      try {
        var response = await fetch(form.action,{method:'POST',body:body,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
        if (!response.ok) throw new Error();
        await poll((await response.json()).id);
      } catch (_) {
        show('Não foi possível acompanhar a alteração. Consulte os módulos antes de tentar novamente.',true);
        buttons.forEach(function (button) { button.disabled=false; });
      }
    });
  });
})();
