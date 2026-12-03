# Versão 0.9.7

## Duas regras por fatura

Habilite os tipos desejados em **Configurações → NFS-e Nacional → Emissão**. As automações após criação e após pagamento integral mantêm configurações e prazos independentes.

Ao criar ou editar uma fatura, o campo de tomador passa a acompanhar dois controles:

- **NFS-e após criar a fatura**.
- **NFS-e após pagamento integral**.

Em cada controle, escolha **Usar regra do cliente/tomador**, **Habilitar para esta fatura** ou **Não emitir por esta regra**. Uma escolha por fatura não habilita um tipo desabilitado nas configurações gerais. São exigidas as permissões fiscais de transmitir e criar/editar, além da permissão nativa para a fatura.

As seleções são armazenadas nas preferências do módulo. Os campos não seguem para o INSERT/UPDATE financeiro do CRM. Trocar o cliente da fatura limpa preferências do cliente anterior. Retornar ao tomador padrão do mesmo cliente preserva as regras escolhidas.

Exemplo com dois tomadores sob o mesmo cliente responsável pela cobrança:

| Fatura/recorrência | Tomador | Após criação | Após pagamento integral |
| --- | --- | --- | --- |
| Mensalidade A | Tomador A | Não emitir por esta regra | Habilitar para esta fatura |
| Mensalidade B | Tomador B | Habilitar para esta fatura | Não emitir por esta regra |

Cada fatura possui um tomador. Para atender tomadores diferentes em cobranças recorrentes, cadastre uma recorrência por tomador. As duas regras podem alcançar a mesma fatura; a prevenção de duplicidade mantém uma única NFS-e.

Na edição, as escolhas serão consideradas nos próximos eventos financeiros, pendências ainda não transmitidas e nas novas recorrências. Editar uma fatura antiga não recria seu evento de criação nem emite retroativamente; para uma emissão imediata desse documento, use a ação manual existente.

## Herança da recorrência

Antes de agendar uma nova fatura, o módulo consulta a relação `is_recurring_from` na conexão nativa do CRM e copia o tomador e as duas regras da origem. O hook `after_recurring_invoice_created` confirma o fluxo pelo ID da nova fatura; o identificador de origem fornecido no payload não determina conexão, empresa ou tomador.

São conferidos o cliente da origem e o da nova fatura. Preferências já existentes na nova fatura são preservadas. A operação é idempotente e também cobre gerações subsequentes. O cron usa o perfil fiscal vigente do tomador selecionado e a regra de competência configurada, sem mudar o snapshot de documentos já emitidos.

Faturas recorrentes cadastradas antes desta versão devem ser revisadas uma vez para confirmar o tomador e as escolhas desejadas. A migração não inventa preferências que não foram armazenadas nas versões anteriores. Regras gerais existentes continuam herdadas por padrão.

O pagamento parcial permanece sem acionar a regra de quitação. O agendador do CRM, o administrador delegado ativo e os requisitos fiscais continuam obrigatórios. O worker revalida as escolhas e não transmite se uma regra tiver sido desabilitada na fatura. Timeout e retorno inconclusivo mantêm a consulta da DPS anterior, sem reenvio automático.

## Painel de faturas

A renderização do painel NFS-e passa a retornar HTML isolado, restaurar o conjunto de variáveis de view do CRM e limpar buffers abertos por uma falha na view fiscal. Isso evita que uma saída fiscal parcial comprometa o HTML/AJAX da tela financeira. O tratamento não substitui o JavaScript nativo de navegação das faturas.

Durante o diagnóstico no portal foi possível abrir a fatura 143 pelo endereço direto e carregar as faturas 142/143 com o módulo ativo. A falha relatada não permaneceu reproduzível em todas as tentativas; não foi obtido um erro PHP/HTTP conclusivo da instalação. A proteção foi reproduzida localmente com falha de view e buffer, mas sua confirmação na instalação de destino ainda é necessária.

## Atualização

Instale o pacote sobre a versão atual e execute **Atualizar banco de dados** do módulo no Perfex. A migração 097 adiciona apenas a coluna anulável `automation_json` às preferências de fatura. Ela verifica metadados atuais, suporta retomada e não altera tomadores anteriores, documentos, numeração ou escopo criptográfico. As migrações anteriores permanecem no pacote.

Consulte `VALIDACAO_097.md` para os resultados e limites dos testes.
