# NFS-e Nacional 1.4.7 — pacotes mensais por link e preparação mais rápida

O pacote mensal passa a ser enviado por **um e-mail com link de download**, sem anexar os ZIPs. A preparação continua reunindo os XMLs locais, os DANFSe e o relatório de fechamento. A automação do início do mês prepara o conteúdo completo antes de enviar; não depende de clicar em **Conferir documentos**.

## Configuração e uso

Em **Definições → Configurações → NFS-e Nacional → Contabilidade → Entrega do pacote mensal**:

- **Enviar por:** Link para download, selecionado por padrão para novas preparações. A opção de anexos continua disponível.
- **Validade do link em dias:** 30 por padrão; aceita qualquer número inteiro de 1 a 365, incluindo 60 dias.
- As opções valem para os envios manuais e automáticos. Cada preparação conserva as opções vigentes na sua criação.

**Enviar pacote** prepara e envia o pacote completo. **Preparar pacote** e **Refazer pacote** continuam opcionais. A preparação automática após a conferência também permanece disponível. Pacotes já preparados em versões anteriores continuam legíveis no formato original; para aplicar a nova modalidade a uma preparação antiga, use **Refazer pacote**.

O destinatário abre o link sem entrar no CRM. Qualquer pessoa que tenha o link poderá baixar os documentos até o vencimento. Compartilhe-o somente com os destinatários autorizados.

### Download único no Finance 4.2.9

A página do destinatário mostra a competência, a quantidade de notas, o prazo e um botão **Baixar pacote**. Em **Documentos → Pacote mensal**, o CRM mantém os filtros, a preparação, o histórico, **Baixar pacote** e **Baixar relatório de fechamento**. O PDF separado fica disponível depois da coleta. O ZIP completo fica disponível depois da preparação.

O envio por link mantém blocos internos cifrados. Para seleções grandes, o módulo reaproveita as entradas já compactadas de cada bloco e prepara um manifesto e um fechamento para a seleção completa. Os downloads do CRM e do link usam o mesmo arquivo, sem ZIPs aninhados. A retomada HTTP usa os mesmos bytes em cada acesso. Em modo de anexos, o limite de tamanho do e-mail pode exigir mensagens numeradas. Downloads manuais continuam consolidados.

No Multiempresa, a pasta de uploads precisa corresponder ao diretório persistente da empresa ativa. O módulo confere o destino do vínculo criado pelo ambiente antes de usá-lo. A atualização não requer alteração dos volumes do Finance.

A validade começa quando o link é criado para o envio. Repetir uma tentativa do mesmo pacote não renova o prazo. Ao vencer, o acesso é recusado imediatamente; o cron remove os arquivos temporários posteriormente. A limpeza preserva notas, XMLs originais, NSU confirmado e histórico de e-mails. Um download iniciado antes do vencimento pode terminar antes da remoção dos seus arquivos.

## Armazenamento e acesso

Os arquivos temporários ficam em `uploads/nfse_nacional/packages`, no próprio servidor. São armazenados cifrados e separados por empresa e preparação. O endereço público de download usa um token aleatório, vinculado ao pacote e à empresa, com validade conferida a cada acesso. Não é necessário disponibilizar o diretório para listagem pública nem expor os documentos fiscais diretamente como arquivos estáticos.

A página e os downloads não carregam recursos externos. O download usa leitura em blocos e aceita retomada HTTP Range. A integridade do arquivo é conferida antes do envio dos cabeçalhos. A chave de criptografia original do CRM continua necessária para leitura dos arquivos.

## O que acelera a preparação

- PDFs e ZIPs temporários passam para o disco local, sem inserir seus grandes conteúdos cifrados em linhas do banco.
- O DANFSe gerado é reutilizado durante a preparação; seu cache temporário é liberado após a gravação confirmada da parte ZIP.
- O fluxo por link deixa de reconstruir sucessivamente ZIPs para atingir o limite de 5 MB dos anexos.
- Compressão rápida dos novos pacotes por link; não se altera a representação fiscal do XML nem o conteúdo do DANFSe.
- O cron processa etapas locais consecutivas, com orçamento de até aproximadamente três minutos por execução, em vez de aguardar outro ciclo após poucos PDFs. Etapas incompletas mantêm o ponto de retomada.
- Chamadas da tela continuam fracionadas; os downloads não carregam o pacote inteiro na memória.
- O histórico aceita o tamanho agregado de várias partes superior a 4 GiB.

A montagem usa somente o acervo local. Ela não consulta o ADN nem modifica o NSU. A configuração preexistente de sincronização anterior ao envio mensal, quando habilitada, continua sendo uma etapa independente da montagem.

## Validação da integração no Finance

Com dados sintéticos, os ensaios de 161 e 1.398 notas confirmaram um ZIP idêntico no CRM e no link. Foram conferidos o manifesto, os hashes dos XMLs e DANFSe e os totais do fechamento em PDF. O teste maior usou nove blocos internos e uma única mensagem capturada localmente.

A migração foi executada com MariaDB descartável nos quatro modos de instalação. Os testes incluem falhas intermediárias, repetição da atualização, entregas antigas, expiração, limpeza e isolamento de empresas. A homologação com SMTP e dados reais da instalação permanece fora do ensaio.

## Medição de desempenho do módulo de origem

Os resultados abaixo e os arquivos JSON desta versão documentam o ZIP de origem, anterior à integração do download único no Finance.


Ensaio local com **1.398 notas sintéticas**, XML + DANFSe, relatório analítico, compactação e armazenamento cifrado reais:

| Medida | Resultado |
|---|---:|
| Tempo total de preparação e despacho ao coletor de e-mail | **148 segundos — 2 min 28 s** |
| DANFSe gerados / notas empacotadas | 1.398 / 1.398 |
| Tamanho total dos ZIPs | 270.105.614 bytes — aproximadamente 258 MiB |
| Partes para download no mesmo link | 9 |
| E-mails de link / anexos no e-mail | 1 / 0 |
| Maior chamada de processamento | 13,2 segundos |
| Pico de memória PHP | aproximadamente 105 MiB |

O ensaio usa banco em memória e um coletor SMTP, não o servidor real da empresa. O tempo de produção depende de CPU, disco, banco e número de páginas dos documentos. Não foi feita uma medição equivalente da versão antiga; portanto, não se atribui um percentual de redução ao relato de uma hora. A melhoria foi verificada pelo resultado completo do novo fluxo.

## Compatibilidade e validação do módulo de origem

**138 suítes locais aprovadas e 746 arquivos PHP sem erro de sintaxe.** As novas verificações incluem:

- 285 de composição, isolamento, retenção, integridade, retomada, SMTP e automação mensal;
- 8 do adaptador nativo de e-mail por link, comprovando ausência de anexos;
- 9 da migração, com interrupção, repetição, preservação dos registros e ampliação do tamanho do histórico;
- 11 de HTTP real local: página pública sem login, download ZIP, HEAD, Range, token inválido e expiração.

Foram mantidas as regressões anteriores de emissão, eventos, sincronização, recuperação automática, pacotes e interface. As classes de sincronização, recuperação, persistência nacional e eventos fiscais foram comparadas com a 1.4.6 e permanecem idênticas. O fluxo de envio avulso de notas continua disponível. Falhas SMTP sem confirmação permanecem registradas para conferência, evitando reenvios automáticos duplicados.

A migração 147 adiciona metadados de entrega, a tabela de links e amplia `package_size` para BIGINT UNSIGNED. Não reinicia filas fiscais, exclui notas nem altera NSU. As migrações anteriores continuam incluídas para atualização a partir da 1.4.4/1.4.5/1.4.6.

Os testes de banco desta rodada usaram adaptadores transacionais em memória. As seis suítes que exigem servidor MariaDB não foram executadas. Não houve consulta autenticada real ao ADN, envio SMTP real ou alteração da instalação do usuário.

## Atualização

1. Atualize o Finance pela distribuição integrada 4.2.9. Conclua a migração 147 pelo mecanismo nativo do CRM nas empresas que usam o módulo. Substituir a pasta pelo ZIP de origem sobrescreve as adaptações de download do Finance.
2. Confira as opções de entrega na guia Contabilidade. O endereço público configurado do CRM deve usar HTTPS e manter a rota da empresa quando houver múltiplas empresas.
3. Garanta escrita pelo PHP em `uploads/nfse_nacional/packages` e mantenha o cron nativo ativo no contexto das empresas. Ele continua a preparação e executa a limpeza dos temporários.

A programação mensal e os destinatários já cadastrados são preservados. Não é necessário clicar em Conferir documentos para o envio agendado. A aplicação prepara os arquivos selecionados e o relatório antes do e-mail.

Os XSDs foram conferidos no Portal Nacional em 12/12/2026: produção 1.01 e 1.02, homologação 1.02; homologação 1.01 mantida como histórica. Não houve mudança de contrato em relação ao pacote anterior. As tabelas IBPT por UF e sua atualização sob demanda foram preservadas; não se declara uma atualização de tabelas não baixadas nesta rodada.

Evidências incluídas no módulo: `docs/VALIDACAO_147.json`, `docs/DESEMPENHO_147.json` e `docs/SCHEMAS_147.json`.
