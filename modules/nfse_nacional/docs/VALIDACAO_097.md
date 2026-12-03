# Validação 0.9.7 — 24/11/2026

Base: módulo 0.9.6, preservando arquivos, recursos e migrações anteriores. Ambiente local: PHP 8.4.27, MariaDB 11.8.9 e jsdom 22.1.0.

| Verificação | Resultado |
| --- | --- |
| 66 suítes PHP | Aprovadas |
| 13 suítes de interface JavaScript | Aprovadas |
| Sintaxe de 617 arquivos PHP | Aprovada |
| 4 cenários SQL: independente com/sem prefixo, banco exclusivo sem prefixo e compartilhado com prefixo | Aprovados em MariaDB com adaptadores do CRM |
| 5 suítes SQL: fila de sincronização, concorrência das automações, alíquotas/permissões, regressão de sincronização e numeração | Aprovadas |
| Escolhas por fatura nos dois tipos | Aprovadas: seleção explícita, desabilitação, revalidação pelo worker e ausência de nova emissão por pagamento parcial |
| Recorrência | Aprovada com persistência real: tomador específico, duas regras, gerações subsequentes, repetição de hook, preferência explícita da nova fatura e bloqueio de outro cliente |
| Migração 097 | Aprovada: interrupção antes do ALTER, preservação da linha antiga, retomada e repetição sem duplicar coluna |
| Falha do painel fiscal | Reproduzida localmente: saída fiscal parcial descartada; HTML financeiro, nível de buffers e variáveis nativas preservados |

As emissões nos ensaios são simuladas. O PHP/SQL real verifica persistência, bloqueios, filas, permissões e migração; não autoriza NFS-e no serviço nacional.

No acesso ao portal, a fatura 143 e a troca para a fatura 142 puderam ser carregadas com o módulo ativo. A ausência do painel não foi reproduzida de forma consistente nem acompanhada de erro conclusivo do servidor. O código 0.9.7 não foi instalado no portal nesta entrega.

Permanecem pendentes a homologação da nova interface no tema real, a geração de uma recorrência pelo cron real do Perfex e uma quitação real por integração financeira após instalar esta atualização. Não foram criadas, modificadas, pagas ou excluídas faturas reais, nem transmitidos documentos fiscais nesta implementação. Não foram alterados certificados ou configurações de automação na instalação do usuário.
