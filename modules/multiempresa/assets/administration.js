(function(){
'use strict';
var ui=window.MultiempresaUI;if(!ui)return;
var $=ui.$,$$=ui.$$,h=ui.h,cell=ui.cell,gridAction=ui.gridAction,boot=ui.boot,orgQuery={page:1,size:20,sort:'name',direction:'asc'},orgRows=[],logQuery={page:1,size:50},impact=null,impactTarget='',impactOperation='',planSequence=0;
var labels={draft:'DNS não aplicado',ready:'DNS provisionado',manual:'DNS manual',pending_tls:'HTTPS pendente',pending_domain:'Endereço em validação',simulated:'Simulação',removed:'Removida',active:'Ativa',suspended:'Suspensa',failed:'Falha',done:'Concluído',running:'Em execução',pending:'Pendente'};
function notice(text,error){ui.message($('#pme-message'),text,error);}
function page(name){location.assign('?tab='+encodeURIComponent(name));}
function formData(f){var v=ui.fieldData(f);$$('input[type=checkbox]:not(:disabled)',f).forEach(function(el){if(el.name)v[el.name]=el.checked?'1':'0';});return v;}
function resourceList(resources){return (resources||[]).map(function(r){return '<li><strong>'+h(r.kind)+'</strong> · '+h(r.status)+'<pre>'+h(JSON.stringify(r.details,null,2))+'</pre></li>';}).join('');}
async function loadOrganizations(){
 try{var data=await ui.request('organizations',orgQuery);orgRows=data.rows;orgQuery.page=data.page;$('#pme-org-rows').innerHTML=data.rows.map(function(o){var actions=gridAction(boot.canEdit?'Editar organização':'Consultar organização',boot.canEdit?'pencil':'eye',{'data-org-edit':o.id})+gridAction('Ver logs','list-alt',{'data-org-logs':o.id});
 if(o.status!=='removed'&&boot.canEdit&&(boot.provisioning.dns_enabled||o.configuration.external_base_domain))actions+=gridAction('Aplicar DNS','globe',{'data-impact':'dns','data-target':o.id});
 if(boot.canDelete)actions+=gridAction('Excluir organização','trash',{'data-impact':'delete_organization','data-target':o.id},'button',true);
 return '<tr role="row">'+cell('Organização','<strong>'+h(o.name)+'</strong>')+
   cell('Identificador',h(o.slug))+
   cell('Empresas',Number(o.company_count)+(o.installation?'<small>+ instalação principal</small>':''))+
   cell('Endereço',h(o.configuration.host||'Endereço atual da aplicação'))+
   cell('Situação',Number(o.active)?'Ativa':'Suspensa')+
   cell('DNS / HTTPS','<span class="pme-chip">'+h(labels[o.status]||o.status)+'</span>')+
   cell('Ações','<div class="pme-row-actions">'+actions+'</div>')+'</tr>';
 }).join('')||'<tr role="row"><td role="cell" colspan="7" class="pme-empty">Nenhuma organização encontrada.</td></tr>';
 $('#pme-org-count').textContent=data.total+' organizações';$('#pme-org-page-count').textContent=data.page+' / '+data.pages;$('#pme-org-prev').disabled=data.page<=1;$('#pme-org-next').disabled=data.page>=data.pages;
 }catch(e){notice(e.message,true);}
}
async function editOrganization(id){
 var f=$('#pme-organization-form'),domains=$('#pme-company-domains');f.reset();if(domains)domains.replaceChildren();$('#pme-org-target-field').hidden=!boot.provisioning.per_organization_target;f.elements.id.value='';f.elements.slug.disabled=false;$('#pme-org-resources').innerHTML='';ui.message($('#pme-organization-message'),'');$('#pme-organization-title').textContent=id?'Editar organização':'Nova organização';ui.show($('#pme-organization-editor'));
 try{if(id){var data=await ui.request('organization',{id:id});['id','name','slug','active'].forEach(function(k){f.elements[k].value=data[k];});f.elements.slug.disabled=true;f.elements.target.value=data.configuration.target||'';
 if(domains){
  f.elements.external_base_domain.value=data.configuration.external_base_domain||'';
  if(data.companies.length){
   domains.innerHTML='<details><summary>Domínio próprio de cada empresa</summary><p>Informe somente o domínio já apontado, sem https://. Vazio mantém o endereço gerado no modo individual.</p><div class="pme-form-grid">'+data.companies.map(function(c){
    var host=(data.configuration.company_domains||{})[c.id]||'';
    return '<label class="form-group pme-field">'+h(c.name)+'<input class="form-control" maxlength="190" name="company_domains['+h(c.id)+']" placeholder="empresa.exemplo.com" value="'+h(host)+'"></label>';
   }).join('')+'</div></details>';
  }
 }
 var checks={ready:'HTTPS validado',dns:'Aguardando resolução DNS pública',tls:'Falha de conexão ou certificado HTTPS',origin:'O endereço não chegou à instalação esperada',waiting:'Aguardando verificação',certificate:'Certificado aguardando a Cloudflare'};
 var checkRows=Object.entries(data.configuration.domain_checks||{}).map(function(row){return '<li>'+h(row[0])+' · '+h(checks[row[1]]||row[1])+'</li>';}).join('');
 $('#pme-org-resources').innerHTML='<h4>Empresas vinculadas: '+(data.companies.length+(data.installation?1:0))+'</h4>'+(data.installation?'<p><i class="fa fa-building-o"></i> '+h(data.installation.name)+' · Instalação principal protegida</p>':'')+'<ul>'+data.companies.map(function(c){return '<li>'+h(c.name)+' · '+h(labels[c.status]||c.status)+'</li>';}).join('')+'</ul>'+(checkRows?'<details><summary>Verificação dos endereços</summary><ul>'+checkRows+'</ul></details>':'')+'<details><summary>Recursos vinculados</summary><ul>'+resourceList(data.resources)+'</ul></details>';}}catch(e){ui.message($('#pme-organization-message'),e.message,true);}
}
if($('#pme-new-org'))$('#pme-new-org').onclick=function(){editOrganization('');};
$('#pme-organization-form').onsubmit=async function(e){e.preventDefault();var f=this,button=$('button[type=submit],footer button:not([type])',f);if(button)button.disabled=true;try{var data=await ui.mutate('save_organization',formData(f));ui.close($('#pme-organization-editor'));notice('Organização salva. Você já pode cadastrar suas empresas.');loadOrganizations();var select=$('#pme-wizard-form').elements.organization_id;if(!Array.from(select.options).some(function(o){return o.value===data.id;})){var option=new Option(data.name,data.id);select.add(option);}}catch(error){ui.message($('#pme-organization-message'),error.message,true);}finally{if(button)button.disabled=false;}};
var orgTimer;$('#pme-org-search').oninput=function(){clearTimeout(orgTimer);orgTimer=setTimeout(function(){orgQuery.search=$('#pme-org-search').value;orgQuery.page=1;loadOrganizations();},250);};
$('#pme-org-status').onchange=function(){orgQuery.status=this.value;orgQuery.page=1;loadOrganizations();};$('#pme-org-size').onchange=function(){orgQuery.size=this.value;orgQuery.page=1;loadOrganizations();};$('#pme-org-prev').onclick=function(){orgQuery.page--;loadOrganizations();};$('#pme-org-next').onclick=function(){orgQuery.page++;loadOrganizations();};$('#pme-org-refresh').onclick=loadOrganizations;
function sortOrganizations(sort,direction){
 orgQuery.sort=sort;orgQuery.direction=direction;orgQuery.page=1;
 $('#pme-org-sort').value=sort+':'+direction;
 $$('[data-org-sort]').forEach(function(button){
  var heading=button.closest('th');
  if(button.dataset.orgSort===sort)heading.setAttribute('aria-sort',direction==='asc'?'ascending':'descending');
  else heading.removeAttribute('aria-sort');
 });
 loadOrganizations();
}
$$('[data-org-sort]').forEach(function(button){
 button.onclick=function(){var sort=button.dataset.orgSort;sortOrganizations(sort,orgQuery.sort===sort&&orgQuery.direction==='asc'?'desc':'asc');};
});
$('#pme-org-sort').onchange=function(){var selection=this.value.split(':');sortOrganizations(selection[0],selection[1]);};
function settingsFields(){var f=$('#pme-global-form');if(!f)return;var dns=f.elements['dns[enabled]'].checked||f.elements['dns[manual_confirmed]'].checked,auto=f.elements['database[operation]'].value==='automatic';
 $('#pme-dns-fields').hidden=!dns;$('#pme-dns-help').hidden=!dns;
 $('#pme-test-dns').parentElement.hidden=!f.elements['dns[enabled]'].checked;
 $$('input,select',$('#pme-dns-fields')).forEach(function(el){var cf=['dns[token]','dns[zone_id]','dns[zone_name]','dns[api_base_url]','dns[proxied]','dns[ttl]','dns[type]','dns[target]','dns[per_organization_target]','dns[managed_wildcard_dns]','dns[managed_wildcard_target]','dns[custom_hostname_enabled]','dns[custom_hostname_origin]','dns[custom_hostname_ca]'].includes(el.name);el.disabled=!dns||(cf&&!f.elements['dns[enabled]'].checked);el.closest('label')&&(el.closest('label').hidden=!dns||(cf&&!f.elements['dns[enabled]'].checked));});
 $$('input,select',f).filter(function(el){return el.name.indexOf('database[')===0;}).forEach(function(el){if(el.name==='database[use_stack]')return;
 var managed=f.elements['database[use_stack]'].checked;
 if(['database[operation]','database[isolation]'].includes(el.name)){el.disabled=managed;return;}
 if(managed){el.disabled=true;el.closest('label').hidden=true;return;}var off=!auto||(el.name==='database[shared_database]'&&f.elements['database[isolation]'].value!=='prefix')||(el.name==='database[database_pattern]'&&f.elements['database[isolation]'].value!=='database');el.disabled=off;el.closest('label').hidden=off;});$('#pme-test-global-db').hidden=!auto;
}
async function installationSettings(){var f=$('#pme-installation-settings');if(!f)return;try{var data=await ui.request('installation');f.elements.installation_name.value=data.name;f.elements.organization_id.value=data.organization_id;}catch(error){notice(error.message,true);}}
if($('#pme-installation-settings'))$('#pme-installation-settings').onsubmit=async function(event){event.preventDefault();var button=$('button',this);button.disabled=true;try{await ui.mutate('configure_installation',{organization_id:this.elements.organization_id.value});$('#pme-installation-message').textContent='Vínculo salvo. O seletor será atualizado ao recarregar a página.';}catch(error){notice(error.message,true);}finally{button.disabled=false;}};
if($('#pme-global-form'))$('#pme-global-form').addEventListener('change',settingsFields);
async function acmeStatus(){
 var target=$('#pme-acme-status');if(!target)return;
 try{
  var data=await ui.request('acme_status'),text=data.status;
  if(data.expires_at)text+=' · Válido até '+new Date(data.expires_at*1000).toLocaleString('pt-BR');
  if(data.next_at)text+=' · Próxima execução prevista '+new Date(data.next_at*1000).toLocaleString('pt-BR');
  if(data.error)text+=' · '+data.error;
  target.textContent=text;
 }catch(error){target.textContent=error.message;}
}
if($('#pme-acme-guide')){
 $('#pme-acme-guide').onclick=function(){ui.show($('#pme-acme-modal'));};
 $('#pme-acme-refresh').onclick=acmeStatus;
}
async function settings(){try{var data=await ui.request('global_settings'),f=$('#pme-global-form');Object.keys(data).forEach(function(section){Object.keys(data[section]).forEach(function(k){var el=f.elements[section+'['+k+']'];if(!el)return;var value=data[section][k];if(el.type==='checkbox')el.checked=!!value;else el.value=Array.isArray(value)?value.join(','):(value&&typeof value==='object'?JSON.stringify(value,null,2):value);});});$$('input[type=password]',f).forEach(function(el){var m=el.name.match(/^(\w+)\[(\w+)\]$/);el.placeholder=data[m[1]]?.[m[2]+'_set']?'Credencial salva — deixe em branco para manter':'Não configurada';});$$('input[name="module_defaults[]"]',f).forEach(function(el){el.checked=!el.disabled&&(data.modules.defaults||[]).includes(el.value);});boot.provisioning.default_modules=data.modules.defaults||[];document.dispatchEvent(new CustomEvent('pme:shortcut-changed',{detail:data.company_selector}));
 var smtpError=$('#pme-smtp-env-error');smtpError.textContent=data.smtp.environment_error?'SMTP do ambiente: '+data.smtp.environment_error:'';smtpError.hidden=!smtpError.textContent;
 $('#pme-stack-db-pending').hidden=!data.runtime.stack_database_pending;
 var stack=f.elements['database[use_stack]'];stack.disabled=!data.runtime.stack_database_available;stack.closest('label').hidden=stack.disabled;settingsFields();await acmeStatus();var r=data.runtime;$('#pme-runtime-status').textContent='PHP CLI: '+(r.php_available?'disponível':'selecione um executável para provisionar')+' · Processos: '+(r.process_available?'disponíveis':'indisponíveis no servidor')+' · Links simbólicos: '+(r.symlink_available?'disponíveis':'indisponíveis no servidor')+' · Armazenamento privado: '+(r.private_storage_writable?'disponível':'verificar permissões');}catch(e){notice(e.message,true);}}
if($('#pme-global-form')){
 $('#pme-global-form').onsubmit=async function(e){e.preventDefault();var f=this,cfg={},button=$('button[type=submit]',f);button.disabled=true;try{$$('input,select,textarea',f).forEach(function(el){var m=el.name.match(/^(\w+)\[(\w+)\]$/);if(!m||el.disabled)return;cfg[m[1]]=cfg[m[1]]||{};cfg[m[1]][m[2]]=el.type==='checkbox'?el.checked:el.value;});cfg.modules=cfg.modules||{};cfg.modules.defaults=$$('input[name="module_defaults[]"]:checked:not(:disabled)',f).map(function(el){return el.value;});await ui.mutate('save_global_settings',{configuration:JSON.stringify(cfg)});notice('Configurações salvas.');if(f.elements['support_widget[clear_token]'])f.elements['support_widget[clear_token]'].checked=false;if(f.elements['smtp[clear_password]'])f.elements['smtp[clear_password]'].checked=false;$$('input[type=password]',f).forEach(function(el){el.value='';});await settings();markSettingsDirty(false);}catch(error){notice(error.message,true);}finally{button.disabled=false;}};
 $('#pme-default-select-all').onclick=function(){$$('#pme-default-modules input:not(:disabled)').forEach(function(el){el.checked=true;});markSettingsDirty(true);};
 $('#pme-default-unselect-all').onclick=function(){$$('#pme-default-modules input').forEach(function(el){el.checked=false;});markSettingsDirty(true);};
 $('#pme-default-search').oninput=function(){var term=this.value.toLowerCase();$$('[data-default-search]').forEach(function(el){el.hidden=!el.dataset.defaultSearch.includes(term);});};
 $('#pme-test-dns').onclick=async function(){this.disabled=true;var f=$('#pme-global-form'),result=$('#pme-dns-test-result'),input={};['token','zone_id','zone_name','base_domain','api_base_url'].forEach(function(key){input['dns['+key+']']=f.elements['dns['+key+']'].value;});result.textContent='Consultando a conexão preenchida…';try{var data=await ui.mutate('test_cloudflare',input);result.textContent=data.message;}catch(e){result.textContent=e.message;}finally{this.disabled=false;}};
 $('#pme-test-global-db').onclick=async function(){this.disabled=true;try{var r=await ui.mutate('test_global_database',{});notice('Conexão estabelecida. Servidor: '+r.server);}catch(e){notice(e.message,true);}finally{this.disabled=false;}};
}
async function logCompanies(){var f=$('#pme-log-filters'),selected=new URL(location.href).searchParams.get('company_id')||f.elements.company_id.value,pg=1;f.elements.company_id.innerHTML='<option value="">Todas as autorizadas</option>';try{do{var result=await ui.request('companies',{size:100,page:pg,organization_id:f.elements.organization_id.value});result.rows.forEach(function(c){f.elements.company_id.add(new Option(c.organization_name+' / '+c.name,c.id));});pg++;}while(pg<=result.pages);if(selected&&!Array.from(f.elements.company_id.options).some(function(o){return o.value===selected;})){f.elements.company_id.add(new Option('Empresa indisponível',selected));}f.elements.company_id.value=selected;await logs();}catch(e){notice(e.message,true);}}
$('#pme-log-filters').elements.organization_id.addEventListener('change',function(){logQuery.page=1;logCompanies();});
$$('[data-log-days]').forEach(function(button){button.onclick=function(){var f=$('#pme-log-filters'),end=new Date(),start=new Date();start.setDate(start.getDate()-Number(button.dataset.logDays)+1);function date(d){return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}f.elements.from.value=date(start);f.elements.to.value=date(end);logQuery.page=1;logs();};});
var settingsDirty=false;
function markSettingsDirty(value){settingsDirty=value;var el=$('#pme-settings-dirty');if(el)el.textContent=value?'Alterações não salvas.':'Nenhuma alteração pendente.';}
if($('#pme-global-form')){$('#pme-global-form').addEventListener('invalid',function(e){var parent=e.target.parentElement;while(parent&&parent!==this){if(parent.tagName==='DETAILS')parent.open=true;parent=parent.parentElement;}},true);['input','change'].forEach(function(name){$('#pme-global-form').addEventListener(name,function(event){if(event.target.name)markSettingsDirty(true);});});window.addEventListener('beforeunload',function(e){if(settingsDirty){e.preventDefault();e.returnValue='';}});}
function logFilters(){return Object.assign({},logQuery,ui.fieldData($('#pme-log-filters')));}
async function logs(){
 try{
  var filters=logFilters(),data=await ui.request('logs',filters);
  logQuery.page=data.page;
  $('#pme-log-rows').innerHTML=data.rows.map(function(r){
   return '<tr role="row">'+
    cell('Data / responsável',h(new Date(r.created_at*1000).toLocaleString('pt-BR'))+'<small>'+h(r.actor_name||r.actor_id||'Sistema')+'</small>')+
    cell('Organização / empresa','<small>'+h(r.organization_name||r.organization_id||'Central')+'</small><small>'+h(r.company_name||r.company_id||'—')+'</small>')+
    cell('Execução / etapa','<small>'+h(r.execution_id||'—')+'</small><strong>'+h(r.stage)+'</strong>')+
    cell('Resultado','<span class="pme-chip pme-chip-'+(r.status==='failed'?'danger':'neutral')+'">'+h(labels[r.status]||r.status)+'</span>')+
    cell('Duração',Number(r.duration_ms)+' ms')+
    cell('Diagnóstico','<details>'+gridAction('Ver detalhes do diagnóstico','info-circle',{},'summary')+'<pre>'+h(JSON.stringify(r.details,null,2))+'</pre></details>')+'</tr>';
  }).join('')||'<tr role="row"><td role="cell" colspan="6" class="pme-empty">Nenhum registro no período selecionado.</td></tr>';
  $('#pme-log-count').textContent=data.total+' registros';
  $('#pme-log-pages').textContent=data.page+' / '+data.pages;
  $('#pme-log-prev').disabled=data.page<=1;
  $('#pme-log-next').disabled=data.page>=data.pages;
  delete filters.page;
  $('#pme-download-logs').href=ui.url('download_logs',filters);
 }catch(e){notice(e.message,true);}
}
$('#pme-log-filters').onsubmit=function(e){e.preventDefault();logQuery.page=1;logs();};$('#pme-log-prev').onclick=function(){logQuery.page--;logs();};$('#pme-log-next').onclick=function(){logQuery.page++;logs();};
async function makePlan(){
 var seq=++planSequence,f=$('#pme-impact-form');impact=null;$('#pme-impact-confirm').disabled=true;f.elements.accepted.checked=false;f.elements.confirmation.value='';ui.message($('#pme-impact-error'),'Consultando o inventário de recursos…');
 try{var data=await ui.mutate('impact_plan',Object.assign(formData(f),{operation:impactOperation,target:impactTarget},revisionOptions||{}));if(seq!==planSequence)return;impact=data;var p=data.impact;ui.message($('#pme-impact-error'),'');$('#pme-impact-name').textContent=data.confirmation_name;
 $('#pme-impact-content').innerHTML=p.warnings.map(function(w){return '<div class="alert alert-info pme-alert">'+h(w)+'</div>';}).join('')+(p.dns_records?'<h4>Endereços a aplicar</h4><ul>'+p.dns_records.map(function(d){return '<li>'+h(d.name)+(d.type?' · '+h(d.type)+' → '+h(d.target):'')+' · '+h(d.action==='validate_https'?'Validar HTTPS':d.action==='manual_routing'?'Configuração manual':'Criar, reutilizar ou atualizar')+'</li>';}).join('')+'</ul>':'')+(p.modules?'<h4>Situação dos módulos</h4><p>'+h(p.modules.map(function(m){return m.name+' '+m.version+(m.action==='deactivate_or_skip'?' (desativar ou ignorar)':(m.action==='available_inactive'?' (disponível, desativado)':' (ativar ou manter)'));}).join(', ')||'Nenhum')+'</p><p>Configurações reaplicadas: '+h((p.configuration_fields||[]).join(', '))+'</p>':'')+(p.new_organization_host?'<p>Endereço da organização: <strong>'+h(p.new_organization_host)+'</strong> → '+h(p.target)+'</p>':'')+p.companies.map(function(c){return '<section class="pme-settings-card"><h4>'+h(c.name)+'</h4><p>'+h(c.database||'Banco ainda não criado')+' · '+h(c.prefix)+' · '+h(labels[c.status]||c.status)+'</p><p>'+c.tables.length+' tabelas listadas · '+c.files.length+' arquivos ou diretórios listados</p>'+(c.certificate?'<p>Certificado A1: '+h(c.certificate.holder)+' · '+h(p.delete_files?'Será excluído':'Será preservado')+'</p>':'')+'<details><summary>Ver tabelas, arquivos e recursos</summary><pre>'+h(c.tables.join('\n')||'Nenhuma tabela selecionada para exclusão')+'</pre><pre>'+h(c.files.join('\n')||'Nenhum arquivo selecionado para exclusão')+'</pre>'+(p.delete_backups?'<h5>Backups</h5><pre>'+h((c.backups||[]).join('\n')||'Nenhum backup')+'</pre>':'')+'<ul>'+resourceList(c.resources)+'</ul></details></section>';}).join('')+(p.organization_resources.length?'<h4>Recursos da organização</h4><ul>'+resourceList(p.organization_resources)+'</ul>':'');$('#pme-impact-confirm').disabled=false;$('#pme-impact-confirm').textContent='Confirmar e executar';
 }catch(e){if(seq===planSequence)ui.message($('#pme-impact-error'),e.message,true);}
}
var revisionOptions=null;
function openImpact(operation,target,options){revisionOptions=options||null;impactOperation=operation;impactTarget=target;$('#pme-impact-form').reset();$('#pme-delete-options').hidden=!operation.startsWith('delete_');$('#pme-impact-title').textContent={retry:'Retomar provisionamento',reprovision:'Reprovisionar empresa',delete_company:'Excluir empresa',delete_organization:'Excluir organização e empresas',dns:'Aplicar endereços DNS'}[operation];$('#pme-impact-content').innerHTML='';ui.show($('#pme-impact'));makePlan();}
ui.reviewRevision=function(operation,target,options){openImpact(operation,target,options);};
$$('#pme-delete-options input').forEach(function(el){el.onchange=makePlan;});
$('#pme-impact-form').onsubmit=async function(e){e.preventDefault();if(!impact){await makePlan();return;}var button=$('#pme-impact-confirm');button.disabled=true;try{var result=await ui.mutate('confirm_impact',{plan_id:impact.plan_id,confirmation:this.elements.confirmation.value,accepted:this.elements.accepted.checked?'1':'0'});ui.close($('#pme-impact'));if(result.steps){await ui.startExecution(result);}else{notice(result.message||'Operação concluída.');ui.loadGrid();loadOrganizations();}}catch(error){if(error.code==='confirmation'){ui.message($('#pme-impact-error'),error.message,true);}else{impact=null;button.textContent='Revisar novamente';ui.message($('#pme-impact-error'),error.message+' Use Revisar novamente para conferir o estado atual e tentar de novo.',true);}}finally{button.disabled=false;}};
ui.root.addEventListener('click',function(e){var b=e.target.closest('button,a');if(!b)return;if(b.dataset.page)page(b.dataset.page);if(b.dataset.orgEdit)editOrganization(b.dataset.orgEdit);if(b.dataset.impact)openImpact(b.dataset.impact,b.dataset.target);if(b.dataset.companyLogs){location.assign('?tab=logs&company_id='+encodeURIComponent(b.dataset.companyLogs)+(b.dataset.execution?'&execution_id='+encodeURIComponent(b.dataset.execution):''));}if(b.dataset.orgLogs)location.assign('?tab=logs&organization_id='+encodeURIComponent(b.dataset.orgLogs));});
function mask(input){var v=input.value.toUpperCase();if(input.dataset.lookup==='cnpj'){v=v.replace(/[^A-Z0-9]/g,'').slice(0,14);input.value=v.replace(/^(.{2})(.)/,'$1.$2').replace(/^(.{6})(.)/,'$1.$2').replace(/^(.{10})(.)/,'$1/$2').replace(/^(.{15})(.)/,'$1-$2');}else if(input.dataset.lookup==='cep'){input.value=v.replace(/\D/g,'').slice(0,8).replace(/^(\d{5})(\d)/,'$1-$2');}}
function normalized(input){return input.value.toUpperCase().replace(/[.\/\s-]/g,'');}
function validLookup(kind,value){
 if(kind==='cep')return /^\d{8}$/.test(value);
 if(!/^[A-Z0-9]{12}[0-9]{2}$/.test(value)||/^(.)\1{13}$/.test(value))return false;
 var base=value.slice(0,12);
 [[5,4,3,2,9,8,7,6,5,4,3,2],[6,5,4,3,2,9,8,7,6,5,4,3,2]].forEach(function(weights){var sum=weights.reduce(function(n,weight,i){return n+(base.charCodeAt(i)-48)*weight;},0),r=sum%11;base+=r<2?'0':String(11-r);});
 return base===value;
}
$$('.pme-profile').forEach(function(profile){
 var generation=0,serial=0,visible=0,autoValues=new Map(),orders=new Map(),states=new Map(),box=$('.pme-lookup-result',profile),f=profile.closest('form');
 function status(text,busy){box.textContent=text||'';box.hidden=!text;box.setAttribute('aria-busy',busy?'true':'false');if(busy){var icon=document.createElement('i');icon.className='fa fa-spinner fa-spin mright5';icon.setAttribute('aria-hidden','true');box.prepend(icon);}}
 function reset(){generation++;autoValues.clear();orders.clear();states.forEach(function(s){clearTimeout(s.timer);s.sequence++;s.pending='';s.success='';if(s.indicator)s.indicator.hidden=true;});$$('[data-profile]',profile).forEach(function(el){delete el.dataset.manual;el.dataset.lookupRevision='0';});status('');}
 $$('[data-profile]',profile).forEach(function(el){el.addEventListener('input',function(){el.dataset.manual='1';el.dataset.lookupRevision=String(Number(el.dataset.lookupRevision||0)+1);autoValues.delete(el);orders.delete(el);if(el.dataset.lookup)mask(el);});});
 $$('[data-lookup]',profile).forEach(function(input){
  var state={sequence:0,pending:'',success:'',timer:null,indicator:input.closest('label').querySelector('[data-lookup-status]')};states.set(input,state);
  async function run(){
   clearTimeout(state.timer);
   var value=normalized(input),kind=input.dataset.lookup;
   if(!validLookup(kind,value)||state.pending===value||state.success===value)return;
   var seq=++state.sequence,gen=generation,order=++serial,cnpj=$('[data-profile="cnpj"]',profile).value;
   state.pending=value;if(state.indicator)state.indicator.hidden=false;visible=order;status('Consultando '+kind.toUpperCase()+'…',true);
   function current(){return generation===gen&&state.sequence===seq&&normalized(input)===value&&(kind!=='cep'||$('[data-profile="cnpj"]',profile).value===cnpj);}
   try{
    var result=await ui.request('lookup',{type:kind,value:value});if(!current())return;
    var suggestions=[],fields=result.fields||{};
    Object.keys(fields).forEach(function(k){
     var el=$$('[data-profile]',profile).find(function(field){return field.dataset.profile===k;});if(!el||el.disabled||Number(orders.get(el)||0)>order)return;
     var next=String(fields[k]);
     if(!el.dataset.manual&&(!el.value||autoValues.get(el)===el.value)){
      el.value=next;if(el.dataset.lookup)mask(el);autoValues.set(el,el.value);orders.set(el,order);
     }else if(el.value.replace(/[.\/\s-]/g,'')!==next.replace(/[.\/\s-]/g,'')){
      suggestions.push({el:el,field:k,label:el.closest('label').childNodes[0].textContent.trim(),value:next,before:el.value,revision:el.dataset.lookupRevision||'0'});
     }
    });
    if(Object.keys(fields).length)state.success=value;
    if(visible!==order)return;
    status(result.message||'Confira os dados preenchidos.');
    if(suggestions.length){
     var container=document.createElement('div');
     container.innerHTML='<p>Os dados já preenchidos foram preservados. Se desejar, escolha as sugestões para substituir:</p>'+suggestions.map(function(s){return '<label class="pme-check"><input type="checkbox" data-suggest="'+h(s.field)+'"><span>'+h(s.label)+': '+h(s.value)+'</span></label>';}).join('')+'<button type="button" class="btn btn-default btn-sm">Aplicar sugestões selecionadas</button>';
     $('button',container).onclick=function(){
      if(!current()){container.remove();return;}
      var changed=false;
      suggestions.forEach(function(s){if(!$('input[data-suggest="'+s.field+'"]',container).checked)return;if(s.el.value!==s.before||(s.el.dataset.lookupRevision||'0')!==s.revision){changed=true;return;}s.el.value=s.value;if(s.el.dataset.lookup)mask(s.el);s.el.dataset.manual='1';s.el.dataset.lookupRevision=String(Number(s.el.dataset.lookupRevision||0)+1);autoValues.delete(s.el);});
      container.remove();if(changed)status('Campos alterados durante a consulta foram preservados.');
     };box.appendChild(container);
    }
   }catch(error){if(current()&&visible===order)status('Não foi possível consultar agora. Você pode preencher os dados manualmente.');}
   finally{if(state.sequence===seq){state.pending='';if(state.indicator)state.indicator.hidden=true;}if(visible===order&&box.getAttribute('aria-busy')==='true')status('');}
  }
  input.addEventListener('input',function(){clearTimeout(state.timer);state.sequence++;state.pending='';state.success='';if(state.indicator)state.indicator.hidden=true;if(validLookup(input.dataset.lookup,normalized(input)))state.timer=setTimeout(run,450);});
  input.addEventListener('blur',function(){if(input.value&&!validLookup(input.dataset.lookup,normalized(input))){clearTimeout(state.timer);status('Confira o '+input.dataset.lookup.toUpperCase()+' informado.');return;}run();});
 });
 f.addEventListener('reset',reset);f.addEventListener('pme:profile-reset',reset);
 var modal=profile.closest('.modal');if(modal)window.jQuery(modal).on('hidden.bs.modal',reset);
});
var active=boot.page||'companies';$('#pme-company-page').hidden=!['companies','modules'].includes(active);$('#pme-organization-page').hidden=active!=='organizations';$('#pme-settings-page').hidden=active!=='settings';$('#pme-logs-page').hidden=active!=='logs';
if(active==='organizations')loadOrganizations();if(active==='settings'&&$('#pme-global-form')){settings();installationSettings();}if(active==='logs'){var params=new URL(location.href).searchParams;['organization_id','company_id','execution_id'].forEach(function(k){$('#pme-log-filters').elements[k].value=params.get(k)||'';});logCompanies();}
})();
