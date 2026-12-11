# NFS-e Nacional — análise da sincronização e atualização 1.3.5

## O que os dois diagnósticos mostram

A consulta de 10/12/2026, às 23:30:40 no horário de Brasília, recebeu HTTP 200 do ADN, com 24 documentos. A resposta foi descompactada e passou pela conferência inicial do envelope e dos XMLs. A sincronização parou na etapa local `document_validation`, antes da gravação do lote.

As 24 recuperações de data auxiliar indicadas no primeiro arquivo foram tratadas pelo módulo. A própria consulta chegou ao estado `validated`. Esse contador não identifica a validação posterior que interrompeu o lote.

O segundo arquivo contém apenas a exceção genérica `SyncFailure`. O código 1.3.4 substituía o motivo original por uma mensagem genérica, atribuía HTTP 0 à exceção local e a registrava com uma referência diferente da operação que recebeu HTTP 200. Por isso, o arquivo exportado do erro não trazia o motivo nem a resposta da consulta correspondente.

Os registros permitem localizar a etapa do bloqueio, mas não identificar qual campo ou regra o provocou. Não contêm o XML rejeitado nem a mensagem original da validação. Não há fundamento nesses arquivos para atribuir a falha à autenticação, à recuperação da data auxiliar ou a uma regra fiscal específica.

## Correção entregue

- Mensagens locais conhecidas recebem códigos de diagnóstico e campos de referência. O motivo aparece na tela e no registro.
- Quando a validação falha em um item, ficam registrados a posição no lote, a quantidade de itens, o NSU, o tipo de documento e o SHA-256 do XML. O XML, CPF/CNPJ, certificado e credenciais não são incluídos.
- Na sincronização iniciada pela tela, o erro da fila utiliza a mesma referência da resposta do ADN. Exportar o erro reúne os registros correlacionados.
- Exceções locais deixam de receber um HTTP 0 inventado. A interpretação dos registros antigos da conferência local também foi corrigida.
- Causas desconhecidas continuam sem expor mensagens arbitrárias de bibliotecas, banco ou servidores.

Esta entrega corrige as falhas confirmadas do diagnóstico. Não altera a regra fiscal que bloqueou o lote, ainda desconhecida. As validações e a transação integral são preservadas: o lote rejeitado não avança o cursor, não perde documentos e pode ser retomado.

## Validação

12 suítes relacionadas aprovadas, incluindo distribuição, datas auxiliares, sincronização, fila, logs, controlador e interface. A nova suíte exercita o serviço e a fila com um lote sintético cujo segundo documento tem competência inválida, verificando o motivo, campo, posição, NSU, privacidade, correlação, ausência de HTTP 0 falso e retomada após uma resposta válida. Inclui 63 verificações com as regressões do acervo nacional.

Foram usados parser, criptografia, repositório e fila reais com adaptador de banco em memória e respostas simuladas. Não houve consulta autenticada ao ADN, emissão, instalação no CRM nem teste em MariaDB nesta rodada. A migração 135 não altera o banco.

## Próximo passo para concluir o caso

1. Atualize a pasta completa `modules/nfse_nacional` pelo conteúdo do ZIP e execute a atualização do módulo.
2. Na empresa afetada, clique em **Retomar sincronização**. O cursor confirmado será reutilizado.
3. Se o bloqueio reaparecer, em **Ver logs**, exporte o diagnóstico do novo erro e envie esse arquivo. Ele terá o motivo necessário para corrigir a incompatibilidade específica, caso exista.

Não é necessário limpar o histórico, reiniciar o NSU nem reenviar documentos fiscais.
