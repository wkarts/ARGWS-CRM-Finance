# NFS-e Nacional 1.4.1 — sincronização e pacotes grandes

Atualização incremental sobre a 1.4.0. Preserva emissão, certificados próprios e de representantes/procuradores, ambientes, leiautes, XMLs arquivados e os recursos existentes de autenticação.

## Diagnóstico e correções

| Ponto | Constatação | Correção |
|---|---|---|
| `SYNC_NOTE_STATUS` | O diagnóstico registra falhas repetidas no NSU **20766**, item **16 de 50**, após resposta HTTP 200 do ADN. O leitor admitia apenas `100`, `102`, `103` e `107`. | Inclusão da situação histórica **101 — NFS-e de Substituição Gerada** na leitura. O XML original é preservado; 101 não é interpretado como cancelamento. |
| Diagnóstico incompleto | O arquivo enviado identifica o campo `cStat`, mas não contém o valor rejeitado nem o XML original. | As próximas falhas registram o código de três dígitos, ou `missing`/`invalid`, além de NSU, posição e hash já existentes. Não é registrado o conteúdo fiscal integral. |
| Lentidão em grandes sincronizações | A tela solicitava um lote por chamada e esperava dez segundos; o trabalhador também inseria uma espera local entre lotes. | Até cinco lotes sequenciais por chamada da tela e até dez por execução do cron, com orçamento de vinte segundos entre lotes. Continuidade da tela após 500 ms quando há trabalho pendente. |
| Verificação de acesso ao ADN | O módulo lançava erro local 409 quando ainda vigorava `next_sync_at`, antes de consultar a API. | O A1 é validado localmente e a tela informa **aguardando**, com o horário de liberação em Brasília. Essa espera não é apresentada como autenticação realizada nem como recusa do certificado. Após o intervalo, o botão executa a consulta real. |
| Pacotes grandes | A geração única limitava a competência a 1.000 notas e 100 MB descompactados, mantendo download e envio numa requisição longa. | Preparação persistida em etapas e ZIPs independentes de até **5 MB**, sem aquele limite global por competência. |
| E-mails grandes | Um anexo único podia ultrapassar o limite do servidor ou deixar uma tentativa sem confirmação. | Um e-mail por parte, com número da parte no assunto e histórico individual. Retomadas consultam o histórico antes de tentar enviar. Resultado SMTP inconclusivo interrompe os próximos envios. |

A lacuna do código 101 foi confirmada no XSD histórico oficial. Como o diagnóstico enviado não expõe o valor de `cStat` do NSU 20766, o teste reproduz essa incompatibilidade concreta; a atualização não presume que qualquer código desconhecido seja válido. Se houver outro valor, o novo diagnóstico permitirá identificá-lo sem pular a nota.

## Preservação das notas e do NSU

- A migração 141 cria somente quatro tabelas auxiliares para trabalhos, itens, partes e blocos cifrados dos pacotes. Não limpa nem reescreve tabelas de documentos, eventos ou sincronização.
- A sincronização mantém a validação integral do lote e a transação de gravação. O NSU avança normalmente somente depois de todos os documentos do lote serem conferidos e gravados.
- Status desconhecido, XML inválido ou falha de gravação não provocam descarte de nota nem avanço artificial do cursor.
- Preparar, baixar ou enviar um pacote não modifica o NSU nem o acervo fiscal.
- Os intervalos do ADN, respostas 429 e esperas após falhas continuam sendo respeitados. O ganho de velocidade vem da redução das esperas locais, sem consultas paralelas ao mesmo cursor.

## Como usar os pacotes

1. Em **Documentos → Pacote mensal**, selecione competência, ambiente, direção, arquivos e tipo de relatório.
2. Use **Preparar / retomar pacote**. A tela mostra as notas conferidas, as preparadas e as partes disponíveis.
3. Baixe cada parte pelos links exibidos. O navegador recebe um ZIP por vez, sem carregar um arquivo gigante inteiro em um Blob JavaScript.
4. Para enviar, selecione os destinatários cadastrados e confirme **Enviar partes**. O envio prossegue por partes; as já aceitas não são repetidas.
5. Se novas notas forem sincronizadas depois da preparação, use **Preparar novo pacote** para conferir uma nova composição.

Cada parte inclui os XMLs/PDFs selecionados, os eventos de cancelamento confirmados quando existentes, o manifesto e o relatório de fechamento. **Os totais do relatório correspondem aos documentos daquela parte.** A seleção é deduplicada pela chave de acesso, inclusive entre CRM e ADN. O relatório independente continua disponível para seleções pequenas.

Os arquivos temporários ficam cifrados e restritos à empresa e ao usuário responsável. As gravações do conteúdo são divididas em blocos de 512 KiB antes da cifragem para evitar grandes pacotes SQL. O conjunto só fica disponível após concluir a preparação; downloads verificam a integridade e os documentos de origem.

A preparação e o envio podem continuar pelo cron nativo, na empresa selecionada pelo contexto do CRM, desde que o responsável permaneça autorizado. O fechamento mensal automático encaminha grandes seleções e anexos excessivos para a mesma preparação em partes. Revogar a delegação impede novas partes automáticas.

Os temporários expiram em sete dias. A limpeza remove somente as preparações e conserva as notas e o histórico de envio. O tamanho final de mensagem aceito depende do SMTP e do destinatário; o limite de 5 MB refere-se ao ZIP, antes da codificação do e-mail. Uma nota isolada que ultrapasse esse limite não é descartada: a preparação informa o impedimento e permite optar por XML ou pelo download individual.

## Atualização

1. Instale o ZIP **como atualização do módulo**, sem desinstalá-lo, e execute a atualização nativa no CRM para aplicar a migração 141.
2. Na empresa afetada, abra Documentos e use **Retomar sincronização**. Não zere nem altere o NSU.
3. Para os arquivos grandes, prepare um pacote pela nova rotina. Trabalhos e envios anteriores continuam preservados.
4. Mantenha o cron nativo ativo para processamento com a tela fechada. A frequência dele influencia a velocidade em segundo plano.

O ZIP contém o módulo completo. Não foi realizada instalação remota no seu servidor.

## Validação

- **126 suítes locais aprovadas:** 97 PHP e 29 JavaScript, incluindo regressões de emissão, representação, leiautes, interface, relatórios e sincronização.
- Lote de 50 documentos com uma NFS-e histórica 1.00/cStat 101 no item 16: gravação completa, XML preservado e DANFSe gerado.
- Código desconhecido: erro diagnosticado, sem perda das notas anteriores ou avanço do NSU.
- **1.101 notas e 123.031.221 bytes de XML original**, preparados em oito ZIPs; hashes e ausência de duplicidades conferidos em todos os documentos.
- Testes de divisão pelo tamanho compactado com PDF, blocos ausentes, falha de gravação, permissões, troca de empresa, expiração, cron e revogação de delegação.
- Envio por partes, aceitação parcial, retomada após confirmação SMTP e bloqueio de tentativas inconclusivas. SMTP e respostas de API foram substituídos por componentes de teste; nenhum e-mail ou documento fiscal foi transmitido externamente.
- Verificação sintática dos 719 arquivos PHP, sem erros.

Os testes de persistência usam um adaptador transacional de teste. A conexão real com o ADN, o SMTP e a migração no MySQL/MariaDB da instalação precisam ser conferidos após aplicar o pacote. Não se declara sucesso de sincronização em produção sem essa execução.

## XSDs e IBPT

Os pacotes oficiais foram consultados novamente nesta preparação. Os XSDs incluídos são idênticos aos oficiais obtidos: produção 1.01 de 09/02/2026 e leiaute 1.02 de 08/12/2026 para produção e homologação. A homologação 1.01 permanece histórica. A leitura de cStat 101 não altera os schemas usados na emissão de novas DPS.

O IBPT mantém obtenção por UF, reaproveitamento durante a vigência e renovação no uso conforme a configuração salva. Não foi substituída a tabela de nenhuma empresa nem incluída uma tabela única apresentada como vigente para todas as UFs.

Referências verificadas:

- [Documentação atual — Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual)
- [Produção restrita — Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita)
- [XSD histórico 1.00 — Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/leiaute-e-esquemas-antigos/xsd_pl_nfse_1-00-producao.zip/view). SHA-256 do ZIP consultado: `760af989fc200f3a02b616596f1c9ce25a4af95cab7e90d881a820013c582495`.
