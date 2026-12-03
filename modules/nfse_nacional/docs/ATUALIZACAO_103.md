# Atualização 1.0.3 — Rascunho e emissão no modal

## Causa confirmada

Quando a guia NFS-e já havia sido carregada para a mesma fatura, o painel escondido e o modal recebiam os mesmos IDs HTML. O Bootstrap selecionava o primeiro alvo no documento: a subguia do modal mudava visualmente, mas seu conteúdo era ativado no painel escondido. O problema foi reproduzido no portal com a fatura interna 143: dois elementos nfse-invoice-preparation-143 e ativação somente no painel nativo.

## Correção

O conteúdo do modal recebe um identificador de instância. Todos os IDs internos e suas referências de guias, labels e acessibilidade são remapeados juntos, mantendo o invoice_id e os endpoints originais. A atualização após uma ação conserva a instância. Não são alteradas funções nativas do Perfex.

Para uma fatura sem nota vinculada no ambiente atual e com permissão de criação, Emissão e tomador abre diretamente, com os botões Rascunho e Emitir NFS-e. O histórico permanece na subguia Documentos. Se já existe nota no ambiente, Documentos continua sendo a subguia inicial. As permissões e bloqueios fiscais continuam valendo.

Detalhes recolhidos abrem o modal; detalhes expandidos da mesma fatura usam a guia nativa. Apenas abrir o atendimento consulta o contexto: não prepara nem transmite DPS.

## Validação local

As 17 suítes JavaScript passaram. O novo teste executa os handlers reais de tab/modal do Bootstrap 3.4.1 com jQuery 3.7.1 e jsdom 22.1.0. Inclui 14 verificações: mesma fatura pré-selecionada, unicidade de IDs, alternância efetiva de conteúdo, labels, envio simulado de rascunho/emissão com o tomador e a competência do próprio modal, CSRF, atualização após emissão e fechar/reabrir para a mesma ou outra fatura. O JavaScript anterior falha no mesmo teste por colisão de IDs.

Os testes PHP de contexto da fatura, tomador, hooks e sequência de migração foram aprovados. São 211 verificações da sequência, com 48 passos de continuidade executados duas vezes sem escrita. Sintaxe PHP dos arquivos alterados aprovada. As ações fiscais dos testes locais são interceptadas e simuladas, sem rede.

## Atualização

Instale o pacote sobre a versão atual e conclua a atualização do banco do módulo. A migração 103 não escreve dados. Todas as migrações anteriores, documentos fiscais, tomadores, regras de automação, faturas e certificados são preservados.

## Conferência no portal em 25/11/2026

A versão 1.0.3 foi instalada e ativada. A atualização de banco foi concluída, sem pendência na lista de módulos.

Na fatura interna 143, a guia NFS-e foi carregada e a subguia Documentos deixada ativa antes de recolher os detalhes. Ao abrir o modal da mesma fatura, Emissão e tomador apresentou os campos e os botões Rascunho/Emitir NFS-e imediatamente. Os IDs do modal e do painel nativo eram distintos, sem duplicação interna.

A alternância Documentos → Emissão e tomador mudou o conteúdo do próprio modal; o painel escondido permaneceu em Documentos. Os dois botões continuaram visíveis. Fechar pelo Escape, reabrir a mesma fatura e repetir a alternância manteve o funcionamento, com nova instância do modal.

A conferência no portal foi apenas visual e de navegação: não houve criação de rascunho, transmissão fiscal, pagamento ou alteração de faturas. O envio dos campos pelos botões e a atualização após ação foram testados com respostas simuladas no ensaio local do Bootstrap real.
