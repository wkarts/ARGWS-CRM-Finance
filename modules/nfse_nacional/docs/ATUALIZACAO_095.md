# Atualização 0.9.5

## Competência manual e automática

Em **Configurações → NFS-e Nacional → Emissão → Competência sugerida para a emissão da NFS-e**, selecione:

- **Data do documento (fatura)**: conserva o comportamento padrão das instalações existentes.
- **Data da emissão (dia da preparação)**: utiliza a data local de Brasília quando o novo rascunho é preparado para emitir. Na automação, corresponde ao dia em que o cron inicia a operação, após reconhecer a quitação integral ou vencer o prazo da regra de criação. Não utiliza automaticamente o dia em que a cobrança foi criada, agendada ou paga.

A competência efetiva informada manualmente prevalece sobre essa sugestão. Rascunhos já existentes e tentativas de emissão preservam sua competência; reprocessamentos não a mudam. Um rascunho criado em dia anterior mantém a data que foi salva e deve ser revisado antes da emissão quando necessário. As alíquotas mensais continuam sendo resolvidas pela competência fiscal selecionada. A configuração não contorna rejeições fiscais nem muda a data da prestação original.

O pagamento parcial continua sem acionar a regra de quitação. É necessário habilitar a automação e manter o cron do CRM funcionando para emitir em segundo plano.

## Exclusão de documento não autorizado

- Rascunhos locais sem tentativa continuam com **Excluir rascunho**, inclusive após erro de validação ou reserva local de número.
- Documentos com rejeição fiscal definitiva passam a apresentar **Consultar e excluir documento rejeitado**, para usuários com permissões de editar e transmitir/consultar a emissão.
- A ação consulta a DPS original no mesmo ambiente. Apenas ausência fiscal reconhecida permite excluir. HTTP 404 genérico, timeout, falha de autenticação, bloqueio de consultas e resposta inconclusiva não permitem remover o registro.
- Se houver uma NFS-e correspondente, a autorização é recuperada e a exclusão é cancelada. Uma nota de outra operação ou ambiente nunca é vinculada automaticamente.
- Não são excluídos documentos autorizados, cancelados, em processamento ou com resultado incerto, nem documentos envolvidos em substituição ou histórico de correção de numeração.

A exclusão é transacional, com os mesmos bloqueios de fatura e documento usados na transmissão. Remove o registro local e seus eventos; mantém os diagnósticos operacionais conforme a retenção existente. Preserva a fatura e o contador de numeração, encerra pendências da mesma fatura/ambiente e não emite outra NFS-e. O usuário pode preparar outro rascunho manualmente depois. A ação precisa ser confirmada na interface e não é executada durante a instalação.

## Atualização e validação

Base: pacote candidato 0.9.4, preservando todos os recursos e migrações. A migração 095 não altera dados, certificados, credenciais ou escopo criptográfico.

Resultados dos ensaios desta versão: consultar `VALIDACAO_095.md`. Testes locais utilizam documentos e certificados sintéticos; não representam uma autorização real da SEFIN.
