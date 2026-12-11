# NFS-e Nacional — 1.2.9

A guia **IBPT e esquemas XML** foi compactada. As informações principais ficam visíveis; os dados complementares aparecem somente ao expandir os detalhes.

| Área | Apresentação |
|---|---|
| IBPT | Resumo com UF, versão, vigência e situação, acompanhado de Atualizar tabela |
| Detalhes do IBPT | Origem, chave, datas, quantidade de serviços e política de renovação recolhidos |
| Opções e CSV | Preferências, arquivo e chave de importação em seção recolhida |
| Schemas | Uma tabela com ambiente, leiaute, situação, última verificação e ações |
| Detalhes do schema | Pacote, origem, pendência e diagnóstico na própria linha expandida |
| Retorno da atualização | Situação no item correspondente, sem criar o aviso geral no topo da página |

O formulário mantém os campos e valores mesmo com as seções recolhidas. As datas dos schemas passam a aparecer em horário de Brasília. Em larguras menores, a tabela possui rolagem horizontal própria. O CSS fica restrito aos componentes do módulo.

## Regra de emissão em 2027

Foi aplicada a regra solicitada para **01/01/2027 às 00:00, horário de Brasília**, válida para produção e homologação:

- Novos documentos e envios/reenvios de DPS no leiaute 1.01 são bloqueados.
- O seletor desabilita 1.01 e mantém 1.02 ou Mais recente suportada, atualmente 1.02.
- A configuração antiga não é convertida silenciosamente. Se ainda estiver em 1.01, deve ser escolhida a versão para novas emissões.
- Os pacotes 1.01 deixam de receber atualização automática e permanecem para histórico.
- Consultas, XMLs, assinaturas e dados já guardados são preservados. O corte de DPS não modifica os fluxos de eventos de notas existentes.
- Trocar a configuração não converte um rascunho antigo. Rascunhos locais sem transmissão podem ser excluídos pelo comando existente e preparados novamente após selecionar 1.02. Uma DPS com resultado pendente deve continuar sendo consultada para recuperar sua situação.

O servidor aplica o bloqueio antes do POST fiscal, inclusive em reenvios e chamadas diretas ao cliente da API. Na emissão normal, o bloqueio antecede a reserva de numeração. A consulta de recuperação continua disponível.

**Origem da data:** este corte é uma política solicitada para o módulo. O [comunicado oficial consultado em 10/12/2026](https://www.gov.br/nfse/pt-br/noticias/releases-1-2-e-3-da-nota-tecnica-009-entram-em-producao-em-07-de-dezembro) recomenda adequação até 01/01/2027 e informa que a descontinuação dos endpoints anteriores será divulgada em outra Nota Técnica. O pacote não apresenta essa data como desligamento oficial confirmado.

## Schemas e IBPT

Os 32 arquivos XSD incluídos permanecem idênticos aos da 1.2.8: produção 1.01 de 09/02/2026, homologação 1.01 histórica de 20/10/2026 e 1.02 de 08/12/2026 nos dois ambientes. Os três pacotes atuais já haviam sido baixados e conferidos nesta atualização de trabalho em 10/12/2026. Falhas preservam o pacote local; contratos incompatíveis aguardam compatibilização.

O IBPT continua obtido por UF do emitente, com cache, renovação automática quando necessária, importação CSV e proteção da versão anterior explicitamente escolhida. As classes `IbptTable` e `DraftTax` permanecem idênticas às da 1.2.8. Não há tabela nacional única embutida no ZIP: o módulo usa a tabela da UF da instalação e a obtém automaticamente quando necessário, pelas regras já existentes.

## Validação

- **116 suítes aprovadas:** 91 PHP e 25 JavaScript.
- **695 arquivos PHP** sem erro de sintaxe.
- Views reais e JavaScript exercitados em DOM: detalhes, importação, campos recolhidos, CSRF, cliques repetidos, preservação das edições, respostas de erro locais e conteúdo escapado.
- Corte testado um segundo antes e exatamente à meia-noite de Brasília, nos dois ambientes. POST 1.01 bloqueado, transporte 1.02 disponível e consulta histórica preservada.
- Modelo real com banco em memória: documento antigo continua acessível; novo 1.01 é bloqueado; novo 1.02 é preparado normalmente.
- XML, assinatura, XSDs e rotinas de emissão cobertos pelas suítes existentes. `DpsBuilder` e `XmlSigner` não foram alterados.

Não houve instalação no CRM, emissão fiscal real ou execução da matriz MySQL. A conferência da interface foi feita em DOM; a inspeção visual em Chromium não pôde ser executada pelas restrições deste ambiente. Evidências: `docs/VALIDACAO_129.json`.

## Instalação

Atualize `modules/nfse_nacional` com a pasta completa `nfse_nacional` do ZIP e execute a atualização do módulo no Perfex. A migração 129 não altera o banco nem converte documentos fiscais. Recarregue a página para carregar os novos arquivos CSS e JavaScript.
