const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const file = (pathname) => fs.readFileSync(path.join(root, pathname), 'utf8');

test('Asaas exige token no cabeçalho oficial e nunca aceita token por URL', () => {
  const security = file('modules/asaas/libraries/Asaas/WebhookSecurity.php');
  assert.match(security, /asaas-access-token/);
  assert.match(security, /hash_equals\(\$secret,\s*\$provided\)/);
  assert.match(security, /'status' => 401/);
  assert.match(security, /'status' => 503/);
  assert.doesNotMatch(security, /\$_GET|x-webhook-token/);
});

test('Finance protege a baixa pelo vínculo da fatura, transação e trava de recebimento', () => {
  const adapter = file('modules/asaas/libraries/Asaas/AsaasAdapter.php');
  assert.match(adapter, /asaas_receipt_lock\(/);
  assert.match(adapter, /asaas_receipt_unlock\(/);
  assert.match(adapter, /asaas_lifecycle_should_ignore_payment\(/);
  assert.match(adapter, /hasRecordedPayment\(/);
  assert.match(adapter, /'invoiceid' => \$invoiceId, 'transactionid' => \$paymentId/);
  assert.match(adapter, /asaas_card_receipt_amount\(/);
});

test('Adaptador do Finance consulta e cadastra webhooks v3 sem propagar o token', () => {
  const adapter = file('modules/asaas/libraries/Asaas/AsaasAdapter.php');
  assert.match(adapter, /request\('GET', '\/v3\/webhooks'/);
  assert.match(adapter, /request\('POST', '\/v3\/webhooks'/);
  assert.match(adapter, /unset\(\$webhook\['authToken'\]\)/);
  assert.match(adapter, /unset\(\$response\['authToken'\]\)/);
});

test('Rotas de diagnóstico de Pix são protegidas contra GET e acesso anônimo', () => {
  const main = file('modules/asaas/controllers/Main.php');
  assert.match(main, /public function index\(\)[\s\S]*show_404\(\)/);
  assert.match(main, /function requireAdministrativeRequest\(bool \$write = false\)/);
  assert.match(main, /is_staff_logged_in\(\)/);
  assert.match(main, /method\(true\) !== 'POST'/);
  assert.doesNotMatch(main, /var_dump/);
});

test('O CRM opera notificações apenas pelo Conector, sem remover dados legados', () => {
  const sms = file('application/helpers/sms_helper.php');
  const base = file('application/libraries/sms/App_sms.php');
  const connector = file('modules/connect_api_connector/connect_api_connector.php');
  assert.doesNotMatch(sms, /sms\/sms_twilio|sms\/sms_msg91|sms\/sms_clickatell/);
  assert.match(sms, /connect_api_connector\/sms_connect_api_connector/);
  assert.match(sms, /!is_admin\(\)/);
  assert.match(sms, /sms_gateway_test/);
  assert.match(base, /\$id !== 'connect_api_connector'/);
  assert.match(base, /'verify'\s*=>\s*true/);
  assert.match(base, /get_gateways\(\)/);
  assert.match(connector, /CONNECT_API_CONNECTOR_TRIGGER_INVOICE_SENT/);
  assert.match(connector, /CONNECT_API_CONNECTOR_TRIGGER_PAYMENT_RECORDED/);
  assert.match(connector, /connect_api_connector_ensure_sms_takeover/);
});
