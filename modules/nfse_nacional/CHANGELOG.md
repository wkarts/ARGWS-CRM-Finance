## 1.5.2 — 12/12/2026

- Finance 4.3.3 inclui as migrações de continuidade 151 e 152 e mantém os downloads consolidados, a validade e o reenvio dos links.
- Reconecta uma vez a consulta GET ao ADN após interrupções transitórias, mantendo certificado, empresa, ambiente e o mesmo NSU.
- Segunda conexão HTTP/1.1 com tempo limitado; respeita status e Retry-After recebidos, inclusive se o corpo for interrompido.
- Mantém a fila de recuperação para falhas persistentes e não trata HTTP 200 incompleto como conclusão ou bloqueio fiscal.
- Diagnósticos numéricos de tentativas e primeiro código cURL; nenhuma exposição de XML ou credenciais.
- Preserva a correção do Pacote mensal da 1.5.1 e todas as rotinas de emissão, pacotes e e-mails. Migração sem SQL.
- Validação do pacote de origem com 146 suítes aprovadas, incluindo reconexão testada com HTTPS/mTLS real em loopback. Detalhes em docs/ATUALIZACAO_152.md.

## 1.5.1 — 12/12/2026

- Resolve as configurações antes de iniciar a consulta de pacotes salvos, evitando que filtros do pacote sejam aplicados à tabela de configurações.
- Limpa a consulta interrompida quando ocorre uma exceção na abertura da tela, para não contaminar as consultas seguintes do cabeçalho do CRM.
- Mantém pacotes preparados, links, downloads, identificação da empresa nos e-mails, notas e NSU. Migração de continuidade sem SQL.
- Regressão com CodeIgniter 3.1.13 original, model/controller reais e SQL SQLite: versão anterior reproduz a falha; correção validada com dois modos de erro do driver.

## 1.5.0 — 12/12/2026

- O Finance 4.3.2 mantém um único ZIP e um único relatório de fechamento consolidado na tela Documentos, independentemente do tamanho do lote.
- Corrige o download na tela do pacote mensal com rotas administrativas explícitas, evitando a colisão entre a ação interna e o controller público `Package_download`.
- Disponibiliza ZIP e relatório salvo assim que a preparação termina; ambos permanecem acessíveis ao reabrir o pacote e após o envio, durante a validade.
- Identifica a empresa por razão social e CPF/CNPJ no assunto e corpo dos e-mails mensais, tanto por link quanto por anexo, nos envios manuais e agendados. Mantém a competência e a identificação de homologação.
- Exibe a empresa na página pública de download. URLs já emitidas, prazos, arquivos preparados e reenvio sem recomposição permanecem preservados.
- Não altera emissão, sincronização ADN, NSU ou cálculos fiscais. Migração sem alteração de tabelas.

## 1.4.9 — 12/12/2026

- Reutiliza pacote pronto ao reabrir a competência, sem iniciar novamente a preparação ou invalidar por notas posteriores.
- Reenvio explícito com os mesmos arquivos e link, inclusive para outros destinatários, com proteção persistente contra duplicação de requisição.
- Corrige download público em rotas empresariais por query e armazenamento com uploads montado por symlink. Mantém expiração, criptografia e isolamento.
- Resumo salvo e download do relatório existente no ZIP, sem recompor o acervo.
- A migração aditiva preserva notas, NSU e recuperação da 1.4.8. O pacote de origem registra 141 suítes locais aprovadas.
- O Finance 4.3.1 mantém um ZIP e um PDF de fechamento para toda a seleção, inclusive em lotes grandes. O link público também entrega o ZIP completo.

## 1.4.8 — 12/12/2026

- Recuperação comum de identificadores auxiliares de eventos, com equivalência numérica e conferência criptográfica do registro completo quando necessário.
- Mantém correspondência dos campos fiscais, XML original, confirmação integral do lote e retomada do NSU persistido. Pausas elegíveis anteriores são reavaliadas pelo cron após a atualização.
- Diagnóstico de formato, comprimento, sufixo e motivo do identificador, sem dados identificáveis.
- Preserva a recuperação da 1.4.6 e os pacotes por link da 1.4.7. Migração de continuidade sem SQL.
- O pacote de origem registra 139 suítes locais aprovadas, incluindo 140 verificações novas. O XML exato do NSU 17 não foi fornecido; condições e limites em docs/ATUALIZACAO_148.md.
- O Finance 4.3.0 mantém a entrega em ZIP único, o relatório consolidado e os prazos da sincronização e dos links.

## 1.4.7 — 12/12/2026

- Envio mensal por um e-mail de link, com validade configurável de 1 a 365 dias (padrão 30), download público protegido por token e limpeza pelo cron.
- Armazenamento local cifrado de PDFs e ZIPs, leitura em blocos, retomada HTTP Range e integridade antes do download.
- Preparação local contínua pelo cron, cache de DANFSe e compressão rápida; remove remontagens para caber no limite de anexos no fluxo por link.
- Mantém automação mensal completa, preparação manual opcional, anexos como alternativa e leitura de pacotes anteriores. Nenhuma alteração em notas, NSU ou recuperação da sincronização.
- A migração 147 preserva o histórico e amplia o campo de tamanho. As medições do pacote de origem estão em docs/ATUALIZACAO_147.md.
- Finance 4.2.9 mantém um ZIP único no CRM e no link da contabilidade. O manifesto e o relatório consolidado cobrem toda a seleção. A área de Documentos também oferece o PDF separado.
- O armazenamento reconhece a pasta persistente de uploads da empresa ativa no Multiempresa. O histórico registra tamanho e SHA-256 do arquivo entregue.

## 1.4.6 — 12/12/2026

- Recuperação automática por empresa e ambiente para falhas temporárias, com intervalos progressivos e respeito ao Retry-After.
- Mantém a fila ativa após cinco falhas temporárias; limita repetição de respostas ilegíveis e falhas de gravação.
- Reavalia uma vez por atualização as execuções elegíveis bloqueadas; preserva revisão para credenciais, configuração e documentos inconsistentes.
- Mantém locks, delegação, XMLs originais e confirmação integral do NSU. Cron e tela autorizada retomam do cursor persistido.
- Interface e logs distinguem recuperação automática de pausa para revisão. Migração aditiva sem alteração de registros fiscais.
- 134 suítes aprovadas, incluindo 158 verificações de recuperação e 8 da migração. Consulte docs/ATUALIZACAO_146.md.
- No Finance, incorpora também a correção de leitura de substituições da 1.4.5 de origem e preserva o ZIP único e o fechamento consolidado da 4.2.7.

## 1.4.5 do módulo de origem — 12/12/2026

- Corrige o bloqueio do primeiro lote no evento 105102 do NSU 17: sequência zero, pedido explícito zero e EVT terminado em 001.
- Compatibilidade limitada à leitura desse formato de substituição; preserva os valores recebidos e valida chave, ambiente, tipo e estrutura do evento.
- Preserva o tratamento de sequência zero/pedido 1 da 1.4.4. Nenhum evento é pulado; o NSU só avança após gravar integralmente o lote.
- Mantém XML, DANFSe, relatórios, pacotes locais e automações de e-mail. Migração sem operações SQL.
- 132 suítes locais aprovadas, incluindo 84 verificações novas e as 78 da correção anterior. Consulte docs/ATUALIZACAO_145.md.

## 1.4.5 do Finance — 12/12/2026

- Restaura um único download do pacote mensal completo e um único relatório de fechamento consolidado, mantendo a aparência original de Documentos.
- Downloads deixam de usar as partes limitadas para e-mail. ZIP completo contém diretamente todos os XMLs/DANFSe selecionados, eventos, manifesto e fechamento, sem ZIPs intermediários.
- Reutiliza DANFSe já preparados; gera o arquivo em armazenamento temporário privado e transmite por streaming. Relatório consolidado pode ser baixado após a coleta completa, enquanto os DANFSe terminam de ser preparados.
- Preserva envio e retomada existentes, acervo, NSU, configurações e trabalhos já preparados. Migração 145 de continuidade sem SQL.

## 1.4.4 — 12/12/2026

- Preserva o padrão visual de Documentos e mostra a conferência também em seleções grandes. Partes concluídas e seus relatórios de fechamento ficam disponíveis durante a preparação ou após falha, com identificação explícita de pacote incompleto e verificação de integridade/permissões.

- Corrige o bloqueio de cancelamentos históricos com sequência zero, pedido explícito 1 e identificador EVT terminado em 001, reproduzido a partir do diagnóstico do NSU 24440.
- Preserva sequência e XML originais; mantém conferência de chave, ambiente, tipo, pedido, estrutura e datas. Consultas de eventos utilizam a mesma compatibilidade delimitada.
- Acrescenta contador seguro da compatibilidade no diagnóstico da distribuição.
- Mantém confirmação integral do lote, rollback, retomada, acervo, DANFSe e pacote mensal. Migração de continuidade sem operações SQL.
- Inclui regressão de 78 verificações específicas; relatório em docs/ATUALIZACAO_144.md.

## 1.4.3 — 12/12/2026

- Conferir documentos passa a iniciar automaticamente o pacote completo, independentemente de destinatários de e-mail ou de permissão para envio.
- Download visível assim que o pacote fica pronto; Preparar pacote e Refazer pacote permanecem opcionais. Preparação existente é reutilizada pelo fluxo idempotente.
- Solicitação de envio durante uma etapa de preparação aguarda a chamada em andamento, preservando CSRF e a confirmação do usuário.
- Migração de continuidade sem operações SQL. Acervo, NSU, sincronização e composição fiscal preservados.
- 130 suítes locais aprovadas; detalhes em docs/ATUALIZACAO_143.md.

## 1.4.2 — 11/12/2026

- Enviar pacote prepara e envia automaticamente a partir do acervo local. Preparar pacote e Refazer pacote são opcionais; a composição não consulta o ADN nem altera NSU.
- Remove limite de 1.000 documentos por ZIP no processamento retomável; divide por tamanho compactado e reutiliza PDFs cifrados, gerados uma vez por preparação.
- Manifesto com hashes SHA-256 dos arquivos e indicação dos documentos de cada ZIP no relatório. Recuperação do progresso após resposta HTTP perdida e proteção de respostas JSON do processamento.
- Corrige a correlação do identificador de evento histórico com nPedRegEvento, mantendo validações e transação integral do lote. Acrescenta diagnóstico SYNC_EVENT_IDENTITY com campos numéricos seguros.
- Migração 142 cria apenas armazenamento auxiliar de DANFSe. Preserva acervo, configurações, credenciais e NSU confirmado.
- 129 suítes locais aprovadas; envio direto e fechamento mensal com 1.101 XMLs, 37 DANFSe reais sem renderização repetida. Detalhes e limites em docs/ATUALIZACAO_142.md.

## 1.4.1 — 11/12/2026

- Leitura de NFS-e histórica cStat 101, preservando XML e sem interpretar substituição como cancelamento. Diagnóstico seguro do valor cStat rejeitado.
- Até cinco lotes por chamada interativa e dez pelo cron, com continuidade limitada pelo tempo e pelos intervalos do ADN. NSU confirmado somente após persistência integral.
- Verificação de acesso distingue validação local do A1, espera do ADN e consulta efetivamente realizada.
- Preparação de pacotes em etapas; ZIPs de até 5 MB, blocos cifrados de armazenamento, downloads independentes, envio SMTP por parte e retomada idempotente.
- Migração 141 adiciona apenas tabelas auxiliares. Preserva documentos, eventos, configurações, credenciais e NSU.
- 126 suítes locais aprovadas. Detalhes e limites em docs/ATUALIZACAO_141.md.

## 1.4.0 — 11/12/2026

- Adiciona escolha explícita de certificado próprio ou representante/procurador, com A1 e-CPF/e-CNPJ, válida nos dois ambientes.
- Mantém a empresa representada na DPS, nos eventos e nas consultas; utiliza o certificado selecionado na conexão e na assinatura. A autorização continua sendo validada pela SEFIN/ADN.
- Vincula o certificado resolvido a uma única empresa por instância, preservando as verificações de contexto, provedor e permissão existentes.
- Adiciona verificação de acesso ao ADN e leitura da modalidade TipoConsulta, sem arquivar documentos, criar fila ou alterar NSU.
- Preserva autenticação própria como padrão, criptografia, credenciais legadas, XMLs, notas, correções da 1.3.6 e transações integrais dos lotes.
- Inclui migrações sequenciais de continuidade sem operações SQL ou alterações de opções.
- Acrescenta testes de representação, assinatura, emissão/recusa, sincronização/rollback e interface, além da análise de portabilidade da extensão 3.0.0.41.

## 1.3.6 — 11/12/2026

- Corrige o leitor da chave de acesso conforme o tipo oficial TSIdNFSe 1.02: as quatro posições do código aleatório admitem números e letras maiúsculas, mantendo o último dígito e os demais trechos numéricos restritos.
- Preserva a leitura de chaves históricas e de acervos mistos, independentemente da versão selecionada para novas emissões.
- Mantém a conferência entre chave do envelope e do XML, transação integral do lote, retomada a partir do NSU confirmado e XML original sem reescrita.
- Adiciona regressão do lote com 24 itens, falha no NSU 74, rollback e retomada nos dois ambientes, além de validação do formato com os XSDs oficiais incluídos.
- Migração sem operações SQL, limpeza de notas, redefinição de NSU ou alterações de configurações.

## 1.3.5 — 10/12/2026

- Preserva o motivo conhecido da validação que interrompe a sincronização, com código e campo de referência.
- Identifica posição do item no lote, NSU, tipo e hash do XML, sem registrar seu conteúdo ou credenciais.
- Reúne o erro da fila com a resposta da API na mesma operação nas consultas iniciadas pela tela.
- Não preenche HTTP 0 para exceções locais e corrige a interpretação de registros antigos dessa etapa.
- Mantém validações fiscais, transação integral do lote, cursor, retomada, isolamento por empresa e dados existentes.
- Esta versão corrige o diagnóstico; a regra específica que bloqueou os documentos enviados ainda depende do novo registro detalhado.

## 1.3.4 — 10/12/2026

- Ajuste fino nas configurações: listas de Serviço e NBS abertas para baixo recebem margem superior de 2 px.
- Preserva a abertura para cima, altura dos campos, pesquisa e seleção. Sem alterações fiscais ou de banco de dados.

## 1.3.3 — 10/12/2026

- Remove o espaço entre o botão e a lista aberta dos comboboxes Serviço e NBS nas configurações.
- Elimina a folga de linha de base do botão e zera a margem do menu externo, ancorando-o à borda do campo.
- Preserva abertura para cima, pesquisa, seleção, disposição dos campos e demais cartões.
- Sem alteração de regras fiscais, IBPT, XSDs, transmissão ou banco de dados.

## 1.3.2 — 10/12/2026

- Corrige o CSS que aplicava altura e espaçamento de campo à caixa externa do Bootstrap Select.
- Remove borda, sombra e recuo duplicados dos comboboxes de Serviço e NBS nas configurações; alinha seus botões em 32 px com os outros campos.
- Preserva pesquisa, seleção, valores, disposição NBS/descrição e demais cartões.
- Sem alteração fiscal, de IBPT, XSDs ou banco de dados.

## 1.3.1 — 10/12/2026

- Ajusta somente o cartão Serviço padrão: NBS acima da descrição do serviço, ambos em largura total.
- Preserva a primeira linha do cartão, os demais cartões e a disposição do formulário de emissão.
- Sem alteração de campos, valores, regras fiscais, IBPT, XSDs ou banco de dados.

## 1.3.0 — 10/12/2026

- Organiza Emissão, Serviço e tributos e Autenticação API em cartões compactos, com regras complementares recolhidas e controles preservados.
- Agrupa ambiente/leiaute, certificado, credenciais legadas, automações, sincronização e tributos conforme a função de cada guia.
- Abre automaticamente a seção de um campo inválido; mantém credenciais visíveis quando esse método é selecionado e o cadastro de A1 aberto em ausência/conflito.
- Distingue homologação 1.01 sem atualização publicada de falha de download. Mantém o pacote histórico e identifica a situação como Histórico local, sem instalar XSD 1.02 nem simular atualização.
- Corrige a apresentação do resultado anterior específico da 1.2.9 ao abrir as configurações, sem nova consulta de rede. Falhas novas de conexão, HTML ou ZIP continuam indicadas.
- Preserva regras fiscais, IBPT, XML/assinatura, versão por documento, APIs e corte de emissão de 2027. Migração sem alterações SQL.

## 1.2.9 — 10/12/2026

- Compacta a guia IBPT e esquemas XML: resumo de UF/versão/vigência/situação, detalhes e importação CSV recolhidos.
- Reúne os quatro pacotes XSD em tabela, com atualização e detalhes por linha; horário de Brasília e avisos locais, sem salto para o topo.
- Preserva formulário nativo, CSRF, importação, regras de vigência e atualização IBPT, cache e validação dos schemas.
- Aplica a regra de emissão solicitada para 01/01/2027, à meia-noite de Brasília: 1.01 fica histórica; preparação de novos documentos e POSTs/reenvios de DPS 1.01 são bloqueados nos dois ambientes.
- Mantém consultas, XMLs e eventos de notas existentes. A escolha de 1.02 não converte documentos antigos; rascunhos sem transmissão podem ser excluídos e preparados novamente pelo fluxo existente.
- Desabilita a seleção e a atualização automática dos pacotes 1.01 após o corte. A data é política do módulo, distinta da descontinuação oficial dos endpoints, ainda sem data no comunicado consultado.
- Migração sem alterações SQL.

## 1.2.8 — 10/12/2026

- Substitui a escolha exclusiva de produção por um único seletor de versão, válido para produção e homologação. Alterar o ambiente não altera a versão selecionada.
- Remove a trava local que impedia o envio de leiaute 1.01 em homologação. A aceitação pelo serviço nacional é tratada pela resposta fiscal, sem conversão ou tentativa automática em outra versão.
- Respeita as diferenças estruturais dos XSDs de produção 1.01, homologação histórica 1.01 e 1.02. Validação local e assinatura cobrem as quatro combinações.
- Eventos seguem a versão da nota nos dois ambientes, preservando pedidos pendentes já assinados.
- Inclui painel e cache de schemas de homologação 1.01. A descoberta não confunde pacote 1.02 publicado com uma atualização de 1.01.
- Converte a configuração anterior para uma seleção única preservando o contrato do ambiente que estava ativo. Formulário antigo continua aceito como alias; não se mantém um segundo parâmetro.
- Mantém documentos, sequências, integrações, permissões e regras IBPT. Migração sem mudanças SQL.

## 1.2.7 — 10/12/2026

- Adiciona seleção por empresa de produção 1.01, 1.02 ou mais recente suportada (atualmente 1.02). Instalações existentes continuam em 1.01 até alteração explícita.
- Fixa o contrato no rascunho e resolve documentos legados pelo XML armazenado. Consultas, correções de numeração, recuperação, reenvios e substituições mantêm a versão do documento.
- Produção 1.02 usa SEFIN `/v2` com geração XML e validação XSD correspondentes. Homologação atual permanece em 1.02.
- Eventos locais e do acervo nacional usam o contrato da nota em produção e preservam pedidos pendentes já assinados.
- Mantém caches e atualização de XSD separados para produção 1.01, produção 1.02 e homologação 1.02. Inclui o pacote oficial de produção publicado em 08/12/2026, conferido por hash.
- Bloqueia mistura XML/API antes do POST. Homologação histórica 1.01 permanece consultável; novo envio incompatível não muda XML nem incrementa tentativas.
- Preserva série/sequência, vínculos de fatura, permissões, autenticação, download IBPT por UF e correções da 1.2.6. Migração sem mudanças SQL.

## 1.2.6 — 10/12/2026

- Corrige o hash desatualizado na tela após rejeição da transmissão e preserva a proteção contra conflitos reais de salvamento.
- Salvar sem alteração mantém rejeição, erro, XML submetido e histórico; consulta sem nota localizada conserva a rejeição definitiva.
- Uniformiza o tratamento de `idDps` opcional nulo/vazio e mantém a correlação integral do XML. Acrescenta diagnóstico sanitizado do identificador e horários para E0008.
- Recuperação por chave utiliza a DPS arquivada após revisão, inclusive em rascunhos com tentativa anterior.
- Inclui os XSDs oficiais 08/12/2026 e adapta novas DPS e pedidos de evento de produção restrita ao leiaute 1.02. Preserva os pedidos antigos já assinados.
- Adiciona atualização diária dos esquemas pelo cron e botões manuais na guia IBPT e esquemas XML, com download direto do Portal Nacional, isolamento por empresa e manutenção do último pacote compatível.
- Mudanças no contrato XML ficam baixadas e pendentes de compatibilização. Produção mantém o leiaute 1.01 do endpoint existente, publicado em paralelo ao endpoint v2.
- Migração 126 sem alterações de tabelas ou regravação de documentos. Consulte [ATUALIZACAO_126.md](docs/ATUALIZACAO_126.md).

## 1.2.5 — 08/12/2026

- Permite revisar o enquadramento do emitente na guia Tributação da própria DPS: Simples Nacional, apuração pelo Simples e regime especial. Não altera CNPJ, município, competência ou numeração. Notas autorizadas, canceladas e transmissões com confirmação pendente continuam protegidas.
- Alerta quando o enquadramento de uma DPS já tentada difere das configurações atuais. A opção correta deve corresponder ao cadastro oficial na competência; a versão não converte automaticamente o emitente em optante nem presume resolver a rejeição E0039.
- Mantém disponível o XML assinado da última tentativa após salvar uma correção. A exportação devolve os bytes efetivamente enviados, sem reconstruir o documento corrigido como se já tivesse sido transmitido.
- Antes do reenvio, consulta a DPS original e recupera eventual autorização tardia pelo conteúdo original, inclusive com correção automática de numeração habilitada. Revisar, salvar ou validar não transmite.
- Preserva o fechamento e os relatórios da 1.2.4. A migração não reescreve documentos, parâmetros fiscais ou agendamentos. Correções salvas em versões anteriores que já apagaram a DPS transmitida não podem ter o XML original reconstruído.

## 1.2.4 — 04/12/2026

- Agrupa os relatórios de fechamento por emitidas/recebidas, situação, código nacional/municipal do serviço e retenção. Inclui subtotais dos grupos, dos serviços e das situações, sem misturar canceladas com autorizadas.
- Substitui a coluna repetida de situação por Série da DPS, extraída do XML oficial; mantém o número da NFS-e. Não presume série da NFS-e a partir de parâmetros atuais.
- Permite escolher Sintético ou Analítico no Pacote mensal e definir o modelo padrão em Configurações → NFS-e → Contabilidade. O analítico acrescenta bases, descontos, números da DPS e detalhamento IBS/CBS; ambos incluem resumo e anexo de retenções quando houver.
- Usa o modelo selecionado no PDF avulso, no ZIP e no e-mail. A automação mensal usa o padrão parametrizado; campanhas concluídas não são reenviadas por mudança de versão/modelo.
- Preserva XMLs, parâmetros fiscais, isolamento por empresa e proteção contra duplicidade de envio.

## 1.2.3 — 03/12/2026

- Reorganiza o fechamento em formato paisagem compacto, com identificação/logotipo da empresa, listagem de notas, colunas de tributos e quatro quadros de resumo financeiro, impostos, retenções e IBS/CBS.
- Inclui anexo em página própria somente quando houver notas autorizadas com valores ou indicação de retenção. Lista as notas e totaliza ISS retido, INSS/previdência, IRRF, contribuições sociais e total retido do XML, com resumo exclusivo por direção.
- Mantém as bases de cálculo e o detalhamento IBS/CBS. Canceladas permanecem informativas e fora dos totais de apuração; valores ausentes não são recalculados e PIS/COFINS próprios não são confundidos com retenções.
- O mesmo PDF atualizado acompanha o pacote mensal baixado e enviado à contabilidade, inclusive na automação e no formato somente XML. Preserva XMLs oficiais, parâmetros e agendamentos existentes.

## 1.2.2 — 01/12/2026

- Adiciona fechamento mensal automático nas configurações, guia Contabilidade: habilitação, dia (1–31), horário, fuso, destinatários e formato XML, DANFSe PDF ou ambos. O PDF de fechamento/apuração acompanha todos os formatos.
- Fecha sempre a competência anterior ao mês do envio. Permite somente emitidas, somente recebidas, ambas no mesmo pacote ou em dois envios separados. Meses curtos usam o último dia disponível.
- Oferece sincronização nacional prévia e aguarda a conclusão do acervo antes de enviar. Executa pelo cron nativo, com isolamento de empresa/ambiente e administrador responsável ativo; vem desabilitado por padrão.
- Registra uma campanha por competência, com progresso independente das partes e recuperação após interrupção. Não repete SMTP inconclusivo nem reenvia uma campanha concluída quando os documentos ou parâmetros mudam.
- Exibe o andamento do fechamento nas configurações e reaproveita o histórico de envios do pacote mensal. Não altera documentos fiscais ou rotinas de emissão.

## 1.2.1 — 01/12/2026

- Inclui automaticamente o PDF de fechamento em todos os pacotes mensais baixados e enviados por e-mail, inclusive na seleção somente XML. Preserva o botão para baixar o relatório avulso.
- Amplia o relatório com logotipo da empresa, identificação, cabeçalhos repetidos, paginação, bases de cálculo, descontos, ISSQN, retenções e valores federais/IBS/CBS disponíveis no XML oficial.
- Totaliza cada coluna monetária com subtotais por situação/papel e totais separados de autorizadas e canceladas. Mantém ausências como não informadas, sem recalcular tributos pela IBPT ou por parâmetros atuais.
- Atualiza a identificação da composição do pacote para distinguir o novo pacote com relatório dos envios anteriores, mantendo a prevenção de envio duplicado.

## 1.2.0 — 01/12/2026

- Corrige a retomada de sincronização por período quando a tela envia ambas as datas vazias: recupera a seleção já salva da mesma execução sem alterar o NSU, lotes ou histórico. Períodos novos ou parcialmente informados continuam validados.
- Adiciona opção de sincronização automática com intervalo entre 1 e 10080 minutos nas configurações. Usa o cron nativo, respeita ambiente, empresa, usuário autorizado e pausas do ADN; vem desabilitada por padrão.
- Adiciona PDF de fechamento mensal ao pacote existente, com listagem, contagens e valores de emitidas/recebidas, autorizadas e canceladas, sem duplicar notas do CRM e do acervo nacional.
- Remove o bloqueio fixo de anexos acima de 20 MB. O servidor de e-mail decide a aceitação; são preservadas as validações de arquivo e destinatários e o histórico contra duplicidade de envios.

## 1.1.9 — 26/11/2026

- Corrige o falso resultado inconclusivo quando a SEFIN devolve HTTP 200 com XML autorizado, mas sem repetir idDps no JSON. A identidade e todos os dados fiscais continuam conferidos no XML.
- Consulta automaticamente a DPS após falha de comunicação; pendências são consultadas na tela e pelo cron nativo do CRM, com intervalos progressivos. A recuperação não reenvia DPS nem reserva nova numeração.
- Atualiza os padrões herdados de emitente, tomador e tributação nos rascunhos nunca enviados, antes da gravação/validação/emissão; preserva revisões explícitas feitas na nota. Janelas antigas não reaplicam campos inalterados sobre padrões atualizados.
- Mantém XML assinado transmitido e XML oficial imutáveis, inclusive quando a confirmação está pendente. Alterações de cadastro não reescrevem documentos enviados ou autorizados.

## 1.1.8 — 26/11/2026

- Restaura o fluxo de gravação, validação e transmissão da 1.1.4; remove a sobreposição global adicionada na 1.1.5.
- Mantém o controle explícito do envio da tag IM e o padrão desativado para novos rascunhos. Rascunhos existentes preservam sua opção e podem ser revisados na guia Tributação.
- Mantém download autenticado da DPS assinada e os demais recursos. Nenhuma migração altera documentos, numeração ou enquadramento.
- Teste de regressão compara a DPS antes/depois da opção: apenas prest/IM pode desaparecer; os demais campos fiscais permanecem idênticos. A versão não presume resolver a rejeição E0160 sem confirmação do autorizador.

## 1.1.7 — 26/11/2026

- Corrige a seleção da rota de download da DPS transmitida; mantém o acervo nacional limitado a XML/PDF.

## 1.1.6 — 26/11/2026

- Download autenticado da DPS assinada efetivamente transmitida, inclusive após rejeição, para comparar parâmetros fiscais sem reconstruir ou reenviar o XML.
- Conferência de assinatura, identificação e ambiente antes do download; mantém isolamento por empresa e não registra o conteúdo fiscal nos logs.

## 1.1.5 — 26/11/2026

- Envio da inscrição municipal na DPS desativado por padrão em novas configurações.
- Parâmetro da empresa desativado prevalece no servidor sobre rascunhos antigos e campos de janelas já abertas, inclusive nas automações.
- Mantém a inscrição cadastrada, a identidade da DPS, valores e numeração; não altera notas autorizadas nem XML de transmissões inconclusivas.
- Antes de corrigir um payload rejeitado, consulta a DPS para recuperar eventual nota existente e prevenir duplicidade. Sem reenvio automático.
- Orientação específica para E0120, esclarecendo que o retorno exige omissão da tag, não ausência da inscrição no cadastro.

## 1.1.4 — 26/11/2026

- Corrige a rejeição E0120 com controle explícito do envio da inscrição municipal na DPS, preservando a inscrição cadastrada.
- Permite revisar essa opção em rascunhos e documentos rejeitados, mantendo emitente, competência, série e número da DPS.
- Configuração do emitente define o padrão para novos rascunhos e automações. Nenhuma tentativa é reenviada automaticamente.
- Mantém consulta prévia da DPS antes de retransmitir um documento rejeitado e bloqueio de edição de transmissões inconclusivas ou notas autorizadas.

## 1.1.3 — 25/11/2026

- Confirmação posicionada dinamicamente acima de todas as modais e fundos ativos, inclusive quando o Perfex ou tema atribui camadas maiores depois da abertura.
- Fundo da confirmação identificado separadamente e preservação dos fundos das janelas anteriores ao fechar.
- Foco e Esc restritos à confirmação enquanto ela estiver aberta; Cancelar retorna à ação de origem sem fechar a NFS-e da fatura.
- Mantidos os fluxos de rascunho, emissão, dados da fatura e confirmações existentes.

## 1.1.2 — 25/11/2026

- Emissão com cartões compactos de situação fiscal e DANFSe, resumo em três cartões e espaçamentos menores no padrão nativo.
- Campos e botões com altura compacta, sem reduzir a área de leitura dos textos. Serviço, códigos, NBS e descrição distribuídos em duas linhas responsivas.
- Mantidos os dados fiscais, avisos, guias, recuperação, eventos, downloads, e-mail e ações de emissão. Nenhuma alteração de rascunhos, documentos ou regras existentes.

## 1.1.1 — 25/11/2026

- Colunas, cabeçalhos e blocos de ambiente são omitidos quando nenhum indicador visível existe. Aplica-se ao painel/modal da fatura, histórico do cliente, fila de automação, logs e demais resumos. Consultas mistas mantêm a identificação obrigatória de homologação.
- Rodapé de emissão com exclusão separada das ações de salvar, validar e transmitir. Texto explicativo em linha própria, tamanhos nativos e distribuição responsiva.
- Espaçamento consistente entre ícones e textos dos botões e guias, restrito ao conteúdo do módulo.
- Confirmações de operações, emissão, salvamento e manutenção usam modal Bootstrap do próprio módulo, com Cancelar, Confirmar e Esc. Sem confirm/alert do navegador.
- Nenhuma alteração de documento fiscal, regra, agendamento ou cadastro existente.

## 1.1.0 — 25/11/2026

- Relatórios em PDF independente do HTML do CRM: consulta completa, cabeçalhos repetidos, paginação, identificação do emitente e totais separados por situação. Sem menu, dados do usuário, links ou divisórias verticais da aplicação.
- Indicador de produção opcional, desativado por padrão nas telas; homologação sempre identificada. Opção junto ao ambiente nas configurações. Seletores, confirmações e documentos fiscais mantêm o ambiente verdadeiro.
- Automações mantêm inclusão e remoção, com controles separados da filtragem da fila. Tomadores exibem o nome resolvido; filas com documento usam o nome salvo no documento.
- Emissão e novas automações exigem cliente ativo. A fila revalida antes de preparar/transmitir, preservando consulta do histórico e reconciliação de transmissões anteriores.
- Migração de continuidade sem alteração de notas, clientes, regras ou agendamentos existentes.

# 1.0.9 — Compatibilidade do cadastro nativo e conclusão da conferência

- Identifica o ID real do modo offline e valida o vínculo, sem confundir retorno booleano com Carteira.
- Confere gravação sem depender do cache nativo de opções.
- Corrige o filtro opcional da fila e o acabamento das guias.
- Conferência real de cálculo sem gravar fatura e de relatórios/CSV. [Validação](docs/ATUALIZACAO_109.md).

# 1.0.8 — Somente NFS-e, relatórios e refinamento

- Modo nativo NFS-e sem cobrança e preferência de pagamento por cliente.
- Desconto somente financeiro de 100%, sem reduzir os serviços fiscais; sem recebimento fictício.
- Relatórios detalhados, mensais, por tomador e por situação, com CSV completo.
- Refinamento responsivo em emissão, logs, automações e demais telas operacionais.
- Migração 108 registra o novo modo offline na empresa, sem alterar faturas existentes. [Uso e limites](docs/ATUALIZACAO_108.md).

# 1.0.7 — Tomador e padronização de Documentos

- No CRM exibe tomador salvo, cliente e fatura nessa ordem, com busca por tomador.
- Busca, filtros, tabelas e ações compactos nas consultas CRM e nacionais.
- Harmoniza Pacote mensal e oferece resumo recolhível da sincronização.
- Migração 107 sem escrita de dados. [Detalhes](docs/ATUALIZACAO_107.md).

# 1.0.6 — Compatibilidade do ícone de rascunho

- Corrige o ícone de continuar rascunho para Font Awesome 6, utilizado pelo Perfex do portal.
- Preserva as dicas, os links e as permissões das ações da coluna NFS-e.
- Migração 106 sem escrita de dados.

# 1.0.5 — Posição da coluna, continuação de rascunho e retorno contextual

- Remove o traço vertical da coluna NFS-e. Configurações → Emissão permite exibir no final (padrão), após Fatura # ou após outra coluna nativa/campo personalizado.
- Reordena somente a apresentação; os índices de consulta, ordenação e campos financeiros do DataTables permanecem originais. Coluna-alvo oculta usa a anterior visível e posição ausente retorna ao final.
- Rascunho, documento pronto e rejeitado oferecem ícone Continuar rascunho da NFS-e, sem disponibilizar atalhos de nota oficialmente emitida.
- A tela de emissão volta para a origem válida da mesma empresa, preservando URL, filtros e fatura selecionada/guia do cliente. Acesso direto usa a listagem de faturas como alternativa.
- Migração 105 sem escrita. Preserva documentos fiscais, configurações anteriores e automações. [Uso e validação](docs/ATUALIZACAO_105.md).

# 1.0.4 — Coluna NFS-e com ações por ícones

- Retira o botão abaixo do número da fatura e acrescenta uma coluna nativa NFS-e, sem deslocar os índices financeiros anteriores.
- Ações compactas, com dicas no mouse e nomes acessíveis. Documento autorizado/cancelado com chave no ambiente atual oferece consultar, visualizar DANFSe, baixar PDF e imprimir.
- Sem documento oficial disponível, conserva somente a ação de emissão/consulta. Rascunhos e resultados incertos não recebem atalhos de nota emitida.
- Área de impressão usa o PDF existente e permite acionar a impressão no visualizador. Preserva permissões, faturas, tomadores, automações e o isolamento do modal. Migração 104 sem escrita. [Validação](docs/ATUALIZACAO_104.md).

# 1.0.3 — Isolamento do modal com a mesma fatura pré-selecionada

- Cada abertura do modal recebe IDs próprios para guias, painéis, campos, labels e descrições. A guia Emissão e tomador não aponta mais para o painel escondido da mesma fatura.
- A atualização do contexto após uma ação conserva o isolamento. Abrir, fechar e reabrir o modal mantém os controles funcionais.
- Faturas sem NFS-e no ambiente atual e com permissão de criação abrem diretamente em Emissão e tomador, com Rascunho e Emitir NFS-e acessíveis. Históricos existentes continuam em Documentos.
- Preserva o comportamento da 1.0.2 com detalhes recolhidos e expandidos. Migração 103 sem escrita de dados. [Validação](docs/ATUALIZACAO_103.md).

# 1.0.2 — Modal quando os detalhes da fatura estão recolhidos

- O botão Emitir NFS-e abre o modal quando o painel nativo está recolhido, mesmo que a mesma fatura já esteja selecionada e o contexto fiscal carregado.
- Com os detalhes visíveis, conserva a guia NFS-e da fatura selecionada. Outras faturas continuam abrindo em modal.
- A decisão verifica a visibilidade do painel e seus ancestrais, sem expandir a tabela nem modificar funções nativas. Migração 102 sem escrita de dados. [Validação](docs/ATUALIZACAO_102.md).

# 1.0.1 — Escolha exclusiva da automação por fatura

- Substitui os dois controles de automação por um seletor Quando emitir a NFS-e: regra do cliente/tomador, após criação, após pagamento integral ou sem emissão automática.
- Uma escolha explícita exclui o outro gatilho na fatura e é herdada junto do tomador nas novas recorrências. Os dois tipos gerais continuam disponíveis para clientes/faturas diferentes.
- O backend rejeita duas habilitações explícitas; heranças sobrepostas e preferências antigas ambíguas são preservadas e bloqueiam o worker até revisão, sem escolher uma regra silenciosamente.
- Preserva a guia NFS-e com Documentos/Emissão e tomador da 0.10.0. Migração 101 de continuidade, sem regravar preferências ou documentos. [Uso e validação](docs/ATUALIZACAO_101.md).

# 0.10.0 — Guia NFS-e na consulta da fatura

- Inclui a guia NFS-e na barra nativa da fatura, sem injetar controles no conteúdo da guia Fatura ou executar contexto fiscal na resposta financeira.
- Consulta sob demanda, botão Atualizar NFS-e, retentativa explícita e descarte de respostas de uma fatura removida ou de ID divergente.
- Subguias Documentos e Emissão e tomador. Documentos autorizados/cancelados com chave oferecem PDF e XML pelos endpoints existentes.
- O botão da grade e a opção do menu Mais abrem a guia quando a mesma fatura está carregada; o modal continua como alternativa nos demais contextos.
- Migração 100 sem escrita. Preserva documentos, permissões, tomadores, alíquotas, credenciais e as duas automações com herança na recorrência. [Uso e validação](docs/ATUALIZACAO_100.md).

# 0.9.9 — Preview financeiro sem parâmetros fiscais

- Remove o registro automático do painel NFS-e no hook de preview da fatura. O HTML e o alternador de tabela permanecem sob controle do Perfex.
- O atendimento fiscal abre somente pelo botão da grade ou pela opção NFS-e do menu Mais, em modal próprio. Abrir o atendimento somente consulta; não transmite.
- Preserva tomador e escolhas das duas automações na criação/edição, herança nas recorrências, configurações, documentos e credenciais.
- Migração 099 de continuidade, sem escrita de dados. [Uso e validação](docs/ATUALIZACAO_099.md).

# 0.9.8 — Painel fiscal carregado separadamente da fatura

- O hook do preview nativo retorna apenas um bloco leve. Consultas de contexto fiscal e renderização da view NFS-e passam ao endpoint próprio, depois da resposta financeira.
- Timeout, erro de acesso ou conteúdo inválido exibem aviso e botão de retentativa dentro do bloco fiscal. A retentativa apenas consulta, sem preparar ou transmitir DPS.
- Respostas atrasadas de uma fatura removida são descartadas; o ID retornado deve corresponder ao bloco solicitado.
- Mantém os links, o JavaScript e as guias financeiras nativas, sem substituir `init_invoice` nem o endpoint AJAX do Perfex.
- Migração 098 de continuidade, sem escrita de dados; preserva a migração 097, as duas automações e a herança dos tomadores nas recorrências. [Atualização e validação](docs/ATUALIZACAO_098.md).

# 0.9.7 — Regras por fatura, recorrência e isolamento do painel

- Duas escolhas independentes na criação/edição da fatura: após criação e após pagamento integral; cada uma permite herdar a regra do cliente/tomador, habilitar explicitamente ou desabilitar naquela fatura.
- A preferência da fatura respeita o tipo habilitado nas configurações e as permissões nativas. O worker revalida a escolha antes da transmissão.
- Novas faturas recorrentes herdam o tomador e as duas escolhas da origem, pela relação nativa do CRM. Repetir o hook não sobrescreve uma preferência explícita do documento filho.
- O painel fiscal renderiza com retorno de HTML, limpeza de buffers em falhas e restauração das variáveis de view do CRM, preservando o painel financeiro.
- Migração 097 adiciona somente automation_json às preferências das faturas, aceita retomada e preserva dados e credenciais anteriores. [Uso e validação](docs/ATUALIZACAO_097.md).

# 0.9.6 — Botões de exclusão

- As ações Excluir rascunho e Consultar e excluir documento rejeitado passam a usar botões vermelhos com ícone de lixeira, no padrão do CRM.
- Preserva as permissões, confirmações, consulta fiscal e bloqueios de exclusão da versão 0.9.5. Migração de continuidade sem alteração de dados.
- Validação: sintaxe PHP, renderização das views de eventos/documentos e sequência de migrações aprovadas. Sem instalação no portal ou exclusão real.

# 0.9.5 — Competência configurável e exclusão após rejeição confirmada

- Preserva a seleção entre data do documento/fatura e data da preparação da emissão, em fluxos manuais e nas duas automações. O padrão anterior não é alterado durante a atualização.
- Permite solicitar a exclusão de uma DPS rejeitada definitivamente. Antes de remover, consulta a DPS original no mesmo ambiente, sob os bloqueios de fatura e documento.
- NFS-e correspondente encontrada é recuperada; timeout, retorno inconsistente, ambiente divergente e ausência de permissão impedem a exclusão. Nenhum envio fiscal é realizado pela ação.
- Exclusão mantém a fatura, não retrocede a sequência e encerra as pendências automáticas da mesma fatura e ambiente. Documentos autorizados, cancelados, inconclusivos e históricos de substituição/colisão ficam protegidos.
- Migração 095 de continuidade, sem escrita de dados ou alteração de chaves criptográficas. [Detalhes e validação](docs/ATUALIZACAO_095.md).

# 0.9.4 — Competência inicial e descarte de rascunho local

- Configuração por empresa para sugerir a data da fatura ou a data da emissão em novos rascunhos, com prioridade para a competência real informada na emissão manual.
- O cron usa o dia de início da execução quando selecionada a data de emissão; reprocessamento não muda o snapshot da DPS.
- Rascunho inválido sem tentativa pode ser descartado, inclusive quando já há reserva local de número. A fatura, o contador fiscal e o histórico de tentativas de envio são preservados.
- O descarte encerra os agendamentos pendentes da mesma fatura e ambiente, e o cron confere seu estado novamente sob bloqueio.
- Migração de continuidade sem escrita de dados. [Regras e validação](docs/ATUALIZACAO_094.md).

# 0.9.3 — E0039: habilitação municipal

- Categoria e sugestão específicas para E0039: conferir IBGE, habilitação do emissor nacional e vigência para a competência/contribuinte, sem alterar a numeração.
- Diagnósticos existentes recebem a orientação atual na apresentação, sem regravar histórico.
- A conferência de numeração identifica a rejeição municipal já conhecida e orienta o procedimento correto quando não encontra conflito.
- Migração de continuidade sem escrita de dados. [Validação e diagnóstico confirmado](docs/ATUALIZACAO_093.md).

# 0.9.2 — Conflito de numeração e sugestões de correção

- Opção por empresa para verificar a sequência antes de emitir e avançar somente após XML oficial comprovar ocupação por outra operação.
- Botão Verificar/corrigir numeração no documento pendente: recupera a nota correspondente ou prepara o próximo número livre, sem transmissão fiscal.
- Reserva transacional da sequência, limite de consultas e arquivo criptografado das DPS anteriores; ausência, timeout e HTTP 400 genérico não avançam a numeração.
- Leitura de envelopes de erro singulares/plurais, objetos/listas e variantes de capitalização; mensagens de validação também são apresentadas, conservando a incerteza quando necessário.
- Sugestões por códigos publicados para série, XML, compactação, codificação e certificado. [Validação e atualização](docs/ATUALIZACAO_092.md).

# 0.9.1 — Ambiente do erro DPS e diagnósticos por etapa

- Corrige a restrição introduzida na 0.9.0 para o E2404 quando o envelope de erro traz `tipoAmbiente=0`. Esse valor somente pode ser tratado como não informado na ausência E2404 explícita da consulta DPS, no endpoint fixo e autenticado do ambiente selecionado. Não muda o ambiente da DPS nem valida uma autorização.
- Ambiente explicitamente divergente, sucesso com ambiente 0, resposta genérica ou erros conflitantes continuam bloqueados.
- Consulta DPS pode retornar a chave sem repetir `idDps`; a recuperação continua exigindo a correlação de todos os dados do XML autorizado com o XML assinado original.
- Catálogo operacional de erros com categoria, HTTP, códigos originais e orientação. Não inventa descrição oficial para código desconhecido.
- Rejeição do envio e falha da consulta posterior são preservadas separadamente. A consulta no reenvio registra sua própria tentativa/falha e a tela mantém o diagnóstico após recarregar.
- Logs mostram categoria/códigos e exportam contadores por categoria e ambiente informado no envelope. XML, certificados, credenciais e identificadores sensíveis não são adicionados ao diagnóstico.
- Migração 091 sem SQL. Preserva o pacote completo 0.9.0. Testes e limites em [ATUALIZACAO_091.md](docs/ATUALIZACAO_091.md).

# 0.9.0 — Consulta E2404 e recuperação da mesma DPS

- Corrige a interpretação do HTTP 404 com código E2404 e mensagem de NFS-e não gerada para a DPS. A versão anterior não reconhecia a expressão "não foi gerada" e interrompia a recuperação.
- Consulta sem nota localizada deixa de ser erro de transporte. O reenvio explícito continua consultando antes de repetir o mesmo XML assinado, série e número, sem nova reserva.
- Uma rejeição de envio conserva seu código original quando a consulta posterior confirma E2404, permitindo revisar a causa fiscal efetiva.
- Erro de rota/gateway, timeout, resposta mista, ambiente divergente e HTTP incompatível continuam inconclusivos. Não há repetição automática do POST ou autorização simulada.
- Migração 090 sem SQL. Todos os recursos, arquivos, configurações, credenciais e migrações da 0.8.9 foram preservados.
- Diagnóstico, instruções e validação: [ATUALIZACAO_090.md](docs/ATUALIZACAO_090.md).

# 0.8.9 — Leitura de eventos históricos e retomada da distribuição ADN

- Corrige o bloqueio real de um lote com HTTP 200 e 50 documentos: eventos históricos usam `infEvento/nDFe`, enquanto o leitor exigia exclusivamente `nDFSe`.
- Aceita os dois nomes oficiais do número do registro, exigindo exatamente um campo direto no namespace nacional. Duplicidades, valores inválidos, chave/ambiente divergentes e pedidos sem evento registrado continuam recusados.
- Preserva o XML original assinado, a confirmação fiscal, o cursor, os documentos e os intervalos existentes. Não salta eventos nem reinicia o histórico.
- Diagnóstico de evento informa somente mensagens e nomes de campos internos controlados pelo aplicativo; não inclui XML ou identificadores fiscais.
- Migração 089 sem SQL. Base 0.8.8 e migrações anteriores preservadas.
- Correção instalada e consulta autenticada validada no portal, com avanço além de dezembro de 2024. Evidências, testes e limites em [ATUALIZACAO_089.md](docs/ATUALIZACAO_089.md).

# 0.8.8 — Retomada de fila ativa sem bloqueio 409 por seleção

- Corrige a falha confirmada pelo diagnóstico da 0.8.7: uma diferença entre o modo/período solicitado e os metadados da fila ativa interrompia o início antes de consultar o ADN.
- Histórico completo e período continuam usando o mesmo fluxo por NSU. A seleção agora é atualizada na fila existente sob lock, preservando NSU, documentos, contadores, início da execução e pausas do serviço.
- Datas residuais em uma execução de histórico completo são normalizadas sem excluir a execução nem reiniciar o histórico.
- Períodos inválidos continuam recusados, e uma execução efetivamente concorrente permanece protegida pelo lock.
- Migração 088 sem SQL ou alteração de dados. Testes e instruções em [ATUALIZACAO_088.md](docs/ATUALIZACAO_088.md).

# 0.8.7 — Recuperação da busca nacional e da continuidade dos lotes

- Iniciar/Retomar volta a executar uma consulta imediatamente, em vez de apenas devolver a mesma pendência criada desde a 0.8.3.
- Execuções ativas são reagendadas sem reiniciar o NSU nem perder contadores. A retomada respeita pausas já confirmadas pelo serviço.
- Corrige a autorização do worker para usuários com as permissões atuais, sem exigir adicionalmente a capacidade antiga de consulta nacional.
- Mantém o cron e acrescenta continuação protegida por POST na tela aberta; GET de progresso permanece somente leitura. A listagem atualiza ao concluir.
- Diferencia Retry-After/429 da espera de uma hora após ausência confirmada, preservando o cursor e os limites de consumo.
- Revalida estado e próxima tentativa sob lock antes de processar, evitando trabalho duplicado por seleção simultânea.
- Mostra última execução, próxima tentativa, fila sem atividade recente e falha por etapa. O cliente usado pelo cron registra os diagnósticos de API sanitizados.
- Migração 087 aditiva/retomável, somente para o horário da última execução. Nenhum cursor, XML, certificado, credencial ou migração anterior é reescrito.
- Comparação das versões, testes e limites em [ATUALIZACAO_087.md](docs/ATUALIZACAO_087.md).

# 0.8.6 — ISSQN por competência, separado ou compartilhado

- Checkbox independente para alíquota mensal do ISSQN e opção explícita de utilizar o percentual mensal do Simples.
- Simples e ISSQN podem ser utilizados individualmente, em conjunto com valores separados ou compartilhados, mantendo o método IBPT e os demais controles independentes.
- Duas guias na mesma tela de competências, com CRUD e permissões existentes. Cadastros anteriores do Simples não são alterados.
- Preparação, validação e transmissão manual/automática resolvem o mês fiscal de cada percentual necessário e bloqueiam quando faltar cadastro.
- Percentuais e origem registrados em snapshots; documentos emitidos preservados. Nenhuma conversão ou redução aplicada.
- Migração 086 aditiva e retomável para a tabela própria do ISSQN, na conexão/prefixo nativos. Limite fiscal existente do ISSQN mantido, inclusive no compartilhamento.
- Instruções e validações: [ATUALIZACAO_086.md](docs/ATUALIZACAO_086.md).

# 0.8.5 — Alíquotas editáveis e permissões por recurso e relatório

- Corrige a grade mensal que permanecia em carregamento: linhas, pesquisa e paginação são renderizadas no servidor, sem herdar configuração AJAX global do DataTables.
- Edição identifica a competência original e atualiza o registro existente; inclusão duplicada continua recusada.
- A alíquota variável altera apenas o percentual do Simples. IBPT, método de estimativa, ISS/retenção e IBS/CBS permanecem independentes e editáveis.
- Configurações mostram a alíquota cadastrada para o mês consultado, com aviso quando ausente e preservação da alíquota fixa anterior.
- Permissões nativas separadas para alíquotas, automações e cada relatório, com validação também nas rotas e exportações.
- Migração 085 sem SQL ou atribuição automática de permissões. Preserva todas as migrações e arquivos anteriores.
- Validações e instruções em [ATUALIZACAO_085.md](docs/ATUALIZACAO_085.md).

# 0.8.4 — Prefixo vazio sem dependência do modo Multiempresa

- Remove apenas a condição `mode=database` para aceitar prefixo vazio em `nfse_nacional_scope()`.
- Mantém conexão nativa, prefixos literais, validação dos prefixos preenchidos e cálculo criptográfico anterior.
- Não cria segredos, configurações ou responsabilidades de provisionamento no NFS-e.
- Preserva os recursos da 0.8.3 e todas as migrações. Migração 084 sem SQL ou alteração de dados.
- 126 verificações SQL em seis execuções, incluindo operação sem flags/classes Multiempresa e callback real de ativação. Detalhes em [ATUALIZACAO_084.md](docs/ATUALIZACAO_084.md).

# 0.8.3 — Autenticação compartilhada, automações independentes e sincronização durável

- Corrige prefixo vazio também no Perfex independente e nos repositórios de documentos e eventos, preservando a derivação criptográfica.
- Simplifica a autenticação para um ambiente/método e um A1 local compartilhado. Preserva credenciais diferentes anteriores e exige escolha explícita nos conflitos.
- Divide a automação em criação e pagamento integral, com seleções, filas e acompanhamento por tipo. Serializa emissão manual e automática por fatura e consulta DPS inconclusivas sem reenvio automático.
- Diferencia inclusão e edição de alíquota mensal, recusa duplicação e preserva a configuração fixa.
- Mantém os destinatários existentes e acrescenta paginação e busca em toda a grid.
- Cria execução persistente de sincronização completa/por período, continuidade dos lotes, tentativas e contadores associados ao cursor confirmado.
- Acrescenta migração 083 e tabela no manifesto opcional de integração. Nenhuma migração anterior ou arquivo foi removido.
- Resultados e limitações: [RELATORIO_083.md](docs/RELATORIO_083.md).

# 0.8.2 — Provisionamento em banco exclusivo sem prefixo

- `nfse_nacional_scope()` aceita prefixo vazio exclusivamente no contexto confiável do Multiempresa em modo `database`. Prefixo vazio em banco compartilhado, ausência de contexto e divergência de prefixo permanecem recusados.
- Preservado o cálculo de escopo das instalações já existentes, evitando alteração de suas chaves de criptografia.
- Manifesto `multiempresa.json` declara as 15 tabelas do instalador para conceder permissões por tabela ao usar banco compartilhado, sem acesso ao banco completo ou a empresas vizinhas.
- Migração 082 sem alteração de estrutura ou dados.
- Reproduzida a falha real da versão 0.8.1 e validada a retomada das etapas pendentes com preservação dos dados. Para a revisão visual e o teste de conexão, usar Multiempresa 1.2.6.

# Histórico de versões

## 0.8.1 — Alíquotas mensais, emissão automática e destinatários

- Alíquota cheia do Simples por competência, cadastro no menu NFSE e bloqueio de validação/transmissão quando falta o mês. Preserva snapshots de DPS e documentos emitidos.
- Fila de emissão por pagamento integral ou criação, modos desabilitado/todos/selecionados, seleção individual na nova fatura, prazo padrão de 30 minutos e conferência de duplicidade, cancelamento e exclusão.
- Guia Destinatários de e-mail com grid pesquisável, inclusão/edição/remoção e salvamento individual; removidos os limites de dez cadastros e destinatários no envio.
- Cadastro único criptografado de usuário e senha para os dois ambientes. A1 preservado; autenticação por senha nos endpoints nacionais permanece sem contrato oficial confirmado.
- Migração 081 e pacote completo. Regras, configuração do cron, limitações e validação em [ATUALIZACAO_081.md](docs/ATUALIZACAO_081.md).

## 0.8.0 — NBS pesquisável na tabela IBPT local

- Os campos NBS do rascunho, serviço padrão e perfis de emissão (cliente e tomador) utilizam o catálogo de NBS da tabela IBPT já instalada, com pesquisa por código ou descrição, seguindo o seletor de serviços nacionais.
- A busca é local, isolada por empresa e usa automaticamente a UF cadastrada do emitente; não existe seletor adicional de UF nem download durante a busca.
- Tabelas vigentes ou vencidas permitem consulta de NBS. Sem tabela instalada, mantém-se a digitação manual de 9 dígitos.
- Valores previamente salvos que não constem na tabela atual são preservados para revisão; a alteração de catálogo não reescreve rascunhos ou documentos autorizados.
- Nenhuma modificação de esquema, credenciais ou lógica de emissão.

## 0.7.9 — 2026-11-12

- Corrigida a distribuição do ADN (produção e homologação): o campo auxiliar `DataHoraGeracao` ausente, com formato divergente ou data inválida não interrompe mais um lote fiscalmente válido. Quando possível, usa a data do XML já validado, sem alterar NSU ou chave e sem inventar datas.
- Reconhece timestamps ISO-8601 com até 9 casas decimais em metadados do ADN e nos XMLs recebidos; mantém as exigências de ambiente fiscal, chave, assinatura/estrutura e sequência.
- Observabilidade: inclui `generation_date_fallbacks` (quantidade, sem expor dados fiscais) nos logs sanitizados de distribuição, preservando a indicação de sucesso da consulta quando o lote é aceito.
- **Baixar diagnóstico detalhado (JSON)** em **NFSE → Logs**, com filtros; download da operação completa pelo evento selecionado, inclusive na tela de detalhes e na grid. Apresenta linha do tempo, ambiente, HTTP, etapas, tempo, tamanho/hash, causa e classe do erro sanitizado, totais, status de processamento e indicadores de recuperação das datas.
- Diagnóstico HTTPS ADN aprimorado: tempos DNS, conexão, TLS e primeiro byte, número cURL e categoria da falha, sem gravar mensagens brutas, arquivos de certificados, corpo HTTP nem dados sigilosos. Exporta apenas o escopo da empresa autenticada, dentro da retenção existente.
- Migração `079` sem alterações no banco nem nos documentos. Não houve transmissão real, somente testes locais com respostas simuladas.

## 0.7.8 — 2026-11-12

- Autenticação por **Produção (1)** e **Produção restrita (2)** configurável independentemente na guia **Autenticação API**. A1 válido nos dois ambientes e sem dependência de uma única configuração global.
- Resolução do A1 por ambiente com três fontes: cadastro da empresa/Multiempresa (e local quando autorizado), somente cadastro da empresa, ou A1 exclusivo do ambiente. Não compartilha o A1 específico do ambiente oposto.
- Cadastro de usuário/senha **protegido, isolado por empresa e ambiente**, preparado para compatibilidade futura. Não envia credenciais do Portal Web à API SEFIN/ADN, pois os endpoints atualmente documentados não descrevem essa autenticação. A seleção desse método produz aviso operacional e impede a requisição não suportada; nenhuma emissão por senha é anunciada.
- Armazenamento de credenciais fora de `settings_json`, criptografado via AES-256-GCM com chave e escopo da empresa; campos não retornam senhas ou arquivos na interface/logs. Migração `078` incremental, sem sobrescrever A1, documentos ou preferências anteriores.
- Consultas, transmissão, conciliação de DPS, eventos e sincronização agora resolvem certificado pela identidade fiscal e pelo **ambiente persistido em cada documento**, evitando troca indevida de ambiente durante operações posteriores.
- Testes offline específicos de isolamento/criptografia e validação de continuidade da migração. **Sem afirmar teste real de transmissão/credenciais não disponíveis**.

## 0.7.7 — 2026-11-12

- Inclui a identificação do desenvolvedor no cabeçalho nativo de módulos do Perfex CRM: **WWSoft -> Wallace Kleiton**, com URI do autor informado no módulo Asaas fornecido como referência.
- Mantém o nome, a descrição, as permissões, as configurações, os cálculos e as rotinas de NFS-e da versão 0.7.6. Não há dependência do SDK Asaas para exibir o crédito.
- Migração 077 sem alterações de banco ou dados fiscais. O upgrade é estritamente de metadados e versão.

## 0.7.6 — 2026-11-12

- Parâmetro por empresa: **Permitir instalar tabela IBPT de versão anterior (API ou CSV)**, desabilitado por padrão. Exige salvamento prévio nas configurações; protege contra substituição regressiva acidental.
- Quando autorizado, **Atualizar tabela agora** aceita uma versão anterior devolvida pela API WWSoftwares e **Importar tabela** aceita uma versão anterior do CSV, com UF/NBS/chave/período válidos e preservação da cópia em caso de falha.
- A escolha explícita de tabela anterior suspende a substituição automática posterior, para que a versão escolhida não seja trocada na emissão seguinte. Uma nova atualização manual bem-sucedida pode retomar a renovação normal.
- Quando a chave não consta no CSV, pode ser **cadastrada junto com a tabela no envio**, fica gravada com versão, UF, hash e vigência, e o painel informa a origem da chave. Chave ausente sem preenchimento continua recusada; não se inventa nem copia chave de outra versão.
- Preserva a regra de IBPT vencido não bloqueante e a tarja discreta opcional; não regrava documentos e estimativas anteriores. Migração 076 sem mudança de esquema.

## 0.7.5 — 2026-11-12

- **IBPT vencida não bloqueia o cálculo, a validação da DPS, a geração do DANFSe nem a tentativa de transmissão** quando existe snapshot local estruturalmente válido para a UF/NBS do emitente. São preservadas chave, versão, fonte, vigência e alíquotas realmente utilizadas.
- Renovação automática da tabela vencida ao usar o módulo, com até uma tentativa por hora após resposta desatualizada ou falha; cache anterior continua disponível, inclusive durante atualização concorrente. Não há novas consultas por cada nota.
- **NFSE → Documentos**: tarja compacta “IBPT vencida”, meramente informativa, sem modal, confirmação, botão de fechar ou alteração dos controles de emissão.
- Em **Tabela IBPT**, novo parâmetro **Exibir aviso discreto de IBPT vencida na tela Documentos**, **ativado por padrão** e persistido por empresa; ocultá-lo altera apenas a interface.
- Importação manual pode aceitar tabela vencida consistente; continua rejeitando UF/versão/chave incoerentes, dados futuros, arquivos malformados e retrocesso sobre tabela mais atual.
- Migração `075` sem alteração de esquema, documentos, certificados ou dados já assinados.

## 0.7.4 — 2026-11-11

- Reconhecimento automático de diferentes leiautes CSV no envio manual: nomes equivalentes de colunas, ordem variável e tipos `ncm`, `nbs` e `lc116`, preservando o leiaute numérico original.
- Coluna `UF` conferida com o emitente permite arquivos com nomes genéricos; arquivos sem essa coluna continuam exigindo UF no nome original. Somente registros NBS participam do cálculo da NFS-e.
- Campo opcional **Chave IBPT (quando ausente no arquivo)** para complementar exportações sem essa informação. Não inventa nem reaproveita chaves de outra versão e recusa divergência com a chave presente no CSV.
- Fonte declarada **IBPT** quando a exportação não contém fonte; versão, período e hash dos bytes originais preservados. Arquivos recusados não substituem a tabela anterior.
- Migração `074` sem mudanças de esquema ou documentos fiscais.

## 0.7.3 — 2026-11-11

- Opção **Enviar tabela manualmente** na guia **Tabela IBPT**, com seleção de CSV e botão **Importar tabela**, sem salvar ou recarregar as configurações.
- Importação local sem consulta externa, isolada por empresa/UF; limite de 8 MB, arquivo original com UF no nome, vigência atual e consistência de NBS, alíquotas, chave e versão.
- Arquivos inválidos, vencidos, futuros, de outra UF ou anteriores à tabela local vigente são recusados antes de substituir a cópia armazenada.
- Identificação **Arquivo enviado** ou **Consulta à fonte** no painel; tabela importada reutilizada nas emissões até o vencimento. Uma consulta externa regressiva preserva o arquivo vigente enviado.
- Rota protegida por permissões, CSRF e contexto salvo do emitente; registro da operação em **NFSE → Logs**. Migração `073` sem mudança de esquema ou de documentos existentes.

## 0.7.2 — 2026-11-11

- Guia nativa **Tabela IBPT** nas configurações, com UF do emitente, situação, versão, chave, fonte, período de vigência, datas de obtenção/tentativa e número de serviços.
- Tabela vigente reutilizada localmente até o fim da vigência; abrir configurações ou emitir outras notas não baixa novamente o arquivo vigente.
- Renovação automática ao preparar/salvar rascunhos com IBPT quando a tabela estiver ausente ou vencida; intervalo de uma hora após falha ou fonte sem vigência para evitar consultas repetidas.
- **Atualizar tabela agora** permite renovação manual, sem NBS obrigatório e sem salvar outros campos da configuração. Proteção de permissão, CSRF, empresa/UF e intervalo mínimo de um minuto.
- Consulta local não altera o arquivo armazenado. Uma fonte inválida ou regressiva não substitui a tabela local ainda vigente; XMLs e estimativas de documentos já transmitidos permanecem preservados.

## 0.7.1 — 2026-11-11

- Cálculo IBPT automático por UF do emitente e NBS exato, com alíquotas federal nacional, estadual e municipal. Leitura do CSV em UTF-8/Windows-1252, cache por empresa/UF, validade e chave/versão conservadas em cada rascunho.
- Opção nas configurações nativas e nos perfis de clientes/tomadores, com herança preservada. Recalcula na preparação/gravação; falhas externas permitem salvar o rascunho, mas impedem transmitir com estimativa IBPT não confirmada ou vencida.
- DPS usa `vTotTrib` e informação complementar com fonte/chave, sem duplicar `pTotTribSN` nem modificar a descrição do serviço. Não aceita fonte, chave ou alíquotas IBPT submetidas pelo navegador.
- ISSQN destacado por base, alíquota, valor e retenção; prévia com cálculo local identificado e DANFSe autorizado fiel ao XML. Percentual municipal IBPT não substitui a alíquota do ISSQN.
- Omissão de `pAliq` nos casos conhecidos em que o leiaute de negócio veda a informação: MEI, não incidência, regime especial e ISS no Simples sem retenção. Validação local do limite de 5% do ISSQN.
- Consulta IBPT incluída nos logs existentes, sem armazenar o CSV bruto ou dados cadastrais. Migração `071` sem alteração de esquema; nenhuma mudança nos menus, ícones ou CSS globais.


## 0.7.0 — 2026-11-10

- Recuperação de resposta perdida pela DPS original ou pela chave conhecida, sem novo POST fiscal, com correspondência do XML e histórico da confirmação.
- Acervo nacional de emitidas e recebidas por distribuição ADN/NSU, isolado por empresa e ambiente, com persistência transacional, XML cifrado, prévia e downloads.
- Pacote mensal por competência, direção e formato, deduplicação de chave, ZIP interno, destinatários cadastrados e envio nativo com proteção contra duplicidade.
- Eventos assinados de cancelamento, análise fiscal e manifestações do tomador; recuperação de pedidos, preservação da prova registrada e download do XML confirmado.
- Rascunhos de substituição para notas locais, revisões vinculadas à fatura, regras de identidade/competência e consulta do cancelamento da origem após autorização da substituta.
- Novas permissões e logs por operação; migrações 060/070 restritas às tabelas fiscais do módulo. Fontes originais e interface nativa preservadas.
- Correção do reenvio de substituição para revalidar permissões e conflito de cancelamento; eventos retomados conferem a identidade fiscal completa do pedido assinado.
- Sequência intermediária de migrações completa para o atualizador nativo do Perfex; versões sem mudança de esquema não alteram os registros existentes.

## 0.5.0 — 2026-11-10

- Endereço completo do estabelecimento na guia Emitente das configurações nativas: CEP, logradouro, número, complemento, bairro, município, UF e IBGE, com consulta por CNPJ e CEP.
- Persistência nos parâmetros da empresa ativa; validação de CEP/UF e consistência do IBGE. Endereço nativo é reaproveitado como conjunto, sem misturar campos com um endereço fiscal já revisado.
- Novos rascunhos e prévias recebem o endereço salvo. DPS reservadas e notas autorizadas conservam seu snapshot; o DANFSe autorizado continua fiel ao XML nacional. A DPS do próprio prestador não envia nome/endereço, conforme o cadastro oficial RFB/CNC.
- Nome explícito de produção restrita/homologação na seleção do ambiente; conferência documental das bases SEFIN e ADN e testes de roteamento em ambos os ambientes.
- Migração `050` sem alteração de tabelas. Menus, estilos globais, certificados e sequências permanecem preservados.

## 0.4.9 — 2026-11-10

- Pré-visualização e download do DANFSe para rascunhos incompletos, documentos validados, rejeitados e com confirmação pendente, sem certificado, reserva de DPS, escrita fiscal ou chamada à API.
- Layout e fontes originais embutidas reutilizados. Prévias locais não apresentam chave, número de nota, protocolo ou QR de autenticidade inventados. Carimbos distinguem Rascunho, Não transmitida, Não autorizada após correção, Rejeitada e Aguardando confirmação.
- Notas autorizadas usam exclusivamente o XML recebido; notas canceladas preservam esse XML e exibem carimbo apoiado em evento fiscal registrado e correlacionado. Homologação mantém o aviso de ausência de validade jurídica.
- Painel de situação fiscal com transmissão, processamento, chave, identificação da DPS, última consulta e identificação do evento de cancelamento. Protocolo só é exibido quando fornecido, sem confundir DPS, chave ou registro do evento com um protocolo de NF-e.
- Ação **Atualizar situação** consulta eventos por GET autenticado. Pedido de cancelamento e indeferimento não cancelam a nota. Respostas ambíguas, falhas ou HTTP 404 genérico preservam a situação anterior e não repetem emissões ou e-mails.
- Prévias disponíveis no documento, listagem, cliente e painel da fatura, com componentes nativos. Notas emitidas incluem canceladas; edição, transmissão e envio de canceladas são bloqueados.
- Migração `049` adiciona somente `fiscal_meta_json` e `cancellation_event_enc` à tabela de documentos do módulo na empresa ativa. Evento confirmado é cifrado e revalidado ao gerar o carimbo. Prévias e consultas ficam nos logs, sem XML bruto.

## 0.4.8 — 2026-11-10

- Adicionado **NFSE → Logs**, com filtros, paginação, detalhes e exportação JSON Lines; permissão própria e isolamento pelo contexto autenticado da empresa.
- Registro de início, conclusão e falha das operações do módulo, com referência compartilhada pelos eventos HTTP. Erros apresentam referência e atalho para o diagnóstico quando autorizado.
- Consulta municipal identifica o serviço ADN e lê a mensagem do retorno. HTTP 404 é inconclusivo e não equivale automaticamente à ausência de convênio.
- Observador opcional da API registra metadados após validar o resultado: ambiente, método, endpoint parametrizado, HTTP, duração, tamanhos, hashes, tipo de resposta e erros tratados; falhas do observador não alteram o resultado fiscal.
- Reenvio conservador: 404 de rota, gateway ou resposta genérica na consulta da DPS não autoriza outro POST nem cria nova numeração.
- Arquivos protegidos, sanitização na escrita e leitura, rotação, retenção limitada, concorrência e falha de armazenamento sem interromper a emissão. Senhas, certificados, chaves, headers de autenticação e XML bruto não são gravados no log.
- Migração `048` sem alteração de esquema. Fontes originais continuam incorporadas e verificadas no empacotamento; não altera estilos globais, ícones dos outros menus ou localização das configurações.

## 0.4.7 — 2026-11-10

- Arial regular, Arial Bold e Microsoft Sans Serif originais, fornecidas pelo usuário, foram preparadas e incorporadas ao pacote em `vendor/pdf-runtime/fonts/nt008/`.
- O DANFSe usa exclusivamente os recursos internos já prontos: nenhuma instalação de fontes no Perfex ou sistema operacional, conversão em produção ou download durante a emissão.
- Confirmada a incorporação das três fontes em PDFs sintéticos, com subconjuntos Unicode, acentuação e página A4; mantido o isolamento do TCPDF da aplicação.
- O empacotador exige a validação completa das fontes antes de criar um ZIP, evitando publicar novamente um módulo com recursos tipográficos ausentes ou alterados.
- Corrigida a consulta CNPJ dos parâmetros do emitente para atualizar os dados retornados mesmo quando vieram preenchidos do cadastro da empresa, preservando alterações feitas durante a consulta. Inscrição municipal somente é preenchida quando expressamente retornada.
- Migração `047` sem alteração de esquema. Não modifica menus, ícones globais, cadastros fiscais, certificados existentes ou parâmetros de tributação.

## 0.4.6 — 2026-11-10

- Corrigido o registro da seção nativa em **Configurações → Documentos Fiscais → NFS-e Nacional**: o basename da view agora coincide com o grupo `nfse_nacional`, conforme o comportamento observado no portal. A URL anterior `group=settings_group` continua carregando os assets, exclusivamente na rota de Configurações.
- Links antigos de Configurações são redirecionados para o grupo canônico em GET/HEAD, mantendo o prefixo da empresa e as permissões; POSTs não são redirecionados nem repetidos.
- O defeito deixava a página sem o JavaScript fiscal, impedindo a consulta cadastral e a ponte de salvamento/upload do A1. A correção preserva o formulário nativo, o controller de NFS-e e a separação por empresa.
- Teste de interface passou a exigir os assets emitidos pelos hooks reais e a estrutura `form#settings-form` com multipart, evitando repetir a lacuna da fixture anterior.
- Adicionadas ao runner as verificações de consulta cadastral e upload A1 por HTTP multipart real. Conferidas cifragem, senha vazia/incorreta, titularidade, isolamento e preservação do certificado em falhas.
- Consulta CNPJ, consulta CEP e pesquisa de serviço verificadas no portal instalado, em formulário de tomador não salvo. O resultado está descrito em `docs/TESTES.md`; não equivale a transmissão fiscal ou homologação do A1 real.
- A guia **Faturas e NFS-e** do cliente respeita a disponibilidade do DANFSe. Quando os recursos do PDF estão pendentes, informa o motivo e mantém acesso à nota, sem oferecer um download que falharia.
- Migração `046` sem alteração de esquema. Nenhuma alteração nos estilos, ícones, menus operacionais ou regras de emissão.
- As fontes originais Arial/Microsoft Sans Serif continuam ausentes: este hotfix não declara a geração do DANFSe concluída nem substitui as famílias exigidas.

## 0.4.5 — 2026-11-10

- Perfil de emissão por tomador, com serviço, ISS, tributos aproximados e os parâmetros de IBS/CBS já suportados pelo emissor. Cada campo pode herdar o padrão do cliente/empresa ou armazenar um valor próprio; zero e campo opcional vazio têm significado distinto de herança.
- Aba nativa **Perfil de emissão** no modal do tomador e editor equivalente para os padrões fiscais do cliente. Catálogo de serviços, consultas cadastrais e permissões existentes são reutilizados.
- Ação **Clonar** abre uma cópia editável dos dados e do perfil. Não grava ao clicar; o salvamento cria outro cadastro sem reutilizar ID, vínculos de fatura ou histórico fiscal.
- Preparação pela fatura aplica o perfil completo do tomador. Trocar o tomador no rascunho preenche serviço e tributação do novo perfil; salvar com o mesmo tomador preserva a revisão manual. Mudanças posteriores do cadastro não reescrevem documentos existentes.
- Campos de arquivo e senha do **Certificado A1 local** sempre acessíveis nas configurações. A opção **Usar certificado A1 local** controla somente a prioridade sobre as integrações autorizadas da empresa.
- Leitura adicional de PKCS#12 por OpenSSL em processo isolado, quando a leitura nativa do PHP falha. Compatibilidade exercitada com AES/PBES2, 3DES e RC2, sem alterar o provider da aplicação. O processo usa pipes separados, prazo e limites de saída, sem arquivos temporários ou senha em argumentos. Limites e dependências documentados em `docs/CERTIFICADOS.md`; não se promete suporte universal.
- DANFSe exige Arial regular/negrito e Microsoft Sans Serif originais. Adicionados inspeção de identidade/estilo/permissões técnicas, manifesto, hashes dos recursos e conferência do programa TTF incorporado, além de preparação offline pelo build. Não existe fallback para Liberation Sans ou fontes do Perfex.
- **Pendência de distribuição:** os três originais licenciados ainda não foram fornecidos. Este pacote bloqueia PDF e envio com DANFSe até sua inclusão; a nota autorizada mantém XML e consulta oficial disponíveis e informa a pendência. Testes reais de PDF com as famílias exatas permanecem pendentes.
- Migração `045` sem alteração de esquema. Perfis usam os campos JSON existentes e convertem os valores legados na leitura/salvamento, sem migração em massa dos cadastros. Timestamps reais do ZIP preservados.

## 0.4.4 — 2026-11-10

- Guia NFS-e do cliente organizada nas abas nativas **Dados para emissão**, **Tomadores** e **Faturas e NFS-e**, reutilizando cadastros e modal existentes. Cadastro, edição, exclusão e retorno à aba Tomadores mantêm as permissões atuais.
- Campo **Tomador da NFS-e** na criação/edição da fatura, com pesquisa e opções do cliente selecionado. A preferência é salva em tabela exclusiva do módulo, pelo ciclo nativo de gravação da fatura.
- Primeira preparação/emissão sugere o tomador definido na fatura; o operador pode selecionar outro nesse momento ou revisar o rascunho. Dados fiscais, serviço e descrição acompanham a escolha, preservando o responsável financeiro.
- Mudança de cliente invalida a preferência anterior; respostas atrasadas de consulta são descartadas. Seleções entre clientes/empresas e formulários de outra empresa são recusados. Documentos já preparados não são sobrescritos ao mudar a fatura.
- Gerador do DANFSe incluído no módulo: TCPDF 7.0.22, tc-lib-pdf 8.84.0, dependências, QR Code e Liberation Sans 2.1.5 regular/negrito. Não requer Composer no servidor, instalação de fontes no Perfex ou downloads durante a geração.
- Classes, constantes, configuração e carregamento das bibliotecas de PDF isolados da aplicação. O gerador não utiliza o TCPDF global nem suas fontes, e restringe a leitura de recursos aos arquivos do próprio módulo.
- Fontes Unicode incorporadas ao PDF, preparadas na construção do pacote. TTF originais, licenças, procedência e verificações de integridade acompanham os recursos.
- Diagnóstico de disponibilidade do DANFSe separado da conformidade tipográfica: informa a fonte interna e não solicita instalação manual no Perfex. Liberation Sans continua identificada como família distinta de Arial/Microsoft Sans Serif, prescritas na NT 008.
- DANFSe requer PHP 8.2 ou superior. O ponto de entrada mantém diagnóstico legível em PHP 8.1 antes de carregar as bibliotecas que exigem 8.2.
- A geração real de PDF passa a ser obrigatória nos testes distribuídos. Incluídas verificações de coexistência com classes/constantes do CRM, ausência de escrita nas fontes e tratamento de pacote incompleto.
- Migração 044 cria somente `nfse_nacional_invoice_preferences` no prefixo da empresa; não altera tabelas nativas nem reescreve documentos, tomadores, certificados ou parâmetros fiscais.

## 0.4.3 — 2026-11-10

- Corrigido o empacotamento: a data fixa de 10/11/2026 às 00:00:00 foi substituída pela data/hora UTC real de cada build, única para todos os arquivos e ajustada à precisão de dois segundos do ZIP. Exclusões, organização e modos de arquivo foram preservados.
- Inspeção autenticada identificou a tela nativa de módulos na instalação principal com versão 0.4.2 nos arquivos, enquanto o código executado ainda correspondia à 0.1.0. A repetição dos timestamps é um defeito confirmado no pacote; retenção de código no OPcache permanece hipótese até verificação no portal.
- Hotfix limitado a empacotamento, versão e documentação. Regras fiscais, views, JavaScript, CSS, Multiempresa e patch opcional permanecem como na 0.4.2.
- Migração 043 vazia, sem alteração de tabelas ou dados. A implantação e a validação deste hotfix no portal ainda não foram realizadas.

## 0.4.2 — 2026-11-10

- Menu **NFSE → Documentos** registrado pelas APIs PHP do Perfex. O ícone permanece somente no item principal; o submenu Documentos usa o alinhamento nativo, sem ícone próprio e sem item Configurações.
- Removido integralmente o JavaScript que reescrevia a navegação e os ícones. Os assets antigos de navegação permanecem inertes para que uma referência residual não execute esse reparo.
- A guia NFS-e do cliente usa seu registro PHP nativo. Os assets operacionais são carregados somente nas telas que utilizam o módulo, sem carregamento global de um reparador de menus.
- CSS reduzido a regras internas de `.nfse-root`, sem seletores para menus, fontes ou ícones de outros módulos. Painéis, colunas, formulários, botões, abas e tabelas usam as classes nativas do Perfex.
- Configurações mantidas em **Definições → Configurações → Documentos Fiscais → NFS-e Nacional**, com quatro abas: Emitente, Emissão, Serviço e tributos, Certificado A1. Diagnóstico recolhido no final, sem os cartões de requisitos no topo.
- Blocos condicionais de tomador e tributação já recebem sua visibilidade inicial no HTML do servidor, evitando exibir todos os campos enquanto o JavaScript inicializa.
- Guia de atualização 042 substitui a orientação de menu da versão 041. A cópia privada da empresa deve receber o pacote completo pelo fluxo aprovado existente; não há nova alteração no Multiempresa nesta versão.
- Migração 042 sem alteração de tabelas, certificados, padrões de serviço, numeração, rascunhos ou notas.

## 0.4.1 — 2026-11-10

- Corrigida a identificação da navegação: links `#`, vazios e somente com query string não são resolvidos como rota de NFS-e. Isso impedia que Vendas, Contabilidade, Asaas, Financeiro e outros menus recebessem o ícone fiscal quando a página de notas estava aberta.
- O reparo considera apenas o item principal da NFS-e e a guia fiscal do cliente. Links aninhados em outros módulos e suas classes/ações permanecem intactos.
- NFS-e permanece como link principal único para a gestão. A compatibilidade remove somente seu submenu antigo, inclusive Configurações, seta e handler de expansão. Não são acrescentados ícones a Notas e rascunhos.
- Ícones com a classe nativa `menu-icon` para alinhamento e espaçamento; carregamento em todas as páginas administrativas autorizadas.
- Removido o atalho de configurações da listagem de notas. A parametrização tem acesso em **Definições → Configurações → Documentos Fiscais → NFS-e Nacional**.
- Configurações com abas sem ícones decorativos, campos agrupados, títulos sem duplicação, estado de produção apresentado corretamente desde o HTML e diagnóstico compacto recolhido no final.
- Compatibilidade CSS das verificações antigas em lista, eliminando cartões altos enquanto houver HTML legado.
- Regressão de navegação inclui várias páginas, prefixos de empresa, links genéricos, submenus, conteúdo dinâmico e handlers nativos.
- Patch opcional e verificável para Multiempresa 1.2.4: ação Atualizar módulo, com revisão explícita e reaplicação da cópia da empresa pelo fluxo existente. Não é executado pela instalação da NFS-e.
- Migração 041 sem alteração de banco, certificados, padrões de serviço, rascunhos ou notas.

## 0.4.0 — 2026-11-10

- Configurações no agrupamento nativo **Documentos Fiscais → NFS-e Nacional**.
- Navegação com `fa-solid fa-file-invoice`, validado contra o CSS Font Awesome 6.2.0 publicado na instalação informada; a nova navegação não usa máscara SVG.
- Painéis, filtros, títulos, diagnóstico, formulários e resumos reconstruídos com a estrutura Bootstrap nativa do Perfex. CSS adicional não sustenta o layout principal.
- CSS e JavaScript servidos por rota administrativa da própria empresa, com lista de arquivos permitidos e hash do conteúdo da cópia em execução. Evita PHP privado e assets centrais de versões diferentes.
- Compatibilidade de apresentação e reparo de ícones para views antigas durante atualização gradual.
- Consulta automática de CNPJ e CEP por botão Consultar; reuso do serviço Multiempresa e alternativas públicas em instalações autônomas.
- Preenchimento somente dos campos vazios, proteção contra resposta atrasada, preservação das edições manuais e nenhuma gravação automática.
- Consultas com validação de entradas, destinos fixos, tempo limitado, cache por empresa e limites de uso.
- Migração sem alteração de dados fiscais. Documentado que Multiempresa 1.2.4 não apresenta botão para atualizar módulos ativos e exige reaplicação administrativa da versão aprovada.

## 0.3.1 — 2026-11-10

- Correção específica dos ícones do menu lateral e da guia NFS-e no cliente.
- SVG oficial Font Awesome local com cor herdada do tema, sem depender de fonte, alias ou compatibilidade entre versões da biblioteca.
- Assets mínimos de navegação carregados em toda a área administrativa autorizada, inclusive no dashboard e nas outras guias do cliente.
- Reposição do ícone quando o tema omite o elemento, preservando texto, seta de expansão e links; compatível com navegação inserida por AJAX.
- Migração sem alteração de banco, configurações ou documentos fiscais.

## 0.3.0 — 2026-11-10

- Seção do módulo em **Definições → Configurações → NFS-e Nacional**, com identificadores explícitos e acesso pelo formulário nativo.
- Ícones Font Awesome compatíveis com os nomes utilizados pelo Perfex e pelos módulos fornecidos, inclusive menu e aba do cliente.
- Ação **Emitir NFS-e** visível em cada linha elegível da grade de Faturas, sem depender do hover e sem acrescentar colunas à DataTable.
- Painel em modal a partir da própria linha, com preparação, emissão e histórico; faturas canceladas ou em rascunho oferecem consulta.
- Catálogo nacional pesquisável de serviços (`cTribNac`), com código e descrição oficial; procedência e disponibilidade por ambiente documentadas.
- Serviço e descrição padrão específicos no cadastro de cliente/contato e de cada tomador adicional.
- Preenchimento da nova nota com prioridade tomador → cliente → empresa; descrição dos itens da fatura quando não há texto configurado.
- Troca explícita de tomador no rascunho reaplica seus padrões, mantendo a possibilidade de revisão antes de salvar.
- Validação do catálogo no servidor; códigos exclusivos de testes são identificados e bloqueados em produção.
- Migração preserva os dados existentes; atualização de cadastros não sobrescreve rascunhos ou notas já emitidas.
- Novos testes de catálogo, persistência e seleção de serviço, grade de faturas e configuração por tomador.

## 0.2.0 — 2026-11-10

- Parâmetros centralizados na seção nativa de Configurações, com quatro abas e diagnósticos recolhidos.
- Resolução automática de A1 pelo serviço autorizado da empresa e Multiempresa; prioridade local opcional e extensão interna para núcleo personalizado.
- Validação da empresa, organização, sessão, vínculo do colaborador e identidade do emitente antes de usar o certificado.
- Painel de NFS-e e botão Emitir NFS-e diretamente na prévia administrativa de Faturas; rascunho, situação e histórico acessíveis no mesmo local.
- Atualização do painel após a emissão e atalho complementar no menu nativo da fatura.
- Font Awesome atual, estilos de layout restritos ao módulo e herança de cores, componentes e tipografia do tema.
- Gestão separada de notas emitidas, rascunhos e pendências, com filtros no banco.
- Reaproveitamento dos cadastros e identificação local de município por cidade e UF, sem inventar dados ausentes.
- Bloqueio de nova preparação quando uma fatura muda de cliente após criar histórico fiscal.
- Migração preserva XMLs, sequências e prioridade do certificado local anterior.
- Novas suítes para certificados, hooks, cadastros e vínculo fiscal da fatura.

## 0.1.0 — 2026-11-10

- Primeiro módulo independente NFS-e Nacional para Perfex CRM.
- Configuração de emitente, A1, ambiente, série, serviço e tributação.
- Guia fiscal no cliente, tomadores e dependentes.
- Rascunho e emissão direta da fatura em uma ação.
- Assinatura, esquemas por ambiente, API mTLS e recuperação pela DPS.
- Numeração transacional, proteção contra duplicidade e reenvio explícito do mesmo XML.
- Correspondência do XML recebido com a DPS enviada.
- PDF DANFSe local e envio pelo e-mail nativo.
- Permissões por ação e isolamento no runtime Multiempresa.
- Referência opcional da cobrança Asaas.
- Testes locais e documentação de instalação, API e homologação.

Estado: pacote inicial para homologação; sem emissão real validada nesta entrega.
