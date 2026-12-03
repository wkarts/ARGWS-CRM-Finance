# Atualização 0.9.8 — Painel financeiro das faturas

## Correção

A resposta AJAX que abre a fatura deixa de executar o contexto fiscal completo e a view NFS-e aninhada. O hook imprime somente um bloco leve, com o ID autorizado da fatura e o endereço de consulta do módulo. O JavaScript carrega os dados fiscais depois, por uma requisição GET separada.

Assim, falhas no contexto ou na view fiscal ficam na requisição NFS-e. O conteúdo financeiro já entregue pelo Perfex permanece disponível. Em caso de erro ou timeout de 30 segundos, o bloco mostra um aviso e o botão **Tentar carregar NFS-e**. Esse botão apenas consulta o contexto; não prepara, assina ou transmite documento.

A resposta só pode substituir o bloco da mesma fatura. Se o usuário trocar de fatura enquanto uma consulta estiver pendente, o retorno do bloco anterior é descartado. Não há repetição automática em caso de falha.

Os links de número da fatura, as guias Fatura/Pagamentos e as funções `init_invoice`/`load_small_table_item` permanecem nativos. Nenhuma função do núcleo é sobrescrita e nenhum clique financeiro é redirecionado pelo módulo.

## Diagnóstico no portal

As capturas do usuário comprovam a diferença visual entre o módulo ativo e desativado. Na sessão de diagnóstico houve uma área branca com conteúdo já presente no DOM, e também foi possível carregar as faturas 142/143 com o módulo ativo. Não foi capturada uma exceção PHP/HTTP conclusiva que identifique uma causa única.

O identificador do JavaScript servido durante a sessão com o módulo ativo correspondia ao pacote 0.9.5/0.9.6, e diferia do pacote 0.9.7. Depois da desativação feita pelo usuário, a página foi recarregada e o painel financeiro permaneceu visível. A versão 0.9.8 não foi instalada no portal nesta entrega. A correção elimina a dependência direta entre a resposta financeira e o contexto/view fiscal; sua homologação visual no servidor de destino ainda é necessária.

## Instalação

Atualize os arquivos do módulo com este pacote e execute a atualização do banco solicitada pelo Perfex. A migração 098 é de continuidade e não grava dados. Ao atualizar de 0.9.6 ou anterior, a migração 097 continua responsável pela coluna de preferências das automações. Não pule migrações.

As automações após criação e após pagamento integral, a herança do tomador e das escolhas nas novas recorrências, as credenciais e os documentos permanecem preservados. Consulte `ATUALIZACAO_097.md` para configurar as duas regras.

Após instalar, reabra a tela de faturas para carregar os novos arquivos. Confirme que a fatura abre pelo número e que o bloco NFS-e carrega abaixo do financeiro. Confira também a troca entre duas faturas e a abertura das guias de pagamentos, sem criar pagamentos de teste em produção.

## Validação local

- 66 suítes PHP e 14 suítes JavaScript aprovadas.
- Sintaxe dos 618 arquivos PHP aprovada.
- Quatro cenários de prefixo/empresa e cinco suítes SQL aprovados em MariaDB descartável, incluindo concorrência das automações e herança do tomador na recorrência.
- O hook nativo não chama `invoiceContext` nem carrega a view fiscal; o HTML financeiro e sua inicialização permanecem na resposta.
- Teste de interface com placeholder PHP real: carregamento pendente, timeout, botão de retentativa, resposta de outro ID, troca de fatura, resposta atrasada e falha de acesso. Todos preservam o elemento financeiro original.
- Consultas e retentativas utilizam somente GET; não chamam preparação ou transmissão.
- Sequência de migrações inclui 098 e verifica sua repetição sem escrita.
- Falha simulada de permissão fiscal não interrompe os hooks do painel e do menu financeiro.

Não houve instalação do pacote no servidor, alteração de faturas, configuração de automações, pagamento, exclusão ou emissão fiscal real. O cron real do Perfex e a homologação do tema da instalação continuam pendentes, conforme os limites descritos na entrega 0.9.7.
