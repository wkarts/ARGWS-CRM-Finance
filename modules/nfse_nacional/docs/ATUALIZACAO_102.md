# Atualização 1.0.2 — Abrir NFS-e com detalhes recolhidos

O botão **Emitir NFS-e** da listagem abre um modal quando o painel de detalhes está recolhido, inclusive se a mesma fatura já estiver selecionada e a guia NFS-e carregada. A listagem permanece expandida.

Com os detalhes visíveis e a mesma fatura selecionada, o botão conserva a abertura na guia NFS-e. Para outra fatura, abre o modal correspondente. O atendimento apenas consulta o contexto; não prepara nem transmite a DPS.

A correção considera dimensões e visibilidade do painel, incluindo ancestrais ocultos. Um contexto fiscal já carregado em um painel oculto não impede a abertura do modal. Funções nativas de alternar a tabela e selecionar a fatura permanecem intactas.

A versão usa migração 102 de continuidade, sem escrita de dados. Preserva escolhas de automação, tomadores, documentos fiscais, certificados e todas as migrações anteriores.

## Validação

A falha foi reproduzida no portal antes da alteração: painel com classe hide e display none, fatura selecionada e clique sem abertura do modal.

Foram aprovadas as 16 suítes JavaScript, incluindo 27 verificações da guia nativa e dos caminhos de modal. Os casos novos cobrem painel com display none, ancestral oculto, visibility hidden, atributo hidden, ausência de dimensões e retorno ao modo expandido. O teste de migrações aprovou 207 verificações, com 47 passos de continuidade executados duas vezes sem escrita. Sintaxe PHP dos arquivos da versão aprovada.

### Conferência real no portal em 24/11/2026

A versão 1.0.2 foi instalada e a atualização de banco concluída, sem pendência na lista de módulos. Na fatura interna 143, após carregar a guia NFS-e e recolher os detalhes, Emitir NFS-e abriu o modal da própria fatura, mantendo o painel com display none. A tecla Escape fechou o modal. O botão da fatura 142 abriu seu próprio contexto no modal, sem reutilizar os dados da 143. Após expandir os detalhes, o botão da 143 voltou à guia NFS-e ativa, com painel visível e modal fechado.

Os testes no portal apenas consultaram contextos e alternaram a interface. Não foram criadas, pagas ou alteradas faturas nem preparados ou transmitidos documentos fiscais.
