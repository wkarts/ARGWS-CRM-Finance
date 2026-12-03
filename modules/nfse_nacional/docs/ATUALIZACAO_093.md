# 0.9.3 — Diagnóstico confirmado: habilitação municipal

24/11/2026. Alteração pontual sobre a 0.9.2, SHA-256 `0f53424ddb8d67daae207644dd20482b7b4792626db9c085d827dc273b1cc484`.

## Constatação no portal

O novo envio executado pelo usuário às 11h43 recebeu HTTP 400/E0039. A SEFIN informou que o município emissor precisa estar parametrizado para utilizar os emissores públicos nacionais. A situação passou a Rejeitada. A alteração da 0.9.2 permitiu mostrar o motivo antes oculto.

A consulta autenticada de parâmetros de Santo Antônio de Jesus/BA, código IBGE 2928703, concluiu com `aderenteAmbienteNacional=1` e `aderenteEmissorNacional=0`. Isso distingue integração ao ADN da utilização do emissor público nacional. Nenhuma configuração do município foi alterada. A consulta não representa uma verificação completa de autorizações individuais, enquadramento no Simples ou regras de vigência.

O documento é da competência 30/10/2026. É necessário conferir a habilitação aplicável ao período e ao contribuinte, sem alterar a competência real. Não foi confirmado conflito de numeração. Incrementar a DPS não resolve a rejeição E0039.

## Alterações no módulo

- E0039 recebe categoria de habilitação municipal, código original e sugestão específica de correção.
- A tela orienta a conferência do IBGE do estabelecimento e da vigência. Se os dados forem corretos, a conferência da parametrização cabe à administração municipal.
- A orientação inclui uso dos emissores públicos no convênio, conclusão da parametrização e datas de início do município/contribuinte.
- Diagnósticos anteriores com E0039 são apresentados com a orientação atual, preservando o conteúdo armazenado.
- Verificar/corrigir numeração conserva o número quando a consulta não comprova conflito e, havendo E0039 registrado, orienta a causa municipal em vez de sugerir uma falha genérica.

Esta atualização não habilita municípios, não modifica enquadramento tributário, competência, endereço, certificado ou numeração. Não introduz outro provedor municipal. As funções, migrações e proteções anteriores permanecem presentes. A migração 093 não executa SQL.

## Providência externa

Conferir com a prefeitura a autorização para utilizar o Emissor Nacional no caso concreto. A documentação oficial lista a habilitação dos emissores públicos no convênio, conclusão da parametrização e datas de início como itens de conferência para E0039. A existência de notas compartilhadas com o ADN não comprova autorização para emitir diretamente pela SEFIN Nacional.

Se a prefeitura mantiver emissor próprio para o caso/período, use o canal oficialmente indicado por ela. O módulo atual integra a SEFIN Nacional; não muda de provedor silenciosamente. Para regras específicas de Simples Nacional ou competência anterior à habilitação, solicite confirmação do enquadramento e da vigência aplicáveis.

Referência: [FAQ oficial, versão 1.5 de 23/11/2026, seção 21.5](https://www.gov.br/nfse/pt-br/perguntas-frequentes/perguntas-frequentes-nfs-e-v1-5-20261123.pdf).

## Validação

- Catálogo: 21 verificações, incluindo classificação E0039, sugestão, apresentação na view de diagnóstico anterior sem mutação e preservação da incerteza de transporte.
- Fluxo de numeração: 25 verificações novas/acumuladas da 0.9.2/0.9.3, incluindo E0039 sem incremento ou nova transmissão.
- Suítes PHP anteriores executadas novamente; resultados finais registrados na entrega.
- Nenhum SQL, chave criptográfica ou método de transmissão foi alterado nesta versão. Os ensaios MariaDB e JavaScript aprovados na 0.9.2 permanecem aplicáveis; não foram repetidos sem alteração nesses componentes.
- Consulta real do convênio: concluída. A configuração municipal externa não pode ser corrigida por esta atualização do CRM.

Atualize a pasta `modules/nfse_nacional` com o pacote completo e execute a atualização normal do CRM, sem desinstalar ou apagar dados. Não repita a emissão apenas para testar E0039 enquanto a habilitação aplicável não for esclarecida.
