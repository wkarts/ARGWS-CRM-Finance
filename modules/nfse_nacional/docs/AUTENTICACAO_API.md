# Autenticação da API — versão 1.4.0

Em **Definições → Configurações → Documentos Fiscais → NFS-e Nacional → Autenticação API**, configure o ambiente, o método e a atuação do certificado. O A1 e a atuação selecionada valem para produção e homologação. O leiaute continua sendo escolhido separadamente.

## Certificado próprio ou representação

| Atuação | Comportamento |
| --- | --- |
| Certificado do próprio emitente | Padrão preservado na atualização. O módulo continua exigindo correspondência entre o CPF/CNPJ configurado e o certificado. |
| Representante ou procurador | Aceita A1 e-CPF/e-CNPJ de outro titular, vinculado em memória somente à empresa ativa. A autoridade da representação é conferida pela SEFIN/ADN. |

O emitente cadastrado continua sendo a empresa representada. O módulo não substitui seu CPF/CNPJ pelo do procurador na DPS, nos eventos ou na consulta de distribuição. O certificado do representante é apresentado na conexão e usado nas assinaturas dos documentos novos. Não se acrescentam campos particulares ao XML fiscal.

A opção local não concede procuração. O vínculo deve existir nos serviços nacionais, por representação legal/cadastro ou autorização eletrônica vigente. O serviço nacional pode recusar a operação; essa recusa permanece visível. A concessão e a revogação são feitas na Receita Federal.

### Configurar

1. Na guia Emitente, mantenha o CPF/CNPJ da empresa que prestou o serviço ou cujos documentos serão consultados.
2. Na guia Autenticação API, selecione **Certificado digital A1** e **Representante ou procurador**.
3. Em **Instalar ou substituir certificado A1**, envie o `.pfx`/`.p12` do representante e a senha; salve. Também é possível usar o provedor já autorizado para essa empresa, se ele disponibilizar esse certificado pelo contrato existente.
4. Use **Verificar acesso ao ADN**. O botão consulta o ambiente salvo, respeita a pausa já registrada pela sincronização e não arquiva documentos, cria fila ou altera o NSU.
5. Utilize a sincronização e a emissão pelos fluxos existentes. A SEFIN verifica a autorização de emissão ao transmitir; o teste de consulta ao ADN não é uma emissão de teste.

O A1 local tem prioridade no cadastro unificado. Na ausência dele, permanece a resolução pelo provedor autorizado da empresa. Nenhum certificado é buscado em outra empresa. Alterar o modo exige a permissão de configurações; verificar acesso exige também consulta aos documentos nacionais.

## Resultado da verificação

O resultado pode informar `InscricaoCertificado`, `CnpjBase` ou `Procuracao`, somente quando esse valor vier de uma resposta aceita do ADN. Valores ausentes ou desconhecidos são mostrados como modalidade não informada. Uma rejeição não é tratada como procuração confirmada. Em resposta de ausência de documentos, a modalidade é apresentada como informação do ADN, sem atestar poderes para emissão.

O botão efetua uma consulta de leitura a partir do NSU confirmado. Não zera nem avança o cursor. Falhas e limites de consulta não são transformados em sucesso. Os logs registram a modalidade e o modo selecionado, sem novos campos de credenciais ou conteúdo XML.

## Usuário e senha

A extensão examinada utiliza a sessão já aberta do Portal Web para navegar por suas páginas. Esse caminho não fornece autenticação por senha nem token de integração para as APIs SEFIN/ADN.

O módulo continua usando certificado para emissão, eventos e distribuição. O cadastro legado de usuário/senha é preservado cifrado; selecionar esse método impede as operações incompatíveis. Abrir o Portal pelo link da tela não transfere a sessão ou a senha para a API.

## Compatibilidade e execução em segundo plano

- Credenciais anteriores, criptografia, prioridade do A1 local e escolha explícita entre certificados legados diferentes são preservadas.
- Campos vazios preservam as senhas salvas; uma alteração de usuário continua exigindo a senha correspondente.
- O cron precisa do A1 local ou de um provedor que disponibilize as credenciais ao contexto autorizado de execução. Não depende de uma janela do Chrome.
- A3 conectado ao computador do usuário não passa a funcionar no servidor PHP por essa atualização. A entrega suporta A1 em PFX/P12.
- XMLs já assinados e documentos históricos não são reescritos quando o certificado, ambiente ou modo de atuação é alterado.

## Fontes oficiais consultadas em 11/12/2026

- [Representação nas APIs de emissão e distribuição](https://www.gov.br/nfse/pt-br/noticias/nova-funcionalidade-possibilita-representacao-e-alternancia-de-perfis-na-nfs-e)
- [FAQ oficial, itens 17.7 e 28](https://www.gov.br/nfse/pt-br/perguntas-frequentes/teste-do-perguntas)
- [Manual dos contribuintes — API ADN v1.1, 03/11/2026](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/manual-contribuintes-api-adn-snnfse-v1-1-20261103.pdf)
- [Documentação de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/documentacao-atual)
- [Documentação de produção restrita](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita)

Os testes desta entrega usam certificados e respostas sintéticos. Não foi realizada transmissão autenticada real nem concessão de procuração na Receita Federal. Consulte a análise e o registro de validação da 1.4.0.
