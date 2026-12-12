# Atualização NFS-e Nacional 1.5.2

O Finance 4.3.3 incorpora as versões 1.5.1 e 1.5.2 em sequência, sem alterar o esquema. A reconexão se limita à leitura de documentos. O envio, o prazo original dos links e os downloads consolidados permanecem iguais.

## Notas e evidências do pacote original

12/12/2026 — correção incremental sobre a 1.5.1.

## Diagnóstico do caso enviado

Os dois arquivos enviados registram a mesma ocorrência de sincronização. O diagnóstico JSON contém 44 eventos; o JSONL contém 42, todos presentes no diagnóstico. Não são duas falhas independentes.

Em 12/12/2026, horário de Brasília/Bahia:

- Às 15:06:49, a verificação de acesso ao ADN terminou com HTTP 200 e 50 documentos conferidos. O ADN informou a modalidade `CnpjBase`. Esse teste de acesso não arquiva documentos nem avança o NSU.
- Às 15:08:44, a consulta de sincronização terminou com `curl_errno=56`, categoria `receive_failure`, HTTP 0 e nenhum byte de resposta. DNS, conexão e negociação TLS haviam sido concluídos. A transferência foi interrompida aproximadamente 4,65 segundos depois de iniciada.
- A fila agendou uma nova tentativa para 15:09:44. O comando manual registrado às 15:09:29 ocorreu antes desse prazo e respeitou a espera.
- O diagnóstico exportado às 15:09:49 não contém uma nova chamada ao ADN depois do vencimento. Esses registros não permitem afirmar se o cron chegou a executar depois disso.

O incidente identificado é de transporte HTTPS, diferente dos erros anteriores de conferência de eventos. O log não identifica qual servidor, intermediário ou condição de rede encerrou a conexão. O teste de acesso bem-sucedido demonstra que o acesso funcionou naquela consulta, mas não garante disponibilidade contínua.

## Correção implementada

O cliente de distribuição passa a recuperar uma interrupção transitória com uma segunda conexão, antes de devolver o trabalho à fila:

1. Repete somente a consulta GET de documentos, com o mesmo certificado, empresa, ambiente e NSU confirmado.
2. Abre uma conexão nova usando HTTP/1.1 na segunda tentativa. Não força HTTP/1.1 na primeira consulta nem atribui a causa deste incidente ao HTTP/2.
3. Descarta o corpo incompleto e valida integralmente a nova resposta antes de permitir seu arquivamento.
4. Limita a operação a duas tentativas, com intervalo de 250 ms, orçamento total de transporte de 40 segundos e no máximo 15 segundos na segunda tentativa. Se não restar tempo suficiente, devolve diretamente o trabalho à fila.
5. Se as duas conexões falharem, mantém a recuperação persistente existente, com espera progressiva e retomada pelo cron ou pela tela autorizada aberta.

A reconexão curta contempla os códigos cURL 6, 7, 16, 18, 28, 52, 55, 56 e 92, quando o tempo e a resposta recebida permitem. A regra é comum a todas as empresas e aos dois ambientes; não contém exceção por domínio, CNPJ ou NSU.

Respostas HTTP completas não são repetidas internamente. Rejeições, falhas de certificado, validação TLS, respostas excessivas e erros desconhecidos não recebem essa tentativa curta. Quando o servidor já enviou um status ou `Retry-After` antes da interrupção, essas informações são preservadas; o módulo não antecipa a consulta. Uma resposta HTTP 200 interrompida continua sendo falha de transporte, não conclusão fiscal nem motivo automático de bloqueio permanente.

Os logs passam a registrar a quantidade de tentativas de transporte e o primeiro código cURL quando houve reconexão. Não registram certificado, chave privada, XML, CPF/CNPJ nem o texto bruto do erro de transporte.

## O que permanece preservado

- Correção de abertura do Pacote mensal da 1.5.1: controller e `PackageQueue` permanecem byte a byte iguais aos entregues naquela versão.
- Notas arquivadas, XMLs originais, eventos, confirmações atômicas, isolamento por empresa e NSU confirmado.
- Emissão e cancelamento: nenhuma repetição de POST fiscal foi acrescentada.
- Pacotes prontos, reaproveitamento, links públicos, downloads, relatórios e identificação da empresa nos e-mails.
- Preparação e envio mensal automático, certificados, permissões e destinatários.
- XSDs e recursos IBPT da 1.5.1. Os pacotes XSD oficiais conferidos em 12/12/2026 permanecem idênticos; o IBPT mantém sua atualização por UF e configuração.

A migração 152 é de continuidade e não altera tabelas, registros fiscais, cursores, arquivos ou configurações.

## Validação realizada

- **146 suítes locais aprovadas**, incluindo as regressões anteriores de sincronização, eventos, SQL do Pacote mensal, downloads, relatórios e e-mails.
- **770 arquivos PHP** com sintaxe validada.
- **248 verificações novas** de reconexão, tempo máximo, limites de tentativas, preservação de TLS, intervalos, isolamento, fila e arquivamento; incluem duas empresas e os dois ambientes.
- **21 verificações com cURL e HTTPS/mTLS reais em servidor de teste local**, simulando conexão reiniciada, corpo interrompido após HTTP 200 e interrupção após HTTP 429 com `Retry-After`.
- A 1.5.1 original falhou no novo teste de reconexão; a 1.5.2 concluiu a mesma consulta e conferiu o XML completo.
- Conferida a preservação de notas já arquivadas e do NSU quando ambas as conexões falham. Outro worker de cron retomou do NSU persistido e arquivou o próximo documento uma única vez.

Os testes usam documentos e certificados sintéticos. Não foi realizada sincronização no ADN com o certificado da empresa afetada nem instalação no servidor do cliente. As seis suítes que exigem MariaDB externo não foram executadas. Nenhum e-mail real foi enviado. A atualização trata a recuperação dessa falha; não pode garantir disponibilidade da rede ou do serviço nacional.

## Instalação e retomada

Atualize o módulo existente com `nfse-nacional-module-1.5.2.zip`, mantendo os dados da instalação. O ZIP contém a pasta única `nfse_nacional/`.

Execuções pendentes mantêm seu NSU e prazo. Com o cron do CRM ativo, a retomada ocorre na próxima execução elegível. A tela de sincronização aberta também continua o processamento para o usuário autorizado que iniciou a execução. O botão **Retomar sincronização** permanece disponível e respeita o intervalo existente.

A confirmação em produção será o aumento dos itens arquivados após a próxima consulta bem-sucedida. Se o serviço continuar interrompendo conexões, a fila permanecerá recuperável e os novos diagnósticos mostrarão as tentativas realizadas.

## Referências técnicas

- [Códigos de erro libcurl](https://curl.se/libcurl/c/libcurl-errors.html).
- [Seleção de versão HTTP no libcurl](https://curl.se/libcurl/c/CURLOPT_HTTP_VERSION.html).
