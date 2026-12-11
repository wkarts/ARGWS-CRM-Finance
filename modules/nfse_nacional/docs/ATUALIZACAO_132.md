# NFS-e Nacional — 1.3.2

Corrigida a linha acima dos comboboxes de Serviço e NBS e o desalinhamento com os outros campos.

A caixa externa criada pelo Bootstrap Select recebia indevidamente o estilo de campo: 5 px de espaçamento superior e 8 px nas laterais. O CSS agora exclui essa caixa da regra genérica, remove sua borda e sombra e aplica a altura de 32 px somente ao botão visível. O espaço da seta do combobox permanece reservado.

NBS continua em largura total, acima da descrição. Os demais cartões, campos, valores, pesquisa e seleção permanecem preservados. Não houve alteração de regras fiscais, IBPT, XSDs ou transmissão. A migração 132 não modifica o banco.

## Verificação

- Defeito reproduzido com o CSS da 1.3.1 e Bootstrap Select 1.13.18 inicializado.
- CSS corrigido: caixa externa com padding zero, borda zero e sem sombra; botões com altura de 32 px, igual ao código municipal.
- Pesquisa no NBS, seleção e envio do valor pelo formulário conferidos.
- Teste de organização/salvamento das configurações aprovado, preservando os 57/59 controles dos dois cenários.
- Verificação em DOM com jQuery, Bootstrap e Bootstrap Select reais, sem inspeção visual ou instalação no CRM.

O teste `tests/settings_combobox_ui_test.js` utiliza jsdom, jquery, bootstrap 3 e bootstrap-select 1.13.18 no ambiente Node de testes. Não acrescenta dependências à instalação do CRM.

Atualize a pasta completa `modules/nfse_nacional` pelo conteúdo do ZIP e execute a atualização do módulo. Depois recarregue a página com Ctrl+F5 para carregar o CSS novo.
