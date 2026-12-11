# NFS-e Nacional — 1.3.3

Corrigido o espaço entre o campo e a lista aberta nos comboboxes Serviço e NBS, no cartão Serviço padrão das configurações.

O botão usa flex em bloco para não deixar folga de linha de base. O menu externo fica sem margem, ancorado à borda inferior do campo. Quando o componente abre para cima por falta de espaço, a lista fica ancorada à borda superior. A regra não altera a lista interna, sua rolagem ou os textos de ajuda.

Preservados os controles, valores, pesquisa, seleção, altura de 32 px, NBS acima da descrição e demais cartões. Não houve alteração de código funcional PHP/JavaScript, regras fiscais, IBPT, XSDs ou transmissão. A migração 133 não altera o banco de dados.

## Verificação

- Teste com jQuery, Bootstrap 3 e Bootstrap Select 1.13.18 reais no JSDOM: abertura e fechamento dos dois combos, margens do menu zeradas e ancoragem nos dois sentidos.
- Pesquisa NBS, seleção e valor enviado pelo formulário preservados.
- Teste de organização e salvamento das configurações preservando os 57/59 controles dos dois cenários.
- Verificação local de DOM e estilos calculados; não representa inspeção visual ou instalação no CRM.

Atualize a pasta completa `modules/nfse_nacional` pelo conteúdo do ZIP e execute a atualização do módulo. Recarregue a página com Ctrl+F5 para carregar o CSS atualizado.
