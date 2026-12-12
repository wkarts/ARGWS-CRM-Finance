# NFS-e Nacional — atualização 1.4.2

Atualização incremental de 11/12/2026, sobre a versão 1.4.1. Entrega o fluxo direto de e-mail, melhora a preparação dos arquivos locais e corrige a interpretação de identificadores de eventos históricos na sincronização.

## Envio do pacote

Na guia **Pacote mensal**, escolha a competência, o ambiente, os documentos e os formatos; confira os documentos, selecione os destinatários e clique em **Enviar pacote**. A aplicação prepara, confere, compacta e envia automaticamente. Não é necessário executar uma preparação manual antes.

As ações **Preparar pacote** e **Refazer pacote** ficam disponíveis em **Arquivos para download**, como alternativas opcionais. Preparar manualmente não autoriza o envio de e-mail.

A composição usa exclusivamente os XMLs e eventos já armazenados no CRM, inclusive o acervo anteriormente sincronizado do ambiente nacional. Os DANFSe são gerados desses XMLs locais. Essa rotina não consulta o ADN, não inicia sincronização, não reinicia lotes e não altera NSU.

O fechamento mensal automático também prepara e confere os arquivos antes de enviar. O cron nativo precisa estar ativo para executar o agendamento e continuar trabalhos com a tela fechada. A opção existente **Sincronizar antes do envio**, quando habilitada nas configurações, continua solicitando uma sincronização separada antes da composição. Para trabalhar somente com o acervo já baixado, deixe essa opção desabilitada. A atualização não muda essa preferência salva.

## Arquivos, relatório e desempenho

- Removido o corte de 1.000 documentos por ZIP no processamento de pacotes. A paginação interna não limita o total da competência.
- Os arquivos são divididos conforme o tamanho, em ZIPs de até 5 MiB, com identificação da parte e do total. Todos os documentos selecionados são processados; não há truncamento por quantidade. O limite de recebimento continua dependendo do servidor de e-mail, inclusive o acréscimo da codificação MIME.
- Cada DANFSe é gerado uma vez por preparação e armazenado temporariamente com criptografia. Retomadas e ajustes do tamanho do ZIP reutilizam esse PDF.
- A geração dos PDFs ocorre em etapas curtas, com até 20 novos PDFs por chamada e orçamento de tempo verificado entre documentos. A montagem trabalha com um orçamento de dados em memória, sem carregar toda a competência de uma vez.
- A divisão considera o tamanho efetivamente compactado. O armazenamento dos ZIPs e PDFs usa blocos cifrados menores para evitar comandos SQL excessivamente grandes.
- Cada ZIP contém o relatório de fechamento correspondente aos documentos daquela parte, os arquivos selecionados, um manifesto CSV com hashes SHA-256 e um arquivo de orientação. O relatório identifica **Documentos deste ZIP**; suas somas não representam outras partes.
- Os XMLs originais permanecem intactos. Notas canceladas e seus eventos conservam o tratamento fiscal existente. Os cálculos tributários não foram substituídos.
- Um documento individual que exceda os limites de processamento é informado como erro explícito; não é descartado silenciosamente.

O envio só começa depois de concluir a preparação. Ao perder uma resposta HTTP, a tela consulta o progresso gravado antes de continuar. Envios já confirmados pelo SMTP não são repetidos. Uma tentativa SMTP sem confirmação fica pendente de conferência, para evitar duplicação.

## Interrupção observada no pacote

O diagnóstico registra uma etapa de preparação com duração de 10,8 segundos e o início da etapa seguinte sem conclusão registrada. Não há tentativa SMTP nesse trecho: a interrupção ocorreu antes do envio.

Foram reduzidos o trabalho por chamada e as renderizações repetidas. A interface recupera o estado persistido após falhas de conexão ou respostas inválidas. O processamento também protege a resposta JSON e registra uma mensagem segura quando uma falha fatal do PHP permite executar a rotina de encerramento. Os logs fornecidos não identificam a causa exata da interrupção do processo no servidor.

## Correção da sincronização

Os novos diagnósticos mostram resposta HTTP 200 do ADN com documentos localizados, seguida de falha na conferência de um evento: **“O sequencial do evento difere do seu identificador.”**

No leiaute histórico, o sufixo do identificador do evento corresponde ao número do pedido de registro, **nPedRegEvento**. Esse número é distinto de **nSeqEvento**. O leitor anterior comparava o sufixo somente com nSeqEvento, rejeitando combinações históricas válidas.

A versão 1.4.2 usa nPedRegEvento quando esse campo existe no pedido e mantém a regra correspondente quando ele está ausente. Continua conferindo chave da NFS-e, ambiente, tipo de evento, identificadores, estrutura e valores permitidos. Divergências reais interrompem o lote inteiro, sem avanço parcial do NSU.

O diagnóstico passa a distinguir essa falha por **SYNC_EVENT_IDENTITY**, incluindo posição no lote, NSU e os números envolvidos, sem expor o XML completo ou credenciais. A mensagem informa que o ADN respondeu e que a conferência foi interrompida, evitando apresentar apenas “Falha na consulta ADN (HTTP 200)”.

O XML específico que causou a falha não consta nos diagnósticos fornecidos. A correção foi validada com eventos históricos construídos conforme a estrutura oficial; a retomada autenticada na instalação ainda precisa ocorrer após a atualização.

## Preservação e instalação

Não há limpeza do acervo, redefinição de NSU, substituição de certificados ou alteração automática dos parâmetros fiscais. O NSU só avança pelo fluxo normal da sincronização, depois de conferir e gravar integralmente o lote. A preparação e o envio de pacotes não escrevem nesse cursor.

A migração **142** acrescenta apenas a tabela auxiliar de PDFs temporários. Ao atualizar a partir de versões anteriores, as migrações intermediárias existentes seguem o mecanismo nativo do Perfex.

1. Atualize a pasta completa `modules/nfse_nacional` com o ZIP entregue, incluindo `vendor`.
2. Execute a atualização de banco indicada pelo Perfex. Não desinstale o módulo para atualizar.
3. Confira a versão **1.4.2** na instalação e mantenha o cron nativo ativo.
4. Para a sincronização interrompida, use **Retomar sincronização**; não altere o NSU.
5. Para e-mail, use **Enviar pacote**. A preparação será automática; os botões de preparação manual ficam disponíveis apenas se desejar utilizá-los.

## Validação

- **129 suítes locais aprovadas:** 100 de PHP e 29 de JavaScript.
- **1.101 XMLs compactados no mesmo ZIP**, enviados pelo fluxo direto em teste, sem corte em 1.000.
- **37 DANFSe gerados pelo motor PDF real**, exatamente uma vez cada, com retomada e composição dos arquivos verificadas.
- Fechamento mensal automático com 1.101 documentos locais concluído em teste, preparando antes de enviar, sem criar sincronização quando essa opção está desabilitada e sem alterar o NSU de referência.
- Lote de 50 itens com evento histórico validado; divergência posterior rejeitada com preservação do cursor e do acervo já confirmado.
- Verificadas recuperação de resposta HTTP perdida, proteção de resposta JSON, retomada SMTP, permissões, isolamento por empresa e integridade dos arquivos.
- Prévia do relatório PDF inspecionada visualmente.

Os ensaios de API, SMTP e persistência usam transportes/adaptadores de teste; não equivalem a envio real de e-mail, instalação em produção ou execução da migração em MySQL/MariaDB real. O gerador de DANFSe e os arquivos ZIP foram executados de fato.

## XSD e IBPT

Os pacotes XSD foram consultados novamente no Portal Nacional em **11/12/2026, às 23h07–23h08, horário de Brasília**. Os 26 XSDs comparados de produção 1.01, produção 1.02 e homologação 1.02 são idênticos aos já incluídos no módulo. O esquema histórico 1.01 de homologação foi preservado. As fontes e hashes estão em `docs/SCHEMAS_142.json`.

O mecanismo IBPT por UF, com reutilização local e renovação conforme as opções existentes, permanece ativo. Esta atualização não substitui as tabelas de cada empresa nem declara um download novo de todas as UFs.

Fontes oficiais consultadas:

- [Documentação técnica atual da NFS-e Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual).
- [Documentação de produção restrita](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita).
- [Pacote histórico XSD 1.00 de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/leiaute-e-esquemas-antigos/xsd_pl_nfse_1-00-producao.zip/view).
