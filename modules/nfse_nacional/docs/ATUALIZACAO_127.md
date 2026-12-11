# NFS-e Nacional — versão 1.2.7

A versão 1.2.7 permite escolher a integração de produção em **1.01**, **1.02** ou **mais recente suportada**, atualmente 1.02. A escolha fica nas configurações de cada empresa, na guia **Autenticação API**, junto ao ambiente de emissão. O ambiente fiscal e a versão do leiaute são tratados separadamente.

## Combinações disponíveis

| Ambiente fiscal | Leiaute | API de emissão | XSD incluído |
|---|---|---|---|
| Produção, `tpAmb=1` | 1.01 — Ambiente 1 | `https://sefin.nfse.gov.br/SefinNacional` | 09/02/2026 |
| Produção, `tpAmb=1` | 1.02 — Ambiente 2 | `https://sefin.nfse.gov.br/v2` | 08/12/2026 |
| Produção restrita, `tpAmb=2` | 1.02 | `https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional` | 08/12/2026 |

O Portal Nacional informa operação paralela das versões de produção 1.01 e 1.02. “Ambiente 2” nessa classificação de produção não significa `tpAmb=2`. A produção restrita atual utiliza 1.02; não foi inventado um endereço separado de homologação 1.01.

Fontes: [documentação atual de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual), [APIs por ambiente](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/apis-prod-restrita-e-producao) e [comunicado da implantação da NT009](https://www.gov.br/nfse/pt-br/noticias/releases-1-2-e-3-em-producao).

## Aplicação da escolha

- Atualizar o módulo mantém produção em **1.01** quando não havia seleção anterior. É necessário salvar 1.02 ou “mais recente suportada” para usá-la nos novos documentos.
- Ao preparar um novo rascunho, o módulo grava a versão resolvida no próprio documento. “Mais recente suportada” vira uma versão concreta nesse momento.
- Rascunhos existentes mantêm sua versão. Salvar o formulário, alterar parâmetros ou clicar novamente na fatura não migra nem duplica o documento.
- Consultas de DPS, recuperação por chave, correção de numeração, reenvios e verificação de eventos usam a versão vinculada ao documento.
- Documentos legados com XML conservado têm a versão identificada pelo XML assinado ou autorizado, incluindo a DPS arquivada após uma correção.
- O reenvio explícito conserva os bytes do XML assinado, a série, o número e o identificador. Não existe tentativa automática em outra API após erro.
- A substituição conserva a versão do documento original. Eventos de produção seguem o contrato da nota; eventos pendentes conservam a versão do pedido já assinado.
- A versão aparece na tela do documento. Uma informação de versão inconsistente bloqueia a operação fiscal antes do POST; não é corrigida por adivinhação.

Notas históricas de homologação 1.01 continuam disponíveis para consulta e validação local. Um pedido antigo não é convertido silenciosamente para 1.02. Quando o endpoint atual não admite esse contrato para novos envios, o módulo bloqueia o POST incompatível antes de incrementar tentativas.

## XML, schemas e tributos

O gerador escolhe a estrutura pela versão fixada, independentemente de produção/testes. Isso inclui a posição de `finNFSe`, `indDest`, `cNBS`, `CST` e `cClassTrib`. A assinatura e a validação utilizam o XSD correspondente. Misturar XML 1.01 com API 1.02, ou o inverso, é bloqueado localmente.

O pacote inclui os XSDs oficiais de produção 1.02 publicados em 08/12/2026. O download de produção foi comparado com o de homologação: os arquivos são idênticos nessa publicação. Mesmo assim, os pacotes e caches de cada ambiente/versão permanecem separados.

Em **IBPT e esquemas XML**, há painéis independentes para produção 1.01, produção 1.02 e homologação 1.02. O cron verifica os pacotes diariamente; cada painel permite atualização manual. A descoberta de produção filtra a versão escolhida. Alterações incompatíveis no contrato ficam pendentes de atualização do gerador. Falhas de download preservam os XSDs válidos. Abrir a tela ou emitir utiliza os arquivos locais.

O IBPT permanece com o comportamento anterior: consulta por UF do emitente, download quando necessário, cache e regras existentes de validade, atualização manual e uso de versões anteriores. Os arquivos `IbptTable.php` e `DraftTax.php` permaneceram idênticos aos da 1.2.6.

A seleção 1.02 cobre os fluxos já implementados de prestação regular, IBS/CBS, substituição e eventos disponíveis. Ela não acrescenta automaticamente operações especiais dos novos subitens 99.02–99.05 nem substitui as regras de negócio e a habilitação municipal verificadas pela SEFIN.

## Compatibilidade e validação

- Mantidas as correções da 1.2.6 relativas a rejeição, hash atualizado na tela, recuperação de DPS e diagnóstico de transmissão.
- Sem alteração SQL, recálculo de notas emitidas, reinício de sequência ou mudança dos vínculos de fatura. As versões compartilham a sequência existente da empresa/ambiente/série.
- Mantidos autenticação por certificado, permissões, proteção CSRF e isolamento por empresa.
- Parametrização municipal e distribuição ADN de contribuintes conservam os endereços próprios desses serviços; não recebem `/v2` por substituição textual.
- **113 suítes aprovadas:** 89 PHP e 24 JavaScript. Incluem XML/XSD real, assinatura com certificado sintético, reenvio imutável, seleção por empresa, eventos locais/distribuídos e atualização dos três pacotes de schemas.
- Download real executado pelo próprio atualizador: produção 1.02 descoberta no Portal Nacional, ZIP baixado e contrato ativado como compatível.
- **691 arquivos PHP** sem erro de sintaxe, usando PHP 8.4.27. A evidência detalhada está em `VALIDACAO_127.json`.
- Um fixture antigo de prévia usava texto livre no lugar da DPS; foi substituído por uma DPS assinada sintética para exercitar a identificação de versão sem enfraquecer a validação.

As respostas fiscais e a persistência dos testes foram simuladas. Não houve emissão/cancelamento real, instalação no CRM do usuário ou execução da matriz MySQL. Os testes aprovados demonstram o comportamento local exercitado; a autorização final continua dependendo da SEFIN, dos cadastros, do certificado e das regras municipais.

## Instalação e escolha

1. Atualize a pasta `modules/nfse_nacional` com a pasta completa `nfse_nacional` do ZIP e execute a atualização do módulo disponibilizada pelo Perfex.
2. Abra as configurações da NFS-e da empresa e a guia **Autenticação API**.
3. Selecione a versão de produção desejada e salve. Os documentos preparados depois dessa escolha receberão o contrato correspondente.
4. Confira a versão indicada na tela do novo documento. Os documentos existentes continuam nas respectivas versões.

O pacote entregue é completo. Não é necessário baixar todas as tabelas IBPT por UF para instalar esta atualização.
