# NFS-e Nacional — correção da sincronização 1.3.6

Data: 11/12/2026. Atualização sobre a versão 1.3.5.

## Diagnóstico e causa corrigida

Os novos registros mostram quatro tentativas com resposta HTTP 200 do ADN. Em todas, os 24 itens passam pela leitura inicial da distribuição e a conferência local para no item 24, NSU 74, com `SYNC_ACCESS_KEY`, no campo `NFSe.infNFSe.Id`. O hash do XML é o mesmo nas tentativas. A falha acontece antes da persistência do lote.

O leitor da versão 1.3.5 exigia que as últimas 27 posições da chave fossem numéricas. O tipo oficial `TSIdNFSe` do XSD 1.02 permite letras maiúsculas nas quatro posições do código aleatório, imediatamente antes do dígito final. Uma chave com 50 posições, válida segundo esse XSD, era rejeitada pelo módulo com a mensagem de chave inválida.

| Regra do identificador, incluindo o prefixo NFS | Padrão |
| --- | --- |
| Leitor anterior | `NFS[0-9]{9}[0-9A-Z]{14}[0-9]{27}` |
| XSD oficial 1.02 e leitor corrigido | `NFS[0-9]{9}[0-9A-Z]{14}[0-9]{22}[0-9A-Z]{4}[0-9]` |

O erro foi reproduzido na 1.3.5 com uma chave aprovada pelos tipos oficiais dos dois ambientes. O mesmo teste passou após a correção. Os diagnósticos não incluem a chave ou o XML do NSU 74; a incompatibilidade foi confirmada no código e nos XSDs, e a retomada desse documento real deve ocorrer na instalação atualizada.

## Preservação das notas e do NSU

- A migração 136 é vazia: não executa SQL, não apaga notas, não redefine o NSU nem altera configurações.
- A retomada consulta a partir do NSU já confirmado. Nenhum documento é pulado para contornar uma falha.
- O lote inteiro continua sujeito às validações existentes e à gravação em uma única transação. Qualquer falha de validação ou gravação preserva o cursor anterior e o acervo.
- O cursor avança pelo fluxo normal somente depois da gravação completa do lote. Os XMLs permanecem com os bytes originais, sem reescrita da chave ou do conteúdo fiscal.
- Permanecem a conferência entre chave do envelope e do XML, o isolamento por empresa e ambiente, a identificação de duplicidades e os diagnósticos da 1.3.5.
- Chaves históricas numéricas continuam aceitas. A leitura do acervo misto funciona independentemente da versão escolhida para novas emissões.

A alteração funcional está restrita à expressão de validação em `libraries/NfseNacional/NfseDocument.php`. As demais alterações são versão, documentação, migração vazia e teste de regressão.

## Verificações concluídas

120 suítes locais aprovadas, incluindo os fluxos que compartilham o leitor de NFS-e. Os quatro arquivos PHP novos ou alterados passaram pela verificação de sintaxe.

A nova suíte totaliza 155 verificações com as regressões do acervo: tipo oficial XSD, comprimento e posições da chave, lote com 24 itens e NSU final 74, falha no último item, divergência entre envelope e XML, falha de gravação com rollback, retomada, ausência de duplicação, XML original e geração de DANFSe. Os cenários de lote foram executados para produção e homologação.

Foram usados parser, cliente de distribuição, criptografia e repositório reais com XMLs sintéticos, respostas de transporte simuladas e banco transacional em memória. Não houve emissão, consulta autenticada ao ADN, instalação no CRM ou execução dos testes que exigem banco externo.

## XSDs e IBPT

Os pacotes oficiais foram consultados novamente em 11/12/2026, entre 00:33 e 00:34, no horário de Brasília. Os dez XSDs 1.02 de cada ambiente incluídos no módulo são idênticos, byte a byte, aos publicados. Os XSDs 1.01 incluídos também coincidem com os respectivos arquivos do pacote oficial de produção; o conjunto histórico de homologação foi preservado.

| Pacote oficial consultado | SHA-256 do ZIP |
| --- | --- |
| Produção 1.01 — `esquemas-xsd-v1.01-20260209.zip` | `e7935cbd9470527c6cc32984c1b2263e614183bf0139ce2733eaaed2de9a8072` |
| Produção 1.02 — `esquemas-xsd-v1.02-20261208.zip` | `1674752917cda3f7d7ba318c4550e2dd9a1c5af93009680f24f42616db4529e3` |
| Homologação 1.02 — `esquemas-xsd-producao-restrita-20261208.zip` | `1674752917cda3f7d7ba318c4550e2dd9a1c5af93009680f24f42616db4529e3` |

Fontes: [Portal Nacional — documentação atual](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/documentacao-atual) e [produção restrita](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/producao-restrita). A regra está em `tiposSimples_v1.02.xsd`, tipos `TSIdNFSe` e `TSChaveNFSe`.

O IBPT mantém a obtenção por UF do emitente e a renovação automática no uso, conforme as opções salvas e as regras de vigência existentes. As tabelas já instaladas nas empresas são preservadas.

## Aplicação

1. Atualize a pasta completa `modules/nfse_nacional` com o conteúdo do ZIP 1.3.6 e execute a atualização do módulo no CRM.
2. Na empresa afetada, abra **Documentos → Emitidas no ambiente nacional** e clique em **Retomar sincronização**.
3. O módulo reutilizará o NSU confirmado e repetirá a conferência do lote. Após a gravação integral, a sincronização seguirá normalmente.

Não limpe o histórico nem edite o NSU. O pacote não precisa dessas operações.
