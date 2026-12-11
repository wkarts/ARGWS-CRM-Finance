# NFS-e Nacional — 1.3.1

Ajuste pontual no cartão **Serviço padrão**, na guia Serviço e tributos:

- NBS ocupa uma linha inteira.
- A descrição do serviço fica logo abaixo, também em largura total.
- Serviço nacional, código municipal e IBGE permanecem na primeira linha.
- Os demais cartões e o formulário de emissão permanecem como na 1.3.0.

Campos, valores, validações, regras fiscais, IBPT, XSDs e transmissão não foram alterados. A migração 131 não modifica o banco.

Validação: teste existente de organização e salvamento das configurações aprovado; comparação do HTML com a 1.3.0 em dois cenários confirmou a primeira linha e todo o restante da tela idênticos. Arquivos PHP alterados conferidos quanto à sintaxe. Sem instalação no CRM ou transmissão fiscal real.

Instalação: substitua a pasta `modules/nfse_nacional` pela pasta completa do ZIP, execute a atualização do módulo no Perfex e recarregue as configurações.
