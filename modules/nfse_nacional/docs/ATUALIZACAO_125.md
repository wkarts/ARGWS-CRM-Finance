# Atualização 1.2.5 — 08/12/2026

O retorno HTTP 400 / E0039 confirma que a SEFIN recebeu o envio e rejeitou a DPS. Ele não é um timeout nem um bloqueio local por IBPT. O diagnóstico sanitizado não contém o XML e, isoladamente, não comprova qual enquadramento foi enviado.

## Correção do módulo

Uma DPS já tentada preservava o enquadramento original mesmo quando os parâmetros gerais eram alterados. Faltava uma opção no documento para revisar os três campos fiscais do emitente. A versão 1.2.5 acrescenta essa opção em **Emissão de NFS-e → Tributação → Enquadramento do emitente nesta DPS**, com os valores efetivos do documento e aviso quando diferem do cadastro atual.

Selecione a situação no Simples, a apuração pelo Simples e o regime especial válidos para o emitente na competência. Salve e valide. Para ME/EPP optante, é necessário informar a apuração correspondente; o módulo não escolhe um regime por conta própria. A emissão permanece uma ação explícita.

CNPJ, município, competência, série e número são preservados. Documentos autorizados/cancelados e transmissões com confirmação pendente não podem ser revisados. Os demais dados do XML não são removidos para tentar contornar rejeições.

O download **Baixar DPS transmitida (XML)** conserva os bytes assinados da última tentativa, mesmo após salvar uma correção. Quando houver novo envio, o download passa a corresponder à nova tentativa. A versão não reconstrói como original um XML que já tenha sido apagado em versões anteriores.

Antes de reenviar, o módulo consulta a DPS original. Se localizar autorização compatível com o conteúdo anteriormente enviado, recupera a nota sem novo POST ou nova numeração, inclusive com correção automática de numeração habilitada.

## Instalação e conferência

Atualize a pasta `modules/nfse_nacional` com a pasta de mesmo nome contida no ZIP e aplique a atualização do módulo pelo Perfex. A migração 125 não grava dados fiscais nem altera documentos/agendamentos existentes.

Na nota rejeitada, confira os três campos da guia Tributação. O enquadramento deve ser confirmado no cadastro oficial da competência, e não escolhido apenas para obter autorização. Não altere município, data, regime ou sequência para contornar a rejeição. Se E0039 persistir com os dados corretos, confira a habilitação aplicável ao contribuinte com a prefeitura ou o suporte do Sistema Nacional e utilize o XML da tentativa no diagnóstico.

A orientação oficial de 29/10/2026 determina o uso do Emissor Nacional por ME/EPP optantes a partir de 01/11/2026, independentemente de emissor próprio municipal. Portanto, E0039 não comprova sozinho que todos os contribuintes daquele município estejam impedidos de emitir. Fonte: [NFS-e Informa — diretrizes para optantes do Simples](https://www.gov.br/nfse/pt-br/noticias/nfs-e-informa-diretrizes-sobre-a-obrigatoriedade-da-emissao-da-nfs-e-nacional-para-optantes-do-simples-nacional/).

## Validação desta entrega

Ensaios offline com A1 sintético, persistência em memória e respostas de API simuladas: revisão explícita, bloqueio de notas protegidas, manutenção da identidade e dos demais elementos da DPS, assinatura e esquema XSD, recuperação tardia e ausência de duplicidade. Não houve transmissão fiscal real, acesso ao cadastro do contribuinte ou envio de e-mail nesta validação. Os relatórios, fechamento e sincronização da 1.2.4 foram mantidos.
