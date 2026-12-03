# Atualização 1.0.6

O portal carrega Font Awesome 6. O nome legado `fa-pencil-square-o` não possui glifo nesse pacote e deixava o botão de continuar rascunho vazio. O botão utiliza agora `fa-pen-to-square`, mantendo a dica e o acesso ao documento existente.

A correção preserva os botões de consulta/emissão, visualização, download e impressão, as permissões e o retorno contextual da versão 1.0.5. A migração 106 não escreve dados nem configurações. Nenhuma nota é emitida para validar a interface.

## Validação em 25/11/2026

A versão 1.0.5 foi instalada e sua migração concluída no portal. A preferência de apresentação foi salva em Após Fatura # e persistiu ao reabrir as configurações. A listagem apresentou Fatura #, NFS-e, Quantia e as demais colunas, sem sombra divisória. Ordenar por Quantia manteve os valores financeiros corretos; a ordenação original foi restaurada.

O ícone de continuação abriu o rascunho existente 6, da fatura 143. O retorno às faturas preservou #143. Ao abrir pelo cliente, o botão voltou ao cliente 36 e à guia Faturas e NFS-e. Não houve criação, transmissão, pagamento ou exclusão de documentos nesses testes.

A validação automatizada da versão 1.0.5 passou em 19 suítes JavaScript, oito suítes PHP selecionadas e sintaxe de 629 arquivos PHP. Os testes de interface utilizam DataTables e Bootstrap reais; chamadas fiscais são simuladas. Esta correção de ícone repete os testes diretamente afetados.

A versão 1.0.6 foi instalada no portal e a atualização do módulo concluída. O glifo de continuar rascunho apareceu na coluna NFS-e; não houve ícones visíveis sem glifo na listagem. As definições carregadas de consultar/emitir (`fa-file-text`), visualizar (`fa-eye`), baixar (`fa-download`), imprimir (`fa-print`) e editar rascunho (`fa-pen-to-square`) foram conferidas na folha de ícones do portal. As ações de visualização/download/impressão de nota autorizada não foram executadas nesta conferência, pois não foi emitida nota de teste.

Com a fatura 143 pré-selecionada e o detalhe recolhido, a consulta abriu o modal e carregou o rascunho 6, as guias e as ações. O acesso direto de continuidade abriu esse rascunho e o botão Voltar às faturas retornou a invoices#143. A posição Após Fatura # e a ausência de sombra divisória permaneceram.

Após a correção, passaram novamente 21 verificações com DataTables real, 108 verificações de integração/hook e 223 de sequência de migrações, incluindo 51 migrações sem escrita executadas duas vezes.
