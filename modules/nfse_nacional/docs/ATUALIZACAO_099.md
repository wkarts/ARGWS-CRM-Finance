# Atualização 0.9.9 — Faturas com preview financeiro nativo

## Comportamento

A tela de consulta de faturas deixa de injetar o painel e os parâmetros NFS-e no preview financeiro. O módulo não registra mais callback em `after_invoice_preview_template_rendered`. Abrir ou alternar uma fatura não inicia consulta de contexto fiscal.

O botão **Emitir NFS-e** da grade e a opção **NFS-e Nacional** no menu **Mais** abrem o atendimento fiscal em modal próprio. Abrir esse atendimento consulta o contexto, sem preparar ou transmitir DPS. As ações fiscais continuam sujeitas às permissões e às confirmações existentes.

O botão nativo **Alternar Tabela**, os links dos números e as guias financeiras permanecem sob controle do Perfex. O módulo não substitui `init_invoice` ou `toggle_small_view`, nem intercepta os links financeiros.

Na criação/edição de faturas, permanecem os campos de **Tomador da NFS-e**, **NFS-e após criar a fatura** e **NFS-e após pagamento integral**, conforme solicitado. Novas recorrências preservam o tomador e essas escolhas. Parâmetros gerais de emissão permanecem nas configurações do módulo.

## Atualização e preservação

Atualize o módulo sobre a versão instalada e execute a atualização de banco solicitada pelo CRM. A migração 099 não escreve dados; serve à sequência nativa de versões. As migrações anteriores, incluindo a 097 de preferências das automações, permanecem no pacote.

Não são alterados faturas, pagamentos, documentos, números, certificados, credenciais, escopo criptográfico, alíquotas ou regras das automações.

## Validação

Os testes de hooks conferem que o preview financeiro não recebe HTML fiscal nem chama o contexto/view NFS-e. A interface verifica a preservação das funções nativas de navegação, alternância do layout, ausência de consulta fiscal automática e abertura explícita em modal sem modificar o preview financeiro. O ensaio de layout usa callbacks locais representativos; não substitui a validação no Perfex real.

As 66 suítes PHP e 15 suítes JavaScript foram aprovadas. A migração 099 foi verificada com repetição sem escrita; a sequência inclui todas as versões anteriores. Testes não efetuam emissões ou pagamentos reais.

## Aplicação e validação no portal — 24/11/2026

O pacote 0.9.9 foi enviado pelo gerenciador nativo de módulos da instalação Colégio Navegantes. O CRM confirmou o upload, apresentou a versão 0.9.9 e a atualização de banco foi executada. O módulo permaneceu ativo.

Foram observados no portal real:

- Abertura do preview financeiro da fatura de ID 143, sem bloco NFS-e embutido.
- Alternância para a tabela completa e reabertura do preview pelo número da fatura.
- Troca para a fatura de ID 142, com os valores financeiros exibidos.
- Abertura da guia Pagamentos e retorno à guia Fatura.
- Abertura explícita do atendimento NFS-e da fatura 142 em modal próprio. O preview financeiro permaneceu fora do modal e sem parâmetros fiscais.
- Fechamento do modal com Esc, mantendo a fatura visível.

Nenhuma fatura, tomador ou preferência de automação foi editada. Não foram realizados pagamentos, exclusões, preparação de DPS ou transmissão fiscal durante a validação. O teste foi de navegação/consulta; não substitui o ensaio de geração recorrente e quitação pelo cron/integração financeira.

O código instalado corresponde a esta versão. Esta documentação foi complementada depois da validação no portal, sem alteração posterior do código executável.
