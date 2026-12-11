# NFS-e Nacional — versão 1.2.8

## Uma versão para os dois ambientes

Em **Configurações → NFS-e → Autenticação API**, há dois seletores independentes:

| Seletor | Opções |
|---|---|
| Ambiente de emissão | Produção ou produção restrita/homologação |
| Versão do leiaute — produção e homologação | 1.01, 1.02 ou mais recente suportada, atualmente 1.02 |

Existe **uma única configuração de versão**, válida nos dois ambientes. Se escolher 1.01 e trocar produção por homologação, a versão continua 1.01. O mesmo vale para 1.02 e para “mais recente suportada”. Não há um segundo seletor de versão nem troca automática de versão ao mudar o ambiente.

Cada documento novo recebe o ambiente e a versão resolvidos no momento da preparação. Documentos existentes conservam seus XMLs e contratos, mesmo após alterar os seletores.

## Combinações implementadas

| Ambiente | Versão | Base SEFIN | Pacote XSD incluído |
|---|---|---|---|
| Produção | 1.01 | `https://sefin.nfse.gov.br/SefinNacional` | `20260209` |
| Produção | 1.02 | `https://sefin.nfse.gov.br/v2` | `production-20261208` |
| Homologação | 1.01 | `https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional` | `20261020`, histórico |
| Homologação | 1.02 | `https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional` | `20261208` |

A documentação oficial publica um único endereço de homologação. O módulo utiliza esse endereço; não inventa uma rota `/v2` de homologação. A aceitação fiscal do leiaute 1.01 histórico pelo serviço atual não foi confirmada por transmissão real. A 1.2.8 permite gerar, validar, assinar e solicitar o envio desse contrato, preservando eventual rejeição da API e sem converter o pedido para outra versão.

Fontes: [APIs por ambiente](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/apis-prod-restrita-e-producao), [documentação de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual) e [documentação de homologação](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita).

## XML correspondente à combinação

O pacote histórico 1.01 de homologação tem diferenças estruturais em relação ao 1.01 de produção. A geração considera o pacote de cada combinação:

| Elemento | Produção 1.01 | Homologação 1.01 | 1.02 nos dois ambientes |
|---|---|---|---|
| `finNFSe` | Dentro de `IBSCBS`, quando informado | Em `infDPS` | Em `infDPS` |
| `indDest` | Dentro de `IBSCBS`, quando informado | Dentro de `IBSCBS`, quando informado | Em `infDPS` |
| `cNBS` | Depois de `xDescServ` | Antes de `xDescServ` | Antes de `xDescServ` |
| `CST` e `cClassTrib` | Dentro de `trib/gIBSCBS` | Diretamente em `trib` | Diretamente em `trib` |

As quatro combinações foram exercitadas com geração real do XML, assinatura com certificado sintético e validação pelos respectivos XSDs, com IBS/CBS habilitado e desabilitado. Continua bloqueado o envio de XML com versão diferente daquela vinculada à conexão/documento. O bloqueio fixo da homologação em 1.02 foi removido.

## Preservação dos documentos e configurações

- Trocar ambiente ou versão não modifica documentos já preparados, não duplica a fatura e não reinicia a sequência.
- Emissão, consulta DPS, consulta por chave, recuperação e reenvio usam o contrato do documento.
- Reenvio explícito mantém os bytes do XML assinado. Não há repetição automática em outra versão após erro.
- Eventos novos seguem a versão da nota nos dois ambientes. Pedidos de evento pendentes conservam a versão e os bytes já assinados, inclusive pedidos criados na 1.2.7.
- A substituição conserva a versão da nota original.
- A configuração anterior é convertida para a seleção única usando a versão do ambiente que estava ativo. Produção 1.01 continua 1.01; produção 1.02 continua 1.02; homologação anteriormente fixa em 1.02 inicia com 1.02. Depois dessa conversão, trocar de ambiente preserva a seleção.
- Um formulário da 1.2.7 ainda aberto é aceito por compatibilidade, gravando a escolha no parâmetro único. O parâmetro antigo não fica como uma segunda configuração ativa.
- Não há alteração SQL, recálculo de documentos ou migração de XMLs emitidos.

## XSDs e IBPT

O painel **IBPT e esquemas XML** exibe as quatro combinações, com caches independentes. Os três pacotes atualmente publicados — produção 1.01, produção 1.02 e homologação 1.02 — foram novamente baixados e conferidos pelo atualizador. Seus contratos correspondem aos incluídos no pacote.

A página atual de homologação não apresentou um pacote 1.01 identificado. Para essa combinação, o módulo preserva o pacote histórico de 20/10/2026 já existente. Não baixa um XSD 1.02 como se fosse atualização de 1.01. A verificação do histórico também pode ser solicitada manualmente; o cron a realiza quando 1.01 está selecionado.

Quando um pacote publicado muda o contrato XML, ele não é ativado automaticamente sem compatibilidade do gerador. Falhas de download mantêm os arquivos locais. A atualização dos schemas não modifica a escolha de versão.

O IBPT permanece por UF, com download quando necessário, cache e regras anteriores de validade, atualização manual e versão anterior. `IbptTable.php` e `DraftTax.php` permanecem idênticos aos da 1.2.7.

## Validação e alcance

- **114 suítes aprovadas:** 89 PHP e 25 JavaScript.
- **692 arquivos PHP** sem erro de sintaxe, em PHP 8.4.27.
- Interface real renderizada em DOM: somente um seletor de versão; seis combinações de opções; alternância de ambiente sem alteração da versão; salvamento de um único parâmetro.
- Preparação e persistência exercitadas com o modelo real e banco em memória: retorno à fatura existente, troca de ambiente, migração da configuração e isolamento por empresa.
- XML/XSD, assinatura, rotas e reenvios exercitados nas quatro combinações; eventos de notas locais e distribuídas preservados nos dois ambientes.
- Download real e validação dos três pacotes atuais do Portal Nacional. Histórico 1.01 preservado quando não localizado na página atual.
- Nenhuma emissão ou cancelamento fiscal real; nenhum certificado do usuário utilizado; nenhuma instalação no CRM do usuário; matriz MySQL não executada.

O suporte continua abrangendo as operações regulares e os eventos já implementados no módulo. A seleção 1.02 não acrescenta automaticamente operações especiais da NT009 que ainda não fazem parte desses fluxos. A aprovação fiscal continua dependendo das regras e da disponibilidade do serviço nacional.

## Instalação

Atualize a pasta `modules/nfse_nacional` com a pasta completa `nfse_nacional` do ZIP e execute a atualização do módulo no Perfex. Abra **Autenticação API**, selecione ambiente e versão, e salve. A escolha da versão servirá aos dois ambientes; os documentos existentes manterão suas respectivas combinações.
