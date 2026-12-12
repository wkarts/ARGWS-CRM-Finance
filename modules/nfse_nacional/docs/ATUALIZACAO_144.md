# NFS-e Nacional — correção de sincronização 1.4.4

Atualização incremental de 12/12/2026. Inclui os recursos de preparação automática de pacotes da versão 1.4.3.

## Causa identificada nos novos diagnósticos

Os dois arquivos enviados identificam a mesma falha na leitura de um cancelamento distribuído pelo ADN:

| Campo | Valor registrado |
|---|---|
| Resposta do ADN | HTTP 200, documentos localizados |
| Quantidade no lote | 50 itens |
| Item que interrompe a conferência | 40 |
| NSU do evento | 24440 |
| Tipo de evento | 101101 — cancelamento |
| Sequência no XML (`nSeqEvento`) | 0 |
| Número do pedido (`nPedRegEvento`) | 1 |
| Sufixo do identificador EVT | 001 |
| Diagnóstico | SYNC_EVENT_IDENTITY |

O módulo já separava o número do pedido da sequência do evento, mas ainda exigia sequência maior que zero e, no cancelamento, sequência exatamente igual a 1. O cancelamento acima era rejeitado antes da gravação; a retomada recebia o mesmo lote e encontrava novamente o mesmo impedimento.

Essa é a causa concreta identificada pelo novo diagnóstico. O bloqueio ocorreu na conferência local após o retorno do ADN.

## Correção aplicada

A versão 1.4.4 reconhece o cancelamento histórico com sequência zero quando existe **pedido explícito 1 e identificador terminado em 001**. Continuam obrigatórias a correspondência da chave da NFS-e, ambiente, tipo, identificador do pedido, estrutura do evento registrado e datas. O deferimento de cancelamento continua sujeito à conferência do motivo correspondente.

O valor zero permanece no XML e nos dados de origem. Não se reescreve o documento fiscal nem se inventa um novo evento. A compatibilidade fica identificada internamente e o diagnóstico da distribuição registra sua quantidade em `legacy_zero_sequence_events`.

As consultas individuais e a recuperação de eventos usam a mesma interpretação. O número do pedido retornado no envelope passa a ser comparado ao campo correspondente do XML, mantendo a sequência original separada.

Não há liberação geral de sequência zero: pedidos ausentes, zerados, divergentes ou duplicados, outro número de ocorrência, eventos não reconhecidos como cancelamento, ambientes diferentes e identificadores inconsistentes continuam sendo rejeitados.

O contrato histórico publicado pelo Portal Nacional distingue `nPedRegEvento` de `nSeqEvento`, forma o identificador EVT a partir do pedido e define o campo numérico de até três posições com um padrão que admite zero. O tratamento acrescentado é delimitado ao formato de cancelamento efetivamente identificado nos logs; não muda a geração dos novos pedidos fiscais.

Fonte: [pacote histórico de esquemas XSD do Portal Nacional](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/leiaute-e-esquemas-antigos/xsd_pl_nfse_1-00-producao.zip/view).

## Preservação do acervo e do NSU

A atualização não redefine o NSU, não apaga notas, não ignora o item 40 e não confirma parcialmente o lote.

A rotina mantém esta sequência: conferir todos os itens, gravar as notas e os eventos, aplicar o cancelamento correspondente e confirmar a transação. Somente então o cursor avança normalmente. Uma falha posterior de validação ou persistência conserva o cursor anteriormente confirmado e desfaz as gravações parciais daquela transação.

A migração 144 não executa alterações de tabelas ou dados. Ao atualizar de uma versão anterior à 1.4.3, o mecanismo nativo do Perfex aplica também as migrações intermediárias existentes.

## Testes realizados

O teste de regressão reproduz os valores do diagnóstico: cancelamento no item 40, NSU 24440, sequência zero, pedido 1 e EVT terminado em 001. Antes da correção, ele falhou com a mesma exceção da versão anterior.

Depois da correção, foram aprovadas 78 verificações específicas, nos dois ambientes, abrangendo:

- Lote de 50 itens e avanço do cursor somente depois da gravação integral.
- Falha real no item posterior ao cancelamento, sem confirmação parcial.
- Falha de escrita no banco, rollback e retomada bem-sucedida.
- Aplicação da situação cancelada à nota correspondente.
- Preservação byte a byte dos XMLs da nota e do evento, com hashes originais.
- Reapresentação do mesmo evento sem duplicação ou perda de documentos.
- Consulta de evento por GET, sem transmitir novo pedido de cancelamento.
- Geração real do DANFSe e de ZIP contendo XML, evento, DANFSe e relatório.
- Rejeição de divergências de número, chave, ambiente, tipo e estrutura.

Foram aprovadas **131 suítes locais de integração e regressão**, com resultado detalhado em `docs/VALIDACAO_144.json`.

O evento dos testes foi construído com os campos registrados nos diagnósticos; os arquivos enviados não incluem o XML fiscal completo. As conexões ADN/SEFIN, SMTP e banco usam adaptadores de teste. Não foi executada uma sincronização autenticada no servidor dessa empresa.

## Como aplicar

1. Atualize a pasta completa `modules/nfse_nacional` com o ZIP 1.4.4, incluindo `vendor`, pelo procedimento habitual do Perfex.
2. Execute a atualização de versão indicada pelo CRM. Não desinstale o módulo para atualizar.
3. Na empresa afetada, abra **Documentos → Emitidas no ambiente nacional** e clique em **Retomar sincronização**.
4. Mantenha o NSU confirmado atual. Não reinicie o histórico nem apague notas para aplicar esta correção.

A preparação automática de XMLs, DANFSe e relatório após **Conferir documentos**, o envio de e-mail e o agendamento mensal da 1.4.3 permanecem incluídos.

Os XSDs oficiais foram novamente conferidos; os resultados estão em `docs/SCHEMAS_144.json`. A atualização de IBPT por UF continua com as configurações e tabelas locais existentes.

## Integração no Finance 4.2.6 — Documentos

O Finance mantém o CSS, as abas e os painéis nativos do módulo. A conferência da seleção passa a existir também quando o volume exige preparação por partes: mostra totais da seleção completa, emitidas, recebidas, canceladas e origem CRM/nacional. Durante a coleta, os contadores aguardam a seleção concluída, sem apresentar zeros como resultado final.

Partes já concluídas ficam disponíveis para download durante a preparação das demais ou após falha posterior. Os nomes e rótulos de partes em andamento não anunciam uma quantidade final. Cada PDF de fechamento é extraído do ZIP já preparado, byte a byte, com a mesma verificação de contexto, proprietário, permissão, expiração, snapshot fiscal e integridade. Relatórios por parte identificam explicitamente a parcela coberta; não são apresentados como fechamento consolidado de toda a seleção.

Regressões do Finance exercitam a view PHP e o JavaScript reais em DOM: quatro painéis, seleção de 164 notas com 125 empacotadas, contadores globais, download parcial, conclusão em duas partes, refazer, ausência de destinatário e falta de permissão de exportação. A fila é exercitada com 1.101 XMLs, ZIPs/PDFs reais, acesso antes do término, falha posterior, blocos ausentes, troca de empresa, proprietário e rota GET do controller. Não houve envio de e-mail ou chamada fiscal externa nestes testes.
