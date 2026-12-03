<?php

require '/app/modules/asaas/libraries/Asaas/WebhookSecurity.php';

use Asaas\WebhookSecurity;
$body = json_encode(['id' => 'fixture', 'event' => 'PAYMENT_RECEIVED']);
foreach ([['', [], 503], ['test-only', [], 401], ['test-only', ['asaas-access-token' => 'test-only'], 200]] as [$secret, $headers, $status]) {
    if (WebhookSecurity::validate($secret, $headers, $body)['status'] !== $status) {
        throw new RuntimeException('Falha na validação de autenticação do webhook.');
    }
}
