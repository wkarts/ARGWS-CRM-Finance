# Atualização NFS-e Nacional 1.4.9

Data: 12/12/2026.

O pacote mensal pronto é reaproveitado ao reabrir a mesma competência e os mesmos filtros. Um reenvio explícito por e-mail utiliza os arquivos já preparados, sem renderizar novamente os DANFSe, recompor o relatório ou compactar os XMLs.

## Reaproveitamento

- Abrir novamente uma seleção com pacote salvo consulta seu progresso por GET; não inicia outra preparação.
- A página inicial também recupera o pacote existente da competência padrão. Uma seleção sem pacote continua sendo preparada automaticamente após Conferir documentos.
- A busca do pacote usa diretamente os filtros, sem depender de estar entre os vinte trabalhos mais recentes.
- Notas adicionadas posteriormente ao acervo, inclusive de outros meses, não fazem o módulo recriar silenciosamente um pacote pronto.
- A composição exibida corresponde ao pacote salvo. Para incluir documentos novos ou atualizar seu conteúdo, use **Refazer pacote**.
- XML, DANFSe, relatório e ZIP permanecem disponíveis durante o prazo configurado. Pacotes novos concluídos manualmente também usam esse prazo, em lugar do antigo prazo fixo de sete dias.
- Expirada a retenção e removidos os temporários, a seleção pode gerar um novo pacote a partir do acervo local. Mudanças nos filtros (ambiente, documentos, formato ou modelo de relatório) representam outra seleção.
- Mantidos o isolamento por empresa, o proprietário e as permissões do trabalho. A preparação não realiza consultas ao ADN nem altera o NSU.

## Link público e download

O link recebido por e-mail abre sem login de funcionário ou cliente. A URL contém uma credencial aleatória limitada ao pacote e à sua validade; isso não expõe uma listagem pública dos arquivos fiscais.

Foram corrigidos dois pontos de compatibilidade encontrados no código:

1. O botão da página pública usava somente `?part=...`. Em instalações que transportam a rota da empresa em um parâmetro, isso removia a rota. Agora o endereço completo é preservado, tanto em rotas por caminho quanto em rotas por query.
2. O armazenamento recusava links simbólicos em todos os diretórios ancestrais. O runtime empresarial monta seu diretório de uploads dessa forma. Agora a raiz de uploads configurada é resolvida pelo caminho real, mantendo a recusa a links simbólicos dentro da árvore dos pacotes.

O download continua verificando a integridade dos arquivos e transmitindo em blocos, com suporte a HEAD e retomada por Range. Os arquivos permanecem criptografados no disco, inclusive quando o diretório está sob a raiz pública. URLs anteriores ainda válidas continuam utilizáveis; não é necessário refazer os arquivos somente por esta atualização.

No Finance, Documentos > Pacote mensal oferece um único ZIP e um PDF de fechamento consolidado. O link público entrega o mesmo ZIP completo. No modo por link, o PDF pronto é lido diretamente dos arquivos criptografados, inclusive para pacotes grandes. O modo de envio por anexo mantém a divisão dos e-mails quando necessária.

O endereço real informado no e-mail e a mensagem exata de falha não foram disponibilizados. Por isso, a entrega comprova as correções e os cenários locais descritos, mas a confirmação do download no domínio instalado depende da instalação desta versão e do teste desse endereço.

## Enviar e reenviar

- **Enviar pacote** prepara somente quando ainda não existe pacote correspondente.
- Após um envio concluído, **Reenviar pacote** solicita outro e-mail usando os mesmos arquivos.
- Trocar os destinatários não cria outro ZIP.
- O reenvio de um pacote por link mantém a mesma URL e a data de expiração original; não renova indefinidamente a retenção.
- Cada clique confirmado possui um identificador de solicitação. Repetir a mesma requisição após perda de resposta não repete o SMTP.
- O histórico mantém os envios explícitos separados. Um envio SMTP sem confirmação continua protegido contra repetição automática; reabrir a página não dispara e-mail.
- A verificação fiscal anterior ao envio permanece: se um documento integrante mudou e invalida a conferência, o módulo informa a necessidade de refazer, sem substituir silenciosamente o pacote.

## Continuidade e instalação

Atualize o Finance para 4.3.1 e conclua a atualização nativa do módulo em cada empresa. A migração 149 é aditiva e inclui o resumo salvo, o identificador do envio e a tabela de solicitações. É repetível e não remove notas, XMLs, eventos, pacotes, links ou histórico.

Os componentes de sincronização, recuperação de eventos da 1.4.8, autenticação, emissão, automação mensal e envio SMTP foram preservados. O fechamento automático continua preparando o pacote completo antes de enviar, sem depender do botão Conferir documentos. A rotina de sincronização e o NSU confirmado não são modificados por esta correção.

Segundo o pacote de origem, a consulta dos XSDs ao Portal Nacional em 12/12/2026 confirmou que produção 1.01/1.02 e homologação 1.02 permanecem nos mesmos pacotes oficiais incluídos. Homologação 1.01 continua histórica. O IBPT por UF e sua obtenção sob demanda permanecem preservados.

## Validação registrada pelo fornecedor no pacote de origem

- **141 suítes locais aprovadas e 752 arquivos PHP sem erro de sintaxe.**
- 57 verificações na nova suíte de reaproveitamento: novos documentos em outra competência e na mesma competência, reabertura, reenvio aos mesmos destinatários e a outros, preservação do hash dos arquivos, URL e expiração, perda de confirmação do worker, SMTP inconclusivo, relatório do ZIP e isolamento do armazenamento.
- 19 verificações HTTP do controller público sem sessão: página, botão real de download, caminhos empresariais, query de roteamento, ZIP íntegro, HEAD, Range, token inválido e expiração.
- 12 verificações de migração aditiva e manifesto de tabelas empresariais.
- Testes de interface confirmam que reabrir o pacote pronto faz somente consulta, que Reenviar utiliza o mesmo pacote e que as solicitações explícitas possuem identificadores distintos.
- XMLs e NSU mantidos nos testes de regressão; as suítes anteriores de eventos, sincronização, pacotes grandes, emissão e fechamento mensal também passaram.

Limites: banco e SMTP dos testes usam adaptadores locais; seis suítes que dependem de MariaDB externo não foram executadas. Nenhum e-mail real foi enviado e não houve instalação no servidor do usuário. A validação HTTP usa o controller do módulo com um adaptador local do Perfex.

Evidências técnicas: `docs/VALIDACAO_149.json` e `docs/SCHEMAS_149.json`.
