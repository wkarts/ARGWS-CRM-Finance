# Atualização NFS-e Nacional 1.5.1

O Finance 4.3.2 já carregava a configuração antes de filtrar os pacotes. A integração no 4.3.3 faz uma leitura por consulta de pacotes recentes e limpa os filtros após exceções no banco. A tela usa o resumo salvo e oferece um ZIP e um PDF por seleção, inclusive após o envio.

## Notas e evidências do pacote original

12/12/2026 — correção incremental sobre a versão 1.5.0.

## Correção da abertura do Pacote mensal

Corrige um defeito na consulta de pacotes salvos, executada ao abrir `/admin/nfse_nacional/accounting`, inclusive sem competência informada e com `?environment=1`.

`PackageQueue::recent()` iniciava a consulta dos pacotes e, antes de executá-la, chamava `settings()` para descobrir a forma de entrega. Essa leitura executa outra consulta SQL usando o mesmo Query Builder do CodeIgniter. Com isso, os filtros `scope`, `issuer_tax_id`, `staff_id`, `filters_json` e `delegation_hash` eram aplicados indevidamente à tabela de configurações.

Quando o driver lança uma exceção SQL, a rotina `get()` do CodeIgniter pode ser interrompida antes de limpar a consulta. Embora o controller capture a primeira exceção, o estado da consulta permanece e pode atingir a próxima leitura realizada pelo cabeçalho do CRM, causando a interrupção da página. Esse encadeamento foi reproduzido com o código anterior: o cabeçalho começou a ser escrito e a leitura seguinte falhou por coluna `scope` inexistente.

A 1.5.1 resolve as configurações antes de iniciar a consulta dos pacotes. Se ocorrer outra exceção durante a leitura dos dados dessa tela, o controller também limpa a consulta interrompida antes de renderizar o cabeçalho e o aviso. Não desabilita validações nem altera a configuração de tratamento de erros do servidor.

A correção se aplica à rotina comum de todas as empresas. Não contém exceções por domínio, cliente, CNPJ, competência ou número de pacote.

## Relação com a versão 1.5.0

A 1.5.0 corrigiu as rotas e os botões de download do ZIP e do relatório e acrescentou a identificação da empresa nos e-mails e na página pública. O controller de abertura da tela e a consulta `recent()` eram idênticos aos da 1.4.9.

O defeito SQL já existia nesses arquivos. Os testes anteriores simulavam a leitura das configurações sem executar SQL e, portanto, não detectavam a interferência entre consultas. O teste de regressão desta entrega usa o model e o controller reais e a implementação original do Query Builder do CodeIgniter, executando consultas SQL de verdade.

A reprodução explica um caminho concreto para o erro 500 e a saída interrompida no cabeçalho. Não foi obtido o stack trace do servidor afetado; a confirmação final da instalação será a reabertura da página após atualizar o módulo.

## Preservação

- Mantém os pacotes prontos e seu reaproveitamento ao reabrir a competência.
- Preserva links públicos, validade, arquivos, relatórios, downloads repetidos e histórico de e-mails.
- Mantém as correções de download e identificação da empresa da 1.5.0.
- Não modifica notas, XMLs, eventos, NSU confirmado, certificados nem destinatários.
- Não altera os processos de sincronização, recuperação automática, emissão ou fechamento mensal agendado.
- A migração 151 é de continuidade e não executa SQL.

Os XSDs de produção 1.01/1.02 e homologação 1.02 foram consultados novamente no Portal Nacional em 12/12/2026 e conferidos byte a byte com os arquivos incluídos. Homologação 1.01 conserva o pacote histórico. O IBPT continua sendo obtido por UF conforme a configuração e a vigência; não foram incorporadas tabelas fictícias ou de outra UF.

## Validação

- 144 suítes locais aprovadas.
- Sintaxe de 767 arquivos PHP validada.
- 72 cenários novos, com 1.296 verificações, usando o model/controller do módulo, o Query Builder original do CodeIgniter 3.1.13 e PDO SQLite. Identificadores usam delimitadores de MySQL para rejeitar colunas inexistentes, evitando a tolerância padrão do SQLite a identificadores entre aspas duplas.
- Cobertura de drivers com retorno de falha ou exceção, entrega por link ou anexo, dois emitentes, banco com e sem prefixo, entrada inicial, filtro de ambiente, pacote pronto ou enviado, pacote de outro emitente, resumo inválido e ausência de tabelas de pacotes, partes ou histórico.
- A versão 1.5.0 falhou no novo teste com a consulta do cabeçalho contaminada. A versão corrigida completou todos os cenários.
- Comparação dos dados antes/depois confirmou que abrir a página não grava nem altera configurações, notas, NSU, pacotes ou histórico.
- Comparação de arquivos confirmou a preservação de 21 componentes relacionados a sincronização, emissão, relatórios, e-mails, links e arquivos.

O cabeçalho do CRM é representado por um adaptador que realiza uma consulta SQL na mesma conexão; não se trata de uma instalação completa do Perfex. As seis suítes dependentes de MariaDB externo não foram executadas. Nenhum e-mail real foi enviado e não houve instalação no servidor do cliente durante a validação.

Evidências incluídas: `tests/accounting_sql_151_test.php`, `docs/VALIDACAO_151.json`, `docs/SCHEMAS_151.json` e arquivos oficiais do CodeIgniter exclusivamente em `tests/fixtures`, com licença e origem preservadas.

## Instalação

Atualize o módulo pelo ZIP completo da versão 1.5.1 e conclua a atualização do módulo no CRM, caso seja solicitada. Reabra **Documentos → Pacote mensal** e selecione a competência desejada.

Não é necessário reinstalar o módulo, apagar pacotes, refazer sincronizações ou reiniciar NSU. Pacotes íntegros e dentro da validade continuam reutilizáveis.
