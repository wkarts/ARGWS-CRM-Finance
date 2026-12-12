# NFS-e Nacional 1.4.6 — recuperação automática da sincronização

A sincronização passa a recuperar falhas temporárias automaticamente em qualquer empresa com uma execução iniciada e autorizada. O processamento continua a partir do NSU confirmado, usando a mesma gravação integral e transacional dos lotes da 1.4.5.

## Integração no Finance 4.2.8

Esta distribuição reúne a compatibilidade com eventos históricos da 1.4.5 original e os downloads consolidados do Finance 4.2.7. A migração 145 já publicada permanece intacta. Em **Documentos → Pacote mensal**, um ZIP contém todos os arquivos selecionados e um único PDF cobre a seleção inteira. A divisão de anexos continua restrita ao envio por e-mail.

## Comportamento

| Situação | Tratamento |
|---|---|
| Formatos históricos já conhecidos | Aplicam-se os leitores existentes, incluindo os cancelamentos corrigidos nas versões 1.4.4 e 1.4.5. O XML recebido permanece inalterado. |
| Falha de comunicação, timeout, HTTP 408/425/429/500/502/503/504 | Nova tentativa automática, com intervalo progressivo. A execução deixa de ser encerrada apenas por atingir cinco falhas temporárias. |
| Retorno fiscal E999 ou E2214, sem outra rejeição impeditiva | Nova tentativa automática por falha temporária do serviço nacional. |
| Resposta HTTP 2xx ilegível ou falha de persistência | Até três novas tentativas automáticas; persistindo o problema, a execução fica pausada para revisão. |
| Documento inconsistente, identidade divergente, credencial recusada, configuração inválida ou erro interno desconhecido | Pausa para revisão, com motivo e código registrados. O lote não é descartado e o NSU não avança. |
| Execução antiga bloqueada por formato de documento | Após uma atualização do módulo, faz uma reavaliação automática. Se continuar incompatível, permanece pausada; não entra em repetição infinita na mesma versão. |
| Funcionário inativo ou permissão revogada | A execução permanece bloqueada. A recuperação não substitui as autorizações da empresa. |

Os intervalos locais começam em 1 minuto e aumentam para 2, 4, 8, 16, 32 e, depois, 60 minutos. Um prazo maior informado pelo ADN prevalece. A contagem é zerada após um lote processado com sucesso. O botão **Retomar sincronização** não antecipa um intervalo de recuperação ainda vigente.

As pausas de consumo e os retornos de ausência de documentos continuam seguindo o prazo do serviço nacional. Uma consulta sem resultado não é tratada como erro temporário nem como autorização para avançar o NSU.

## Execução automática e empresas

- A recuperação usa a fila existente de cada empresa e ambiente, preservando o período selecionado.
- Com a tela aberta, a continuidade usa o POST protegido por CSRF já existente. A consulta de progresso continua somente leitura.
- Com a tela fechada, a recuperação depende do **cron nativo do CRM ativo no contexto da empresa**.
- Não é necessário habilitar uma nova opção para recuperar uma sincronização já iniciada. A configuração de consultas periódicas continua controlando a abertura de novos ciclos após sua conclusão.
- A atualização não habilita sincronizações novas em empresas nas quais o usuário não as iniciou nem altera a programação de consultas periódicas.

A tela distingue **Recuperação automática**, **Retomada após atualização** e **Pausada para revisão**. Uma execução que exige revisão deixa de exibir um horário de próxima tentativa automática.

## Integridade e compatibilidade

A rotina não escolhe um NSU alternativo, não pula documentos problemáticos e não reescreve XMLs recebidos. A confirmação do próximo NSU permanece vinculada à gravação de todos os itens conferidos no lote. Falhas durante a gravação provocam rollback; a próxima execução usa o cursor persistido.

O arquivo `FiscalEvent.php`, que contém as correções dos NSUs 24440 e 17, permanece idêntico ao da 1.4.5. `NationalService.php` e `NationalRepository.php`, responsáveis pela conferência e persistência do acervo, também permanecem inalterados.

As rotinas de emissão, certificado/representação, DANFSe, relatórios, preparação dos pacotes locais e envio de e-mail não foram refatoradas. O tratamento de recuperação realiza consultas de distribuição; não emite nem cancela notas.

## Alterações técnicas

- Nova classe `SyncRecovery` para classificar falhas e calcular intervalos.
- `SyncQueue` mantém a recuperação persistida, revalida a execução sob lock e conserva o isolamento por empresa/ambiente e a delegação do funcionário responsável.
- A distribuição repassa a etapa da falha e o prazo `Retry-After` à fila, sem expor corpos HTTP, certificados ou credenciais.
- Os logs passam a incluir categoria, código, número da tentativa e intervalo da recuperação, com sanitização.
- Migração 146 adiciona somente três campos auxiliares à tabela de execuções: `recovery_kind`, `recovery_code` e `recovery_version`. Não apaga, renumera ou reinicia registros fiscais. A migração pode ser repetida após falha intermediária.

Fontes técnicas consultadas: [semântica HTTP e Retry-After — RFC 9110](https://www.rfc-editor.org/rfc/rfc9110.html#name-retry-after) e [códigos de erro do libcurl](https://curl.se/libcurl/c/libcurl-errors.html).

## Validação informada no pacote original

Resultado: **134 suítes locais aprovadas**, incluindo as regressões anteriores de emissão, sincronização, eventos históricos, pacotes, e-mails, autenticação e interface.

A nova suíte de recuperação executou **158 verificações**, em produção e homologação, incluindo:

- oito indisponibilidades consecutivas, sem encerramento definitivo na quinta tentativa;
- prazos progressivos e `Retry-After` de duas horas;
- retomada por outro worker, com dados persistidos e período original;
- leitura do evento histórico corrigido na 1.4.5 depois da recuperação;
- falha de banco após inserção parcial, rollback e reprocessamento do mesmo lote;
- recuperação do progresso após interrupção do worker depois da confirmação do acervo;
- reavaliação após atualização sob o contexto autorizado do cron;
- pausa de documentos inconsistentes, credenciais inválidas, funcionário inativo e escopo/ambiente divergente;
- preservação do XML original, de seus hashes e do NSU em falhas.

Foram acrescentadas oito verificações de migração, incluindo falha intermediária, repetição e preservação dos dados. Os testes de interface verificam indicação de recuperação, pausa para revisão, horário, permissão e POST com CSRF.

Limites: transporte fiscal simulado, banco em memória e adaptador de teste para a migração. Não houve instalação no servidor do usuário, consulta autenticada real ao ADN, envio SMTP real ou execução da migração contra um MySQL de produção. As classes de aplicação e de geração de XML/PDF/ZIP foram exercitadas pelas suítes locais.

## Atualização

1. Atualize o Finance pela distribuição 4.2.8 com o módulo integrado. Substituir a pasta pelo ZIP original isolado remove as adaptações dos downloads.
2. Conclua a atualização do módulo no CRM para aplicar a migração 146 em cada instalação/empresa provisionada.
3. Mantenha o cron do CRM ativo para continuidade com a tela fechada. As execuções elegíveis serão retomadas automaticamente; **Retomar sincronização** permanece disponível.

Não desinstale o módulo e não altere manualmente o NSU.

Os XSDs foram novamente conferidos no Portal Nacional, conforme `docs/SCHEMAS_146.json`. As regras existentes de obtenção e vigência da IBPT por UF foram preservadas.
