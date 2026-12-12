# NFS-e Nacional 1.4.5 — download único

Corrige a regressão que apresentava uma sequência de ZIPs e relatórios no Pacote mensal. A área de Documentos conserva seus painéis, abas, filtros, destinatários, botões de preparação e histórico. Não altera CSS, menus ou rotas existentes.

A tela oferece somente **Baixar pacote** e **Baixar relatório de fechamento**. Ambos cobrem a seleção completa. O ZIP contém diretamente as notas, eventos, manifesto e um fechamento consolidado, sem ZIPs de partes dentro dele. A divisão interna para e-mail continua atendendo ao limite dos anexos, sem definir o formato do download.

O relatório fica disponível após concluir a coleta. O pacote exige todas as notas preparadas. A exportação revalida proprietário, empresa, permissão, expiração, quantidade de documentos, XMLs e eventos; usa os DANFSe cifrados já preparados. Alterações no acervo ou na composição impedem um resultado parcial ou inconsistente.

O ZIP completo é montado em armazenamento temporário privado, transmitido sem carregar todo o corpo na memória e removido ao terminar. O writer mantém limite técnico de 2 GiB descompactados e 65.534 entradas; não se aplica ao download o limite de 5 MB dos anexos de e-mail. A migração 145 não modifica tabelas ou dados e permite usar as preparações existentes.

Validação: regressões de tela com seleção grande, um link de ZIP e um de PDF, zero links de partes; fila com 1.101 notas e mais de 100 MB originais, um ZIP sem documentos duplicados, um manifesto e fechamento completo; pacote XML/DANFSe acima de 5 MB sem nova renderização; download HTTP real com hashes, headers e remoção do temporário; atualização nativa e repetição sem perda de dados nos quatro modos de banco. APIs fiscais e SMTP externos não são chamados nesses testes.
