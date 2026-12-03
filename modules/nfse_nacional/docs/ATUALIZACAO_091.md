# NFS-e Nacional 0.9.1 — recuperação e diagnóstico de transmissão

Data: 24/11/2026.

## Base e preservação

Alteração pontual sobre o pacote 0.9.0 em desenvolvimento, SHA-256 `6ad73e76c346b7fbfb7655e5355ef61247ed9c709016c28ef7ea5e3d5f14c154`. Todos os arquivos anteriores são mantidos. A migração 091 somente acompanha a versão: não executa SQL, não apaga registros, não modifica certificados, credenciais, escopo criptográfico ou a DPS assinada.

## Correção

A validação acrescentada na 0.9.0 rejeitava o marcador `tipoAmbiente=0` também em um envelope de erro de consulta. O teste de regressão reproduziu a mensagem da imagem usando esse retorno sintético; a resposta real do documento 3 não pôde ser inspecionada nesta sessão, pois o portal recusou o login. Portanto, o valor real retornado para esse documento ainda precisa ser confirmado.

A consulta GET da DPS trata o marcador inteiro/textual `0` como ambiente não informado somente diante de HTTP 404 com E2404 reconhecido e sem códigos adicionais ou erros ilegíveis, pelo endpoint fixo autenticado do ambiente selecionado. Uma resposta que identifica explicitamente o ambiente oposto continua bloqueada. Respostas positivas continuam exigindo ambiente válido; uma ausência não se transforma em autorização.

O retorno de consulta que contém somente a chave não precisa repetir `idDps`. Se o identificador vier preenchido, precisa coincidir. O XML oficial recuperado continua sujeito à correlação com a DPS assinada original e aos dados fiscais existentes.

O reenvio explícito consulta primeiro a DPS e conserva o XML, a série e o número originais. A consulta isolada não retransmite. Respostas inconclusivas continuam impedindo repetição automática. A mensagem E2404 é classificada como ausência da NFS-e consultada somente quando as condições de reconhecimento são atendidas.

## Exibição e catálogo dos erros

- Diagnósticos distintos para envio da DPS e consulta posterior, com HTTP, códigos e descrições originais. Uma consulta com falha não apaga a rejeição do envio.
- Categorias operacionais para ausência, ambiente divergente, acesso não autorizado, limite de consultas, timeout, indisponibilidade, rejeição fiscal, comunicação e recuperação pendente.
- Orientação compatível com a categoria, sem inventar descrição para códigos fiscais desconhecidos.
- Diagnóstico persistido na tela do documento, filtro por categoria nos logs e contagem por categoria no diagnóstico exportado. O histórico anterior não é reclassificado retroativamente.
- Mensagens escapadas no HTML e inseridas como texto no JavaScript. Os diagnósticos preservam as regras de remoção de dados sigilosos do log.
- Uma nova consulta ou autorização bem-sucedida remove o diagnóstico corrente já superado; o histórico dos logs permanece disponível conforme a retenção configurada.

## Atualização e recuperação

Atualize a pasta `modules/nfse_nacional` com o conteúdo deste pacote, preservando os dados e arquivos de instalação. Não desinstale o módulo nem reinicie sua numeração. Execute a atualização normal do CRM.

No documento pendente, use **Consultar transmissão** para tentar recuperar a chave e o XML. Se a consulta confirmar ausência, revise o diagnóstico original de envio antes de qualquer ação de reenvio. Não crie outro documento ou uma nova numeração para contornar a pendência. A autorização só pode ser afirmada após receber e correlacionar o XML oficial.

## Validação executada

| Verificação local | Resultado |
| --- | --- |
| 63 suítes PHP sem banco real | Aprovadas |
| 11 suítes JavaScript em jsdom | Aprovadas |
| SDK: 93 verificações | Aprovadas |
| Fluxo de emissão e recuperação: 139 verificações | Aprovadas |
| Controller e logs: 157 verificações | Aprovadas |
| Catálogo de diagnóstico: 17 verificações | Aprovadas |
| Sequência de migrações: 165 verificações, incluindo 37 pontes sem escrita | Aprovadas |
| Recuperação e reenvio com DPS original em transportes simulados | Aprovados |
| E2404 com marcador 0 nos dois ambientes, ambiente divergente e retornos mistos/inválidos | Aprovados |
| Código de envio e erro da consulta preservados separadamente; mensagens maliciosas como texto | Aprovados |

Os testes usam respostas, certificados e persistência de teste. Não comprovam autorização em produção nem homologação visual no tema do portal. A matriz MariaDB, a concorrência com banco real e a instalação/provisionamento em Perfex/Multiempresa não foram executadas novamente nesta atualização. A compatibilidade do ícone do tema depende de CSS nativo não disponível no ensaio DOM.

## Pendência no portal

O endereço solicitado redirecionou para a autenticação. O login seguro retornou **“E-mail inválido ou senha”**. Nenhuma nova transmissão, instalação ou recuperação real foi realizada nesta sessão. É necessário concluir o acesso no navegador compartilhado para inspecionar o retorno real e terminar a recuperação do documento 3.

## Referências do serviço

- [APIs oficiais de produção e produção restrita](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/apis-prod-restrita-e-producao).
- [Manual oficial do Emissor Público Nacional API v1.2, outubro/2025](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/manual-contribuintes-emissor-publico-api-sistema-nacional-nfs-e-v1-2-out2025.pdf): consulta da chave pela DPS e emissão síncrona.

O Swagger do serviço não ficou acessível durante esta verificação. O tratamento restrito do marcador 0 é uma compatibilidade de envelope coberta por regressão sintética; não altera o significado fiscal de `tpAmb` nem atribui à documentação uma garantia de autorização.
