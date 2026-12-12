# NFS-e Nacional — atualização 1.4.3

Correção incremental de 12/12/2026 sobre a versão 1.4.2.

## O que foi corrigido

Na 1.4.2, **Conferir documentos** calculava a conferência e disponibilizava o relatório. A preparação automática do ZIP estava associada ao botão **Enviar pacote**. Por isso, para baixar o pacote sem enviar e-mail, ainda era necessário clicar em **Preparar pacote**.

Na **1.4.3**, ao selecionar a competência e clicar em **Conferir documentos**, a aplicação inicia automaticamente a preparação completa dos arquivos escolhidos: XMLs, DANFSe e relatório de fechamento. Funciona também sem destinatários de e-mail cadastrados e para usuários com permissão de preparação que não tenham permissão de envio.

O progresso aparece na própria tela. Ao concluir, **Baixar pacote** fica visível diretamente, sem precisar abrir a área de preparação manual. Quando houver divisão por tamanho, aparecem os downloads das respectivas partes.

## Como utilizar

1. Selecione competência, ambiente, documentos, formatos e modelo do relatório.
2. Clique em **Conferir documentos**. O pacote será preparado automaticamente usando o acervo local.
3. Acompanhe o progresso e clique em **Baixar pacote** quando os arquivos estiverem prontos.

Para e-mail, selecione os destinatários e use **Enviar pacote**. Esse botão também funciona durante a preparação: a solicitação aguarda a chamada em andamento e prossegue utilizando o pacote preparado. A conferência, por si só, não solicita envio de e-mail.

As ações **Preparar pacote** e **Refazer pacote** permanecem na seção **Preparação manual (opcional)**. A primeira reutiliza ou retoma a preparação; a segunda solicita uma nova preparação. Ao reabrir uma seleção conferida, o módulo procura a preparação correspondente e reutiliza os arquivos quando aplicável, sem refazer automaticamente um pacote já pronto.

O cron continua podendo concluir trabalhos iniciados com a tela fechada. O envio mensal automático permanece com a sequência de preparação, conferência e envio da versão 1.4.2.

## Preservação

- A preparação utiliza os XMLs e eventos já armazenados no CRM; não consulta o ADN nem inicia sincronização.
- Permanecem a composição sem corte em 1.000 documentos, divisão por tamanho e reutilização dos DANFSe já gerados.
- Mantidos o relatório, a compactação, o manifesto de integridade e o controle de envios aceitos pelo SMTP.
- Não foram alterados o parser fiscal, os dados das notas, certificados, parâmetros de sincronização ou NSU confirmado.
- A migração 143 é apenas de continuidade de versão, sem comandos de alteração de tabelas ou dados. Ao partir de versões anteriores, aplicam-se normalmente as migrações intermediárias existentes.

## Validação

A interface real foi exercitada com os seguintes cenários: conferência com relatório e sem destinatários; preparação de seleções grandes; usuário sem permissão de envio; reaproveitamento do pacote pronto; download visível; solicitação de e-mail durante uma etapa pendente; cancelamento da confirmação de e-mail; seleção vazia; falha de autorização e inicialização repetida da tela.

Foram aprovadas **130 suítes locais**, incluindo as regressões de composição, fechamento mensal automático, integridade dos ZIPs, DANFSe, sincronização e preservação do NSU. As chamadas HTTP, SMTP e banco nos ensaios usam adaptadores de teste. Esta entrega não instala a atualização nem comprova envio real no seu servidor.

Os XSDs oficiais foram novamente consultados; o resultado está em `docs/SCHEMAS_143.json`. O mecanismo IBPT por UF e as tabelas locais existentes permanecem com o comportamento anterior.

## Atualização

Substitua a pasta completa `modules/nfse_nacional` pelo conteúdo do ZIP 1.4.3, incluindo `vendor`, e execute a atualização indicada pelo Perfex. Não desinstale o módulo. Reabra a guia **Pacote mensal** e clique em **Conferir documentos** para iniciar a preparação automática.
