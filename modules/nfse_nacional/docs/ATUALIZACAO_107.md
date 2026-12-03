# Atualização 1.0.7

## Documentos e tomador

No CRM, a identificação aparece em três linhas: tomador salvo no documento em destaque, cliente da cobrança e fatura vinculada. A extração lê o nome em draft_json, sem consultar o tomador padrão atual e sem expor o restante do snapshot. JSON antigo inválido ou nome ausente resulta em Tomador não registrado; não se substitui o tomador pelo cliente.

A busca do CRM localiza nome do tomador, cliente, número da NFS-e ou ID numérico da fatura, antes do limite de 200 registros. Mantém os filtros de permissão nativa, empresa, ambiente e situação. Os termos são escapados pelas funções do query builder, inclusive curingas.

## Componentes visuais

No CRM, Emitidas no ambiente nacional, Recebidas e Pacote mensal compartilham escala compacta de painéis, tabelas e formulários, preservando as cores, fontes e bordas do tema Perfex. CRM e consultas nacionais utilizam a mesma busca, botão Filtros, campos recolhíveis com Bootstrap e limpeza por GET. Filtros avançados já aplicados aparecem abertos. As ações das linhas usam ícones com dica e nome acessível.

Emitidas mantém o tomador em destaque. Recebidas apresenta tomador e prestador, identificados separadamente. Documentos externos não recebem cliente ou fatura artificiais. O Pacote mensal mantém seus seletores por competência, ambiente, direção e formato; não recebe uma busca de texto que mudaria o conteúdo do pacote. Controles de envio e download preservam suas validações.

A sincronização nacional tem resumo recolhível. Erros, falta de configuração e execuções pendentes mantêm os controles expostos. Seu processamento e permissões continuam iguais.

## Instalação e validação

Migração 107 sem escrita de dados ou esquema. Inclui as correções de retorno e da coluna NFS-e de 1.0.6.

Passaram 85 verificações das views nacionais/CRM, 10 da tarja IBPT, 14 da sincronização e 44 do pacote mensal. As operações fiscais, SMTP e downloads são simulados nos testes automatizados. A validação visual no portal não emite notas nem envia pacotes.

Na conferência real do portal, o rascunho 6 exibiu Miguel Santana de Souza Brito como tomador, acima do cliente Murilo e da fatura 143. A pesquisa por Miguel e a combinação situação Rascunho + Produção retornaram esse documento. O botão Filtros abriu os controles nativos e a limpeza removeu a seleção. As quatro guias foram abertas; os nomes e ícones nacionais estavam disponíveis. Nenhuma emissão, sincronização manual, envio de pacote ou alteração fiscal foi acionada.

Na lista nacional, a chave completa continua no texto e na dica; sua apresentação é de uma linha com reticências para não aumentar a altura da linha. Ações ficam agrupadas sem quebra e a tabela tem rolagem horizontal nativa quando necessário.

O acabamento final foi reinstalado e conferido: na tabela nacional, a primeira linha ficou com aproximadamente 64 px, as quatro ações ficaram na mesma linha e todos os glifos apareceram. A busca nacional por Tito retornou documentos desse tomador. A consulta No CRM permaneceu com tomador/cliente/fatura na ordem solicitada e sem margem adicional acima da tabela.
