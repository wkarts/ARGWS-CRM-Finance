# Atualização 1.0.1 — Uma automação por fatura e guia NFS-e

## Escolha do momento de emissão

Na criação/edição da fatura existe somente o seletor **Quando emitir a NFS-e**:

- **Usar regra do cliente/tomador**: aplica a regra geral, quando houver somente um momento aplicável.
- **Após criar a fatura**: ativa esse gatilho e desativa pagamento na fatura.
- **Após pagamento integral**: ativa esse gatilho e desativa criação na fatura. Pagamento parcial não aciona emissão.
- **Não emitir automaticamente**: desativa os dois gatilhos nessa fatura.

O prazo apresentado corresponde ao tipo escolhido. A escolha explícita respeita o tipo habilitado nas configurações gerais e as permissões fiscais/nativas de criar ou editar. Novas recorrências copiam o tomador e a escolha da origem, preservando uma preferência explícita já existente no documento filho.

As duas automações continuam configuráveis no módulo para uso em clientes e faturas diferentes. Elas não são apresentadas como duas habilitações simultâneas na mesma fatura.

## Sobreposições e dados antigos

O JSON existente das preferências permanece no banco; não há regravação em massa. Uma preferência antiga com dois gatilhos habilitados fica disponível para revisão, sem selecionar um deles silenciosamente. O formulário exige uma escolha válida e o worker bloqueia a emissão, com o motivo registrado na fila.

Se a regra herdada do cliente/tomador atingir criação e pagamento ao mesmo tempo, selecione um momento explícito na fatura. A validação ocorre na interface e no servidor antes de aceitar uma nova escolha herdada ambígua. O worker revalida o gatilho imediatamente antes da emissão e cancela pendências do tipo excluído pela nova escolha.

Escolhas explícitas antigas únicas, inclusive com outro tipo ainda marcado como herdar, são interpretadas como a escolha explícita. O JSON original não é alterado na leitura. Preferências parciais antigas sem escolha única pedem revisão no formulário.

As alterações não reemitem documentos, não modificam DPS já transmitidas e não recriam retroativamente eventos financeiros de faturas antigas. Emissão manual e confirmação da DPS continuam disponíveis conforme suas permissões e situação fiscal.

## Guia NFS-e

A barra da fatura inclui **NFS-e** junto de Fatura/Pagamentos. A guia Fatura permanece ativa ao abrir o preview. Somente abrir a guia NFS-e consulta o contexto fiscal.

Dentro dela, **Documentos** apresenta notas/rascunhos vinculados, situação, tomador e ações. Notas autorizadas/canceladas com chave oferecem os endpoints existentes de PDF/XML. **Emissão e tomador** reúne os dados de uma nova emissão. Parâmetros gerais continuam nas configurações do módulo.

O botão da grade abre a guia da mesma fatura já carregada; o modal é preservado nos demais contextos. O preview financeiro e o alternador da tabela permanecem nativos. A guia possui atualização explícita e descarta respostas de fatura anterior ou de ID divergente.

## Instalação e preservação

Atualize os arquivos sobre a versão atual e execute a atualização de banco do módulo. A migração 101 não escreve dados e preserva todas as migrações anteriores, incluindo 100 e 097. A versão semântica e o passo sequencial desta entrega são 1.0.1/101.

Não altera certificados, credenciais, escopo criptográfico, documentos emitidos, alíquotas ou dados financeiros. Não é necessário reprovisionar empresas para instalar esta correção.

## Validação

Foram aprovadas 66 suítes PHP e 16 suítes JavaScript. A matriz de MariaDB cobre quatro cenários de empresa/prefixo e cinco suítes SQL.

Os ensaios cobrem: seletor único, POST exclusivo, conflito herdado, legado preservado, rejeição de duas habilitações, worker bloqueado, liberação somente do gatilho escolhido, cancelamento da pendência anterior, concorrência, herança do tomador e escolha na recorrência, guia NFS-e e subguias, isolamento ao trocar de fatura e migração sem escrita.

As transmissões dos ensaios são simuladas. A validação no portal não deve criar/pagar faturas nem emitir NFS-e de teste em produção. Downloads de notas autorizadas foram conferidos com dados sintéticos; sua execução real depende de documento autorizado disponível.

### Conferência no portal em 24/11/2026

A versão 1.0.1 foi instalada e ativada no portal do Colégio Navegantes. A atualização de banco terminou com confirmação de sucesso e o aviso de atualização pendente desapareceu.

Na fatura interna 143, a guia financeira abriu normalmente e a guia NFS-e carregou sob demanda. Foram conferidas as subguias Documentos e Emissão e tomador e o retorno a Pagamentos. A ausência de NFS-e vinculada foi apresentada corretamente.

No formulário de nova fatura, após selecionar o cliente, foi confirmado somente um seletor Quando emitir a NFS-e, sem os dois campos antigos. A escolha Após criar a fatura apresentou o prazo configurado de 30 minutos; Após pagamento integral apresentou 0 minutos. O controle permite somente uma seleção. O formulário foi abandonado sem salvar.

Esta conferência não criou nem alterou faturas, pagamentos ou preferências salvas e não transmitiu documentos fiscais. O vínculo de tomador e automação nas recorrências e a execução concorrente foram validados nos ensaios de persistência, sem gerar recorrências ou emissões reais no portal.
