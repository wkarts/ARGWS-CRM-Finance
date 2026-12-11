<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<section id="pme-organization-page" hidden>
  <div class="pme-page-heading"><div><h1>Organizações</h1><p>Gerencie os vínculos e os endereços das organizações.</p></div><?php if((int)$actor['platform_admin']&&$canCreate): ?><button type="button" class="btn btn-primary pme-btn" id="pme-new-org">+ Nova organização</button><?php endif; ?></div>
  <div class="pme-grid-card"><div class="pme-grid-toolbar"><label class="pme-search"><input class="form-control" type="search" id="pme-org-search" aria-label="Pesquisar organizações" placeholder="Pesquisar organização ou identificador…"></label><select class="form-control" id="pme-org-status" aria-label="Situação do DNS"><option value="">Todos os estados de DNS</option><option value="draft">DNS não aplicado</option><option value="ready">DNS provisionado</option><option value="manual">DNS manual</option></select><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-org-refresh">Atualizar</button></div>
    <div class="pme-mobile-sort">
      <label class="sr-only" for="pme-org-sort">Ordenar organizações</label>
      <select class="form-control" id="pme-org-sort">
        <option value="name:asc">Organização de A a Z</option><option value="name:desc">Organização de Z a A</option>
        <option value="slug:asc">Identificador de A a Z</option><option value="slug:desc">Identificador de Z a A</option>
        <option value="status:asc">DNS crescente</option><option value="status:desc">DNS decrescente</option>
      </select>
    </div>
    <div class="pme-table-scroll"><table class="table table-striped table-hover pme-grid pme-stack-grid" role="table" aria-label="Organizações"><thead role="rowgroup"><tr role="row"><th role="columnheader" aria-sort="ascending"><button type="button" data-org-sort="name">Organização ↕</button></th><th role="columnheader"><button type="button" data-org-sort="slug">Identificador ↕</button></th><th role="columnheader">Empresas</th><th role="columnheader">Endereço</th><th role="columnheader">Situação</th><th role="columnheader"><button type="button" data-org-sort="status">DNS / HTTPS ↕</button></th><th role="columnheader" class="pme-actions-heading">Ações</th></tr></thead><tbody id="pme-org-rows" role="rowgroup"></tbody></table></div>
    <footer class="pme-grid-footer"><span id="pme-org-count"></span><div><label>Por página <select class="form-control" id="pme-org-size"><option>10</option><option selected>20</option><option>50</option><option>100</option></select></label><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-org-prev" aria-label="Página anterior">‹</button><span id="pme-org-page-count"></span><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-org-next" aria-label="Próxima página">›</button></div></footer>
  </div>
</section>
<section id="pme-settings-page" hidden>
  <div class="pme-page-heading"><div><h1>Configurações globais</h1><p>Defina as preferências de acesso, banco de dados, módulos, e-mail e HTTPS.</p></div></div>
  <?php if(!(int)$actor['platform_admin']): ?><div class="alert alert-info pme-alert">Configurações disponíveis apenas ao administrador global.</div><?php else: ?>
  <form id="pme-installation-settings" class="pme-settings-block">
    <h2>Empresa desta instalação</h2>
    <p class="text-muted">Vincule a instalação a uma organização para alternar entre as empresas autorizadas. Essa configuração preserva o banco, os arquivos e os módulos da instalação.</p>
    <div class="pme-form-grid">
      <label class="form-group pme-field">Empresa principal <input class="form-control" name="installation_name" readonly></label>
      <label class="form-group pme-field">Organização
        <select class="form-control" name="organization_id">
          <option value="">Sem vínculo</option>
          <?php foreach ($orgs as $org): if (!(int)$org['active']) continue; ?>
            <option value="<?= $e($org['id']) ?>"><?= $e($org['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <footer class="pme-form-actions"><span class="pme-action-message text-muted" role="status" id="pme-installation-message"></span><button type="submit" class="btn btn-primary">Salvar vínculo da instalação</button></footer>
  </form>
  <form id="pme-global-form" autocomplete="off">
    <div class="pme-settings-sections">
      <details class="pme-settings-group">
        <summary>Usuários e políticas administrativas</summary>
        <div class="pme-settings-body">
          <div class="pme-form-grid">
            <label class="form-group pme-field pme-span-2">Administrador inicial sugerido<select class="form-control" name="users[initial_admin]"><option value="new">Criar administrador da nova empresa</option><option value="current">Usar o usuário que está criando a empresa</option></select><small>Usar o criador só é permitido quando ele pertence à mesma organização.</small></label>
            <label class="pme-check"><input type="checkbox" name="users[grant_creator_default]"><span>Sugerir também o vínculo explícito do criador<small>Quando houver um novo administrador, esta opção apenas pré-marca o vínculo adicional no assistente.</small></span></label>
            <label class="pme-check"><input type="checkbox" name="users[central_staff_primary_default]"><span>Pré-selecionar acesso à principal ao cadastrar colaborador na central</span></label>
            <label class="pme-check"><input type="checkbox" name="users[tenant_new_staff_access]"><span>Pré-selecionar somente a empresa atual ao cadastrar colaborador nela</span></label>
            <label class="pme-check"><input type="checkbox" name="users[tenant_staff_management]"><span>Permitir que administradores locais gerenciem colaboradores da própria empresa</span></label>
          </div>
          <p class="alert alert-info">O administrador global gerencia os grupos pela central. O acesso ao CRM exige vínculo explícito na organização da empresa, e a troca de empresa mostra somente vínculos autorizados do mesmo grupo. Cada empresa define as permissões dos seus colaboradores.</p></div>
      </details>
      <details class="pme-settings-group">
        <summary>Banco de dados</summary>
        <div class="pme-settings-body">
          <p id="pme-stack-db-pending" class="text-warning" hidden>O perfil MySQL da stack ainda está indisponível. Confira o serviço company-databases e o volume company_provisioning no Compose desta versão.</p>
          <label class="pme-check" id="pme-stack-db" hidden><input type="checkbox" name="database[use_stack]"> Usar o MySQL da instalação para criar um banco exclusivo por empresa</label>
          <div class="pme-form-grid">
            <label class="form-group pme-field">Operação padrão <select class="form-control" name="database[operation]"><option value="manual">Conexão manual com base existente</option><option value="automatic">Criar recursos automaticamente</option></select></label>
            <label class="form-group pme-field">Isolamento <select class="form-control" name="database[isolation]"><option value="database">Banco exclusivo por empresa</option><option value="prefix">Prefixo exclusivo em banco compartilhado</option></select></label>
            <label class="form-group pme-field">Host administrativo MySQL <input class="form-control" name="database[host]" required></label>
            <label class="form-group pme-field">Porta <input class="form-control" name="database[port]" type="number" min="1" max="65535" required></label>
            <label class="form-group pme-field">Usuário administrativo <input class="form-control" name="database[username]" placeholder="Usuário autorizado ou root"></label>
            <label class="form-group pme-field">Senha administrativa <input class="form-control" type="password" name="database[password]" autocomplete="new-password"><small>Deixe em branco para manter a senha já gravada.</small></label>
            <label class="form-group pme-field">Banco compartilhado <input class="form-control" name="database[shared_database]" placeholder="crm-empresas"><small>Usado somente no isolamento por prefixo.</small></label>
            <label class="form-group pme-field">Padrão dos bancos exclusivos <input class="form-control" name="database[database_pattern]" placeholder="org_{org}_emp_{company}"><small>Identificadores disponíveis: {org} e {company}.</small></label>
            <label class="form-group pme-field">Host de origem do usuário da aplicação <input class="form-control" name="database[user_host]" placeholder="localhost"><small>Corresponde à origem da conexão no GRANT MySQL.</small></label>
          </div>
          <p class="text-muted pme-help">A conexão administrativa cria os recursos. Cada empresa automática opera com sua própria credencial. Bancos exclusivos novos usam os mesmos nomes de tabela da instalação principal. No banco compartilhado, cada empresa possui seu prefixo e os privilégios são concedidos por tabela.</p>
          <div class="pme-form-actions"><button type="button" id="pme-test-global-db" class="btn btn-default pme-btn pme-btn-secondary">Testar conexão salva</button></div>
        </div>
      </details>
      <details class="pme-settings-group">
        <summary>Módulos</summary>
        <div class="pme-settings-body">
          <h4>Módulos padrão para provisionar</h4>
          <p class="text-muted">Esta seleção aparece marcada em cada nova empresa. No assistente, você pode manter, acrescentar ou retirar módulos. Eles ficam desativados até você escolher ativá-los.</p>
          <div class="pme-grid-toolbar">
            <label class="pme-search"><span class="sr-only">Pesquisar módulos padrão</span><input class="form-control" type="search" id="pme-default-search" placeholder="Pesquisar módulo…"></label>
            <div class="pme-bulk">
              <button type="button" class="btn btn-default" id="pme-default-select-all">Selecionar todos</button>
              <button type="button" class="btn btn-default" id="pme-default-unselect-all">Desmarcar todos</button>
            </div>
          </div>
          <div class="pme-module-list" id="pme-default-modules">
            <?php foreach ($bootstrap['modules'] as $module): ?>
              <label class="pme-module-option" data-default-search="<?= $e(mb_strtolower($module['label'].' '.$module['name'])) ?>">
                <input type="checkbox" name="module_defaults[]" value="<?= $e($module['name']) ?>" <?= !$module['compatible']?'disabled':'' ?>>
                <span><strong><?= $e($module['label']) ?></strong><small><?= $e($module['description']?:'Módulo adicional do Perfex') ?></small><?php if (!$module['compatible']): ?><small>Incompatível com esta versão do Perfex.</small><?php endif; ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </details>
      <details class="pme-settings-group">
        <summary>SMTP global</summary>
        <div class="pme-settings-body">
          <label class="pme-check pme-option-box">
            <input type="checkbox" name="smtp[enabled]">
            <span><strong>Usar SMTP global como fallback</strong><small>Atende a empresa principal e as demais empresas sem serviço de e-mail próprio configurado.</small></span>
          </label>
          <p id="pme-smtp-env-error" class="text-warning" hidden></p>
          <div class="pme-form-grid">
            <label class="form-group pme-field">Servidor SMTP <input class="form-control" name="smtp[host]" placeholder="smtp.exemplo.com"></label>
            <label class="form-group pme-field">Porta <input class="form-control" type="number" name="smtp[port]" value="587" min="1" max="65535"></label>
            <label class="form-group pme-field">Segurança da conexão
              <select class="form-control" name="smtp[encryption]">
                <option value="tls">STARTTLS</option>
                <option value="ssl">TLS implícito (SSL)</option>
                <option value="none">Sem criptografia (relay sem autenticação)</option>
              </select>
            </label>
            <label class="form-group pme-field">E-mail do remetente <input class="form-control" type="email" name="smtp[sender]" placeholder="envio@exemplo.com"></label>
            <label class="form-group pme-field">Usuário SMTP <input class="form-control" name="smtp[username]" autocomplete="off"><small>Se houver senha, o e-mail do remetente será usado quando o usuário estiver em branco.</small></label>
            <label class="form-group pme-field">Senha SMTP <input class="form-control" type="password" name="smtp[password]" autocomplete="new-password"><small>Deixe em branco para manter a senha salva.</small></label>
            <label class="form-group pme-field">Nome do remetente <input class="form-control" name="smtp[sender_name]" maxlength="254"></label>
          </div>
          <label class="pme-check"><input type="checkbox" name="smtp[clear_password]"><span>Remover senha salva ao salvar</span></label>
        </div>
      </details>
      <details class="pme-settings-group">
        <summary>Seletor de empresas</summary>
        <div class="pme-settings-body">
          <label class="pme-check pme-option-box">
            <input type="checkbox" name="company_selector[shortcut_enabled]">
            <span><strong>Habilitar atalho para buscar empresa</strong><small>Abre o seletor na área interna da aplicação.</small></span>
          </label>
          <div class="pme-form-grid">
            <label class="form-group pme-field">Combinação de teclas
              <select class="form-control" name="company_selector[shortcut_modifier]">
                <option value="alt_shift">Alt + Shift</option>
                <option value="ctrl_shift">Ctrl + Shift</option>
                <option value="ctrl_alt">Ctrl + Alt</option>
                <option value="ctrl">Ctrl</option>
                <option value="alt">Alt</option>
                <option value="shift">Shift</option>
                <option value="none">Sem modificador (F1 a F12)</option>
              </select>
            </label>
            <label class="form-group pme-field">Tecla do atalho
              <input class="form-control" name="company_selector[shortcut_key]" value="E" pattern="([A-Za-z]|[Ff]([1-9]|1[0-2]))" maxlength="3" required autocomplete="off" title="Letra de A a Z com modificador, ou F1 a F12">
            </label>
          </div>
        </div>
      </details>
      <details class="pme-settings-group">
        <summary>Atendimento e suporte</summary>
        <div class="pme-settings-body">
          <label class="pme-check pme-option-box">
            <input type="checkbox" name="support_widget[enabled]">
            <span><strong>Exibir widget de suporte</strong><small>Disponível para colaboradores na área interna das empresas cadastradas.</small></span>
          </label>
          <div class="pme-form-grid">
            <label class="form-group pme-field">Endereço HTTPS do Hub
              <input class="form-control" type="url" name="support_widget[base_url]" placeholder="https://suporte.exemplo.com">
            </label>
            <label class="form-group pme-field">Token público do canal
              <input class="form-control" type="password" name="support_widget[token]" maxlength="256" autocomplete="new-password">
              <small>Use o websiteToken do widget. Deixe em branco para manter o token salvo.</small>
            </label>
            <label class="form-group pme-field">Posição do botão
              <select class="form-control" name="support_widget[position]">
                <option value="left">Esquerda</option>
                <option value="right" selected>Direita</option>
              </select>
            </label>
            <label class="form-group pme-field">Apresentação
              <select class="form-control" name="support_widget[type]">
                <option value="standard">Compacto</option>
                <option value="expanded_bubble">Balão expandido</option>
              </select>
            </label>
            <label class="form-group pme-field">Texto do balão expandido
              <input class="form-control" name="support_widget[label]" maxlength="50" value="Suporte">
            </label>
          </div>
          <label class="pme-check"><input type="checkbox" name="support_widget[clear_token]"><span>Remover token salvo ao salvar</span></label>
        </div>
      </details>
      <details class="pme-settings-group">
        <summary>Endereços personalizados (opcional)</summary>
        <div class="pme-settings-body">
          <p class="text-muted">Sem ativar uma opção abaixo, as empresas usam o endereço atual da aplicação. DNS não é requisito para cadastro ou provisionamento.</p>
          <label class="pme-check"><input type="checkbox" name="dns[enabled]"><span>Administrar registros DNS pela Cloudflare</span></label>
          <label class="pme-check"><input type="checkbox" name="dns[manual_confirmed]"><span>Usar wildcard ou domínios já apontados</span></label>
          <div class="pme-form-grid" id="pme-dns-fields">
            <label class="form-group pme-field">Token da API <input class="form-control" type="password" name="dns[token]" autocomplete="new-password"><small>Permissões de consulta e edição de DNS na zona escolhida.</small></label>
            <label class="form-group pme-field">ID da zona <input class="form-control" name="dns[zone_id]" maxlength="32"></label>
            <label class="form-group pme-field">Nome da zona <input class="form-control" name="dns[zone_name]" placeholder="exemplo.com"><small>Opcional. O domínio base deve pertencer a esta zona.</small></label>
            <label class="form-group pme-field">API Cloudflare <input class="form-control" name="dns[api_base_url]" readonly><small>Endereço oficial protegido para envio da credencial.</small></label>
            <label class="form-group pme-field">Domínio base <input class="form-control" name="dns[base_domain]" placeholder="crm.exemplo.com"></label>
            <label class="form-group pme-field">Endereço da organização <input class="form-control" name="dns[organization_pattern]" placeholder="{org}"><small>Cada organização deve conter {org} no padrão.</small></label>
            <label class="form-group pme-field">Modelo de endereços <select class="form-control" name="dns[address_mode]"><option value="organization">Endereço da organização e seletor de empresas</option><option value="company">Endereço individual por empresa</option></select></label>
            <label class="form-group pme-field">Endereço individual da empresa <input class="form-control" name="dns[company_pattern]" placeholder="{company}-{org}"><small>Use {company} e {org}.</small></label>
            <label class="form-group pme-field">Tipo do registro <select class="form-control" name="dns[type]"><option>A</option><option>AAAA</option><option>CNAME</option></select></label>
            <label class="form-group pme-field">Destino padrão <input class="form-control" name="dns[target]" placeholder="IP ou hostname do servidor"></label>
            <label class="form-group pme-field">TTL <input class="form-control" name="dns[ttl]" type="number" min="1" max="86400"><small>1 para automático.</small></label>
            <div>
              <label class="pme-check"><input type="checkbox" name="dns[proxied]"><span>Proxy Cloudflare</span></label>
              <label class="pme-check"><input type="checkbox" name="dns[per_organization_target]"><span>Permitir destino específico por organização</span></label>
            </div>
            <label class="pme-check pme-span-2"><input type="checkbox" name="dns[managed_wildcard_dns]"><span>Usar um wildcard compartilhado para novos endereços<small>Cria um registro no domínio base ou reutiliza um wildcard compatível que já existe.</small></span></label>
            <label class="form-group pme-field pme-span-2">Destino do wildcard <input class="form-control" name="dns[managed_wildcard_target]" placeholder="Usar o destino padrão"><small>Compatível com A, AAAA ou CNAME. Alterar este destino afeta todas as organizações que usam o wildcard quando os endereços forem aplicados.</small></label>
            <label class="pme-check pme-span-2"><input type="checkbox" name="dns[dry_run]"><span>Simular alterações de DNS<small>Exibe o resultado previsto sem publicar endereços ou alterar recursos na Cloudflare.</small></span></label>
            <label class="pme-check pme-span-2"><input type="checkbox" name="dns[custom_hostname_enabled]"><span>Solicitar HTTPS pela Cloudflare for SaaS<small>Requer o recurso disponível na conta e uma origem que atenda os domínios. O acesso atual permanece disponível enquanto o certificado está pendente.</small></span></label>
            <label class="form-group pme-field">Origem dos hostnames personalizados <input class="form-control" name="dns[custom_hostname_origin]" placeholder="origem.exemplo.com"><small>Em branco usa a origem de fallback já configurada na Cloudflare.</small></label>
            <label class="form-group pme-field">Autoridade do certificado <select class="form-control" name="dns[custom_hostname_ca]"><option value="auto">Automática (Cloudflare)</option><option value="lets_encrypt">Let's Encrypt</option><option value="google">Google Trust Services</option><option value="digicert">DigiCert</option><option value="ssl_com">SSL.com</option></select><small>A escolha explícita de autoridade depende do plano Cloudflare. Não instala certificados no servidor de origem.</small></label>
            <p class="pme-span-2 text-muted">O teste usa os valores preenchidos; token em branco mantém a credencial salva. Após testar, salve para aplicar as alterações.</p>
            <div class="pme-span-2 pme-form-actions"><span id="pme-dns-test-result" class="pme-action-message" role="status"></span><button type="button" class="btn btn-default" id="pme-test-dns">Testar conexão Cloudflare</button></div>
          </div>
          <div id="pme-dns-help" class="alert alert-info pme-alert">Para subdomínios individuais, aponte um wildcard e instale no servidor um certificado que cubra os nomes gerados. Novos endereços são liberados após verificação automática por HTTPS.</div>
        </div>
      </details>
      <details class="pme-settings-group" id="pme-acme-card">
        <summary>Let’s Encrypt no servidor de origem</summary>
        <div class="pme-settings-body">
          <p>Emita e renove um certificado wildcard no cron do Perfex. Os subdomínios cobertos usam o mesmo certificado.</p>
          <div class="pme-form-actions pme-settings-status">
            <span id="pme-acme-status" role="status" class="pme-action-message">Consultando situação…</span>
            <button type="button" class="btn btn-default" id="pme-acme-guide">Configurar no CloudPanel</button>
            <button type="button" class="btn btn-default" id="pme-acme-refresh">Atualizar situação</button>
          </div>
          <label class="pme-check"><input type="checkbox" name="acme[enabled]"><span>Executar emissão e renovação no cron</span></label>
          <div class="pme-form-grid">
            <label class="form-group pme-field">Domínio base do wildcard <input class="form-control" name="acme[domain]" maxlength="190" placeholder="crm.exemplo.com"><small>Informe o domínio sem *.</small></label>
            <label class="form-group pme-field">Ambiente <select class="form-control" name="acme[mode]"><option value="staging">Homologação</option><option value="production">Produção</option></select></label>
            <label class="form-group pme-field">E-mail da conta ACME <input type="email" class="form-control" name="acme[email]" maxlength="254"></label>
            <label class="form-group pme-field">ID da zona DNS do desafio <input class="form-control" name="acme[zone_id]" maxlength="32"></label>
            <label class="form-group pme-field">Token DNS da Cloudflare <input type="password" class="form-control" name="acme[token]" autocomplete="new-password"><small>Use um token restrito à zona que receberá o TXT.</small></label>
            <label class="form-group pme-field">Destino do CNAME de validação <input class="form-control" name="acme[alias]" maxlength="190" placeholder="crm-validacao.dns.exemplo.com"><small>Opcional. Vazio publica o TXT no próprio _acme-challenge.</small></label>
          </div>
          <label class="pme-check"><input type="checkbox" name="acme[agreed]"><span>Concordo com os <a href="https://letsencrypt.org/repository/" target="_blank" rel="noopener noreferrer">termos do Let’s Encrypt</a>.</span></label>
        </div>
      </details>
      <details class="pme-settings-group">
        <summary>Diagnóstico e execução do servidor</summary>
        <div class="pme-settings-body">
          <div class="alert alert-info" id="pme-runtime-status">Consultando ambiente…</div>
          <div class="pme-form-grid">
            <label class="form-group pme-field">Executável PHP CLI<input class="form-control" name="runtime[php_binary]" placeholder="Detectar automaticamente"><small>Detectado na instalação. Informe outro executável somente se necessário; deixe vazio para detectar novamente.</small></label>
            <label class="form-group pme-field">IPs dos proxies confiáveis<input class="form-control" name="runtime[trusted_proxies]" placeholder="Opcional, separado por vírgula"><small>Usado apenas quando um proxy termina o HTTPS antes do servidor.</small></label>
          </div>
        </div>
      </details>
    </div>
    <footer class="pme-form-actions pme-settings-save"><span id="pme-settings-dirty" role="status">Nenhuma alteração pendente.</span><button type="submit" class="btn btn-primary pme-btn">Salvar configurações globais</button></footer>
  </form>
  <?php include __DIR__.'/company_bulk.php'; ?>
  <div class="pme-settings-block pme-settings-removal">
    <h2>Remoção do módulo</h2>
    <p class="text-muted">Escolha preservar os ambientes ou remover as empresas provisionadas e seus recursos. A instalação principal será mantida.</p>
    <footer class="pme-form-actions"><a class="btn btn-danger" href="<?= $e(admin_url('multiempresa/uninstall')) ?>">Remover Multiempresa</a></footer>
  </div>
  <?php endif; ?>
</section>
<section id="pme-logs-page" hidden>
  <div class="pme-page-heading"><div><h1>Logs e auditoria</h1><p>Etapas, alterações e operações com identificação da execução e do responsável.</p></div><a class="btn btn-default pme-btn pme-btn-secondary" id="pme-download-logs" href="#">Baixar logs</a></div>
  <form id="pme-log-filters" class="pme-form-grid pme-settings-card"><label class="form-group pme-field">Organização <select class="form-control" name="organization_id"><option value="">Todas as autorizadas</option><?php foreach($orgs as $o): ?><option value="<?= $e($o['id']) ?>"><?= $e($o['name']) ?></option><?php endforeach; ?></select></label><label class="form-group pme-field">Empresa <select class="form-control" name="company_id"><option value="">Todas as autorizadas</option></select></label><label class="form-group pme-field">Execução <input class="form-control" name="execution_id"></label><label class="form-group pme-field">Situação <select class="form-control" name="status"><option value="">Todas</option><option value="draft">Cadastro salvo</option><option value="done">Concluído</option><option value="failed">Falha</option><option value="running">Em execução</option><option value="pending">Pendente</option></select></label><label class="form-group pme-field">De <input class="form-control" type="date" name="from"></label><label class="form-group pme-field">Até <input class="form-control" type="date" name="to"></label><div class="pme-form-actions pme-span-2"><button type="button" class="btn btn-default" data-log-days="1">Hoje</button><button type="button" class="btn btn-default" data-log-days="7">7 dias</button><button type="button" class="btn btn-default" data-log-days="30">30 dias</button><button class="btn btn-primary pme-btn">Aplicar filtros</button></div></form>
  <div class="pme-grid-card"><div class="pme-table-scroll"><table class="table table-striped table-hover pme-grid pme-stack-grid" role="table" aria-label="Logs de execução"><thead role="rowgroup"><tr role="row"><th role="columnheader">Data / responsável</th><th role="columnheader">Organização / empresa</th><th role="columnheader">Execução / etapa</th><th role="columnheader">Resultado</th><th role="columnheader">Duração</th><th role="columnheader">Diagnóstico</th></tr></thead><tbody id="pme-log-rows" role="rowgroup"></tbody></table></div><footer class="pme-grid-footer"><span id="pme-log-count"></span><div><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-log-prev" aria-label="Página anterior">‹</button><span id="pme-log-pages"></span><button type="button" class="btn btn-default pme-btn pme-btn-secondary" id="pme-log-next" aria-label="Próxima página">›</button></div></footer></div>
</section>
<div id="pme-organization-editor" tabindex="-1" role="dialog" class="modal fade pme-dialog" aria-labelledby="pme-organization-title"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-close aria-label="Fechar"><span aria-hidden="true">×</span></button><h4 class="modal-title" id="pme-organization-title">Nova organização</h4></div><form id="pme-organization-form" class="pme-dialog-form"><div class="modal-body pme-editor-body"><div class="alert alert-info pme-alert" id="pme-organization-message" hidden></div><input name="id" type="hidden"><div class="pme-form-grid"><label class="form-group pme-field">Nome <input class="form-control" name="name" required maxlength="190"></label><label class="form-group pme-field">Identificador <input class="form-control" name="slug" required maxlength="63" pattern="[a-z0-9]+(-[a-z0-9]+)*"></label><label class="form-group pme-field">Situação <select class="form-control" name="active"><option value="1">Ativa</option><option value="0">Suspensa</option></select></label><label class="form-group pme-field" id="pme-org-target-field">Destino específico <input class="form-control" name="target" placeholder="IP ou hostname"></label></div><p class="text-muted pme-help">O identificador não pode ser alterado enquanto este cadastro existir. Mudanças de destino são aplicadas em DNS após revisão e confirmação.</p><?php if ((int)$actor['platform_admin']): ?><label class="form-group pme-field">Domínio base próprio da organização <input class="form-control" name="external_base_domain" placeholder="crm.exemplo.com" maxlength="190"><small>Opcional. Use um wildcard já apontado para gerar os endereços individuais das empresas desta organização.</small></label><div id="pme-company-domains"></div><?php endif; ?><div id="pme-org-resources"></div></div><footer class="modal-footer pme-form-footer"><button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-close>Cancelar</button><button class="btn btn-primary pme-btn">Salvar organização</button></footer></form></div></div></div>
<div id="pme-impact" tabindex="-1" role="dialog" class="modal fade pme-dialog" aria-labelledby="pme-impact-title"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-close aria-label="Fechar"><span aria-hidden="true">×</span></button><h4 class="modal-title" id="pme-impact-title">Confirmar operação</h4></div><form id="pme-impact-form" class="pme-dialog-form"><div class="modal-body pme-editor-body"><div id="pme-impact-error" class="alert alert-info pme-alert" hidden></div><div id="pme-delete-options" class="pme-settings-card" hidden><label class="pme-check"><input name="delete_data" type="checkbox" checked><span>Excluir bancos criados pelo módulo ou tabelas da empresa em banco existente</span></label><label class="pme-check"><input name="delete_files" type="checkbox" checked><span>Excluir arquivos da empresa e certificado A1</span></label><label class="pme-check"><input name="delete_backups" type="checkbox" checked><span>Excluir também os backups empresariais listados</span></label><label class="pme-check"><input name="delete_dns" type="checkbox" checked><span>Remover registros DNS administrados vinculados aos recursos listados</span></label></div><div id="pme-impact-content"></div><label class="pme-check"><input type="checkbox" name="accepted" required><span>Li o escopo, compreendi os efeitos e autorizo a operação apresentada.</span></label><label class="form-group pme-field">Digite <strong id="pme-impact-name"></strong> para confirmar <input class="form-control" name="confirmation" required autocomplete="off"></label></div><footer class="modal-footer pme-form-footer"><button type="button" class="btn btn-default pme-btn pme-btn-secondary" data-close>Cancelar</button><button id="pme-impact-confirm" class="btn btn-primary pme-btn">Confirmar e executar</button></footer></form></div></div></div>


<?php if ((int)$actor['platform_admin']): ?>
<div id="pme-acme-modal" tabindex="-1" role="dialog" class="modal fade pme-dialog" aria-labelledby="pme-acme-title">
  <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-close aria-label="Fechar">×</button><h4 id="pme-acme-title" class="modal-title">Let’s Encrypt no CloudPanel</h4></div>
    <div class="modal-body">
      <ol>
        <li><strong>Prepare o DNS.</strong> Aponte <code>*.crm.exemplo.com</code> para a origem do Perfex. Use DNS sem proxy para o Nginx apresentar o certificado. Se a validação usar outra zona, crie o CNAME de <code>_acme-challenge.crm.exemplo.com</code> para o destino definido no card.</li>
        <li><strong>Instale o publicador como administrador do servidor.</strong> Baixe o arquivo abaixo e substitua o domínio e o usuário pelo domínio base e pelo usuário PHP do site no CloudPanel.
          <pre>sudo python3 multiempresa-tls-publisher.py --install --domain crm.exemplo.com --site-user USUARIO_DO_SITE</pre>
        </li>
        <li><strong>Emita pelo cron.</strong> Preencha o card e salve em Homologação para conferir o DNS. Depois da confirmação, selecione Produção e salve novamente. Aguarde a publicação antes de referenciar os arquivos no vhost.</li>
        <li><strong>Configure o vhost wildcard uma vez.</strong> No editor do CloudPanel, aponte para o mesmo diretório e PHP-FPM do Perfex, preserve o hostname e encaminhe as requisições ao <code>index.php</code>. Use o domínio real nestes caminhos.
          <pre>server_name *.crm.exemplo.com;
ssl_certificate /etc/multiempresa-tls/crm.exemplo.com/current/fullchain.pem;
ssl_certificate_key /etc/multiempresa-tls/crm.exemplo.com/current/privkey.pem;</pre>
        </li>
      </ol>
      <p>Depois de confirmar o HTTPS, use <strong>Organizações → Aplicar DNS</strong> para atualizar os endereços das empresas existentes. O guia completo com o exemplo de Nginx está em <code>docs/ACME-CLOUDPANEL.md</code> no pacote.</p>
    </div>
    <div class="modal-footer pme-form-footer">
      <a href="https://www.cloudpanel.io/docs/v2/frontend-area/vhost/" class="btn btn-default" target="_blank" rel="noopener noreferrer">Guia de vhosts do CloudPanel</a>
      <a href="<?= $e(admin_url('multiempresa/acme_publisher')) ?>" class="btn btn-primary">Baixar publicador TLS</a>
      <button type="button" class="btn btn-default" data-close>Fechar</button>
    </div>
  </div></div>
</div>
<?php endif; ?>
