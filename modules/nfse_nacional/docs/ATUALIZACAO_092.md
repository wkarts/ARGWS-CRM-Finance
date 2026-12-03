# 0.9.2 — Numeração ocupada, erro detalhado e sugestão de correção

24/11/2026. Base: pacote 0.9.1 em desenvolvimento, SHA-256 `747ece8729ac2e04d588a48d422772efda1e14dc3c599f0f7464f21f187d6d39`. Nenhum arquivo anterior foi removido.

## Diagnóstico do documento 3 no portal

O acesso autenticado permitiu conferir os registros reais: a consulta GET da DPS retornou HTTP 404/E2404 com `tipoAmbiente=0`, corretamente reconhecido pela 0.9.1. Depois, o reenvio de 11h15 retornou HTTP 400 com JSON de 396 bytes, ambiente de produção identificado e nenhum detalhe extraído pelo leitor anterior. O corpo original desse erro não foi armazenado; seu motivo não pode ser reconstruído a partir do hash.

A DPS utiliza série 1 e número 1, estrutura válida para aplicação própria/API. A última consulta realizada às 11h22 não localizou NFS-e para ela. Não há evidência de numeração ocupada nesse documento; não se deve afirmar que incrementar resolverá esse HTTP 400. Não houve nova emissão durante a investigação.

## Comportamento implementado

O incremento local entre documentos já existia. Esta atualização acrescenta a verificação de ocupação externa, para o caso de outro emissor ter usado a mesma combinação emitente/ambiente/série/número.

| Retorno da verificação | Ação |
| --- | --- |
| XML oficial corresponde integralmente à DPS original | Recupera a autorização, sem novo envio nem incremento |
| Mesmo identificador e ambiente; XML oficial confirma outros dados de tomador, competência ou valor | Arquiva a evidência e a DPS original criptografadas e reserva o próximo número |
| Divergência apenas em outros detalhes ou identidade/ambiente inconsistente | Exige conferência; não avança |
| E2404 reconhecido, sem NFS-e localizada | Usa a reserva atual; ausência isolada não prova conflito |
| Timeout, erro de acesso, resposta incompleta ou HTTP 400 sem motivo | Mantém a numeração para consulta e diagnóstico |

Nas configurações de emissão, a opção **Avançar automaticamente quando a numeração estiver comprovadamente ocupada** ativa a verificação antes do envio, inclusive no serviço usado pelas automações. A atualização preserva a escolha existente; em configurações sem essa opção, ela inicia desmarcada. A conferência examina no máximo cinco números por ação. Não existe laço de retransmissões fiscais: depois de encontrar uma numeração livre, ocorre somente o envio previsto pelo fluxo normal.

No documento com DPS reservada, **Verificar/corrigir numeração** permite a conferência manual com a permissão nativa de transmissão. Essa ação consulta e prepara a reserva; não realiza POST fiscal. Se a consulta não localizar nota e não houver conflito comprovado, informa isso e conserva o número. Após uma correção confirmada, revise/valide o rascunho antes de emitir.

O botão **Reenviar a mesma DPS** mantém seu significado: consulta e conserva exatamente o XML e o número da tentativa original. A recuperação de uma transmissão inconclusiva não é transformada silenciosamente em outra emissão.

## Diagnóstico dos erros

O leitor aceita erro singular/plural em objeto ou lista e as variantes de capitalização previstas na compatibilidade do JSON. Também exibe mensagens de requisição e validação de campos. Respostas parciais ou genéricas continuam inconclusivas; essa normalização não amplia a interpretação de um 404 como autorização para reenviar.

As sugestões são orientações locais associadas a códigos publicados, preservando a descrição original do serviço: E0010 para faixa de série; E1235 para esquema XML; E1225 para GZip/Base64; E1228/E1229 para namespaces/codificação; E1200/E1634 para certificado. Código desconhecido não recebe uma causa inventada. O código e a sugestão aparecem na resposta da operação e no diagnóstico persistido quando houver retorno fiscal disponível.

Referências: [FAQ oficial, seção 18](https://www.gov.br/nfse/pt-br/perguntas-frequentes/perguntas-frequentes-nfs-e-v1-3-20261106.pdf), [alterações oficiais dos códigos em 24/04/2026](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/atualizacoes-e-implantacoes) e [manual oficial da API](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual/manual-contribuintes-emissor-publico-api-sistema-nacional-nfs-e-v1-2-out2025.pdf). O Swagger não ficou acessível nesta sessão.

## Persistência e isolamento

A migração 092 não executa SQL nem reescreve dados. A opção usa as configurações existentes por empresa. O histórico de conflitos usa o campo de metadados existente, com arquivos cifrados pelo mesmo mecanismo e escopo criptográfico; não altera chaves, certificados ou credenciais.

Cada correção conserva o XML assinado anterior, os dados do documento e o XML oficial usado como evidência. O histórico é limitado a 100 correções por documento; atingir o limite bloqueia novos avanços, sem descartar registros. A sequência mantém seu escopo por ambiente/emitente/série e usa transação com bloqueio de linha. Os bloqueios por fatura/documento e a proteção CSRF permanecem obrigatórios. O conteúdo arquivado não é incluído no JSON público do documento nem nos logs.

## Validação

- 65 suítes PHP locais aprovadas, mantendo os ensaios anteriores.
- 11 suítes JavaScript/jsdom aprovadas; erros e sugestões inseridos como texto, sem executar HTML.
- 21 verificações novas do fluxo de numeração: recuperação, avanço, ausência, timeout, ambiente divergente, divergência ambígua, limite e um único envio com número livre.
- 14 verificações novas de formatos de erro e sugestões, além das 93 verificações anteriores do SDK.
- MariaDB 11.8.6 descartável: 11 verificações de reserva, arquivo criptografado, reprocessamento, rollback e dois processos simultâneos; próximos números 102 e 103 distintos.
- Matriz SQL com prefixo e sem prefixo, independente e com metadados opcionais Multiempresa: aprovada em contratos CodeIgniter adaptados, incluindo leitura criptográfica anterior e instalação retomável.
- Ensaios SQL anteriores de sincronização durável, vários lotes, retomada, alíquotas/permissões e concorrência das automações: aprovados com SEFIN simulada.
- A nova rota foi conferida quanto a POST, permissão de transmissão e CSRF.

Não foi efetuada transmissão fiscal real para validar esta versão. Os testes SQL utilizam adaptadores do núcleo do CRM, não substituem homologação completa de instalação/atualização em Perfex/Multiempresa reais. A compatibilidade visual de ícones depende do CSS nativo não disponível no ensaio jsdom.

## Atualização

Atualize `modules/nfse_nacional` com o pacote completo, sem desinstalar ou apagar armazenamento. Execute a atualização normal do CRM. Ative a verificação automática nas configurações se desejar esse comportamento. Não altere manualmente a sequência para tentar resolver um HTTP 400 ainda sem motivo identificado.
