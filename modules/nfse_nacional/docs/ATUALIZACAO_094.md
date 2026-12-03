# Atualização 0.9.4: competência e rascunhos locais

## Configuração

Em **Configurações → NFS-e Nacional → Emissão**, escolha a **Competência sugerida para novos rascunhos**:

- **Data da fatura**: padrão compatível com as instalações existentes.
- **Data da emissão (dia da preparação)**: usa a data local de Brasília quando a emissão prepara seu primeiro rascunho. Na fila, é o dia em que o cron inicia a operação, não a data de agendamento, pagamento ou criação da fatura.

Na fatura, **Competência do serviço (opcional)** informa a competência efetiva e prevalece sobre a sugestão ao preparar ou emitir manualmente. Também é possível revisar a data de um rascunho ainda não enviado. Para prestação retroativa ou quando a data fiscal for conhecida, use a competência real. A sugestão não muda as notas já preparadas, as substituições nem a competência de uma DPS já enviada, e não corrige E0039 mudando a data.

## Exclusão

Abra a nota e use **Excluir rascunho** para excluir um rascunho local, mesmo que tenha erros de validação ou que haja uma reserva local de número. A aplicação verifica novamente se nunca houve tentativa e não apaga casos inconclusivos, transmitidos, rejeitados pela SEFIN, autorizados, cancelados ou ligados a substituição/histórico fiscal. A fatura e o contador de numeração não são excluídos ou retrocedidos. Os agendamentos pendentes da mesma fatura e ambiente são encerrados. Um novo rascunho pode ser criado manualmente.

## Continuidade e validação

A migração 094 não escreve dados fiscais ou configurações. Os ensaios locais usam casos sintéticos e verificam os dois fluxos de criação, a preservação da competência, a retomada da automação, o descarte com rollback e a proteção contra um worker que havia selecionado a tarefa antes da exclusão. Não houve instalação no CRM nem chamada fiscal. O teste com MariaDB real permanece pendente neste executor, que não habilita o socket Unix requerido para iniciar o banco. Homologue antes de instalar em produção.
