# Atualização 0.10.0 — Guia NFS-e nas faturas

## Uso

Ao selecionar uma fatura em Vendas → Faturas, a barra de guias passa a incluir **NFS-e**, junto de Fatura e Pagamentos. A guia Fatura continua ativa inicialmente e mantém seu conteúdo financeiro nativo. A consulta fiscal só é iniciada quando a guia NFS-e é aberta.

Dentro da guia:

- **Documentos** mostra somente o histórico vinculado à fatura/cliente autorizados: ambiente, número/rascunho, tomador, situação e ações. NFS-e autorizadas ou canceladas com chave oferecem os links PDF e XML existentes. O DANFSe de rascunhos continua identificado como prévia, sem comprovar autorização.
- **Emissão e tomador** concentra o tomador e a competência para preparar novo documento, ou a identificação fiscal preservada no documento existente. Alterações de documentos emitidos seguem os bloqueios anteriores.

O botão **Atualizar NFS-e** refaz a consulta local. Abrir ou atualizar a guia não prepara, assina nem transmite DPS. As ações de emissão são explícitas e conservam permissões, confirmações e validações fiscais anteriores.

O botão fiscal da grade e o item do menu Mais abrem a guia quando a mesma fatura já está no preview. Para outros contextos, permanece o modal de atendimento fiscal. Não são alteradas as funções `init_invoice` e `toggle_small_view`, nem os endpoints financeiros do Perfex.

## Isolamento e falhas

A guia é adicionada apenas quando o preview contém o metadado fiscal de acesso autorizado produzido pelo módulo. O endpoint revalida as permissões nativas, a empresa e o vínculo da fatura. Não são recebidos conexão, prefixo ou identidade empresarial do usuário.

Não há consulta automática ao simplesmente carregar, alternar ou editar a fatura. A guia usa o contexto privado existente e não acessa SEFIN/ADN para transmitir ou sincronizar documentos.

Cliques repetidos e o evento Bootstrap não duplicam uma consulta pendente. Ao trocar de fatura, o retorno do painel anterior é descartado. Respostas de outro ID são recusadas. Falhas ficam dentro da guia fiscal, com atualização explícita; Fatura e Pagamentos permanecem disponíveis.

## Atualização e preservação

Instale sobre a versão atual e execute a atualização de banco solicitada pelo CRM. A migração 100 é de continuidade, sem escrita de dados. Todas as migrações anteriores permanecem incluídas. O cabeçalho, a versão em execução e o destino sequencial são 0.10.0/100.

Preserva as duas automações por fatura, o tomador e as escolhas herdadas nas novas recorrências, alíquotas por competência, sincronização, destinatários, credenciais e escopo criptográfico. Não modifica faturas, pagamentos ou documentos já emitidos.

## Validação local

- 66 suítes PHP e 16 suítes JavaScript aprovadas.
- Quatro cenários de prefixo/empresa e cinco suítes SQL em MariaDB descartável aprovados.
- Sequência contínua de migrações até 100; 45 passos de continuidade executados duas vezes sem escrita.
- Interface com a view PHP real: consulta apenas ao abrir a guia, Documentos/Emissão e tomador, links PDF/XML de autorizado, filtro de documento de outro cliente, troca de fatura durante requisição, ID divergente, falha/retentativa e ausência de guia sem metadado autorizado.
- Os ensaios de interface usam um adaptador local para eventos Bootstrap; a homologação do tema real é relatada separadamente após a aplicação.

Não foram emitidas notas, preparados documentos ou alterados pagamentos pelos testes. O teste de download de autorizado em produção depende de existir documento autorizado disponível; os links foram conferidos localmente com dados sintéticos.
