# NFS-e Nacional 1.4.5 — download único

Corrige a regressão que apresentava uma sequência de ZIPs e relatórios no Pacote mensal. A área de Documentos conserva seus painéis, abas, filtros, destinatários, botões de preparação e histórico. Não altera CSS, menus ou rotas existentes.

A tela oferece somente **Baixar pacote** e **Baixar relatório de fechamento**. Ambos cobrem a seleção completa. O ZIP contém diretamente as notas, eventos, manifesto e um fechamento consolidado, sem ZIPs de partes dentro dele. A divisão interna para e-mail continua atendendo ao limite dos anexos, sem definir o formato do download.

O relatório fica disponível após concluir a coleta. O pacote exige todas as notas preparadas. A exportação revalida proprietário, empresa, permissão, expiração, quantidade de documentos, XMLs e eventos; usa os DANFSe cifrados já preparados. Alterações no acervo ou na composição impedem um resultado parcial ou inconsistente.

O ZIP completo é montado em armazenamento temporário privado, transmitido sem carregar todo o corpo na memória e removido ao terminar. O writer mantém limite técnico de 2 GiB descompactados e 65.534 entradas; não se aplica ao download o limite de 5 MB dos anexos de e-mail. A migração 145 não modifica tabelas ou dados e permite usar as preparações existentes.

Validação: regressões de tela com seleção grande, um link de ZIP e um de PDF, zero links de partes; fila com 1.101 notas e mais de 100 MB originais, um ZIP sem documentos duplicados, um manifesto e fechamento completo; pacote XML/DANFSe acima de 5 MB sem nova renderização; download HTTP real com hashes, headers e remoção do temporário; atualização nativa e repetição sem perda de dados nos quatro modos de banco. APIs fiscais e SMTP externos não são chamados nesses testes.

## Módulo de origem — NFS-e Nacional 1.4.5 — correção do bloqueio no primeiro lote

## Causa identificada

O diagnóstico enviado em 12/12/2026 registra cinco consultas com a mesma falha. O ADN devolveu HTTP 200, `DOCUMENTOS_LOCALIZADOS` e um lote de 50 itens. A conferência local parou sempre no item 17, antes da gravação do lote.

| Campo recebido | Valor |
|---|---|
| NSU do documento | 17 |
| Tipo de evento | 105102 — cancelamento por substituição |
| `nSeqEvento` | 0 |
| `nPedRegEvento` | 0 |
| Final do identificador `EVT` | 001 |
| Código registrado | `SYNC_EVENT_IDENTITY` |

A 1.4.4 já aceitava cancelamento histórico com sequência zero e pedido 1. Este novo caso tem **ambos os números iguais a zero**. A conferência continuava recusando o evento, e uma nova consulta recebia novamente o mesmo lote. Isso explica a mensagem de espera com zero documentos processados, embora existam documentos no ambiente nacional.

O diagnóstico contém o rótulo de versão 1.4.5; o usuário esclareceu que a instalação usada é a 1.4.4. Esta entrega parte do código completo da 1.4.4 anteriormente entregue, identificado pelo SHA-256 `f7fc2449445c2566d53bb66becc0e60fd3ba9a94e42c13b40ea2478d2f78d5b5`.

## Correção aplicada

A mudança de comportamento está concentrada no leitor `FiscalEvent.php`:

- Reconhece a combinação histórica recebida: tipo 105102, sequência zero, pedido explícito zero e ocorrência registrada `001` no identificador EVT.
- Conserva os números zero e o XML original. Não reescreve o documento para transformar zero em um.
- Confere a chave e o tipo do pedido PRE; admite o identificador sem sufixo ou com sufixo correspondente ao pedido histórico `000` ou ao evento registrado `001`.
- Continua exigindo correspondência de chave, ambiente, tipo, grupos obrigatórios, namespace, datas e estrutura do evento registrado. Campos ausentes, duplicados e identidades divergentes continuam recusados.
- A exceção para pedido zero fica restrita ao evento de substituição 105102. A solução anterior para sequência zero/pedido 1 permanece preservada.
- A consulta individual correlaciona esse evento à ocorrência registrada 1, preservando os valores originais retornados pelo leitor.

Trata-se de compatibilidade na **leitura de documentos recebidos**, não de alteração das regras de geração de novos XMLs. Os esquemas oficiais históricos documentam a numeração e a composição de EVT/PRE; a exceção de números zero acima decorre do retorno efetivamente registrado no diagnóstico. Não foi apresentada como regra para novas emissões.

Referência oficial consultada: [pacote histórico de esquemas XSD do Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/leiaute-e-esquemas-antigos/xsd_pl_nfse_1-00-producao.zip/view).

## Preservação do acervo e das correções anteriores

Nenhuma nota ou evento é pulado. O lote inteiro continua sendo conferido e gravado antes da confirmação do próximo NSU. Se outro item for inválido ou ocorrer falha na gravação, a transação é revertida e o NSU confirmado permanece intacto.

A migração 145 é de continuidade e não executa SQL. Não reinicia a sincronização, não altera configurações e não exclui documentos. A autenticação, as filas, o envio de e-mails, as telas e a composição dos pacotes continuam com o código da 1.4.4.

Permanecem a preparação automática dos pacotes, a preparação/refação manual opcional e o uso do acervo local para XML, DANFSe e relatório. O pacote mensal não volta a consultar o ADN por causa desta correção.

## Validação

**132 suítes locais aprovadas: 102 PHP e 30 JavaScript.**

A nova regressão executa **84 verificações específicas**, nos ambientes de produção e homologação, com dados sintéticos que reproduzem os campos numéricos do diagnóstico. O XML fiscal original da empresa não foi incluído no diagnóstico sanitizado.

- Antes da correção, a reprodução falhou com a mesma mensagem de identidade do evento.
- Depois da correção, um lote de 50 itens, com o evento no NSU 17, grava 49 notas e um evento antes de confirmar NSU 50.
- Um erro posterior no item 50 impede a gravação parcial e mantém o NSU anterior.
- Uma falha de banco durante a persistência reverte o lote, sem perder notas ou aplicar cancelamento parcial.
- A retomada conclui o lote; a reapresentação do evento não o duplica.
- O XML e o hash do evento permanecem idênticos aos recebidos.
- O DANFSe e o ZIP contendo XML, evento, DANFSe e relatório continuam sendo gerados.
- A regressão anterior do NSU 24440 permanece aprovada, com suas **78 verificações**.
- As demais suítes incluem autenticação, isolamento, emissão, sincronização, pacotes locais, preparação automática e envio mensal.

As consultas fiscais e o banco foram exercitados por adaptadores de teste; as classes de processamento, persistência, criptografia, PDF e ZIP são as reais do módulo. Não houve instalação no servidor do usuário, consulta autenticada real ao ADN, envio SMTP real ou validação contra um banco MySQL de produção nesta execução.

## Instalação e retomada

1. No Finance, use a [distribuição integrada 4.2.8](ATUALIZACAO_146.md) para manter também os downloads consolidados.
2. Execute a atualização do módulo no CRM, se solicitada. Não desinstale o módulo.
3. Na empresa afetada, abra **Documentos → Emitidas no ambiente nacional** e clique em **Retomar sincronização**.
4. Mantenha o NSU atual. Não avance manualmente para 18 ou 50: o lote precisa incluir o evento 17.

A primeira consulta após a atualização processará novamente o lote preservado. A continuação usa a rotina existente da tela e do cron.

Os XSDs foram novamente conferidos no Portal Nacional; o resultado consta em `docs/SCHEMAS_145.json`. Esta alteração não muda as tabelas IBPT nem suas regras de obtenção por UF.
