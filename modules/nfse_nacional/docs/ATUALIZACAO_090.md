# Atualização 0.9.0 — Recuperação da DPS após E2404

## Diagnóstico confirmado

Os diagnósticos da versão 0.8.9 mostram a sequência `document.retry` → `api.find_dps` → erro, sem `api.submit`. A consulta HTTPS da SEFIN respondeu HTTP 404, JSON de erro com código **E2404** e descrição **Não foi gerada uma NFS-e com o identificador de DPS informado**. Não houve erro de cURL nessa tentativa.

O cliente reconhecia expressões como "DPS não encontrada", mas não "não foi gerada". Por isso classificava essa ausência fiscal expressa como resultado inconclusivo e interrompia o botão de reenvio antes do POST. A mesma classificação podia substituir o motivo de uma rejeição anterior por erro de consulta.

Esses diagnósticos são do reenvio. Eles não comprovam a causa da primeira tentativa de emissão, nem comprovam autorização. A correção remove o bloqueio identificado; a SEFIN continua responsável por validar e autorizar ou rejeitar o XML reenviado.

## Correção pontual

- HTTP 404 da consulta **GET /dps/{id}**, com código E2404 e a descrição explícita acima, retorna ausência de nota para a DPS.
- Consulta continua somente leitura. O reenvio exige a ação explícita existente, consulta novamente e utiliza o XML assinado anteriormente armazenado, sua série e seu número. Não cria nova DPS, nova reserva ou retransmissão automática.
- Se a consulta encontrar a nota existente, recupera a autorização em vez de executar outro POST.
- Quando um POST recebe rejeição fiscal e sua consulta posterior retorna E2404, conserva a rejeição original para revisão do rascunho.
- Corpo vazio, HTML, erro de rota/gateway, resposta genérica, erros conflitantes, timeout, HTTP 200 com erro e HTTP 5xx continuam inconclusivos. Um ambiente informado divergente ou inválido também bloqueia o reenvio.
- O reconhecimento E2404 não é aplicado à consulta de NFS-e por chave, consulta de eventos, parametrização municipal ou ao POST de emissão.

Os endpoints, A1, escopo criptográfico, conexão, prefixo, controles de concorrência, faturas, alíquotas por competência, automações, destinatários, arquivos e distribuição ADN permanecem com suas implementações existentes.

## Base e atualização

Base: pacote publicado **0.8.9**, 751 arquivos, SHA-256 `c761a09e23c90c8d9279c96f8491f613901972969619372bce94dddd69875980`. O código local foi comparado byte a byte com essa base antes da correção.

Atualize o módulo `nfse_nacional` com o pacote completo 0.9.0 pelo procedimento normal do CRM. Conclua a atualização oferecida pelo Perfex para registrar a migração **090**. Essa migração é vazia: não executa SQL, não troca chaves e não modifica documentos ou credenciais.

Não é necessário desinstalar o módulo, excluir documentos, zerar o NSU ou recadastrar certificados.

Na emissão pendente:

1. Use **Consultar transmissão** para verificar a DPS original.
2. Se a nota continuar não localizada e desejar repetir o envio, use **Reenviar a mesma DPS**. O próprio fluxo consulta novamente antes do POST.
3. Se houver rejeição fiscal, confira seu código e descrição. Corrija o motivo real pelo fluxo de revisão permitido; não crie outra numeração para contornar a pendência.
4. Só considere a emissão concluída quando o módulo receber e validar a autorização e seu XML correspondente.

## Validação em 24/11/2026

- O novo cenário E2404 foi executado contra o cliente original 0.8.9: reproduziu exatamente a exceção que bloqueava a consulta/reenvio.
- Cliente corrigido: **84 verificações**, incluindo produção/produção restrita, envelopes `erro`/`erros`, ausência expressa, ambiente divergente, erros mistos, HTTP incompatível, timeout, consulta por chave, logs e preservação dos controles anteriores.
- Serviço de emissão: **135 verificações**, incluindo consulta E2404 sem POST automático, reenvio explícito com XML idêntico e única reserva, recuperação da nota existente, rejeição original preservada e bloqueio de 404 genérico.
- **62 suítes PHP aprovadas**, com certificados sintéticos e serviços simulados. **600 arquivos PHP** sem erro de sintaxe.
- **10 suítes JavaScript aprovadas** em DOM local, cobrindo os controles existentes. Isso não equivale à validação visual no navegador do CRM.
- Sequência de migrações: **161 verificações**, incluindo atualização 089→090 e execução repetida da migração 090 sem gravações no banco/opções.

A matriz SQL, os testes de filas/concorrência dependentes de MariaDB e a validação real da nova emissão não foram executados nesta atualização. Não houve mudança de SQL. O acesso ao portal informado redirecionou para login; o pacote não foi instalado nesse servidor e nenhuma DPS real foi transmitida durante o diagnóstico.

Referência oficial conferida: [Manual de Contribuintes — Emissor Público API v1.2](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/manual-contribuintes-emissor-publico-api-sistema-nacional-nfs-e-v1-2-out2025.pdf), seção 1.4: recuperação pela identificação da DPS e seção 1.3: envio e validação da DPS. A evidência do código E2404 utilizado nesta correção é a resposta real sanitizada fornecida pelo usuário.
