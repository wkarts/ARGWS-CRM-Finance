<?php
declare(strict_types=1);
define('BASEPATH', __DIR__);
require __DIR__ . '/../modules/asaas/libraries/Asaas/AsaasAdapter.php';

function verify($actual, $expected, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}
function db_prefix() { return 'test_'; }
function &get_instance() { return $GLOBALS['ci']; }
class AsaasSdkProvider {
    public function setting(string $name): string { return $name === 'webhook_secret' ? 'fixture' : ''; }
}
$GLOBALS['ci'] = (object) ['db' => new class {
    public function table_exists($name) { return $name === 'test_asaas_webhook_events'; }
    public function get_where($name, $where) {
        verify($where, ['event_id' => 'evt1'], 'Chave de idempotência');
        return new class { function row_array() { return ['process_status' => 'processed']; } };
    }
}];
$adapter = new Asaas\AsaasAdapter(new AsaasSdkProvider());
$headers = ['asaas-access-token' => 'fixture'];
$event = json_encode(['id' => 'evt1', 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay1']]);
verify($adapter->handleWebhook([], $event)['http_status'], 401, 'Exige autenticação');
verify($adapter->handleWebhook($headers, '{')['http_status'], 400, 'Recusa JSON inválido');
$replay = $adapter->handleWebhook($headers, $event);
verify([$replay['http_status'], $replay['processed'], $replay['duplicated']], [200, true, true], 'Repetição sem segunda baixa');
$card = ['billingType' => 'CREDIT_CARD', 'value' => '35.40'];
verify(asaas_card_receipt_amount($card, '100.00'), '35.40', 'Recebimento parcial');
verify(asaas_card_receipt_amount($card, '12.01'), '12.01', 'Baixa limitada ao saldo');
verify(asaas_card_receipt_amount($card, '35.40'), '35.40', 'Recebimento integral');
verify(asaas_payment_validation_error(['billingType' => 'PIX', 'value' => '4.99']) !== null, true, 'Valor mínimo');
verify(asaas_payment_validation_error(['billingType' => 'PIX', 'value' => '5.00']), null, 'Valor no limite');
require_once __DIR__ . '/../modules/asaas/helpers/asaas_webhook_helper.php';
$secret = str_repeat('a', 48);
verify(asaas_webhook_token_validation_error($secret, null, [$secret]) !== null, true, 'Token separado da chave da API');
verify(asaas_webhook_token_validation_error($secret, null, ['outra-chave']), null, 'Token de webhook válido');
echo "Autenticação, repetição e cálculo dos recebimentos confirmados.\n";
