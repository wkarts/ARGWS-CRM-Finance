# Atualização 1.0.5

## Posição da coluna NFS-e

Configurações → Documentos Fiscais → NFS-e Nacional → Emissão → Listagem de faturas apresenta o seletor Posição da coluna NFS-e. O padrão para instalações sem preferência é No final da listagem. Há opções Após Fatura # e após as demais colunas nativas, incluindo campos personalizados configurados para aparecer na tabela.

O parâmetro altera a apresentação do cabeçalho e das células juntos. Os índices internos do DataTables permanecem originais, para não afetar pesquisa e ordenação financeira. Se a coluna-alvo estiver oculta no modo reduzido, os ícones ficam após a anterior visível; um alvo que não existe mais utiliza o final. O parâmetro passa a valer ao reabrir a lista. A coluna não tem sombra/traço vertical adicional.

## Continuar rascunho

Ao lado da consulta, um ícone de edição com dica Continuar rascunho da NFS-e abre o documento existente quando sua situação é Rascunho, Pronto ou Rejeitado. Esse acesso não cria outra DPS e não transmite. As permissões de edição/emissão continuam sendo verificadas na tela e nos endpoints.

A grade utiliza somente metadados leves do cliente/fatura/ambiente atuais. Notas autorizadas/canceladas com chave continuam oferecendo os atalhos do DANFSe. Um rascunho não recebe atalhos de documento oficialmente emitido.

## Voltar à origem

Ao abrir um documento pela lista de faturas, pelo cliente ou por telas de consulta do módulo, o destino de retorno é carregado junto da navegação. A URL preserva a fatura selecionada, parâmetros de filtro e a guia do cliente. Novas navegações após salvar o documento conservam esse destino. A interface financeira mantém seu próprio mecanismo de persistência da tabela; esta correção não promete preservar posição de rolagem ou dados não salvos de formulários anteriores.

O botão usa Voltar às faturas, Voltar ao cliente ou Voltar conforme a origem. Sem origem válida, utiliza a listagem de faturas com o ID selecionado. O servidor aceita somente telas de consulta permitidas na mesma origem e caminho de administração da empresa. Rejeita outra empresa, URLs externas, rotas de transmissão/exclusão, credenciais embutidas e caminhos malformados.

## Atualização e testes

A migração 105 não escreve dados; o padrão é incorporado ao ler as configurações existentes. Não modifica rascunhos, DPS, notas emitidas, alíquotas, credenciais ou automações. Instale o pacote e conclua a atualização do banco do módulo.

Os testes exercitam reordenação visual com DataTables real, campo personalizado, coluna oculta/reexibida, ordenação mantendo índices financeiros e redraw sem duplicidade. Também cobrem retorno com origem/filtros/fragmento, isolamento de empresa, validação do parâmetro e ícone de continuação. As transmissões de regressão são simuladas; não requerem emissão fiscal real.
