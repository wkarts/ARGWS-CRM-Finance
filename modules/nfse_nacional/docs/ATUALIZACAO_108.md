# Atualização 1.0.8

## Somente NFS-e e padrão do cliente

A atualização cadastra um modo offline nativo **NFS-e (sem cobrança)**, ativo somente para faturas e sem selecioná-lo como padrão global. O vínculo é guardado em uma opção nativa da empresa. A instalação é repetível: reutiliza o vínculo e não duplica o modo.

Em Clientes → NFS-e → Dados para emissão, a preferência Modo de pagamento padrão para novas faturas pode utilizar o padrão do CRM, um modo offline ativo ou um gateway nativo disponível. A escolha preenche novas faturas; editar a preferência não altera faturas existentes. APIs sem modo informado também utilizam a preferência do cliente.

Na criação/edição de fatura, a opção Somente NFS-e seleciona exclusivamente esse modo, aplica desconto financeiro de 100% após tributos, zera ajuste e total a cobrar e impede lembretes de atraso. O subtotal e os itens permanecem. Não se registra pagamento ou recebimento. PIX, boleto e outros modos não podem coexistir nessa seleção. A recorrência conserva o modo e as preferências da origem; o processamento nativo do cron só herda esse tratamento quando a origem e o cliente conferem.

A DPS recebe o subtotal integral dos serviços, sem o desconto financeiro. A validação final exige saldo zero e desconto financeiro íntegro, além do valor fiscal integral e descontos fiscais zerados. O modo não deve ser usado para uma operação com desconto fiscal real. Faturas com recebimentos ou histórico fiscal não podem ser convertidas por esta opção. Faturas comuns mantêm seu tratamento anterior.

Sem recebimento não há gatilho após pagamento: escolha emissão após criação ou emissão manual. Regras herdadas de pagamento precisam ser revistas. O desconto zera o saldo financeiro da fatura, mas não elimina o valor fiscal nem garante ausência de lançamentos em módulos contábeis externos. O módulo não chama APIs de cobrança para esse modo. A validação em produção não cria faturas, recebimentos nem cobranças para teste.

## Relatórios

O menu oferece documentos detalhados, consolidado mensal, por tomador e por situação. Filtra origem, ambiente, período por competência ou emissão/criação, situação e pesquisa. CRM, emitidas nacionais e recebidas são consultados separadamente para evitar duplicidade de valores entre acervos.

Os totais percorrem todas as páginas do filtro; a grade mostra 50 linhas por página. Autorizações, cancelamentos e pendências têm valores separados. O CSV inclui o filtro inteiro, respeita permissões e protege células de fórmulas de planilha. A impressão utiliza a página exibida. O acesso ao acervo nacional mantém isolamento por emitente/empresa/ambiente e o CRM mantém as autorizações nativas por cliente e fatura.

## Refinamento visual

Emissão, relatórios, logs, detalhe dos logs, automações, eventos e alíquotas usam a escala compacta já aplicada em Documentos, com painéis, campos, tabelas e navegação do tema Perfex. A emissão utiliza grades responsivas, ações que se acomodam em telas menores e guias com rolagem. Os logs apresentam busca e filtros recolhíveis. A fila de automação pode ser filtrada por cliente e situação e explica consultas vazias.

## Verificação

Testes offline cobrem desconto financeiro versus valor fiscal, serialização nativa, preferência por cliente, exclusão de modos online, permissões e bloqueio de conversão de faturas com histórico. Os relatórios exercitam 305 registros, consolidação, paginação, totais exatos, período e CSV. Não há transmissão fiscal real nesses testes.
