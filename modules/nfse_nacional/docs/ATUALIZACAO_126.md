# Atualização 1.2.6 — NFS-e Nacional

Data: 10/12/2026. Base: pacote 1.2.5 fornecido. Módulo nativo Perfex/CodeIgniter, preservando sua arquitetura, cadastros, numeração e integrações existentes.

## Caso NFS-e 40, documento #53, fatura #159

O usuário apenas repetiu a tentativa de envio, sem editar os dados. Os registros mostram dois POSTs com o mesmo SHA-256. O primeiro recebeu E0008; o segundo recebeu HTTP 201 e terminou autorizado após consultas automáticas GET.

A quantidade de mensagens veio da combinação entre a rejeição temporal da SEFIN, um hash que o próprio fluxo atualizou sem devolver à tela e uma conferência inconsistente do identificador no retorno. Consultar a DPS e buscar o XML não correspondem a novas emissões.

## Correções implementadas

| Situação | Comportamento na 1.2.6 |
|---|---|
| Rejeição depois de reservar/validar a DPS | A resposta inclui o documento público atualizado. A tela recebe o novo hash e o próximo clique não usa o hash anterior à transmissão. |
| Salvamento automático sem alteração efetiva | Mantém situação, última rejeição e XML original. Não registra uma revisão inexistente. |
| Conflito real de gravação | A proteção do hash permanece. A mensagem informa atualização do estado no servidor sem atribuir uma ação ao operador. Respostas de conflito de salvamento não substituem silenciosamente o hash do formulário. |
| JSON com `idDps` ausente, nulo ou vazio | Conferência uniforme na API e no serviço. A autorização continua exigindo correspondência da chave, ambiente, DPS e conteúdo fiscal do XML. Identificador preenchido divergente ou de tipo inválido permanece recusado. |
| Diagnóstico do identificador | Os logs distinguem ausente, nulo, vazio, válido, divergente e tipo inválido, com hash do campo textual, sem registrar o identificador fiscal completo. |
| E2404 depois de rejeição definitiva | Preserva a rejeição ou a revisão ainda não transmitida. Não converte automaticamente esse estado em transmissão incerta. |
| Recuperação por chave após salvar uma revisão | Usa a DPS original arquivada pela 1.2.5, com conferência de assinatura, identidade, ambiente e conteúdo, fazendo somente GET. |
| E0008 | Orientação específica e registro de `dhEmi` e do relógio do servidor no envio, exibidos no acompanhamento fiscal. Competência e numeração não são alteradas para contornar a rejeição. |

No histórico fornecido, o conteúdo de `idDps` do JSON não foi registrado. A correção cobre o tratamento inconsistente de campos opcionais e acrescenta o diagnóstico necessário para identificar outras representações. Não relaxa a correspondência de identificadores preenchidos.

A rejeição E0008 depende da relação entre os relógios do CRM e do autorizador. Esta versão não muda o relógio do servidor nem inventa uma data de emissão. A sincronização NTP da instalação deve estar correta; uma rejeição fiscal real continua sendo apresentada.

## XSDs junto ao IBPT

Caminho: **Configurações → NFS-e → IBPT e esquemas XML**.

- Verificação automática habilitada por padrão, a cada 24 horas, executada pelo cron nativo do CRM.
- Botão **Verificar e baixar XSDs** por ambiente. Intervalo mínimo de 60 segundos entre consultas manuais ao mesmo ambiente.
- Download diretamente das páginas oficiais, sem utilização do servidor de tabelas IBPT.
- Informações de ambiente, leiaute ativo, origem, pacote, última verificação, resultado e pacote pendente.
- Abrir a tela, validar ou transmitir uma nota utiliza os arquivos locais e não inicia download de XSD.
- Configuração e cache isolados por empresa. A publicação do pacote ativo é atômica e possui trava contra atualizações concorrentes.

| Ambiente do módulo | Leiaute incluído e usado nas novas operações | Fonte |
|---|---|---|
| Produção | DPS e pedidos de evento 1.01, pacote 09/02/2026; endpoint `SefinNacional` | [Documentação de produção](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual) |
| Produção restrita | DPS e pedidos de evento 1.02, pacote 08/12/2026 | [Documentação de testes](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita) |

Produção tem dois endpoints oficiais paralelos. O módulo mantém o contrato 1.01 do endpoint já utilizado. O atualizador seleciona o pacote desse contrato; não migra automaticamente a integração para `/v2`. Na produção restrita, o gerador foi adaptado para 1.02, inclusive `indDest` em `infDPS`, e os eventos passaram a usar o esquema correspondente.

**Automatizar o download não equivale a gerar automaticamente código para novos leiautes.** O módulo compara o contrato completo das dependências da DPS e dos pedidos de evento, desconsiderando documentação e formatação. Pacotes com mudanças de versão, tipos, estrutura ou restrições ficam baixados e pendentes de compatibilização do código. O painel informa essa situação; o pacote anterior continua ativo. Isso também pode exigir revisão do módulo para uma alteração de restrição compatível com parte das operações, pois a ativação é conservadora.

O pacote de produção oficial contém pastas 1.00 e 1.01; o atualizador seleciona a pasta correta. Foi mantido o ajuste de compatibilidade com libxml que já existia na 1.2.5 para `TSSerieDPS`: remoção das âncoras literais `^`/`$`. Esse ajuste só é aplicado ao arquivo oficial cujo SHA-256 é conhecido. O ZIP original continua identificado pelo seu hash.

A declaração DTD histórica do XMLDSig 1.01 é reconhecida somente quando o arquivo é byte a byte igual ao incluído no módulo. Ela é removida apenas da cópia em memória usada para conferir o contrato. Nenhuma DTD remota é obtida. Outras declarações de entidade são recusadas. A validação fiscal mantém o carregador restrito à pasta local de XSDs.

## Validações

Resultado: **110 suítes aprovadas — 86 PHP e 24 JavaScript — e 686 arquivos PHP sem erro de sintaxe**, em PHP 8.4.27.

- Download real das páginas e dos ZIPs oficiais de produção e produção restrita; ambos conferidos e ativados no cache de teste.
- Suítes PHP e JavaScript executadas com transporte fiscal simulado; assinatura, geração, validação XSD, análise dos retornos e correlação usam as classes reais.
- Regressão da mesma tela com dois cliques sem edição: hash e CSRF atualizados, um POST fiscal por ação explícita.
- Regressão do controlador: resposta 422 entrega o hash persistido sem expor XML cifrado ou JSON interno do rascunho.
- Regressões de salvamento sem alteração, consulta após rejeição, recuperação por chave com DPS arquivada e identificação opcional nula/vazia.
- Atualizador: pacotes compatíveis e incompatíveis, arquivo inválido, caminhos indevidos, entidades/dependências externas, cache corrompido, múltiplos leiautes e preservação do pacote anterior.
- Interface real renderizada em DOM de teste: abrir sem download, ambiente correto, CSRF, prevenção de clique duplicado, resposta sem HTML executável e preservação das configurações ainda não salvas.
- Três fixtures preexistentes foram completadas com os dados/serviços de CRM que já eram exigidos pela 1.2.5. Não houve alteração das regras de produção para fazer esses testes passarem.

Não foi realizada transmissão fiscal real, instalação em um CRM ativo nem execução da matriz SQL em MySQL/MariaDB. A conferência em produção restrita da instalação continua sendo a etapa operacional após atualizar.

## Instalação

1. Atualize o módulo existente com o ZIP, mantendo a pasta `nfse_nacional` em `modules/`.
2. Execute a atualização pelo gerenciador de módulos do Perfex, se solicitada. A migração 126 não altera tabelas, documentos, parâmetros ou sequências.
3. Em **IBPT e esquemas XML**, use o botão de cada ambiente para conferir a conectividade do servidor. PHP cURL e ZIP são necessários para baixar os pacotes; os esquemas incluídos funcionam localmente.
4. Mantenha o cron nativo do CRM ativo para a verificação diária. Para suspender as consultas, desmarque a opção e salve.
5. Valide a emissão em produção restrita com o certificado e os cadastros da instalação.

Pedidos antigos já assinados e pendentes mantêm os bytes originais em seu reenvio explícito. Os esquemas antigos de produção restrita permanecem disponíveis para sua conferência local. A aceitação remota de um leiaute antigo depende do serviço nacional.
