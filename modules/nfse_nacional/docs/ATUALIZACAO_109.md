# Atualização 1.0.9

Inclui todos os recursos de [1.0.8](ATUALIZACAO_108.md): Somente NFS-e, preferência de pagamento por cliente, relatórios e refinamento das telas.

## Compatibilidade nativa conferida

O cadastro de modo de pagamento do Perfex pode retornar somente verdadeiro, em vez do ID inserido. A instalação agora identifica a linha realmente criada e valida o nome do modo; nunca considera o retorno booleano como ID 1. A migração 109 repara o vínculo, se necessário, sem duplicar o cadastro nem alterar modos financeiros existentes. A verificação da gravação consulta a opção persistida, evitando o cache anterior da mesma requisição. O novo modo não fica selecionado globalmente.

O filtro opcional da fila aceita ausência e parâmetros inválidos sem causar erro de carregamento. A navegação por guias não mostra barra vertical por diferenças de um pixel.

## Conferência no portal em 25/11/2026

O modo nativo NFS-e (sem cobrança) foi criado como ID 2; Carteira e PIX/Boleto permaneceram disponíveis. A tela de cliente apresentou padrão do CRM, Carteira, NFS-e e PIX/Boleto. Não foi alterada a preferência de nenhum cliente para teste.

Em uma fatura nova não gravada, o cálculo nativo mostrou subtotal/total de R$ 238,00. Marcar Somente NFS-e selecionou apenas o modo ID 2, apresentou desconto financeiro de 100% e total de R$ 0,00, mantendo subtotal de R$ 238,00. Desmarcar restaurou PIX/Boleto, desconto zero e total R$ 238,00. O formulário foi abandonado sem salvar; não foi criada fatura, cobrança, pagamento ou NFS-e de teste.

Relatórios: o CRM exibiu o rascunho existente e o tomador salvo. O consolidado das emitidas na competência 10/2026 mostrou 18 documentos: 17 autorizados somando R$ 16.298,80 e uma cancelada de R$ 672,00. O CSV real foi baixado e conferido contra os mesmos totais. A impressão utiliza a página visível, conforme indicado na tela.

Logs: busca disponível, filtros recolhidos inicialmente e abertura pelo botão nativo. Automações: tela e filtros carregaram após correção do parâmetro opcional. A emissão do rascunho existente foi aberta para conferir o estilo compacto, sem salvar alterações. A migração foi concluída no portal.

## Testes

20 suítes JavaScript e 12 suítes PHP aprovadas (32 suítes); incluindo 18 cenários de cobrança fiscal, 13 de relatórios, cinco do cadastro nativo e três da rota de automações. A sintaxe de 641 arquivos PHP foi verificada, sem falhas. As rotinas financeiras e fiscais são simuladas fora do teste de cálculo em formulário não gravado. Não houve teste de transação real com gateway externo ou escrituração em módulo contábil externo.
