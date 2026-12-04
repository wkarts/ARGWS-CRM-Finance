(function () {
  'use strict';
  var root = document.getElementById('pme-companies');
  if (!root) return;
  var boot = JSON.parse(document.getElementById('pme-bootstrap').textContent);
  var $ = function (s, node) { return (node || root).querySelector(s); };
  var $$ = function (s, node) { return Array.from((node || root).querySelectorAll(s)); };
  var h = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
  function cell(label, content) {
    return '<td role="cell"><span class="pme-cell-label">'+h(label)+'</span><div class="pme-cell-value">'+content+'</div></td>';
  }
  function gridAction(label, icon, attrs, tag, danger) {
    tag = tag || 'button';
    if (tag === 'button') attrs = Object.assign({type:'button'},attrs);
    var attributes = Object.keys(attrs || {}).map(function(key) {
      return attrs[key] === false ? '' : ' '+key+(attrs[key] === true ? '' : '="'+h(attrs[key])+'"');
    }).join('');
    var glyph = icon === 'trash'
      ? '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h10M6 4V2.5h4V4M4.5 4l.65 9.5h5.7L11.5 4M7 6.5v4.5m2-4.5v4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'
      : '<i class="fa fa-'+h(icon)+'" aria-hidden="true"></i>';
    return '<'+tag+' class="btn btn-default btn-sm pme-grid-action'+(danger?' pme-danger-text':'')+'" title="'+h(label)+'" aria-label="'+h(label)+'"'+attributes+'>'+glyph+'</'+tag+'>';
  }
  var labels = {draft:'Cadastro pendente',active:'Ativa',suspended:'Suspensa',provisioning:'Provisionando',maintenance:'Em manutenção',failed:'Requer atenção',removed:'Removida',interrupted:'Interrompida'};
  var classes = {draft:'default',active:'success',suspended:'default',provisioning:'info',maintenance:'warning',failed:'danger',removed:'default',interrupted:'danger'};
  var query = {page:1,size:20,sort:'name',direction:'asc'}, gridSeq = 0, rows = [], currentEdit = null, removeId = null;
  var hasGrid = false, editSeq = 0;
  var statusDialog = $('#pme-company-status');
  var statusButton = $('#pme-company-status-confirm');
  var wizard = $('#pme-wizard'), form = $('#pme-wizard-form'), stage = 0, requestKey = '', workflow = null, running = false, stop = false, slugEdited = false;
  var mutation = Promise.resolve(), lastFocus = null, moduleBatch = false, revision = null, visited = 0, adminChoiceTouched = false, creatorChoiceTouched = false;
  // The server validates the database name. Discard the old pattern if the view was cached.
  form.elements.database.removeAttribute('pattern');

  function message(node, text, error) { node.textContent = text || ''; node.hidden = !text; node.classList.toggle('pme-alert-error', !!error);node.classList.toggle('alert-danger',!!error);node.classList.toggle('alert-info',!error); }
  function show(dialog) {
    var previous=$$('.modal').find(function(el){return el!==dialog&&(el.classList.contains('in')||el.dataset.pmeClosing==='1');});
    if(previous){window.jQuery(previous).one('hidden.bs.modal',function(){show(dialog);});if(previous.dataset.pmeClosing!=='1')close(previous);return;}
    lastFocus=document.activeElement;if(!dialog.classList.contains('in'))window.jQuery(dialog).modal({show:true,keyboard:true,backdrop:true});
  }
  function close(dialog) {
    if(!dialog)return;if(dialog===wizard){stop=true;var current=new URL(location.href);current.searchParams.delete('provision');history.replaceState(null,'',current);}
    if(dialog.classList.contains('in')){dialog.dataset.pmeClosing='1';window.jQuery(dialog).modal('hide');}
  }
  function url(name, params) { var u = new URL(boot.url + name, location.href); Object.keys(params || {}).forEach(function(k) { if (params[k] != null) u.searchParams.set(k, params[k]); }); return u; }
  async function request(name, params, post) {
    var settings = {credentials:'same-origin',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}};
    var address;
    if (post) {
      var body = params instanceof FormData ? params : new URLSearchParams();
      function append(k,v) { if(Array.isArray(v))v.forEach(function(x){append(k+'[]',x);});else if(v&&typeof v==='object')Object.keys(v).forEach(function(x){append(k+'['+x+']',v[x]);});else body.append(k,v==null?'':v); }
      if(!(params instanceof FormData))Object.keys(params).forEach(function(k){append(k,params[k]);});
      body.set(boot.csrf.name, boot.csrf.hash); settings.method='POST'; settings.body=body; address=url(name);
    } else address=url(name, params);
    var controller, timer, response, result;
    if (!post && (name === 'companies' || name === 'company')) {
      controller = new AbortController();
      settings.signal = controller.signal;
      timer = setTimeout(function () { controller.abort(); }, 15000);
    }
    try {
      response = await fetch(address, settings);
      try { result = await response.json(); } catch (error) {
        if (error.name === 'AbortError') throw error;
        var invalid = new Error('A sessão expirou ou o servidor não respondeu. Atualize a página e consulte o andamento antes de reenviar.');
        invalid.code = 'network';
        throw invalid;
      }
    } catch (error) {
      if (controller && controller.signal.aborted) {
        throw new Error('A consulta demorou mais que o esperado. Tente novamente.');
      }
      throw error;
    } finally {
      clearTimeout(timer);
    }
    if (result.csrf) {
      boot.csrf=result.csrf;
      $$('input[name="'+boot.csrf.name+'"]').forEach(function(el) { el.value=boot.csrf.hash; });
      if (window.csrfData) window.csrfData.hash=boot.csrf.hash;
    }
    if (name === 'company_action' && post && params.operation === 'check' && result.database_validator !== 2 && result.error === 'invalid_identifier') {
      throw new Error('O servidor ainda respondeu com o validador anterior. A instalação do Multiempresa precisa ser atualizada antes de testar novamente.');
    }
    if (!response.ok || !result.ok) { var error=new Error(result.message || 'Não foi possível concluir a operação.'); error.code=result.error; throw error; }
    return result.data;
  }
  function post(operation, data) {
    var task=mutation.then(function() { return request('company_action', Object.assign({}, data, {operation:operation}), true); });
    mutation=task.catch(function() {}); return task;
  }
  var connectionGeneration=0;
  function connectionResult(state,text){
    var node=$('#pme-connection-result');node.hidden=!text;node.textContent=text||'';
    ['alert-info','alert-success','alert-danger'].forEach(function(c){node.classList.remove(c);});
    if(text)node.classList.add(state==='success'?'alert-success':state==='error'?'alert-danger':'alert-info');
    node.dataset.state=state;node.setAttribute('aria-busy',state==='loading'?'true':'false');
  }
  function resetConnection(){connectionGeneration++;connectionResult('idle','');}
  form.addEventListener('input',function(e){if(e.target.closest('[data-step="1"]'))resetConnection();});
  form.addEventListener('change',function(e){if(e.target.closest('[data-step="1"]')||e.target.name==='adopt'||e.target.name==='organization_id')resetConnection();});
  function fieldData(f) { var data={}; new FormData(f).forEach(function(v,k) { if(!(v instanceof File)&&k!=='certificate_password')data[k]=v; }); return data; }
  function wizardData() { var p=fieldData(form); p.modules=$$('input[name="modules[]"]:checked',form).map(function(el) { return el.value; }); delete p['modules[]'];p.activate_modules=$$('input[name="activate_modules[]"]:checked:not(:disabled)',form).map(function(el){return el.value;});delete p['activate_modules[]'];p.grant_creator=form.elements.grant_creator.checked?'1':'0';p.selection_present='1'; p.request_key=requestKey;p.slug=form.elements.slug.value;p.organization_id=form.elements.organization_id.value;p.certificate_required=form.elements.certificate_file.files.length?'1':'0'; return p; }

  function renderGrid(data) {
      if (!data || !Array.isArray(data.rows) || !data.summary) throw new Error('A lista de empresas recebeu uma resposta inválida. Atualize a lista.');
      rows=data.rows;query.page=data.page;
      var counts=data.summary, total=Object.keys(counts).filter(function(k){return k!=='removed';}).reduce(function(n,k){return n+Number(counts[k]);},0);
      $('[data-metric="total"]').textContent=total;
      $('[data-metric="active"]').textContent=counts.active || 0;
      $('[data-metric="suspended"]').textContent=counts.suspended || 0;
      $('[data-metric="attention"]').textContent=Number(counts.provisioning||0)+Number(counts.maintenance||0)+Number(counts.failed||0)+Number(counts.draft||0);
      $('#pme-grid-body').innerHTML=rows.map(function(c) {
        var progress=c.onboarding_id && !['draft','done','cancelled'].includes(c.onboarding_status);
        var status=c.onboarding_status==='interrupted'?'interrupted':(progress && !['failed','draft'].includes(c.status)?'provisioning':c.status);
        var actions = [];
        if(c.open_url) actions.push(gridAction('Abrir empresa','external-link',{href:c.open_url},'a'));
        if(c.managed) actions.push(gridAction('Ver logs','list-alt',{'data-company-logs':c.id}));
        if(c.managed && c.status!=='removed') actions.push(gridAction(boot.page==='modules'?'Gerenciar módulos':(boot.canEdit?'Editar empresa':'Consultar empresa'),boot.page==='modules'?'cubes':(boot.canEdit?'pencil':'eye'),{'data-edit':c.id}));
        if(c.managed && boot.canCreate && c.onboarding_status==='draft') actions.push(gridAction('Provisionar empresa','rocket',{'data-start-draft':c.id}));
        if(c.managed && progress) actions.push(gridAction('Ver andamento','tasks',{'data-resume':c.onboarding_id}));
        if(c.managed && boot.canEdit && (!c.onboarding_id || c.onboarding_status==='done') && ['active','suspended'].includes(c.status)) {
          actions.push(gridAction(c.status==='active'?'Suspender empresa':'Reativar empresa',c.status==='active'?'pause':'play',{'data-company-status':c.id}));
        }
        if(c.managed && !progress && ['active','suspended'].includes(c.status) && boot.canEdit) actions.push(gridAction('Fazer backup agora','archive',{'data-backup':c.id}));
        if(c.managed && boot.canEdit && c.status!=='removed' && c.onboarding_status!=='draft') {
          var retry = c.onboarding_status && c.onboarding_status!=='done';
          actions.push(gridAction(retry?'Retomar provisionamento':'Reprovisionar empresa','repeat',{'data-impact':retry?'retry':'reprovision','data-target':c.id}));
        }
        if(c.managed && boot.canDelete) actions.push(gridAction('Remover empresa','trash',{'data-impact':'delete_company','data-target':c.id},'button',true));
        return '<tr role="row">'+
          cell('Empresa','<strong>'+h(c.name)+'</strong><small>'+h(c.slug)+'</small>')+
          cell('Organização',h(c.organization_name))+
          cell('Armazenamento',h(c.mode==='database'?'Banco exclusivo':c.mode==='prefix'?'Banco compartilhado':c.mode)+'<small>'+h(c.table_prefix||(c.mode==='database'?'Sem prefixo':''))+'</small>')+
          cell('Módulos','<strong>'+Number(c.module_count)+'</strong> disponíveis<small>'+Number(c.active_module_count||0)+' ativos</small>')+
          cell('Situação','<span class="label label-'+(classes[status]||'default')+'">'+h(labels[status]||status)+'</span>')+
          cell('Ações','<div class="pme-row-actions">'+actions.join('')+'</div>')+'</tr>';
      }).join('') || '<tr class="pme-empty-row" role="row"><td role="cell" colspan="6" class="pme-empty"><strong>'+(query.search||query.status||query.organization_id?'Nenhuma empresa encontrada':'Nenhuma empresa cadastrada')+'</strong><span class="text-muted">'+(query.search||query.status||query.organization_id?'Ajuste os filtros da pesquisa.':(boot.canCreate?'Use Nova empresa para começar.':''))+'</span></td></tr>';
      $('#pme-grid-count').textContent=data.total?((data.page-1)*data.size+1)+'–'+Math.min(data.page*data.size,data.total)+' de '+data.total+' empresas':'Nenhuma empresa';
      $('#pme-page').textContent=data.page+' / '+data.pages;$('#pme-prev').disabled=data.page<=1;$('#pme-next').disabled=data.page>=data.pages;
      hasGrid = true;
  }
  async function loadGrid() {
    var seq = ++gridSeq;
    $('#pme-grid').setAttribute('aria-busy','true');
    try {
      var data = await request('companies', query);
      if (seq === gridSeq) renderGrid(data);
    } catch (error) {
      if (seq !== gridSeq) return;
      message($('#pme-message'), error.message, true);
      if (!hasGrid) {
        $('#pme-grid-body').innerHTML = '<tr role="row"><td role="cell" colspan="6" class="pme-empty">Não foi possível consultar as empresas.</td></tr>';
        $('#pme-grid-count').textContent = 'Consulta indisponível';
      }
    }
    finally { if(seq===gridSeq)$('#pme-grid').setAttribute('aria-busy','false'); }
  }
  var searchTimer;
  $('#pme-search').addEventListener('input',function(){clearTimeout(searchTimer);searchTimer=setTimeout(function(){query.search=$('#pme-search').value;query.page=1;loadGrid();},250);});
  [['#pme-org-filter','organization_id'],['#pme-status-filter','status'],['#pme-size','size']].forEach(function(pair){$(pair[0]).addEventListener('change',function(){query[pair[1]]=this.value;query.page=1;loadGrid();});});
  $('#pme-refresh').onclick=function(){message($('#pme-message'),'');loadGrid();};
  $('#pme-prev').onclick=function(){query.page--;loadGrid();};$('#pme-next').onclick=function(){query.page++;loadGrid();};
  if (boot.initialGrid) {
    renderGrid(boot.initialGrid);
  } else if (boot.page === 'companies' || boot.page === 'modules') {
    loadGrid();
  }
  var companySort = $('#pme-company-sort');
  function sortCompanies(key, direction) {
    query.sort = key;
    query.direction = direction;
    query.page = 1;
    companySort.value = key+':'+direction;
    $$('#pme-grid th[aria-sort]').forEach(function(th){th.removeAttribute('aria-sort');});
    $('[data-sort="'+key+'"]').closest('th').setAttribute('aria-sort',direction==='asc'?'ascending':'descending');
    loadGrid();
  }
  companySort.onchange=function(){var value=this.value.split(':');sortCompanies(value[0],value[1]);};
  $$('[data-sort]').forEach(function(button){
    button.onclick=function(){var key=button.dataset.sort;sortCompanies(key,query.sort===key&&query.direction==='asc'?'desc':'asc');};
  });

  function stageTo(value) {
    stage=value;visited=Math.max(visited,value);$$('[data-step]').forEach(function(el){el.hidden=Number(el.dataset.step)!==value;});
    $$('[data-step-label]').forEach(function(el){var n=Number(el.dataset.stepLabel);el.classList.toggle('is-current',n===value);el.classList.toggle('is-complete',n<value);if(n===value)el.setAttribute('aria-current','step');else el.removeAttribute('aria-current');});
    $('#pme-save-draft').hidden=value===4||!!form.elements.company_id.value;
    $('#pme-wizard-navigation').hidden=value===4;$('#pme-completion-actions').hidden=value!==4;
    $('#pme-back').disabled=value===0||value===4;
    $('#pme-step-counter').textContent='Etapa '+(value+1)+' de 5';
    var reviewAction=revision?'Revisar impacto':fromBackup()?'Criar e restaurar':'Provisionar empresa';
    $('#pme-forward').innerHTML=value===3?reviewAction+' <i class="fa fa-check" aria-hidden="true"></i>':'Continuar <i class="fa fa-arrow-right" aria-hidden="true"></i>';
    $$('[data-go-step]').forEach(function(button){button.disabled=Number(button.dataset.goStep)>visited||running;});
    message($('#pme-wizard-error'),'');
    if(value===4){updateProgress(0,0,false,false);$('#pme-progress-title').textContent='Preparando o ambiente';$('#pme-progress-current').textContent='Consultando etapas…';$('#pme-progress-steps').innerHTML='';}
    if(value===3)review();
    var heading=$('[data-step="'+value+'"] h3');heading.tabIndex=-1;heading.focus();
  }
  function validateStage(value,draft) {
    var inputs=$$('input,select,textarea',$('[data-step="'+value+'"]'));
    for(var input of inputs){if(!input.disabled && !input.closest('[hidden]') && !input.checkValidity()){input.reportValidity();return false;}}
    if(value===0&&!draft&&!form.elements.admin_mode.disabled&&form.elements.admin_mode.value==='new'){var missing=['admin_name','admin_email'].some(function(k){return !form.elements[k].value.trim();})||(!form.elements.admin_password.value&&!form.dataset.adminPasswordSaved);if(missing){message($('#pme-wizard-error'),'Informe nome, e-mail e senha do administrador inicial ou autorize o vínculo do seu usuário.',true);return false;}}
    if(value===1 && fromBackup() && !form.elements.external_sql.files.length){message($('#pme-wizard-error'),'Selecione o arquivo SQL ou ZIP.',true);return false;}
    if(value===2 && $$('input[name="modules[]"]:checked',form).length && !form.elements.modules_reviewed.checked){message($('#pme-wizard-error'),'Confirme a compatibilidade dos módulos selecionados.',true);return false;}
    return true;
  }
  function moduleOptions() {
    $('#pme-module-options').innerHTML=boot.modules.map(function(m){return '<div class="pme-module-option" data-module-search="'+h((m.label+' '+m.description).toLowerCase())+'"><label class="pme-module-pick"><input type="checkbox" name="modules[]" value="'+h(m.name)+'" '+(!m.compatible?'disabled':((boot.provisioning.default_modules||[]).includes(m.name)?'checked':''))+'><span><strong>'+h(m.label)+' <small>v'+h(m.version||'—')+'</small></strong><small>'+h(m.description||'Módulo adicional do Perfex')+'</small>'+(!m.compatible?'<small class="pme-danger-text">Requer Perfex '+h(m.minimum)+'</small>':'')+'</span></label><label class="pme-module-enable"><input type="checkbox" name="activate_modules[]" value="'+h(m.name)+'" disabled><span>Ativar agora<span class="sr-only"> '+h(m.label)+'</span></span></label></div>';}).join('') || '<div class="pme-module-empty">Nenhum módulo adicional disponível. Envie os módulos na instalação principal para selecioná-los aqui. Você pode continuar apenas com os recursos do CRM.</div>';

  }
  function review() {
    var p=wizardData();p.mode=boot.provisioning.isolation;p.host=p.host||'Automático';p.port=p.port||'';p.database=p.database||'Gerado pela regra global';var names=boot.modules.filter(function(m){return p.modules.includes(m.name);}).map(function(m){return m.label;});
    var values=[['Empresa',p.name],['Organização',form.elements.organization_id.selectedOptions[0].textContent],['Identificador',p.slug],['Operação',revision?(revision.operation==='retry'?'Retomar após revisão':'Reprovisionar após revisão'):(fromBackup()?'Criar a partir do backup SQL':(p.adopt?'Vincular instalação existente':'Criar empresa'))],['Armazenamento',form.elements.mode.selectedOptions[0].textContent],['Servidor / porta',p.host+':'+p.port],['Banco / prefixo',p.database+' / '+(form.elements.prefix.value||(form.elements.mode.value==='database'?'Sem prefixo':'Automático'))],['Idioma / fuso',p.language+' / '+p.timezone],['Administrador inicial',(revision&&revision.preserveAdministrator)||p.adopt?'Preservado':(p.admin_mode==='current'?'Meu usuário (vínculo autorizado)':p.admin_name+' · '+p.admin_email)],['Acesso do meu usuário',(revision&&revision.preserveAdministrator)||p.adopt?'Preservado':(p.admin_mode==='current'||p.grant_creator==='1'?'Autorizado explicitamente':'Não será vinculado')],['Módulos disponíveis',names.join(', ')||'Nenhum'],['Ativar agora',boot.modules.filter(function(m){return p.activate_modules.includes(m.name);}).map(function(m){return m.label;}).join(', ')||'Nenhum — ativação manual depois']];
    if(fromBackup())values.push(['Backup',form.elements.external_sql.files[0]?.name],['Após a restauração','Empresa suspensa para conferência']);
    $('#pme-review').innerHTML=values.map(function(row){return '<div><dt>'+h(row[0])+'</dt><dd>'+h(row[1])+'</dd></div>';}).join('');
  }
  function key() { var bytes=new Uint8Array(16);window.crypto.getRandomValues(bytes);return Array.from(bytes).map(function(b){return b.toString(16).padStart(2,'0');}).join(''); }
  function newWizard() {
    if(running){message($('#pme-message'),'Aguarde a etapa atual terminar antes de abrir outro cadastro.',true);return;}
    if(form.elements.organization_id.options.length<2){if(boot.canCreateOrganization)location.assign('?tab=organizations');else message($('#pme-message'),'Você precisa administrar uma organização ativa para cadastrar uma empresa. Solicite o vínculo ao administrador.',true);return;}
    revision=null;visited=0;adminChoiceTouched=false;creatorChoiceTouched=false;form.reset();delete form.dataset.adminPasswordSaved;form.elements.company_id.value='';form.elements.slug.disabled=false;form.elements.organization_id.disabled=false;form.elements.adopt.disabled=false;form.elements.prefix.disabled=false;form.elements.certificate_file.disabled=false;form.elements.certificate_password.disabled=false;requestKey=key();workflow=null;stop=false;slugEdited=false;form.elements.admin_mode.value=(boot.userPolicies||{}).initial_admin||'new';form.elements.grant_creator.checked=!!(boot.userPolicies||{}).grant_creator_default;moduleOptions();selectedCount();
    if(form.elements.organization_id.options.length===2)form.elements.organization_id.selectedIndex=1;
    applyGlobal();restoreFields();adoptFields();resetConnection();$('#pme-completion-actions').innerHTML='';stageTo(0);show(wizard);
  }
  function administratorFields(){
    var disabled=form.elements.adopt.checked||!!(revision&&revision.preserveAdministrator),same=!!boot.actorOrganization&&form.elements.organization_id.value===boot.actorOrganization;
    $('#pme-initial-administrator').hidden=disabled;form.elements.admin_mode.disabled=disabled;
    form.elements.admin_mode.querySelector('option[value="current"]').disabled=!same;
    if(!same){form.elements.admin_mode.value='new';}else if(!adminChoiceTouched){form.elements.admin_mode.value=(boot.userPolicies||{}).initial_admin||'new';}
    var fresh=!disabled&&form.elements.admin_mode.value==='new';$('#pme-new-administrator').hidden=!fresh;
    ['admin_name','admin_email','admin_password','grant_creator'].forEach(function(name){form.elements[name].disabled=!fresh;});
    if(!same){form.elements.grant_creator.checked=false;form.elements.grant_creator.disabled=true;}
    else if(!creatorChoiceTouched){form.elements.grant_creator.checked=!!(boot.userPolicies||{}).grant_creator_default;}
    $('#pme-admin-scope-note').hidden=same||!form.elements.organization_id.value;
  }
  form.elements.organization_id.addEventListener('change',administratorFields);
  form.elements.admin_mode.onchange=function(){adminChoiceTouched=true;administratorFields();};
  form.elements.grant_creator.onchange=function(){creatorChoiceTouched=true;};
  function fromBackup(){return !!form.elements.create_from_backup?.checked && !form.elements.company_id.value && !revision;}
  function restoreFields(){
    var toggle=form.elements.create_from_backup;
    if(!toggle)return;
    toggle.disabled=!!form.elements.company_id.value||!!revision||boot.provisioning.isolation!=='database';
    if(toggle.disabled)toggle.checked=false;
    var enabled=fromBackup(),source=$('#pme-restore-source');
    source.hidden=!enabled; source.disabled=!enabled;
    form.elements.adopt.disabled=enabled||!!revision;
    if(enabled){form.elements.adopt.checked=false;form.elements.certificate_file.value='';form.elements.certificate_password.value='';}
    [form.elements.certificate_file,form.elements.certificate_password].forEach(function(field){field.disabled=enabled;});
    adoptFields();selectedCount();
  }
  if(form.elements.create_from_backup)form.elements.create_from_backup.onchange=restoreFields;
  function adoptFields() { administratorFields();var adopt=form.elements.adopt.checked;applyGlobal();$('#pme-adopt-fields').hidden=!adopt;form.elements.prefix.required=boot.provisioning.isolation==='prefix'&&(adopt||boot.provisioning.operation==='manual');form.elements.encryption_key.required=adopt;form.elements.local_staff_id.required=adopt; }
  if($('#pme-new'))$('#pme-new').onclick=newWizard;
  form.noValidate=true;form.elements.adopt.onchange=adoptFields;
  form.elements.slug.oninput=function(){slugEdited=true;};
  form.elements.name.oninput=function(){if(!slugEdited)form.elements.slug.value=this.value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'').slice(0,63);};
  $('#pme-module-search').oninput=function(){var term=this.value.toLowerCase();$$('[data-module-search]').forEach(function(el){el.hidden=!el.dataset.moduleSearch.includes(term);});};
  $('#pme-back').onclick=function(){if(!running&&stage>0&&stage<4)stageTo(stage-1);};
  function applyGlobal(){
    if(revision){
      form.elements.mode.value=revision.mode;form.elements.mode.disabled=true;
      ['host','port','database','username','ssl_ca'].forEach(function(k){var el=form.elements[k];el.disabled=true;el.closest('label').hidden=false;});
      form.elements.db_password.disabled=false;form.elements.db_password.closest('label').hidden=false;form.elements.prefix.disabled=true;form.elements.prefix.required=false;form.elements.prefix.closest('label').hidden=revision.mode==='database'&&form.elements.prefix.value==='';
      $('#pme-global-summary').textContent='Destino já reservado para esta empresa. Revise os dados e os módulos; mantenha a senha em branco para conservar a conexão. Alterações só serão aplicadas após a revisão de impacto.';
      $('#pme-adopt-fields').hidden=true;$('#pme-check-connection').hidden=true;return;
    }
    $('#pme-check-connection').hidden=false;
    form.elements.mode.value=boot.provisioning.isolation;form.elements.mode.disabled=true;
    var nativeNaming=boot.provisioning.isolation==='database'&&!form.elements.adopt.checked;
    form.elements.prefix.disabled=nativeNaming;form.elements.prefix.closest('label').hidden=nativeNaming;
    if(nativeNaming)form.elements.prefix.value=boot.provisioning.native_prefix||'';
    var automatic=boot.provisioning.operation==='automatic'&&!form.elements.adopt.checked;
    $('.pme-tls-settings',form).hidden=automatic;
    ['host','port','database','username','db_password','ssl_ca'].forEach(function(k){var el=form.elements[k];el.disabled=automatic;el.closest('label').hidden=automatic;});
    $('#pme-global-summary').textContent=(automatic?'Criação automática dos recursos MySQL':'Conexão manual com uma base existente')+' · '+(boot.provisioning.isolation==='database'?'Banco exclusivo':'Prefixo exclusivo')+' · '+(!boot.provisioning.dns_enabled?'Endereço atual da aplicação':'Endereço '+(boot.provisioning.address_mode==='organization'?'da organização':'individual por empresa'));
  }
  function selectedCount(){
    $$('input[name="activate_modules[]"]',form).forEach(function(el){var selected=$$('input[name="modules[]"]:checked:not(:disabled)',form).some(function(pick){return pick.value===el.value;});el.disabled=!selected||fromBackup();if(el.disabled)el.checked=false;});
    var count=$$('input[name="activate_modules[]"]:checked',form).length;$('#pme-selected-count').textContent=$$('input[name="modules[]"]:checked',form).length+' módulos selecionados'+(count?' · '+count+' para ativar':'');
  }
  $('#pme-activate-selected').onclick=function(){$$('input[name="activate_modules[]"]:not(:disabled)',form).forEach(function(el){el.checked=true;});selectedCount();};
  $('#pme-keep-inactive').onclick=function(){$$('input[name="activate_modules[]"]',form).forEach(function(el){el.checked=false;});selectedCount();};
  $('#pme-select-all').onclick=function(){$$('input[name="modules[]"]:not(:disabled)',form).forEach(function(el){el.checked=el.value.toLowerCase()!=='multiempresa';});selectedCount();};
  $('#pme-unselect-all').onclick=function(){$$('input[name="modules[]"]',form).forEach(function(el){el.checked=false;});selectedCount();};
  form.addEventListener('change',selectedCount);
  $('#pme-check-connection').onclick=async function(){
    if(!validateStage(1)){connectionResult('error','Teste não realizado. Confira os campos obrigatórios da conexão.');return;}
    var button=this,generation=++connectionGeneration;button.disabled=true;connectionResult('loading','Testando conexão…');
    var connection={};
    ['company_id','organization_id','slug','adopt','prefix','host','port','database','username','db_password','ssl_ca'].forEach(function(name){
      var field=form.elements[name];
      if(!field.disabled&&(field.type!=='checkbox'||field.checked))connection[name]=field.value;
    });
    try{var result=await post('check',connection);if(generation===connectionGeneration)connectionResult('success','Teste concluído com sucesso. '+result.message);}
    catch(e){if(generation===connectionGeneration)connectionResult('error','Falha no teste de conexão. '+e.message);}
    finally{button.disabled=false;}
  };
  form.addEventListener('submit',async function(event){
    event.preventDefault();if(running||stage===4||!validateStage(stage))return;
    if(stage<3){stageTo(stage+1);return;}
    if(revision){var changes=wizardData();changes.selection_present='1';if(!changes.db_password)delete changes.db_password;window.MultiempresaUI.reviewRevision(revision.operation,revision.id,changes);return;}
    var data=wizardData();
    if(fromBackup()){
      if(!window.MultiempresaRestore){message($('#pme-wizard-error'),'Recarregue a página e tente iniciar a restauração novamente.',true);return;}
      var upload=new FormData();
      Object.keys(data).forEach(function(name){
        if(Array.isArray(data[name]))data[name].forEach(function(value){upload.append(name+'[]',value);});
        else upload.set(name,data[name]);
      });
      upload.set('external_sql',form.elements.external_sql.files[0]);
      running=true;
      close(wizard);
      try{
        await window.MultiempresaRestore.start('create',upload);
        form.elements.db_password.value='';form.elements.admin_password.value='';form.elements.source_encryption_key.value='';form.elements.external_sql.value='';
        loadGrid();
      }catch(error){message($('#pme-message'),error.message,true);}
      finally{running=false;}
      return;
    }
    running=true;stop=false;stageTo(4);$('#pme-progress-title').textContent='Preparando o ambiente';$('#pme-progress-subtitle').textContent='Validando e registrando a solicitação…';$('#pme-progress-steps').innerHTML='';$('#pme-completion-actions').innerHTML='';
    try{
      workflow=await post(form.elements.company_id.value?'start_draft':'begin',data);if(form.elements.certificate_file.files.length){await uploadCertificate(form,workflow.company_id);}
      form.elements.db_password.value='';form.elements.encryption_key.value='';
      var current=new URL(location.href);current.searchParams.set('provision',workflow.id);history.replaceState(null,'',current);
      renderProgress(workflow);running=false;await execute();
    }catch(e){running=false;if(workflow){renderProgress(workflow);message($('#pme-wizard-error'),e.message+' Corrija o certificado na edição da empresa e continue.',true);}else{stageTo(3);message($('#pme-wizard-error'),e.message,true);}}
  });
  $('#pme-save-draft').onclick=async function(){
    if(fromBackup()){message($('#pme-wizard-error'),'Use a etapa de revisão para enviar o backup e iniciar a restauração.',true);return;}
    if(running||!validateStage(0,true))return;var button=this;button.disabled=true;running=true;
    try{var saved=await post('draft',wizardData());if(form.elements.certificate_file.files.length)await uploadCertificate(form,saved.company_id);close(wizard);message($('#pme-message'),'Cadastro salvo. O ambiente e o DNS não foram provisionados. Use Provisionar quando desejar.');loadGrid();}
    catch(e){message($('#pme-wizard-error'),e.message,true);}finally{button.disabled=false;running=false;}
  };
  function restoreAdministrator(data){adminChoiceTouched=true;creatorChoiceTouched=true;if(data.administrator_password_set)form.dataset.adminPasswordSaved='1';else delete form.dataset.adminPasswordSaved;var a=data.initial_administrator||{};form.elements.admin_mode.value=a.mode||'new';form.elements.admin_name.value=a.name||'';form.elements.admin_email.value=a.email||'';form.elements.admin_password.value='';form.elements.grant_creator.checked=!!a.grant_creator;administratorFields();}
  async function startDraft(id){
    try{var d=await request('company',{id:id});newWizard();form.elements.company_id.value=id;
      ['name','slug','organization_id','language','timezone'].forEach(function(k){if(d[k])form.elements[k].value=d[k];});
      ['host','port','database','username'].forEach(function(k){if(d.connection[k])form.elements[k].value=d.connection[k];});
      form.elements.prefix.value=d.table_prefix;slugEdited=true;form.elements.slug.disabled=true;form.elements.organization_id.disabled=true;
      $$('[data-profile]',form).forEach(function(el){el.value=(d.profile||{})[el.dataset.profile]||'';});
      $$('input[name="modules[]"]',form).forEach(function(el){el.checked=(d.planned_modules||[]).includes(el.value);});selectedCount();$$('input[name="activate_modules[]"]',form).forEach(function(el){el.checked=!el.disabled&&(d.planned_activate_modules||[]).includes(el.value);});
      restoreAdministrator(d);stageTo(0);selectedCount();
    }catch(e){message($('#pme-message'),e.message,true);}
  }
  async function reviseExecution(targetStep) {
    if(running||!workflow||!boot.canEdit){message($('#pme-wizard-error'),'Aguarde a etapa em execução terminar antes de revisar.',true);return;}
    var previous=workflow;
    try{
      var data=await request('company',{id:previous.company_id});newWizard();
      slugEdited=true;revision={id:data.id,mode:data.mode,operation:previous.status==='done'?'reprovision':'retry'};workflow=previous;visited=3;
      form.elements.company_id.value=data.id;
      ['name','organization_id','slug','language','timezone'].forEach(function(k){if(data[k])form.elements[k].value=data[k];});
      ['host','port','database','username'].forEach(function(k){form.elements[k].value=data.connection[k]||'';});form.elements.prefix.value=data.table_prefix;
      form.elements.slug.disabled=true;form.elements.organization_id.disabled=true;form.elements.adopt.checked=false;form.elements.adopt.disabled=true;
      form.elements.encryption_key.required=false;form.elements.local_staff_id.required=false;
      form.elements.certificate_file.disabled=true;form.elements.certificate_password.disabled=true;
      $$('[data-profile]',form).forEach(function(el){el.value=(data.pending_profile||data.profile||{})[el.dataset.profile]||'';});
      $$('input[name="modules[]"]',form).forEach(function(el){el.checked=(data.planned_modules||[]).includes(el.value);});selectedCount();$$('input[name="activate_modules[]"]',form).forEach(function(el){el.checked=!el.disabled&&(data.planned_activate_modules||[]).includes(el.value);});
      revision.preserveAdministrator=Number(data.schema_version)>0;restoreAdministrator(data);applyGlobal();selectedCount();stageTo(Math.min(3,Math.max(0,targetStep||0)));
    }catch(error){message($('#pme-wizard-error'),error.message,true);}
  }
  function updateProgress(completed,total,done,failed) {
    var percent=total?Math.max(0,Math.min(100,Math.round(completed/total*100))):0,fill=$('#pme-progress-fill');
    fill.style.width=percent+'%';fill.dataset.percent=String(percent);fill.textContent='';
    fill.setAttribute('aria-valuenow',percent);fill.setAttribute('aria-valuetext',completed+' de '+total+' etapas concluídas');
    fill.classList.toggle('progress-bar-success',done);fill.classList.toggle('progress-bar-danger',failed);
    $('#pme-progress-percent').textContent=percent+'%';
  }
  function renderProgress(data) {
    workflow=data;var done=data.status==='done',failed=['failed','interrupted','cancelled'].includes(data.status);
    var automatic=failed&&['core_changed','release_changed','core_updating','core_update_pending','schema_source_version'].includes(data.error_code);
    $('#pme-progress-title').textContent=done?'Empresa pronta para uso':failed?'Provisionamento interrompido':'Implantação em andamento';
    $('#pme-progress-icon').innerHTML='<i class="fa '+(done?'fa-check':failed?'fa-exclamation':'fa-cog')+'" aria-hidden="true"></i>';
    $('#pme-progress-icon').classList.toggle('is-success',done);
    $('#pme-progress-subtitle').textContent=done?'Todas as etapas foram concluídas. Você já pode abrir o CRM ou editar a empresa.':automatic?'O módulo está preparando a estrutura do banco automaticamente. Você pode voltar à lista ou continuar a tentativa. Os dados são preservados.':failed?'A execução foi interrompida. Consulte o diagnóstico, corrija a causa e use Retomar após revisar o impacto.':'Ao voltar à lista, a etapa atual termina e as próximas ficam pausadas. O progresso é preservado para continuar depois.';
    updateProgress(data.completed,data.total,done,failed);
    var current=data.steps.find(function(step){return step.status==='running'||step.status==='failed';})||data.steps[data.step_index];
    $('#pme-progress-current').textContent=done?'Implantação concluída':current?current.label:'Preparando etapas…';
    $('#pme-progress-steps').innerHTML=data.steps.map(function(step){var icon=step.status==='done'?'fa-check-circle':step.status==='failed'?'fa-exclamation-circle':step.status==='running'?'fa-circle-o-notch fa-spin':'fa-circle-o';return '<li class="'+h(step.status)+'"><i class="fa '+icon+'" aria-hidden="true"></i><span>'+h(step.label)+(step.result?'<small class="text-muted">'+h(step.result)+'</small>':'')+'</span><small class="pme-step-status">'+({pending:'Aguardando',running:'Executando',done:'Concluído',failed:'Interrompido'}[step.status]||'')+'</small></li>';}).join('');
    if(data.error_code)message($('#pme-wizard-error'),'Diagnóstico: '+data.error_code+'. '+(data.diagnosis&&data.diagnosis.diagnosis||'Consulte os logs desta execução.'),true);
    var actions='<button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-close>Voltar à lista</button>';
    if(done && data.company && boot.canEdit)actions+='<button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-edit="'+h(data.company.id)+'">Editar empresa</button>';
    if(done && data.open_url)actions+='<a class="btn btn-primary pme-btn" href="'+h(data.open_url)+'">Abrir empresa <i class="fa fa-arrow-right" aria-hidden="true"></i></a>';
    if(failed&&!automatic&&data.company_id&&boot.canEdit)actions+='<button type="button" class="btn btn-primary pme-btn" data-impact="retry" data-target="'+h(data.company_id)+'">Revisar e retomar</button>';
    if(!running&&data.company_id&&boot.canEdit)actions+='<button type="button" class="btn btn-default" id="pme-revise">Revisar etapas anteriores</button>';
    if(data.company_id)actions+='<button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-company-logs="'+h(data.company_id)+'" data-execution="'+h(data.id)+'">Ver logs</button>';
    if(!done&&(!failed||automatic)&&boot.canCreate)actions+='<button type="button" class="btn btn-primary pme-btn" id="pme-continue" '+(running?'disabled':'')+'>'+(running?'Executando…':'Continuar etapas pendentes')+'</button>';
    $('#pme-completion-actions').innerHTML=actions;
    $('#pme-step-counter').textContent=data.completed+' de '+data.total+' etapas concluídas';
    $$('[data-go-step]').forEach(function(button){button.disabled=running;});
  }
  async function execute() {
    if(running||!workflow||workflow.status==='draft')return;
    if(['core_changed','release_changed','core_updating','core_update_pending','schema_source_version'].includes(workflow.error_code)&&['failed','interrupted'].includes(workflow.status)){workflow.status='pending';}
    running=true;stop=false;
    try{
      while(workflow && !['done','failed','interrupted','cancelled'].includes(workflow.status) && !stop){
        renderProgress(workflow);
        var next=$$('#pme-progress-steps li')[workflow.step_index];
        if(next){next.classList.add('running');$('i',next).className='fa fa-circle-o-notch fa-spin';$('.pme-step-status',next).textContent='Executando';}
        workflow=await post('advance',{id:workflow.id});renderProgress(workflow);loadGrid();
      }
    }catch(e){message($('#pme-wizard-error'),e.message+' Consulte o andamento antes de continuar.',true);}
    finally{running=false;if(workflow)renderProgress(workflow);loadGrid();}
  }
  async function resume(id) {
    if(running && workflow && workflow.id===id){stop=false;show(wizard);return;}
    if(running)return;
    show(wizard);stageTo(4);$('#pme-progress-subtitle').textContent='Consultando o andamento…';$('#pme-completion-actions').innerHTML='';
    try{workflow=await request('provision',{id:id});if(workflow.status==='draft'){close(wizard);await startDraft(workflow.company_id);return;}renderProgress(workflow);}catch(e){message($('#pme-wizard-error'),e.message,true);}
  }

  function editTab(name){$$('[data-edit-panel]').forEach(function(el){el.hidden=el.dataset.editPanel!==name;});$$('[data-edit-tab]').forEach(function(el){el.classList.toggle('is-active',el.dataset.editTab===name);});}
  function fillEditor(data) {
    currentEdit=data;$('#pme-editor-title').textContent=data.name;$('#pme-edit-form').dispatchEvent(new Event('pme:profile-reset')); 
    var f=$('#pme-edit-form'),editable=boot.canEdit&&(['draft','failed'].includes(data.status)||(data.configuration_available&&(!data.onboarding||data.onboarding.status==='done')));
    ['name','language','timezone','status'].forEach(function(name){f.elements[name].value=data[name]||'';f.elements[name].disabled=!editable;});$('#pme-save').disabled=!editable;
    $$('[data-profile]',f).forEach(function(el){el.value=(data.profile||{})[el.dataset.profile]||'';el.dataset.manual='';});
    $('.pme-remove-certificate',f).hidden=!data.certificate||!editable;
    $('.pme-certificate-summary',f).textContent=data.certificate?'Titular: '+data.certificate.holder+' · Válido até '+new Date(data.certificate.valid_until*1000).toLocaleDateString('pt-BR'):'Nenhum certificado cadastrado';
    f.elements.certificate_file.value='';f.elements.certificate_password.value='';$$('.pme-profile input,.pme-profile select',f).forEach(function(el){el.disabled=!editable;});
    if(['draft','failed'].includes(data.status)){f.elements.language.value=data.language||'portuguese_br';f.elements.timezone.value=data.timezone||'America/Bahia';f.elements.status.disabled=true;}
    if(!editable)message($('#pme-editor-message'),data.configuration_error||'As configurações ficam disponíveis após a conclusão do provisionamento e fora de manutenção.',true);
    var connection=data.connection, values=[['Endereço',data.address],['Organização',data.organization_name||data.organization_slug],['Identificador',data.slug],['Armazenamento',data.mode==='database'?'Banco exclusivo':'Banco compartilhado'],['Servidor',connection.host+':'+(connection.port||3306)],['Banco',connection.database],['Prefixo',data.table_prefix||'Sem prefixo'],['Usuário do banco',connection.username],['Esquema nativo',data.schema_version]];
    $('#pme-edit-connection').innerHTML=values.map(function(row){return '<div><dt>'+h(row[0])+'</dt><dd>'+h(row[1])+'</dd></div>';}).join('')+'<div class="pme-span-2"><dt>Recursos administrados</dt><dd><pre>'+h(JSON.stringify(data.resources||[],null,2))+'</pre></dd></div>';
    var moduleEditable=editable&&data.configuration_available&&(!data.onboarding||data.onboarding.status==='done');var active={};data.modules.forEach(function(m){active[m.name]=Number(m.active)===1;});
    var modules=boot.modules.slice();data.modules.filter(function(m){return m.name.toLowerCase()!=='multiempresa';}).forEach(function(m){if(!modules.some(function(item){return item.name===m.name;}))modules.push({name:m.name,label:m.name,description:'Código não encontrado no núcleo publicado.',compatible:false});});
    $('#pme-edit-modules').innerHTML=modules.map(function(m){var available=Object.prototype.hasOwnProperty.call(active,m.name),enabled=!!active[m.name];var attrs=available?{'data-module':m.name,'data-enabled':enabled?'0':'1'}:{'data-make-available':m.name};attrs.disabled=!moduleEditable||(!enabled&&!m.compatible);return '<div class="pme-module-edit"><div><strong>'+h(m.label)+'</strong><small>'+h(m.description||'Módulo adicional')+'</small></div><span class="pme-chip pme-chip-'+(enabled?'success':'neutral')+'">'+(enabled?'Ativo':(available?'Disponível · desativado':'Não disponibilizado'))+'</span><div class="pme-module-actions">'+gridAction((enabled?'Desativar ':available?'Ativar ':'Disponibilizar ')+m.label,enabled?'pause':available?'play':'plus',attrs)+(available?gridAction('Retirar disponibilidade de '+m.label,'minus',{'data-withdraw-module':m.name,disabled:!moduleEditable}):'')+'</div></div>';}).join('')||'<p class="pme-module-empty">Nenhum módulo adicional disponível.</p>';
    $('#pme-edit-module-reviewed').disabled=!moduleEditable;
    $('#pme-edit-activate-all').disabled=moduleBatch||!moduleEditable||!$('#pme-edit-modules [data-enabled="1"]:not(:disabled)');
    $('#pme-edit-deactivate-all').disabled=moduleBatch||!moduleEditable||!$('#pme-edit-modules [data-enabled="0"]:not(:disabled)');
    if($('#pme-edit-available-all'))$('#pme-edit-available-all').disabled=moduleBatch||!moduleEditable||!$('#pme-edit-modules [data-make-available]:not(:disabled)');
    if($('#pme-edit-withdraw-all'))$('#pme-edit-withdraw-all').disabled=moduleBatch||!moduleEditable||!$('#pme-edit-modules [data-withdraw-module]:not(:disabled)');
  }
  async function edit(id) {
    var seq = ++editSeq;
    if(wizard.classList.contains('in'))close(wizard);show($('#pme-editor'));message($('#pme-editor-message'),'Carregando configurações…');currentEdit=null;$('#pme-edit-batch-status').textContent='';$('#pme-edit-form').dispatchEvent(new Event('pme:profile-reset'));$('#pme-save').disabled=true;editTab(boot.page==='modules'?'modules':'general');
    try{var data=await request('company',{id:id});if(seq===editSeq){message($('#pme-editor-message'),'');fillEditor(data);}}catch(e){if(seq===editSeq)message($('#pme-editor-message'),e.message,true);}
  }
  $('#pme-edit-form').onsubmit=async function(e){e.preventDefault();if(!currentEdit)return;var button=$('#pme-save');button.disabled=true;message($('#pme-editor-message'),'Salvando alterações…');try{var data=await post('save',Object.assign(fieldData(this),{company_id:currentEdit.id}));if(this.elements.certificate_file.files.length){await uploadCertificate(this,currentEdit.id);data.company=await request('company',{id:currentEdit.id});}fillEditor(data.company);updateSelector(data.selector);message($('#pme-editor-message'),data.message);loadGrid();}catch(error){message($('#pme-editor-message'),error.message,true);}finally{button.disabled=false;}};
  function updateSelector(companies){if(Array.isArray(companies))document.dispatchEvent(new CustomEvent('pme:selector-changed',{detail:companies}));}
  var statusChange = null;
  function openCompanyStatus(company) {
    var suspended = company.status === 'active';
    statusChange = {company_id:company.id, status:suspended ? 'suspended' : 'active'};
    var action = suspended ? 'Suspender' : 'Reativar';
    $('#pme-company-status-title').textContent = action+' empresa';
    $('#pme-company-status-name').textContent = company.name;
    $('#pme-company-status-help').textContent = suspended
      ? 'O acesso à empresa será bloqueado até a reativação. Os dados serão preservados.'
      : 'Os usuários autorizados poderão voltar a acessar esta empresa.';
    statusButton.textContent = action;
    message($('#pme-company-status-message'), '');
    show(statusDialog);
  }
  if (statusDialog && statusButton) statusButton.onclick = async function () {
    if (!statusChange || statusButton.disabled) return;
    statusButton.disabled = true;
    message($('#pme-company-status-message'), '');
    try {
      var result = await post('status', statusChange);
      updateSelector(result.selector);
      statusChange = null;
      if (statusDialog.classList.contains('in')) close(statusDialog);
      else loadGrid();
      message($('#pme-message'), result.message);
    } catch (error) {
      var notice = statusDialog.classList.contains('in') ? $('#pme-company-status-message') : $('#pme-message');
      message(notice, error.message, true);
    } finally {
      statusButton.disabled = false;
    }
  };
  root.addEventListener('click',async function(event){
    var button=event.target.closest('button,a');if(!button)return;
    if(button.hasAttribute('data-close')){close(button.closest('.modal'));loadGrid();}
    if(button.dataset.open)show($('#'+button.dataset.open));
    if(button.dataset.resume)resume(button.dataset.resume);
    if(button.id==='pme-revise')reviseExecution(0);
    if(button.hasAttribute('data-go-step')){var target=Number(button.dataset.goStep);if(stage===4){if(target<4)reviseExecution(target);}else if(target<=visited&&target<4&&!running){stageTo(target);}}
    if(button.id==='pme-continue'){
      try{workflow=await request('provision',{id:workflow.id});renderProgress(workflow);await execute();}catch(e){message($('#pme-wizard-error'),e.message,true);}
    }
    if (button.dataset.companyStatus && !statusButton?.disabled) {
      var company = rows.find(function (row) { return row.id === button.dataset.companyStatus; });
      if (company && statusDialog && statusButton) openCompanyStatus(company);
      else if (company && window.confirm((company.status === 'active' ? 'Suspender ' : 'Reativar ')+company.name+'?')) {
        button.disabled = true;
        try {
          var result = await post('status', {company_id:company.id,status:company.status==='active'?'suspended':'active'});
          updateSelector(result.selector);
          message($('#pme-message'),result.message);
          loadGrid();
        } catch (error) { message($('#pme-message'),error.message,true); }
        finally { button.disabled = false; }
      }
      return;
    }
    if(button.dataset.edit)edit(button.dataset.edit);if(button.dataset.startDraft)startDraft(button.dataset.startDraft);
    if(button.dataset.backup){button.disabled=true;try{var backup=await post('backup',{company_id:button.dataset.backup});message($('#pme-message'),backup.message);}catch(e){message($('#pme-message'),e.message,true);}finally{button.disabled=false;}}
    if(button.dataset.editTab)editTab(button.dataset.editTab);

    var action=button.dataset.makeAvailable?'available':button.dataset.withdrawModule?'withdraw':button.dataset.module?(button.dataset.enabled==='1'?'activate':'deactivate'):null;
    if(action&&currentEdit&&!moduleBatch){
      var module=button.dataset.makeAvailable||button.dataset.withdrawModule||button.dataset.module;
      runModuleBatch(action,[module]);
    }
  });
  async function runModuleBatch(action,targets){
    if(moduleBatch||!currentEdit||!targets.length)return;
    var reviewed=action==='activate'||action==='available';
    if(reviewed&&!$('#pme-edit-module-reviewed').checked){message($('#pme-editor-message'),'Confirme a compatibilidade dos módulos antes de continuar.',true);return;}
    if(action==='withdraw'&&!window.confirm('Retirar a disponibilidade de '+targets.length+' módulo(s)? Os dados serão mantidos.'))return;
    var company=currentEdit.id;
    moduleBatch=true;
    $$('#pme-edit-modules button,#pme-edit-activate-all,#pme-edit-deactivate-all,#pme-edit-available-all,#pme-edit-withdraw-all').forEach(function(button){button.disabled=true;});
    message($('#pme-editor-message'),'Agendando alteração de módulos…');
    try{
      var job=await mutate('module_job_start',{company_id:company,module_action:action,modules:targets,reviewed:reviewed?'1':'0'});
      while(true){
        var progress=await request('module_job_status',{id:job.id});
        if(currentEdit?.id===company){
          $('#pme-edit-batch-status').textContent=progress.completed+' de '+progress.total+' concluídos · '+progress.detail;
          if(!['pending','running'].includes(progress.status))message($('#pme-editor-message'),progress.detail,progress.status!=='done');
        }
        if(!['pending','running'].includes(progress.status))break;
        await new Promise(function(resolve){setTimeout(resolve,1400);});
      }
    }catch(error){if(currentEdit?.id===company)message($('#pme-editor-message'),error.message,true);}
    finally{
      moduleBatch=false;
      if(currentEdit?.id===company){try{fillEditor(await request('company',{id:company}));}catch(error){message($('#pme-editor-message'),error.message,true);}}
      loadGrid();
    }
  }
  function setAllModules(action){
    var config={
      activate:['[data-enabled="1"]','module'],deactivate:['[data-enabled="0"]','module'],
      available:['[data-make-available]','makeAvailable'],withdraw:['[data-withdraw-module]','withdrawModule']
    }[action];
    var targets=$$('#pme-edit-modules button'+config[0]+':not(:disabled)').map(function(button){return button.dataset[config[1]];});
    runModuleBatch(action,targets);
  }
  $('#pme-edit-activate-all').onclick=function(){setAllModules('activate');};
  $('#pme-edit-deactivate-all').onclick=function(){setAllModules('deactivate');};
  if($('#pme-edit-available-all'))$('#pme-edit-available-all').onclick=function(){setAllModules('available');};
  if($('#pme-edit-withdraw-all'))$('#pme-edit-withdraw-all').onclick=function(){setAllModules('withdraw');};
  $$('.modal').forEach(function(dialog){window.jQuery(dialog).on('hidden.bs.modal',function(){delete dialog.dataset.pmeClosing;if(dialog===wizard){stop=true;}loadGrid();if(lastFocus&&lastFocus.isConnected)lastFocus.focus();});});
  async function mutate(route,data){var task=mutation.then(function(){return request(route,data,true);});mutation=task.catch(function(){});return task;}
  $$('.pme-remove-certificate').forEach(function(button){button.onclick=async function(){if(!currentEdit||!confirm('Remover o certificado A1 desta empresa? Esta ação não altera os demais dados da empresa.'))return;this.disabled=true;try{await mutate('certificate',{company_id:currentEdit.id,remove:'1'});fillEditor(await request('company',{id:currentEdit.id}));message($('#pme-editor-message'),'Certificado removido.');}catch(e){message($('#pme-editor-message'),e.message,true);}finally{this.disabled=false;}};});
  async function uploadCertificate(f,company){var body=new FormData();body.set('company_id',company);body.set('certificate',f.elements.certificate_file.files[0]);body.set('certificate_password',f.elements.certificate_password.value);return mutate('certificate',body);}
  window.MultiempresaUI={root:root,boot:boot,$:$,$$:$$,h:h,cell:cell,gridAction:gridAction,message:message,show:show,close:close,url:url,request:request,mutate:mutate,fieldData:fieldData,loadGrid:loadGrid,edit:edit,resume:resume,execute:execute,startExecution:async function(data){if($('#pme-impact').classList.contains('in'))close($('#pme-impact'));show(wizard);stageTo(4);workflow=data;renderProgress(data);await execute();}};
  moduleOptions();selectedCount();
  var pending=new URL(location.href).searchParams.get('provision');if(pending)resume(pending);
})();
