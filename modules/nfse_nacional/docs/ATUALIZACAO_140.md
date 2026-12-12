# NFS-e Nacional 1.4.0 — representação e análise da extensão

Data: 11/12/2026, horário de Brasília. Base do incremento: módulo 1.3.6. Extensão examinada: **Baixar NFSe Nota Fiscal de Serviço Eletrônica Emitidas e Recebidas**, versão **3.0.0.41**, do ZIP fornecido.

## Resultado

A versão 1.4.0 acrescenta o uso explícito de **A1 de representante ou procurador** nos fluxos existentes de emissão, eventos e distribuição nacional. O prestador continua sendo a empresa ativa; o certificado de outro titular autentica a conexão e assina os documentos novos. A autoridade para representar é verificada pelos serviços nacionais.

Também foi acrescentado **Verificar acesso ao ADN**, nas configurações. Essa consulta não importa notas, não cria uma sincronização e não altera o NSU confirmado. Informa a modalidade devolvida pelo ADN e mantém as recusas visíveis.

A alteração é incremental sobre a 1.3.6. Não há substituição da arquitetura, novo cadastro de empresas, migração de credenciais, limpeza de documentos ou redefinição de NSU.

## O que a extensão faz tecnicamente

Foram inventariados os 51 itens do arquivo, o manifesto, os scripts funcionais, as telas, as tabelas auxiliares, as bibliotecas e as fontes. A leitura dos fluxos distinguiu as operações do Portal das operações do ADN.

| Componente | Função observada | Compatibilidade com o módulo PHP |
| --- | --- | --- |
| `manifest.json`, Manifest V3 | Permissões, service worker, painel lateral e escopos de acesso | Estrutura específica do Chrome; não é carregada pelo Perfex. |
| `background.js` | Sessão do Portal, paginação, leitura de detalhes e eventos, downloads e confirmação pelo site | Regras de negócio podem ser estudadas; chamadas dependentes de HTML, cookies e CSRF não se tornam uma API pública de servidor. |
| `certificado.js` | Distribuição ADN com certificado do navegador, representação, NSU, filas e leitura dos XMLs | O contrato HTTP de distribuição é compatível; mTLS é executado pelo PHP/cURL usando o A1 já protegido no módulo. |
| `popup.js`, telas HTML | Seleção de documentos, filtros, relatórios, importação e andamento | Funcionalidades de interface portáveis por implementação nativa no CRM. |
| `offscreen.js` | Parsing de HTML fora do service worker | Infraestrutura própria da extensão; o módulo já dispõe de parsers no servidor. |
| `report-gen.js`, `report-filters.js` | Relatórios, agrupamentos e filtros | Há relatórios e filtros no módulo; novos formatos podem ser acrescentados sem substituir os existentes. |
| `config-excel.js`, `nfse-fields.js`, `danfse-fields.js` | Catálogo de campos e configuração de colunas | Possível incremento posterior para exportação configurável; não entregue como recurso novo nesta versão. |
| `danfse.js`, PDF-lib, Fontkit e fontes | DANFSe renderizado localmente | O módulo já possui gerador e fontes próprios; foram preservados. |
| JSZip e biblioteca XLSX | Pacotes e planilhas no navegador | ZIP e CSV/PDF já existem no módulo; XLSX configurável exigiria um incremento específico. |
| Tabelas NBS, IBS/CBS e municípios | Listas auxiliares locais | Não foram sobrepostas às tabelas do módulo; preservada a origem e a vigência de cada cadastro. |
| Storage, IndexedDB e File System Access | Histórico local, permissões de pasta, cache e arquivos | Equivalência funcional exige persistência do servidor, com isolamento de empresa e permissão. Não se copiam identificadores locais de pasta. |

O código novo foi escrito no módulo. Não foi incorporado um pacote de extensão, uma coleção de bibliotecas duplicadas ou uma dependência obrigatória do Chrome.

### Os dois caminhos de autenticação encontrados

**Portal Web:** o script usa requisições com `credentials: include` e a sessão já autenticada em `www.nfse.gov.br/EmissorNacional`. O token `__RequestVerificationToken` é do formulário Web. Ele não é um token de autenticação da API SEFIN/ADN. A extensão não contém um fluxo de troca de usuário/senha por credencial pública dessas APIs.

**ADN:** o script consulta `GET /contribuintes/DFe/{NSU}?lote=true&cnpjConsulta=...`, ou `cpfConsulta=...` para pessoa física. O navegador apresenta o certificado no TLS. A inscrição consultada é a representada; não se troca essa inscrição pelo titular do certificado. Esse contrato foi conferido no manual oficial [3].

A extensão não contém a implementação de emissão SEFIN. Sua ajuda interna restringe a emissão ao certificado próprio, mas a publicação oficial mais recente já contempla representação nas APIs [1, 2]. O incremento de emissão foi fundamentado nessa documentação e no fluxo existente do módulo.

## Matriz dos recursos e destino da análise

| Recurso | Situação nesta entrega |
| --- | --- |
| Emissão usando A1 de procurador ou representante | **Implementado**, com seleção explícita por empresa e verificação remota da autorização. |
| Assinatura de DPS com e-CPF/e-CNPJ do representante | **Implementado**; o grupo do prestador continua identificando a empresa representada. |
| Consultas ADN da empresa representada | **Implementado** nos fluxos existentes; usa `cnpjConsulta` ou `cpfConsulta` conforme o cadastro. |
| Cancelamento e demais eventos já oferecidos pelo módulo | Passam pelo resolvedor de certificado com representação. Mantidos os autores, permissões e motivos previstos para cada evento. |
| Verificar acesso sem modificar acervo ou cursor | **Implementado** como consulta explícita nas configurações. |
| Mostrar modalidade de consulta informada pelo ADN | **Implementado**: inscrição do certificado, mesma raiz de CNPJ ou procuração. |
| Diagnóstico de procuração/assinatura recusada | **Incrementado** com orientação para E2245/E0718, mantendo os códigos e resultados originais. |
| Produção e homologação | A mesma escolha de atuação vale para ambos. Ambiente e leiaute continuam independentes. |
| Fila, retomada, cron, pausa e controle por NSU | Já existentes e preservados; não foram substituídos pelo estado local da extensão. |
| Download de XML, DANFSe e pacote mensal | Já existentes; passam a utilizar a nova resolução de certificado quando a operação exige acesso remoto. |
| Classificação de emitidas/recebidas e eventos | Já existente no acervo; mantidas as validações de vínculo com a empresa e os XMLs originais. |
| Relatórios, pesquisa, filtros e exportação | Já existentes. A exportação CSV/PDF não é apresentada como equivalente completo ao configurador XLSX da extensão. |
| Catálogo e seleção de colunas para Excel | Compatível como próximo incremento, sem modificar a grade operacional. **Não implementado nesta versão.** |
| Sincronização de várias empresas por uma única seleção | Possível mediante orquestração das permissões e filas existentes. A 1.4.0 atua na empresa selecionada; **não acrescenta uma fila global nem distribui o A1 automaticamente**. |
| Importação manual de XMLs locais da extensão | Portável mediante o mesmo validador e armazenamento transacional; **não acrescentada nesta versão**. |
| Relatórios de eventos por sua própria data e comparação de acervos | Possíveis incrementos de consulta, sem alterar o cursor. **Não acrescentados nesta versão.** |
| Confirmação em massa de recebidas pelo Portal | Não copiada. Os eventos existentes continuam exigindo a ação e a permissão correspondentes. |
| Troca manual/importação de NSU da extensão | Não incorporada. Um valor de outro histórico não substitui o cursor confirmado do módulo. |
| Login por senha nas APIs nacionais | Não foi encontrado um fluxo público documentado e compatível nas fontes examinadas. O cadastro legado permanece protegido e indisponível para essas chamadas. |
| A3/token/cartão conectado ao computador | Depende de integração local específica. **Não suportado pelo servidor PHP nesta entrega.** |
| Utilização automática da sessão do Chrome pelo servidor | Não incorporada. Exigiria um conector de navegador separado e um ciclo de sessão próprio. |

## Representação: identidade e autorização

A documentação oficial informa suporte às APIs de emissão e distribuição com representação por procuração e por vínculos cadastrais [1]. A FAQ esclarece o uso do certificado de terceiro tanto na conexão quanto na assinatura, inclusive em produção restrita [2].

No módulo, o modo próprio permanece como padrão para instalações novas e atualizações. No modo representante, a instância do certificado é vinculada em memória a um único emitente; não pode ser reaproveitada para outro CPF/CNPJ. A identidade real do certificado e sua chave privada não são alteradas. Validade, senha, correspondência entre chave/certificado e requisitos criptográficos continuam sendo conferidos.

A empresa ativa continua sendo validada pelo contexto do CRM. As credenciais de um provedor devem estar autorizadas para esse contexto. Não é feita busca de A1 em outra empresa nem ampliação das permissões do Multiempresa. Para usar um único A1 em diferentes representadas, cada empresa precisa ter sua configuração e seu acesso autorizado; a atualização não faz essa associação em massa.

Os poderes devem existir na Receita Federal para o titular escolhido. A FAQ orienta conceder a autorização no Portal de Serviços, selecionar o serviço de NFS-e e definir sua vigência [2]. O módulo não concede, prorroga ou revoga procurações.

### O que o teste de acesso comprova

O botão usa a configuração salva e faz uma consulta ao ADN a partir do NSU confirmado. Uma resposta de lote ou de ausência fiscal explícita é apresentada conforme o retorno. Quando disponível, `TipoConsulta` é exibido sem inferência. Não se usa um erro de procuração como indicação de acesso autorizado.

Esse teste não transmite DPS, não testa poderes de emissão e não certifica que todo documento do histórico será importável. Emissão e eventos passam pelas próprias validações do serviço nacional. Limites de consulta, falhas de transporte e respostas inválidas continuam sendo falhas ou resultados inconclusivos.

## Preservação das notas e do NSU

A lógica de sincronização continua preparando e validando o lote integral antes de confirmar sua gravação. Recusa de procuração, XML inválido ou falha de persistência não autoriza salto de NSU. Notas anteriores e XMLs armazenados são preservados.

A correção da 1.3.6 para chaves alfanuméricas permitidas pelo XSD 1.02 está incluída. O novo modo não altera as regras da chave de acesso, os números de DPS ou a política de reenvio. Uma rejeição de emissão não provoca retransmissões automáticas até aceitar.

As migrações 137–140 são etapas sequenciais sem SQL e sem gravação de opções, necessárias à atualização do Perfex até 1.4.0. Os testes executam essas etapas com sentinelas que recusam qualquer escrita.

## Instalação e uso

1. Atualize a pasta `modules/nfse_nacional` com o conteúdo do ZIP 1.4.0 e execute a atualização do módulo no CRM. Não desinstale o módulo nem reinicie o histórico de sincronização.
2. Na empresa desejada, mantenha o emitente real na guia **Emitente**.
3. Em **Autenticação API**, mantenha **Certificado digital A1** e selecione **Representante ou procurador** em **Atuação do certificado**.
4. Cadastre o A1 do representante e a senha na seção existente de certificado; salve. Se a empresa já tiver um provedor autorizado que disponibilize esse A1, a resolução existente pode ser usada.
5. Clique em **Verificar acesso ao ADN**. Consulte os logs se houver recusa. A modalidade apresentada é a devolvida pelo serviço.
6. Para buscar as notas, utilize **Retomar sincronização** no fluxo habitual. Para emitir, prepare e transmita a nota como antes.

Para continuar com A1 próprio, mantenha a opção padrão. A escolha de atuação não exige mudar ambiente, leiaute ou dados fiscais da empresa.

## XSDs e IBPT

Foram consultadas novamente as publicações oficiais e comparados os arquivos incluídos, byte a byte:

| Ambiente / leiaute | Publicação conferida | Resultado |
| --- | --- | --- |
| Produção / 1.01 | `esquemas-xsd-v1.01-20260209.zip` | Os 6 XSDs utilizados e incluídos correspondem ao pacote oficial. |
| Produção / 1.02 | `esquemas-xsd-v1.02-20261208.zip` | Os 10 XSDs incluídos correspondem ao pacote oficial. |
| Homologação / 1.02 | `esquemas-xsd-producao-restrita-20261208.zip` | Os 10 XSDs incluídos correspondem ao pacote oficial. |
| Homologação / 1.01 | Histórico local de 20/10/2026 | Preservado; a página atual não oferece pacote 1.01 para atualização. |

Os arquivos já estavam atualizados na base 1.3.6 e foram mantidos no pacote. O verificador automático continua preservando a combinação ambiente/leiaute. A regra interna já existente de novas emissões 1.02 a partir de 01/01/2027 não foi modificada por esta entrega.

O IBPT mantém download por UF do emitente, cache durante a vigência e renovação no uso conforme as opções salvas. A 1.4.0 não instala tabelas estáticas da extensão nem substitui as tabelas das empresas. Não se declara uma versão IBPT única para todas as UFs.

## Validação

**Resultado da rodada: 123 suítes locais aprovadas (95 PHP e 28 JavaScript), sem falhas.**

Os resultados completos constam em `docs/VALIDACAO_140.json` no pacote. Foram verificados, entre outros:

- Modo próprio preservado por padrão, enum inválido recusado e alteração de modo pelo formulário existente.
- A1 sintético e-CPF e e-CNPJ, inclusive mesma raiz de CNPJ, nos dois ambientes.
- Emissão com representante nas quatro combinações de ambiente/leiaute; identidade do prestador preservada, assinatura verificável e DPS válida nos XSDs respectivos.
- Assinatura de evento conservando o autor representado.
- E0718 mantendo a rejeição e a DPS assinada, sem autorização fictícia ou reenvio automático.
- Consultas CNPJ/CPF com inscrição representada; modalidade recebida do ADN; E2245 e HTTP 429 sem sucesso indevido.
- Consulta de acesso sem escrita no acervo/estado; falha de gravação com rollback e retomada; recusa posterior conservando nota existente e NSU confirmado.
- Permissões, isolamento de contexto e proteção dos segredos; formulário, CSRF e bloqueio de duplo clique.
- Sequência das migrações e preservação de todos os controles anteriores das guias organizadas.

O ambiente de testes usa PHP 8.4.27, certificados sintéticos, transportes simulados e DOM JavaScript. A conexão TLS real com certificado ICP-Brasil, o aceite nacional da procuração e a transmissão real dependem da instalação configurada. A matriz SQL externa, concorrência em MySQL e ponte com o código real do Multiempresa não foram executadas nesta rodada. Não se afirma homologação real nem teste visual no tema do portal do usuário.

## Fontes

[1] [Portal Nacional — representação e alternância de perfis, publicação de 31/10/2026](https://www.gov.br/nfse/pt-br/noticias/nova-funcionalidade-possibilita-representacao-e-alternancia-de-perfis-na-nfs-e).

[2] [FAQ oficial — itens 17.7 e 28, certificado de terceiros, procuração e canais de acesso](https://www.gov.br/nfse/pt-br/perguntas-frequentes/teste-do-perguntas).

[3] [Manual dos contribuintes — API ADN v1.1, 03/11/2026](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/manual-contribuintes-api-adn-snnfse-v1-1-20261103.pdf).

[4] [Documentação técnica de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/documentacao-atual) e [produção restrita](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita).

A análise da extensão se baseia no código do ZIP fornecido, especialmente `background.js`, `certificado.js`, `popup.js`, `manifest.json` e os componentes identificados acima. Os arquivos proprietários e as bibliotecas da extensão não integram a atualização.
