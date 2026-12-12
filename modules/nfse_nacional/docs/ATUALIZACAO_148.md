# NFS-e Nacional 1.4.8 — recuperação de identificadores de eventos registrados

A correção é aplicada ao leitor comum de eventos de todas as empresas, em produção e homologação. Não existe filtro por CNPJ, nome da empresa ou NSU. A atualização inclui os recursos de pacote mensal por link da 1.4.7 e mantém a recuperação de falhas temporárias da 1.4.6.

## Diagnóstico informado no pacote de origem

O diagnóstico de 12/12/2026, gerado pela versão 1.4.6, registra quatro consultas ao ADN entre 09:26:35 e 09:26:58, horário de Brasília. Todas receberam HTTP 200 e um lote com 50 itens. A conferência local foi interrompida no item 17, NSU 17, com **SYNC_EVENT_IDENTITY — O pedido de registro não corresponde ao evento retornado**.

A correção numérica anterior deixou a leitura chegar à comparação seguinte: o atributo `infPedReg/@Id` era aceito somente quando coincidia literalmente com uma das composições previstas. Isso ainda poderia bloquear o lote inteiro diante de um identificador auxiliar diferente em um evento registrado.

Os anexos não contêm o XML nem o valor desse identificador. Portanto, a nova recuperação foi testada com variações sintéticas assinadas; a sincronização real desta empresa ainda precisa ser confirmada após a atualização. Não se presume qual dessas variações está no XML original.

## Recuperação implementada

1. Os identificadores atuais e históricos já aceitos continuam pelo mesmo caminho.
2. Um sufixo numérico equivalente, representado com menos zeros à esquerda, é reconhecido sem modificar o arquivo recebido.
3. Para outro formato do identificador auxiliar, o módulo verifica a assinatura do **registro completo `infEvento`**, incluindo o pedido original. Confere o digest do conteúdo, a referência ao `EVT` e a assinatura RSA com a chave do certificado presente no XML.
4. A chave do envelope ADN, a chave no `EVT`, o campo `chNFSe`, o ambiente, o tipo do conteúdo, os números de ocorrência e os demais campos fiscais continuam sendo conferidos. A assinatura não substitui essas verificações.
5. Confirmado o registro, o evento e as notas são armazenados com os bytes originais. O NSU avança somente depois da gravação integral e confirmada do lote.

A verificação alternativa permite recuperar um identificador auxiliar gerado ou histórico que não siga a composição literal esperada, inclusive quando o seu texto não reproduz os campos fiscais. Nesse caminho, a decisão usa o registro completo assinado e seus campos correlacionados. Não se reescreve o identificador, não se inventam dados e não se aceita uma mera assinatura presente sem verificação criptográfica.

São atendidos RSA/SHA-1, RSA/SHA-256 e RSA/SHA-512, com canonicalização inclusiva ou exclusiva 1.0 sem comentários. Referências externas, transformações XPath/XSLT, referências duplicadas, IDs duplicados e algoritmos fora do perfil são recusados. A assinatura é uma conferência adicional de integridade de documentos recebidos pela API nacional autenticada; não é uma validação independente de cadeia ou revogação ICP-Brasil. Documentos históricos não são recusados somente porque o certificado de assinatura venceu depois da sua emissão.

## Retomada automática

A fila existente reconhece a atualização para 1.4.8 e reavalia uma vez as execuções elegíveis pausadas por erro de documento em versões anteriores. O cron deve estar ativo no contexto da empresa. A tela autorizada também mantém o mecanismo existente de continuidade.

Ao reconhecer o evento pela nova regra, a execução continua pelo NSU já persistido, sem reiniciar o histórico ou pular o item problemático. Falhas temporárias de comunicação continuam com espera progressiva e respeito ao `Retry-After`. Falhas temporárias de persistência usam as retentativas existentes com rollback.

Uma divergência real de chave, ambiente, conteúdo ou número fiscal, ou uma assinatura alternativa que não possa ser comprovada, continua exigindo revisão. A recuperação não é uma autorização para aceitar qualquer XML. Agora o diagnóstico registra também formato e comprimento do identificador, sufixo numérico quando aplicável e motivo da falha, sem expor chave, identificador completo, XML ou certificado.

## Preservação dos recursos

- `SyncQueue`, `NationalService` e `NationalRepository` permanecem idênticos aos da 1.4.7; mantêm locks, transações, isolamento por empresa e autorização do funcionário.
- XMLs originais, notas, eventos e NSU confirmado não são alterados pela instalação.
- Pacotes por link, validade configurável, preparação automática mensal, DANFSe, relatórios e e-mails da 1.4.7 foram preservados.
- A migração 148 é de continuidade, sem operações SQL ou alterações de opções. Atualizações a partir da 1.4.6 também aplicam a migração aditiva 147 dos pacotes por link.
- A recuperação usa somente consultas GET. Não emite nem cancela notas e não envia novos pedidos de evento.

## Validação informada pelo fornecedor do módulo

**139 suítes locais aprovadas e 749 arquivos PHP sem erro de sintaxe.** A nova suíte executou **140 verificações**, incluindo:

- dois CNPJs sintéticos com bancos/prefixos de teste isolados, em produção e homologação;
- assinaturas RSA reais nos três algoritmos e nas duas canonicalizações suportadas;
- identificadores alternativos com recuperação e preservação byte a byte;
- rejeição de XML alterado, digest incorreto, assinatura incorreta, outra chave pública e referência externa;
- rejeição de IDs duplicados, chave fiscal divergente, outro ambiente, outro tipo e outra ocorrência;
- retomada automática de uma pausa persistida da 1.4.6, seguida de indisponibilidade HTTP 503 e respeito ao prazo informado;
- falha após escrita parcial, rollback integral e retomada pelo mesmo NSU;
- gravação de 49 notas e 1 evento, incluindo o item 17, com confirmação do cursor 50 somente após o lote completo;
- repetição idempotente, consulta individual do evento e DANFSe gerado a partir do acervo recuperado;
- conclusão somente quando o ADN simulado confirma ausência de novos documentos;
- migração executada duas vezes sem alteração do acervo ou do NSU.

As regressões anteriores de sincronização, eventos históricos, emissão, autenticação, interface, pacotes e envio de e-mail também passaram. O banco e o transporte fiscal dos testes são adaptadores locais; as seis suítes dependentes de servidor MariaDB externo não foram executadas. Não houve instalação na aplicação do usuário nem consulta autenticada real ao ADN nesta entrega.

## Instalação

No Finance, aplique a distribuição integrada 4.3.0 e conclua a migração 148 pelo fluxo nativo do módulo em cada empresa. O ZIP avulso de origem sobrescreveria a personalização de downloads do Finance. A tela Documentos e o link da contabilidade continuam oferecendo um único ZIP. O relatório de fechamento permanece disponível também em PDF separado no CRM. Com o cron ativo e a execução ainda autorizada, as pausas elegíveis da versão anterior serão reavaliadas automaticamente. Não é necessário zerar o NSU, limpar notas, apagar eventos ou cadastrar novamente a empresa.

Segundo o relatório do pacote de origem, os XSDs foram conferidos novamente no Portal Nacional em 12/12/2026. Os pacotes atuais de produção 1.01/1.02 e homologação 1.02 são os mesmos já incluídos; homologação 1.01 permanece histórica. As tabelas IBPT por UF e sua atualização sob demanda continuam preservadas.

Fontes técnicas: [documentação atual do Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual), [esquemas históricos do Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/leiaute-e-esquemas-antigos) e [processamento e validação XML Signature — W3C](https://www.w3.org/TR/xmldsig-core1/#sec-CoreValidation).

Evidências incluídas no módulo: `docs/VALIDACAO_148.json` e `docs/SCHEMAS_148.json`.
