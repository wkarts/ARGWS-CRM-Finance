# Atualização NFS-e Nacional 1.5.0

12/12/2026 — correção incremental sobre a versão 1.4.9.

## Empresa no e-mail e nos documentos

Os e-mails do pacote mensal passam a identificar a empresa emissora no assunto e no corpo: razão social, CPF/CNPJ, competência e ambiente. O nome exibido do remetente também usa a empresa; o endereço e a configuração SMTP permanecem os já cadastrados.

A identificação vem do cadastro fiscal da empresa vinculada ao pacote e é conferida antes do envio. Duas empresas que compartilham o mesmo remetente SMTP e a mesma competência recebem assuntos distintos. Isso vale para envio manual, reenvio e fechamento mensal automático, tanto por link quanto por anexo.

Exemplo do assunto: `RAZÃO SOCIAL — CPF/CNPJ — Pacote mensal NFS-e — 11/2026`. Homologação mantém seu marcador explícito.

A página pública do link também mostra razão social e CPF/CNPJ. O cabeçalho do relatório PDF já utiliza esses dados; sua identificação foi validada extraindo o texto de PDFs reais de duas empresas diferentes. Mensagens já recebidas não são alteradas; um novo envio utiliza a identificação corrigida.

## Download na tela do CRM

A rota curta do botão interno tinha o mesmo nome do controller público `Package_download`. Na resolução HMVC, esse controller era selecionado antes da ação do controller administrativo, sem o token exigido pelo link público. O teste HTTP reproduziu esse caminho e a resposta 404.

O botão agora usa a rota administrativa completa. Ao concluir a preparação, a tela disponibiliza **Baixar pacote** e **Baixar relatório de fechamento**, usando os arquivos já preparados. Ambos continuam disponíveis ao reabrir a mesma seleção e após o envio por e-mail, durante a validade. No Finance, a tela mantém um único ZIP e um PDF de fechamento consolidado, mesmo quando o processamento interno usa vários blocos. O botão público baixa o ZIP completo.

No envio por link, o relatório consolidado é lido do pacote salvo sem regenerar DANFSe. O envio por anexo mantém a divisão de e-mails quando necessária. Downloads podem ser repetidos e não consomem o link público. O link recebido por e-mail conserva sua URL e seu prazo, sem exigir login do destinatário.

A autorização administrativa e o isolamento por empresa, usuário, pacote e validade permanecem ativos. Não é necessário refazer um pacote íntegro somente para aplicar esta correção.

## Preservação e atualização

A preparação automática, o fechamento mensal agendado, os arquivos locais, o reaproveitamento do pacote pronto, o reenvio e as proteções contra duplicidade permanecem preservados. A migração 150 não altera tabelas nem registros.

As rotinas de emissão, sincronização ADN, recuperação de eventos, NSU, XML, assinatura e IBPT não foram modificadas. A obtenção do IBPT por UF continua sob demanda, conforme as regras e opções já salvas por empresa.

Segundo o fornecedor, os XSDs foram novamente obtidos do Portal Nacional em 12/12/2026. Produção 1.01/1.02 e homologação 1.02 correspondem byte a byte aos arquivos incluídos nesta entrega. Homologação 1.01 conserva o pacote histórico.

## Validação registrada pelo fornecedor no pacote de origem

- 143 suítes locais aprovadas e 759 arquivos PHP com sintaxe validada.
- 70 verificações HTTP com o roteador MX original e os controllers reais do módulo: reprodução da rota antiga, ZIP/PDF em rotas simples e empresariais, reabertura, downloads repetidos antes/depois do envio, link público e recusas por falta de autorização ou validade.
- 19 verificações adicionais de identificação de empresas em mensagens por link/anexo e PDFs reais.
- Interface validada para disponibilizar ZIP e relatório após a preparação automática, sem nova composição ao reabrir.
- Comparação de arquivos confirma a preservação das rotinas de sincronização, emissão, geração do pacote, automação e IBPT.

Os testes HTTP usam adaptadores locais para os serviços de sessão, saída e banco do Perfex. Seis suítes que exigem MariaDB externo não foram executadas. Nenhum e-mail real foi enviado e o módulo não foi instalado no servidor de produção nesta entrega.

Evidências incluídas: `docs/VALIDACAO_150.json`, `docs/SCHEMAS_150.json` e testes de regressão. A reprodução de roteamento utiliza o [MX Router original](https://github.com/N3Cr0N/HMVC/blob/master/third_party/MX/Router.php), com sua licença preservada; o formato explícito segue a [documentação de controllers do Perfex](https://help.perfexcrm.com/module-controllers/).

## Instalação

Atualize o Finance para 4.3.2 e conclua a atualização nativa do módulo em cada empresa. Reabra a tela Pacote mensal e selecione a competência já preparada. Confira os botões de ZIP e relatório. Um reenvio por e-mail apresentará a empresa no assunto e no corpo. A atualização não exige nova sincronização nem alteração do NSU.
