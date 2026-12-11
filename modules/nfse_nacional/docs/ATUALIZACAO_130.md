# NFS-e Nacional — 1.3.0

Esta atualização organiza as guias **Emissão**, **Serviço e tributos** e **Autenticação API** no mesmo padrão compacto de IBPT e schemas. Também corrige o tratamento da ausência do pacote 1.01 na página atual de homologação.

## Organização das guias

| Guia | Organização |
|---|---|
| Emissão | Emissão e numeração juntas; automações de pagamento e criação lado a lado; sincronização em bloco próprio; posição da coluna nas faturas em seção recolhida |
| Serviço e tributos | Serviço padrão compacto; regime tributário separado; ISSQN e tributos aproximados agrupados; alíquotas por competência em seção própria; IBS/CBS em bloco independente |
| Autenticação API | Ambiente e versão lado a lado; método e situação do certificado no mesmo bloco; instalação/substituição do A1 e credenciais legadas em seções próprias |

As explicações complementares ficam recolhidas. Setas indicam as seções que podem ser abertas. O cadastro do A1 começa aberto quando não há certificado disponível ou existe conflito; as opções de alíquotas abrem quando estão habilitadas. O cadastro legado de usuário e senha abre quando esse método está selecionado.

Os nomes, IDs, valores, opções, limites e validações dos controles foram preservados. Campos recolhidos continuam sendo enviados ao salvar. Um campo inválido abre sua seção antes da indicação do erro. A seleção de ambiente e versão continua única para produção e homologação.

## Schema histórico de homologação

O aviso apresentado na 1.2.9 decorre da busca por uma atualização de homologação 1.01 na [página atual do Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita), que publica o pacote 1.02 de 08/12/2026.

O atualizador agora distingue essa situação de uma falha técnica:

- **Histórico local:** a página foi consultada, o pacote atual 1.02 foi identificado e não existe uma publicação correspondente à 1.01. O pacote histórico 1.01 é mantido para validação local.
- **Falha ao atualizar:** conexão, página não reconhecida, download, ZIP ou validação inválidos. A falha continua visível e o pacote anterior é preservado.
- **Atualizado:** um pacote do mesmo leiaute foi efetivamente obtido, validado e ativado.

O resultado anterior específico exibido na captura é reconhecido ao abrir as configurações, sem exigir novo download. A verificação manual permanece disponível e pode atualizar o pacote se o Portal voltar a publicar uma versão compatível. Não se instala um XSD 1.02 como atualização do 1.01.

## Pacotes e comportamento preservados

Os três pacotes atuais foram novamente baixados pelo atualizador real e conferidos:

| Ambiente | Leiaute | Pacote |
|---|---|---|
| Produção | 1.01 | `esquemas-xsd-v1.01-20260209.zip` |
| Produção | 1.02 | `esquemas-xsd-v1.02-20261208.zip` |
| Homologação | 1.02 | `esquemas-xsd-producao-restrita-20261208.zip` |
| Homologação | 1.01 | Histórico local de 20/10/2026, preservado |

Os 32 arquivos XSD incluídos são idênticos aos da 1.2.9 e correspondem aos contratos suportados. O IBPT continua por UF, com obtenção automática quando necessária, cache, vigência, importação e regras de versão anterior. O corte de emissão de 2027 permanece como implementado na 1.2.9.

Não foram alterados o modelo fiscal, os clientes de emissão, o gerador XML, a assinatura, as regras tributárias ou os endpoints. Não há mudança SQL, conversão de documentos, alteração de certificado ou troca automática de versão.

## Validação

- **117 suítes aprovadas:** 91 PHP e 26 JavaScript.
- **698 arquivos PHP** sem erros de sintaxe.
- Comparação com a 1.2.9 dos 57 controles do cenário padrão e 59 do cenário configurado: campos, valores, opções, atributos e identificadores preservados.
- Formulário real renderizado em DOM: salvamento único, campos recolhidos, preservação dos controles nativos e abertura de seções na validação.
- Atualizador testado com publicação ausente, registro antigo, republicação compatível e falhas reais de conexão, HTML e ZIP.
- Consulta e download reais dos três pacotes atuais do Portal; histórico 1.01 confirmado como preservado sem pacote novo.

As telas foram verificadas por testes DOM, sem inspeção visual no CRM. Não houve instalação, emissão fiscal real ou execução da matriz MySQL. Evidências completas em `docs/VALIDACAO_130.json`.

## Instalação

Atualize `modules/nfse_nacional` com a pasta completa `nfse_nacional` do ZIP, execute a atualização do módulo no Perfex e recarregue as configurações para carregar o CSS e JavaScript novos. A migração 130 não modifica o banco nem os documentos fiscais.
