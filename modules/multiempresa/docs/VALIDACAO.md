# Validação — Multiempresa 1.4.1

- Em MariaDB 11.8, a fila criou uma empresa a partir de um SQL de teste com esquema 340, aplicou a rotina de migração e verificou fisicamente o esquema 341 e os registros importados.
- A restauração externa a partir de ZIP usou a conexão cadastrada e manteve o catálogo da empresa. A restauração do backup interno recuperou os dados e conferiu a situação dos módulos ativos.
- O endpoint operacional da empresa respondeu com a aceitação da ativação antes do término do instalador de teste. Durante a execução, a aplicação respondeu a outra requisição, apresentou o andamento e recusou uma alteração concorrente na mesma empresa. Conferidos também os lotes de disponibilidade e retirada.
- O ensaio usa os processos de fila reais. A chamada às rotinas nativas do Perfex foi simulada com um executor que executa alterações reais no banco descartável. A validação completa com o núcleo do portal fica pendente.
- Verificados a atualização do seletor e o indicador de upload e de etapas em DOM de teste, a sintaxe PHP e JavaScript e a integridade do ZIP.

## Histórico de validação da 1.4.0

- Na versão em produção, uma página recém-carregada anunciou 1.3.9, apresentou a view anterior e retornou “Identificador SQL inválido” no teste de conexão.
- Em MariaDB 11.8 descartável, a versão 1.4.0 validou banco e usuário com hífen, rejeitou nomes fora do formato e mostrou o erro de autenticação quando a credencial do ensaio era inválida.
- A conexão funcionou com a versão do núcleo indisponível. O provisionamento exigiu o núcleo e concluiu todas as etapas após a publicação do núcleo de teste. O esquema criado usou o prefixo nativo.
- Verificadas a sintaxe de PHP e JavaScript, a compatibilidade das migrations e a integridade do ZIP.

## Histórico de validação da 1.3.9

- Em MariaDB descartável, reproduzidos os erros de revisão de módulos e de identificador SQL na 1.3.8. A nova versão validou a conexão antes e depois da revisão de módulos e exibiu a mensagem correspondente à autenticação inválida.
- Verificadas as sete etapas de provisionamento manual com hífen no banco e no usuário. O esquema copiado da estrutura Perfex 3.4.1 usou o prefixo nativo da instalação de teste. Um módulo de teste foi ativado pelo processo isolado e outro continuou desativado. A integração do processo com o carregador nativo foi simulada no ensaio de ativação.
- Chromium verificou os campos enviados pelo botão **Testar conexão**, os avisos e a transição para a etapa seguinte. Passaram 152 asserções de regressão, além dos ensaios específicos do assistente.
- A validação no portal e a suíte HTTP com o núcleo Perfex completo ficam pendentes.

## Histórico de validação da 1.3.8

- Chromium reproduziu o bloqueio com o padrão HTML antigo. Com o formulário atualizado e com uma cópia que simula o padrão antigo em cache, **Testar conexão** enviou `codisplan-lemos` e **Continuar** abriu a próxima etapa.
- Em MariaDB descartável, o teste do assistente conectou com hífen no banco e no usuário, inclusive com espaços externos no nome do banco. O servidor recusou traços de outro tipo e caracteres fora do formato permitido.
- Verificados o ícone de exclusão em Empresas e Organizações e a abertura da revisão de impacto ao clicar na lixeira da organização. A validação usou as views e scripts reais do módulo com as respostas do painel simuladas.
- Passaram 152 asserções de regressão. O portal de produção e a suíte nativa completa ficaram pendentes.

## Histórico de validação da 1.3.7

- MariaDB 11.8 descartável com hífen no banco e no usuário. Verificados teste de conexão do assistente, provisionamento automático, acesso e remoção do banco descartável.
- SQL externo e backup do histórico restaurados no banco cadastrado. Conferidos dados, chaves estrangeiras, anexos e recuperação após uma interrupção simulada.
- Verificados os ícones de suspensão, reativação e edição, o carregamento da lista e os campos de conexão nas duas rotas de restauração.
- 152 asserções nas suítes de regressão. A suíte nativa completa e a validação no portal ficaram pendentes.

## Histórico de validação da 1.3.6

- Reproduzida a falha da 1.3.5 com o JavaScript novo e a view anterior, sem o modal de situação. O botão Atualizar consultava a lista, mas a consulta inicial e a abertura de Editar falhavam.
- Verificadas a primeira resposta HTML das guias Empresas e Módulos, a recarga, a troca de guias, a abertura e o preenchimento do editor e a recuperação de uma consulta que excede o tempo limite.
- Em MariaDB 11.8 descartável, foram verificados lista por organização, link Abrir com vínculo válido, alternância e sessão da empresa, suspensão, reativação e restauração com a conexão salva.
- Passaram 149 asserções de regressão. A validação no portal e a suíte nativa completa do Perfex permaneceram pendentes.

## Histórico de validação da 1.3.5

- MariaDB 11.8 descartável com credencial restrita ao banco da empresa. Conferidos clientes, faturas, chaves estrangeiras, nomes das tabelas, conexão salva, suspensão e reativação.
- SQL com integridade divergente e interrupção após a troca de tabelas preservaram os dados anteriores. O backup de segurança foi restaurado em um destino vazio, com a chave de criptografia anterior.
- Verificadas as ações no menu **Mais** e a exibição dos campos de conexão no formulário de restauração.
- Passaram 149 asserções de regressão. Os testes foram locais, com um núcleo de teste. A suíte nativa completa não foi executada.

## Histórico de validação da 1.3.4

- Provisionamento direto e pelo assistente em MariaDB 11.8, em bancos separados, com prefixo `tbl` e com prefixo personalizado. Verificadas a separação dos dados e a proteção da base principal.
- Restauração local do ZIP externo de 139 tabelas nos dois padrões. Conferidos 34 clientes, 155 faturas e 152 registros de pagamento. Testado também o retorno de um backup interno sem prefixo ao padrão nativo, com preservação do banco anterior.
- Passaram 149 asserções de unidade, compatibilidade de módulos, rotas, mensagens, DNS e ACME. O fluxo de banco usou um núcleo de teste. A suíte nativa completa do Perfex não foi executada.

## Histórico de validação da 1.3.3

- Foi testada a restauração de um dump phpMyAdmin do MySQL 8.0 com esquema Perfex 341 em MariaDB 11.8. As 139 tabelas foram importadas sem prefixo e as contagens de clientes, faturas e registros de pagamentos foram conferidas.
- Foram testados SQL direto, ZIP, o envio multipart pela ação do painel, a troca para o banco restaurado e a preservação do banco e arquivos anteriores. Também foram testados destino ocupado, principal protegido, credencial fora do escopo, versão mais nova e retomada de uma movimentação de arquivos interrompida.
- Passaram 148 asserções nas suítes de unidade, módulos, rotas, mensagens, wildcard, DNS e ACME. As validações foram locais, com um núcleo de teste no fluxo de publicação.

## Histórico de validação da 1.3.2

- Conferidos em Chromium os limites da guia Configurações globais a 320, 390, 768, 1024, 1440 e 1920 px. As seções abertas e fechadas mantiveram a página sem rolagem horizontal.
- Testados a expansão por teclado, o foco em campos inválidos de seções fechadas, a busca de módulos, os testes de conexão, o modal do CloudPanel e o envio dos dois formulários. Os testes usaram as views do pacote e respostas simuladas.

## Histórico de validação da 1.3.1

- As dez guias foram renderizadas a 320, 390, 768, 1024 e 1440 px, sem rolagem horizontal da página. O teste usou Chromium e Bootstrap com as views reais do módulo, dados de exemplo e respostas simuladas.
- Testados o seletor de guias, a ordenação de empresas e organizações, as ações por empresa, o estado vazio e o fechamento com Escape no assistente e nos modais de organização e CloudPanel.
- 148 asserções passaram nas suítes existentes de unidade, módulos, rotas, mensagens, wildcard, DNS e ACME. Sintaxe PHP e JavaScript verificada.

## Histórico de validação da 1.3.0

- 20 asserções de ACME, com respostas simuladas de Let’s Encrypt e Cloudflare. O teste verifica as assinaturas JWS com OpenSSL e cobre a emissão, a renovação, a delegação CNAME, a propagação, a limpeza do TXT e a retomada.
- 5 cenários de publicação com cadeia e chaves geradas por OpenSSL. O teste simula as chamadas ao Nginx e verifica a rejeição de cadeia sem confiança, chave divergente e SAN incorreto, além da restauração do par anterior quando a recarga falhar.
- 210 verificações das suítes de regressão de aplicação, roteamento e DNS. Os testes de HTTP rodaram localmente. As chamadas à Cloudflare usaram respostas simuladas.
- Card, modal, download e link de configuração verificados pela renderização do painel. Os controles ficam restritos ao administrador global. Sintaxe PHP e JavaScript verificadas.

Nenhuma emissão foi feita na API real do Let’s Encrypt. A publicação com Nginx e systemd no CloudPanel deve ser validada na hospedagem, iniciando pelo modo Homologação conforme [ACME-CLOUDPANEL.md](ACME-CLOUDPANEL.md). A suíte nativa completa com Perfex e MariaDB não foi executada nesta versão.

## Histórico de validação da 1.2.9

Foram executadas **114 verificações de DNS, certificados e roteamento** com PHP 8.4 e catálogo SQLite descartável. Também passaram 96 asserções das suítes existentes de unidade, rotas, adaptação dos módulos e mensagens públicas. A sintaxe dos 158 arquivos PHP e do JavaScript alterado foi verificada.

| Verificação | Aprovadas |
| --- | ---: |
| Wildcard existente, TLS pendente, colisões, domínios por organização/empresa e isolamento | 28 |
| Resolução CNAME, IPv4/IPv6 e limites de acesso da sondagem HTTPS | 4 |
| Entrada HTTP local, prova, URL curta e seleção de empresa antes da autenticação | 9 |
| Regressão da integração Cloudflare com respostas controladas | 73 |

Os testes HTTP iniciaram o PHP local com um catálogo descartável e simularam a terminação TLS. Os testes de Cloudflare usaram respostas simuladas. Nenhum certificado foi emitido nem instalado em produção. A suíte completa com o núcleo Perfex e MariaDB não foi repetida nesta versão. Consulte o [guia de implantação do wildcard](WILDCARD-HTTPS.md) para a configuração do vhost e do certificado na hospedagem.

## Histórico de validação da 1.2.8

Executada em ambiente descartável com Perfex 3.4.1 licenciado, PHP 8.4.24 e MariaDB 11.8.6. Nenhuma alteração aplicada ao servidor do usuário. O módulo NFS-e não foi modificado.

| Verificação executada | Resultado |
| --- | ---: |
| Regressão nativa: módulos, wizard, identidades, organizações, DNS, logos, backups, exclusão e DOM | 798 asserções e verificações HTTP adicionais aprovadas |
| Atualização automática de módulos, falhas, recuperação e exclusão de estados | 49 asserções aprovadas |
| Primeiro acesso HTTP, ordem núcleo/módulo e execução concorrente | 3 verificações aprovadas |
| Unitária | 46 asserções aprovadas |
| Adaptador de módulos | 21 asserções aprovadas |
| Rotas | 9 asserções aprovadas |
| Respostas públicas de erro | 20 asserções aprovadas |
| Sintaxe PHP | 155 arquivos aprovados |

As 79 asserções de DOM estão incluídas na regressão nativa. DNS usa provedor simulado, sem mutações externas. Fixtures de compatibilidade de esquemas não equivalem a testar distribuições completas do Perfex 3.2.x.

Evidências desta versão: `native-1.2.8-results.txt`, `automatic-modules-1.2.8-results.txt`, `unit-1.2.8-results.txt`, `module_runtime-1.2.8-results.txt`, `routes-1.2.8-results.txt`, `tenant_error-1.2.8-results.txt` e `syntax-1.2.8-results.txt`.

## Atualizações automáticas

Testes com banco exclusivo sem prefixo e banco compartilhado com prefixo, módulos ativos, instalados desativados e somente disponíveis:

- Atualização de dois módulos com classes de migration de mesmo número, em processos separados.
- Execução somente das migrations pendentes, sem reexecutar ativação, criar outro administrador ou modificar o onboarding concluído.
- Preservação de empresa suspensa e módulo desativado; ausência de atribuição de novos módulos a outras empresas.
- Troca de arquivos na mesma versão e atualização de versão sem migration SQL artificial.
- Falha real após UPDATE e ALTER TABLE: restauração automática dos dados, DDL, versão instalada e arquivos anteriores; retomada posterior sem repetir migrations concluídas.
- Recuperação de publicação interrompida depois de o worker aplicar SQL, sem repetir a execução nem criar outro backup.
- Recuperação de worker interrompido com dados e DDL parciais antes da manutenção de núcleo.
- Lacuna de migration e downgrade recusados, preservando a versão funcional. Pacote corrigido retomado automaticamente.
- Cron nativo atualiza empresa suspensa sem alterar sua situação.
- Primeiro acesso HTTP atualiza o núcleo e depois o módulo; execução concorrente executa a migration uma única vez.

Os testes reproduzíveis estão em `tests/automatic_modules.php` e `tests/automatic_modules_http.py`. O harness HTTP exige o mesmo ambiente descartável de `tests/native_http.py`, com Perfex licenciado e MySQL/MariaDB isolado. Não executar contra dados de produção.

## Escopo e limitações

Migrations de terceiros precisam ser válidas para o Perfex. Falhas ou sequências incompletas são diagnosticadas e restauradas; não há geração de SQL para substituir migrations ausentes. A infraestrutura nativa de backups continua recusando estruturas fora do contrato genérico, como triggers ou rotinas sem adaptador próprio, antes de alterar a empresa.

A verificação de interface por DOM não equivale a aprovação visual em navegador. O Chromium não abriu neste ambiente; nenhuma nova aprovação visual é declarada. Testes HTTP, PHP e banco são reais.
