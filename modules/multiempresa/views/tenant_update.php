<?php declare(strict_types=1); if (!isset($stage, $refresh)) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($refresh) { ?><meta http-equiv="refresh" content="8"><?php } ?>
    <title>Atualizando a empresa</title>
    <style>
        body { margin: 0; background: #f5f6f8; color: #334155; font: 16px/1.6 system-ui, sans-serif; }
        main { box-sizing: border-box; max-width: 560px; margin: 12vh auto; padding: 28px; background: white; border: 1px solid #e2e8f0; border-radius: 6px; }
        h1 { margin: 0 0 8px; font-size: 22px; }
        p { margin: 0; }
        progress { display: block; width: 100%; height: 8px; margin: 18px 0; accent-color: #2563eb; }
        @media (max-width: 600px) { main { margin: 32px 16px; padding: 22px; } }
    </style>
</head>
<body>
    <main>
        <h1>Atualizando a empresa</h1>
        <p><?= htmlspecialchars($stage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <progress aria-label="Atualização em andamento"></progress>
        <p><?= $refresh ? 'Aguarde. O painel abrirá automaticamente quando a empresa estiver pronta.' : 'Aguarde a conclusão da atualização e acesse a empresa novamente.' ?></p>
    </main>
</body>
</html>
