# Validação da versão 0.9.5 — 24/11/2026

Base utilizada: `nfse-nacional-module-0.9.4-candidato-local.zip`, sem remoção de arquivos ou migrações. Validações executadas com PHP 8.4.27, MariaDB 11.8.9 e jsdom 22.1.0 em ambiente descartável.

| Verificação | Resultado |
| --- | --- |
| Sintaxe dos 615 arquivos PHP | Aprovada |
| Regressão PHP: 66 suítes | Aprovada |
| Interface: 12 suítes JavaScript com views reais e DOM simulado | Aprovada |
| Matriz SQL: Perfex com prefixo e sem prefixo; banco exclusivo sem prefixo; banco compartilhado com prefixo | 4 cenários aprovados com adaptador do CRM em MariaDB real |
| Sincronização durável, concorrência das automações, alíquotas/permissões, regressão de sincronização e numeração | 5 suítes SQL aprovadas |
| Novo fluxo de exclusão de rejeitadas | 66 verificações específicas aprovadas, usando serviço/API reais com transporte HTTP e persistência simulados |
| Exclusão no banco real | Aprovados bloqueios de fatura/documento contra segunda conexão, rollback, encerramento de pendências e preservação da sequência/fatura |
| Competência nas automações após criação e após pagamento integral | Aprovadas as duas fontes: data da fatura e dia da preparação |
| Pagamento parcial e prevenção de emissão duplicada | Regressões aprovadas; workers concorrentes utilizam transmissões simuladas |
| Migração 095 e caminhos de atualização anteriores | Aprovados: sequência contínua e migração repetível sem escrita de dados ou configurações |

## Casos de exclusão

- Rejeição definitiva com E2404 fiscal reconhecido na consulta: exclui o documento não autorizado.
- NFS-e correspondente encontrada: recupera a autorização e impede exclusão, sem POST fiscal.
- Nota divergente: preserva o registro para conciliação.
- Timeout, HTTP 404 genérico, resposta inválida, ambiente divergente, HTTP 429 ou 503: preserva documento e filas.
- Sem permissão de consulta/transmissão: bloqueia antes de acessar a API.
- Autorização, cancelamento, resultado incerto, substituição ou histórico de correção de numeração: exclusão bloqueada.
- Falha de persistência: rollback mantém documento, eventos e agendamentos.

## Limites da validação

Não houve instalação desta versão no portal, emissão ou exclusão de documento fiscal real, nem chamada à SEFIN/ADN nesta implementação. Não foi executada uma quitação real por webhook de cobrança. Os cenários de Perfex/Multiempresa utilizam adaptadores do núcleo; não substituem a homologação das instalações reais. A leitura de credenciais previamente criptografadas foi coberta pelas regressões com dados sintéticos; certificados reais do usuário não foram abertos nesta execução. A renderização visual dos ícones do tema do CRM não foi homologada no navegador.

O pacote não altera automaticamente a competência de documentos anteriores e não executa exclusões na atualização. A emissão com data real e a exclusão solicitada pelo usuário devem ser conferidas na instalação de destino.
