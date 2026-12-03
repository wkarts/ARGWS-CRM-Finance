# Atualização 1.0.4 — Ações NFS-e na listagem de faturas

A coluna **NFS-e** reúne os ícones de ações e substitui o botão com texto abaixo do número da fatura. Cada ação possui dica pelo atributo title e nome acessível aria-label.

A coluna é adicionada ao final da tabela nativa para preservar os índices de ordenação financeiros existentes e os campos personalizados. Ela não é ordenável nem deve entrar nas exportações nativas. No modo reduzido, as ações ficam fixadas à direita da rolagem nativa, sem duplicar contêineres ou alterar os dados da tabela. O número da fatura, badges de recorrência e ações financeiras permanecem nas células originais.

Sem documento oficial no ambiente atual, há somente o ícone de Emitir NFS-e ou Consultar NFS-e conforme as permissões e a situação da fatura. Abrir esse atendimento mantém a guia nativa com os detalhes visíveis ou abre modal com os detalhes recolhidos. Apenas essa abertura não transmite documentos.

Com documento autorizado/cancelado e chave, aparecem consultar, visualizar DANFSe, baixar DANFSe em PDF e imprimir DANFSe. O cancelamento aparece nas dicas e na área de impressão, preservando o PDF correspondente à situação salva. O endpoint PDF continua responsável pela autenticidade e disponibilidade dos dados oficiais. Rascunhos, notas de outro cliente ou ambiente e estados sem autorização não recebem atalhos de nota emitida.

A área de impressão disponibiliza o PDF existente e o controle Imprimir. Se o navegador não permitir acionamento do PDF embutido, é possível usar a impressão do próprio visualizador ou Abrir PDF. A página de impressão revalida permissão, ID, situação e chave; não prepara ou transmite documentos.

## Validação

18 suítes JavaScript aprovadas, incluindo Bootstrap real e DataTables 1.13.11 real. Foram verificadas as células e cabeçalhos, ícones sem texto visível, dicas e acessibilidade, URLs da nota correta, campos personalizados, pesquisa, ordenação e redraw. Os testes de modal, rascunho e emissão simulados permanecem aprovados.

Cinco suítes PHP de hooks, contexto, impressão, tomador e sequência aprovadas. Incluem acesso fiscal, empresa/cliente/ambiente, célula vazia quando inacessível, autorização com chave e método GET na impressão. Sequência com 215 verificações; 49 passos de continuidade executados duas vezes sem escrita. Sintaxe de 626 arquivos PHP aprovada.

## Instalação

Atualize os arquivos e conclua a atualização do banco do módulo. A migração 104 não escreve dados. Não altera notas emitidas, rascunhos, tomadores, automações, faturas, pagamentos ou certificados.

## Conferência no portal em 25/11/2026

A versão 1.0.4 foi instalada, ativada e atualizada sem pendência no cadastro de módulos. A tabela completa apresentou dez cabeçalhos e dez células por linha; no painel reduzido, seis cabeçalhos e seis células, com a coluna fiscal visível e fixada na rolagem nativa. Os ícones possuem dica e nome acessível. O número da fatura não contém mais o botão abaixo dele. O cabeçalho NFS-e apareceu com ordenação desativada.

Foram conferidas a pesquisa por cliente, a ordenação por Quantia e a atualização da listagem, sem duplicar ações. A ordem foi restaurada para faturas mais recentes primeiro e o filtro limpo. O ícone da fatura 143 abriu a guia NFS-e no painel expandido e o modal com os detalhes recolhidos; Rascunho e Emitir NFS-e continuaram disponíveis.

Na página conferida não havia documento oficial elegível para os atalhos de DANFSe. As URLs de visualização/download/impressão, o controle de acesso e a disponibilidade por situação foram validados com documentos sintéticos nos testes locais. Não houve impressão física, emissão fiscal nem alteração de faturas ou pagamentos no portal.
