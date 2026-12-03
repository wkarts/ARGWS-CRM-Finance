# Implantação do ARGWS CRM

Este diretório contém as stacks oficiais por ambiente e fica fora dos ZIPs da aplicação PHP. Ele é distribuído em um asset separado da release: `ARGWS-CRM-deploy-X.Y.Z.zip` para releases estáveis e `ARGWS-CRM-deploy-develop.zip` para o canal develop. O ZIP inclui a pasta `deploy/`, os Compose e os `.env.example`, sem `.env` com segredos. O binário argws-crm-deployer também incorpora os modelos e gera, na máquina do operador, `compose.yaml` e `.env`.

## Deployer portátil

Baixe argws-crm-deployer-linux-x64 para CloudPanel/Linux x64 ou argws-crm-deployer-win-x64.exe para Windows na release estável ou na pré-release argws-crm-develop. O executável Linux usa musl; ambos são binários nativos e não exigem Rust, Node.js ou Python no servidor. O comando `generate` também entrega `migrate-storage.sh` na pasta da stack.

    ./argws-crm-deployer-linux-x64 generate --environment develop --database mysql --output ./argws-crm-develop
    .\argws-crm-deployer-win-x64.exe generate --environment develop --database mysql --output .\argws-crm-develop
    ./argws-crm-deployer-linux-x64 validate --directory ./argws-crm-develop
    .\argws-crm-deployer-win-x64.exe validate --directory .\argws-crm-develop

    ./argws-crm-deployer-linux-x64 generate --environment production --database mysql --output ./argws-crm-production
    .\argws-crm-deployer-win-x64.exe generate --environment production --database mysql --output .\argws-crm-production
    ./argws-crm-deployer-linux-x64 validate --directory ./argws-crm-production
    .\argws-crm-deployer-win-x64.exe validate --directory .\argws-crm-production

O comando generate preserva os valores de um .env existente. Ao atualizar uma stack antiga cujo Compose ainda não conhecia o assistente web, acrescenta uma chave aleatória `ARGWS_SETUP_TOKEN`; em stacks novas, gera a chave junto com as senhas. Após o primeiro provisionamento, remova a chave: o Compose aceita que esteja ausente, e novas execuções do deployer preservam essa remoção quando o modelo atual já contém o campo. `--force` pode substituir `compose.yaml`, nunca as demais configurações do `.env`. O arquivo `.env` novo define `ARGWS_STORAGE_ROOT=./storage`, usa senhas de banco e chave de setup aleatórias, com permissão 0600 em sistemas Unix; mantenha-o fora do Git, da imagem e dos ZIPs. Todos os dados persistentes ficam em subpastas desse caminho relativo à stack.

## Instalar e atualizar

1. Se os packages GHCR forem privados, autentique Docker no host com uma credencial local que tenha read:packages.
2. Na pasta gerada, valide com `docker compose --env-file .env -f compose.yaml config` e faça pull com `docker compose --env-file .env -f compose.yaml pull`.
3. Inicie com `docker compose --env-file .env -f compose.yaml up -d`. O deployer já terá criado no `.env` a chave aleatória `ARGWS_SETUP_TOKEN`.
4. Abra o domínio da instalação; a raiz redireciona automaticamente para `/setup`. Informe a chave de ativação do `.env`, a URL pública, nome, e-mail, a senha que você escolher (sem tamanho mínimo, com confirmação idêntica) e o fuso horário do primeiro administrador. O assistente cria o schema somente em banco vazio, conclui as migrations e libera a tela de acesso. Não é necessário executar PHP no terminal nem reiniciar o serviço.
5. Se a chave estiver ausente ou inválida, o assistente não permite criar o primeiro administrador. A rota `/install` permanece inacessível.
6. Após confirmar o acesso, remova `ARGWS_SETUP_TOKEN` do `.env` e recrie o serviço web com `docker compose --env-file .env -f compose.yaml up -d --force-recreate web`. Os dados ficam em `./storage/` (ou no caminho relativo definido em `ARGWS_STORAGE_ROOT`).
7. Configure o CloudPanel para encaminhar o domínio HTTPS à porta local configurada, vinculada a `127.0.0.1`.
O provisionador recusa bancos com tabelas existentes e instalações já configuradas. Se uma execução anterior na imagem antiga parou após 30 segundos, ela pode ter deixado schema parcial: por segurança, o sistema não apaga tabelas nem repete o importador sobre um banco não vazio. Faça backup e use um banco realmente vazio; só descarte o banco da tentativa anterior depois de confirmar que não contém dados que devam ser preservados.

### Atualizar uma stack antiga com volumes nomeados

Antes de aplicar o Compose novo, faça backup do banco, dos volumes e do `.env`. Na pasta da stack, execute `docker compose --env-file .env -f compose.yaml pull` e depois uma vez `sh ./migrate-storage.sh .` (pasta gerada pelo deployer) ou `sh ../migrate-storage.sh .` (pasta `deploy/production` ou `deploy/develop` do ZIP). O script para os containers sem remover volumes, copia os dados para `./storage/` (ou para `ARGWS_STORAGE_ROOT`), recusa destinos já ocupados e mantém os volumes antigos. Depois inicie com `docker compose --env-file .env -f compose.yaml up -d --remove-orphans`. Não execute `docker compose down -v`.

Toda persistência usa bind mounts relativos a `./storage`, controlados por `ARGWS_STORAGE_ROOT` no `.env`: configuração da instalação, banco, uploads, arquivos de módulos, temporários, cache, logs e dados/configuração do Caddy. O entrypoint do serviço web prepara seus bind mounts antes de iniciar o processo como `www-data`; o banco mantém seu diretório separado. A stack Docker fica separada da instalação PHP, PHP-FPM, Nginx e dos outros projetos do CloudPanel; escolha uma porta livre.

`ARGWS_CONFIG_DIR: /var/lib/argws-crm/config` no Compose é o **destino dentro do container web**, não uma pasta criada na raiz do host. A origem correspondente é `${ARGWS_STORAGE_ROOT:-./storage}/installation_config`: com o valor padrão, os arquivos ficam em `./storage/installation_config` ao lado do `compose.yaml` da stack. Da mesma forma, o MySQL grava em `./storage/database_data` no host e lê `/var/lib/mysql` dentro do container. O Docker resolve os caminhos relativos ao diretório do arquivo Compose; no Dockge, mantenha `compose.yaml`, `.env` e `storage/` juntos na pasta da stack. Ao mover uma stack já usada, transfira a pasta `storage/` junto para manter o banco e a configuração.

## GHCR e dependências

As imagens são ghcr.io/wkarts/argws-crm (aplicação), ghcr.io/wkarts/argws-crm-finance-base:1-php8.3-bookworm (FrankenPHP), ghcr.io/wkarts/argws-crm-finance-mysql:8.0 e ghcr.io/wkarts/argws-crm-finance-mariadb:11.4. O sincronizador copia multiarch e preserva tags existentes; somente uma execução manual com refresh_existing=true atualiza tags já espelhadas. A agenda semanal verifica imagens sem substituí-las.

A aplicação atual declara MySQL/MariaDB. PostgreSQL e Redis não são dependências configuradas ou testadas pelo CRM e não são adicionados à stack. O database não publica porta para o host. Os Compose ficam somente no repositório e não no ZIP de aplicação.


## Primeiro provisionamento Docker

A imagem GHCR não contém o instalador web legado `install/`. Enquanto o setup não termina, a raiz redireciona para o assistente `/setup`, protegido por `ARGWS_SETUP_TOKEN`; não cria usuário ou senha padrão e não é carregado nas instalações PHP tradicionais. O assistente aplica as migrations antes de gravar o marcador final. Caddy libera o CRM no pedido seguinte e bloqueia `/setup` sem reiniciar o processo.

A pasta `./storage/installation_config` (ou o caminho definido em `ARGWS_STORAGE_ROOT`) guarda a configuração criada. O provisionador só aceita banco vazio e recusa instalações já configuradas; para uma instalação existente, preserve banco e configuração e siga o fluxo normal de atualização. Se uma importação falhar parcialmente, pare e revise os logs antes de qualquer ação; nunca remova volumes de dados existentes para tentar novamente.

## Deployer gráfico e CLI

As releases distribuem os executáveis CLI e GUI para Windows x64 e Linux x64 com checksums SHA-256. A interface gráfica usa Python/Tkinter e controles tradicionais do sistema operacional; não inicia OpenGL, WGPU ou Vulkan e não exige GPU. A GUI delega as operações ao CLI Rust compartilhado, sem duplicar as regras de geração e validação.

Baixe e extraia o ZIP gráfico completo, mantendo os dois executáveis juntos:

- Windows x64: argws-crm-deployer-gui-win-x64.zip
- Linux x64: argws-crm-deployer-gui-linux-x64.zip

No Linux, a GUI precisa de sessão desktop com X11 ou XWayland. O CLI independente funciona em servidores sem desktop. Em Windows 11 via RDP, o frontend não requer adaptador gráfico com aceleração; uma sessão real de cliente ainda deve validar o ambiente específico.

Use argws-crm-deployer-win-x64.exe interactive para preparar a stack com prompts, ou generate e validate para execução não interativa. Os logs opcionais com --log-file registram apenas a operação e o resultado, nunca argumentos, senhas ou tokens. O provisionamento do primeiro administrador ocorre no navegador em /setup.


## Promoção e instalação de módulos no Finance

Abra as PRs de trabalho contra `develop`, branch padrão. Após o merge, a promoção confere a PR de origem, o SHA, os checks aplicáveis e o manifesto de homologação. O robô só abre a PR de produção quando `main` é ancestral desse commit. Depois do merge compara as árvores e despacha a release de `main`. O fluxo usa o token nativo e a permissão do repositório para o GitHub Actions criar PRs. A versão publicada vem de `VERSION`.

As imagens de produção usam `ghcr.io/wkarts/argws-crm-finance`. O runtime PHP compilado possui uma imagem por arquitetura em `argws-crm-finance-runtime`. Uma alteração na receita ou no digest da base gera uma nova imagem. Para stacks existentes, confira `ARGWS_CRM_IMAGE` no arquivo `.env` antes de atualizar.

Em **Recursos**, um administrador pode instalar um ZIP com a pasta do módulo e o PHP de mesmo nome, ou um ZIP com o PHP inicial na raiz. O cabeçalho `Module Name` identifica o módulo. A instalação verifica a versão mínima declarada, e a ativação executa os hooks do fornecedor. O Docker armazena os módulos manuais em `installation_config/manual-modules/` no volume da instalação. Inclua essa pasta no backup.

### Multiempresa na stack de produção

Atualize também o `deploy/production/compose.yaml` ao adotar a imagem 4.0.9. O serviço `company-databases` usa o socket local do MySQL e a senha root já configurada para criar a conta de provisionamento. O serviço acompanha a conexão e repara as permissões da conta se necessário. Ele permanece ativo, com verificação interna de saúde e sem porta publicada. A aplicação recebe essa conta pelo volume privado. Cada empresa nova recebe um banco e um usuário próprios. Em **Empresas → Configurações globais → Banco de dados**, confira a conexão salva. Instalações com destino personalizado ou banco por prefixo mantêm sua escolha. Desmarque a integração Docker para indicar outra conexão.

**Endereço principal.** A empresa funciona pelo caminho gerado no endereço atual do CRM. Essa modalidade dispensa mudanças no DNS.

**Subdomínios.** Em **Empresas → Configurações globais → Endereços personalizados**, configure o domínio base e o padrão individual, por exemplo `{company}-{org}`. Use o wildcard do seu DNS ou configure a zona, o destino e o token da Cloudflare para o módulo publicar o registro. O hostname só passa a servir a empresa após a verificação HTTPS.

**Domínio próprio.** Cadastre o domínio da empresa no Multiempresa e aponte o DNS para o proxy da instalação. A opção de hostname personalizado da Cloudflare também utiliza os dados da zona e da origem informados no módulo.

**HTTPS.** Com CloudPanel, Nginx ou outro proxy já em uso, continue encaminhando os domínios para a porta HTTP configurada, preservando o cabeçalho Host. Em uma instalação sem proxy, depois de configurar o endereço principal e ativar Multiempresa, a configuração opcional em `deploy/https/compose.yaml` pode complementar a stack em instalações dedicadas. No Dockge com CloudPanel, use somente o Compose de produção e o seu .env. Apenas a porta de navegação é publicada. O serviço `edge` solicita certificados somente para nomes cadastrados. Para emitir um único certificado wildcard, configure o DNS-01 do Let's Encrypt no módulo. O publicador carrega o certificado renovado no proxy. O domínio e a autorização do provedor DNS pertencem à instalação.

Na stack de produção, a conexão administrativa é entregue ao módulo pelo serviço `company-databases`, que usa `MYSQL_DATABASE` e `MYSQL_ROOT_PASSWORD` da instalação. O processo web recebe apenas a conta de provisionamento. Com uma publicação HTTP em loopback, o Multiempresa reconhece o proxy HTTPS no host. Proxies em outros hosts ou containers devem constar em **Configurações globais → Diagnóstico e execução do servidor → Proxies confiáveis**.

O SMTP global usa `SMTP_ADDRESS`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD` e `MAILER_SENDER_EMAIL` do ambiente quando ainda não existe um perfil personalizado. O remetente pode ser informado como `CRM <contato@exemplo.com.br>`. Com autenticação, o envio é habilitado quando host, remetente e senha estão preenchidos. A porta 465 usa TLS implícito e as demais usam STARTTLS, ajustável com `SMTP_ENCRYPTION`. O serviço de e-mail da empresa tem prioridade. A rotação da senha pelo .env entra em vigor ao recriar o container enquanto o perfil for herdado.


No Compose de produção, as origens dos volumes são pastas literais relativas ao arquivo, por exemplo `./storage/database_data` e `./storage/uploads`. O Dockge precisa somente de `compose.yaml` e `.env`. Ao substituir manualmente o YAML em uma stack que usava outra raiz, mantenha os caminhos reais das pastas já existentes. O deployer mantém a raiz relativa personalizada ao gerar o arquivo.

**Definições → phpMyAdmin** abre outra guia no mesmo endereço do CRM. Somente administradores autenticados na instalação principal podem entrar. O phpMyAdmin pede uma conta MySQL ou MariaDB e lista as bases às quais ela tem acesso. Para incluir outros containers, informe endereços alcançáveis pela rede do serviço web em `CRM_DATABASE_ADMIN_HOSTS`, separados por vírgula, por exemplo `database,mysql-fiscal:3306`. Para um banco em outra stack, conecte o serviço web à rede Docker existente desse banco pelo próprio Compose e utilize um nome DNS exclusivo. O gerenciamento dispensa publicação das portas dos bancos ou acesso ao socket do Docker.
