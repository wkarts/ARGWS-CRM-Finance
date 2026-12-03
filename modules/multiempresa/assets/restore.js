(function () {
  'use strict';
  var panel = document.getElementById('pme-restore-progress');
  if (!panel || !window.jQuery) return;
  var modal = window.jQuery(panel), timer, generation = 0, id, csrfName = panel.dataset.csrfName, csrf = panel.dataset.csrf;
  var heading = panel.querySelector('.modal-title'), message = panel.querySelector('[data-restore-message]');
  var bar = panel.querySelector('[data-restore-bar]'), steps = panel.querySelector('[data-restore-steps]');
  var retry = panel.querySelector('[data-restore-retry]'), historyLink = panel.querySelector('[data-restore-history]');
  var close = panel.querySelector('[data-restore-close]');

  function updateToken(payload) {
    if (!payload.csrf) return;
    var previous = csrfName;
    csrfName = payload.csrf.name;
    csrf = payload.csrf.hash;
    document.querySelectorAll('input[type="hidden"]').forEach(function (input) {
      if (input.name === previous || input.name === csrfName) {
        input.name = csrfName;
        input.value = csrf;
      }
    });
    if (window.csrfData) window.csrfData.hash = csrf;
    if (window.MultiempresaUI) window.MultiempresaUI.boot.csrf = payload.csrf;
  }

  function percent(value) {
    bar.style.width = value+'%';
    bar.textContent = value+'%';
    bar.setAttribute('aria-valuenow', value);
  }

  function showError(error) {
    message.textContent = error.message;
    message.className = 'alert alert-danger';
    close.textContent = 'Fechar';
  }

  function showJob(job, serial) {
    if (serial !== generation) return;
    id = job.id;
    var done = ['done','failed','interrupted','cancelled'].includes(job.status);
    heading.textContent = 'Restauração · '+job.name;
    message.textContent = job.detail || (job.status === 'pending' ? 'Aguardando o processamento em segundo plano.' : 'Executando a etapa indicada.');
    message.className = job.status === 'done' ? 'alert alert-success' : (done ? 'alert alert-danger' : '');
    percent(job.percent);
    retry.hidden = !job.can_retry;
    close.textContent = done ? 'Fechar' : 'Continuar em segundo plano';
    historyLink.hidden = false;
    historyLink.href = panel.dataset.history+'&restore='+encodeURIComponent(job.id);
    steps.replaceChildren();
    var labels = {pending:'Aguardando',running:'Em execução',done:'Concluído',failed:'Interrompido'};
    job.steps.forEach(function (step) {
      var row = document.createElement('li'), title = document.createElement('span'), status = document.createElement('small');
      title.textContent = step.label;
      status.textContent = labels[step.status];
      status.className = 'pme-step-status';
      row.className = step.status;
      row.append(title,status);
      steps.appendChild(row);
    });
    if (!done) timer = setTimeout(function () { poll(serial); }, 1800);
    else if (window.MultiempresaUI) window.MultiempresaUI.loadGrid();
  }

  async function poll(serial) {
    try {
      var url = new URL(panel.dataset.status, location.href);
      url.searchParams.set('id',id);
      var response = await fetch(url,{credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});
      var payload = await response.json();
      if (serial !== generation) return;
      if (response.status >= 400 && response.status < 500) {
        showError(new Error(payload.message || 'Andamento indisponível. Confira o histórico.'));
        return;
      }
      if (!response.ok || !payload.ok) throw new Error(payload.message || 'Indisponível para consulta.');
      showJob(payload.data,serial);
    } catch (error) {
      if (serial !== generation) return;
      message.textContent = 'Consulta temporariamente indisponível. Tentando novamente…';
      timer = setTimeout(function () { poll(serial); }, 5000);
    }
  }

  function submit(endpoint, fields, onProgress) {
    fields.set(csrfName,csrf);
    return new Promise(function (resolve,reject) {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', endpoint);
      xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
      if (onProgress) xhr.upload.addEventListener('progress',onProgress);
      xhr.responseType = 'json';
      xhr.onload = function () {
        var payload = xhr.response;
        if (payload) updateToken(payload);
        if (!payload || xhr.status >= 400 || !payload.ok) {
          reject(new Error(payload && payload.message || 'O envio não foi confirmado. Confira o histórico antes de repetir.'));
        } else resolve(payload.data);
      };
      xhr.onerror = function () { reject(new Error('O envio foi interrompido. Confira o histórico antes de repetir.')); };
      xhr.send(fields);
    });
  }

  async function start(kind, fields) {
    var serial=++generation;
    clearTimeout(timer);
    fields.set('restore_kind',kind);
    var ui = window.MultiempresaUI;
    if (ui) { csrfName=ui.boot.csrf.name; csrf=ui.boot.csrf.hash; }
    id=null;
    steps.replaceChildren();
    retry.hidden=true;
    historyLink.hidden=true;
    percent(0);
    heading.textContent='Restauração de backup';
    message.className='';
    message.textContent=kind==='internal'?'Agendando restauração…':'Enviando arquivo…';
    close.textContent='Fechar acompanhamento';
    modal.modal('show');
    try {
      var job = await submit(panel.dataset.start,fields,function (event) {
        if (serial !== generation || !event.lengthComputable) return;
        var uploaded = Math.floor(100*event.loaded/event.total);
        percent(uploaded);
        message.textContent = uploaded === 100 ? 'Arquivo enviado. Registrando a restauração…' : 'Enviando arquivo · '+uploaded+'%';
      });
      if (serial === generation) {
        var target = new URL(location.href);
        target.searchParams.set('restore',job.id);
        window.history.replaceState(window.history.state,'',target);
        showJob(job,serial);
      }
      return job;
    } catch (error) {
      if (serial === generation) showError(error);
      throw error;
    }
  }

  function open(jobId) {
    id=jobId;
    clearTimeout(timer);
    steps.replaceChildren();
    retry.hidden=true;
    historyLink.hidden=true;
    message.className='';
    message.textContent='Consultando andamento…';
    percent(0);
    modal.modal('show');
    poll(++generation);
  }

  retry.addEventListener('click',async function () {
    retry.disabled=true;
    var fields=new FormData();
    fields.set('id',id);
    try { showJob(await submit(panel.dataset.retry,fields),generation); }
    catch(error) { showError(error); }
    finally { retry.disabled=false; }
  });
  document.querySelectorAll('input[name="action"][value="restore_external"],input[name="action"][value="restore"]').forEach(function (input) {
    input.form.addEventListener('submit',function (event) {
      event.preventDefault();
      var form = input.form, button=form.querySelector('button[type="submit"],footer button');
      if (button && button.disabled) return;
      var fields=new FormData(form);
      if (button) button.disabled=true;
      start(input.value==='restore'?'internal':'external',fields).catch(function () {}).finally(function () { if (button) button.disabled=false; });
    });
  });
  document.addEventListener('click',function (event) {
    var link=event.target.closest('[data-restore-job]');
    if (!link) return;
    event.preventDefault();
    open(link.dataset.restoreJob);
  });
  modal.on('hidden.bs.modal',function () {
    clearTimeout(timer);
    // An upload may still be completing, so its response remains registered in the URL.
    if (id) generation++;
  });
  window.MultiempresaRestore = {start:start};
  var existing=new URL(location.href).searchParams.get('restore');
  if (existing && /^[a-f0-9]{32}$/.test(existing)) open(existing);
})();
