<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
if (!getenv('NFSE_TEST_MYSQL_PORT')) { echo "PENDENTE: configure MariaDB descartável para a numeração.\n"; exit(2); }
define('BASEPATH', __DIR__); define('APP_ENC_KEY', str_repeat('numbering-test-only-key-', 3));
require __DIR__ . '/sdk_test.php';
require __DIR__ . '/fixtures/PdoCrm.php';
function &get_instance() { return $GLOBALS['ci']; }
function db_prefix() { return 'num_'; }
function get_staff_user_id() { return 7; }
function is_staff_logged_in() { return true; }
function is_admin() { return true; }
$db = PdoCrm::connect('nfse_test_numbering'); $GLOBALS['ci'] = (object) ['db' => $db];
class App_Model { public $db; public function __construct() { $this->db = get_instance()->db; } }
require dirname(__DIR__) . '/helpers/nfse_nacional_helper.php';
require dirname(__DIR__) . '/models/Nfse_nacional_model.php';
function collisionResponse(string $signed): array {
    $doc = NfseNacional\XmlSigner::loadSafe($signed); $xp = new DOMXPath($doc); $xp->registerNamespace('n', NfseNacional\XmlSigner::NFSE_NS);
    $xp->query('/n:DPS/n:infDPS/n:toma/n:CPF')->item(0)->nodeValue = '11144477735';
    $id = $xp->evaluate('string(/n:DPS/n:infDPS/@Id)'); $key = str_repeat('2', 50);
    $xml = '<NFSe xmlns="' . NfseNacional\XmlSigner::NFSE_NS . '"><infNFSe Id="NFS' . $key . '">' . preg_replace('/<\?xml[^>]*\?>\s*/', '', $doc->saveXML()) . '</infNFSe></NFSe>';
    return ['tipoAmbiente' => 2, 'idDps' => $id, 'chaveAcesso' => $key, 'nfseXmlGZipB64' => base64_encode(gzencode($xml))];
}
$model = new Nfse_nacional_model();
if (($argv[1] ?? '') === 'worker') {
    $doc = $model->document((int) $argv[2]); $signed = $model->crypto()->decrypt($doc['request_enc']);
    $model->lock('document:' . $doc['id'], fn() => $model->advanceNumbering($doc, $signed, collisionResponse($signed)));
    exit;
}
foreach ($db->query('SHOW TABLES')->result_array() as $row) { $db->query('DROP TABLE `' . array_values($row)[0] . '`'); }
require dirname(__DIR__) . '/install.php';
$draft['environment'] = '2'; $draft['ibscbs']['enabled'] = '0'; $draft['recipient']['tax_id'] = '52998224725';
function numberRow(int $id, int $number): array {
    global $draft, $certificate, $model;
    $signed = NfseNacional\XmlSigner::sign((new NfseNacional\DpsBuilder())->build($draft, '1', (string) $number), $certificate);
    return ['id' => $id, 'invoice_id' => $id + 100, 'client_id' => 7, 'environment' => '2', 'status' => 'uncertain', 'draft_json' => json_encode($draft),
        'draft_hash' => hash('sha256', json_encode($draft)), 'invoice_fingerprint' => str_repeat('a', 64), 'dps_id' => NfseNacional\DpsBuilder::identifier($draft['provider'], '1', (string) $number),
        'dps_series' => '1', 'dps_number' => (string) $number, 'request_enc' => $model->crypto()->encrypt($signed), 'service_amount' => '100.00',
        'created_by' => 7, 'created_at' => '2026-11-24 10:00:00', 'updated_at' => '2026-11-24 10:00:00', 'attempts' => 1];
}
$before = $checks; $row = numberRow(1, 7); check($db->insert($model->table('documents'), $row), 'fixture real gravada');
$signed = $model->crypto()->decrypt($row['request_enc']); $response = collisionResponse($signed);
$next = $model->advanceNumbering($row, $signed, $response); $meta = NfseNacional\FiscalStatus::metadata($next);
$archive = json_decode($model->crypto()->decrypt($meta['numbering_history'][0]['archive_enc']), true);
check($next['dps_number'] === '8' && $next['request_enc'] === null && $next['status'] === 'draft', 'reserva atômica do próximo número');
check($archive['signed_xml'] === $signed && $archive['document']['request_enc'] === $row['request_enc'] && $archive['official_xml'] === NfseNacional\ApiClient::decodeXml($response), 'arquivo criptografado preserva DPS, cifra anterior e evidência oficial');
throws(fn() => $model->advanceNumbering($row, $signed, $response), 'reprocessamento da mesma correção é recusado');
$secondSigned = NfseNacional\XmlSigner::sign((new NfseNacional\DpsBuilder())->build($draft, '1', '8'), $certificate);
$db->failOn = 'UPDATE `' . $model->table('documents') . '`';
throws(fn() => $model->advanceNumbering($next, $secondSigned, collisionResponse($secondSigned)), 'falha da atualização provoca rollback');
check($model->document(1)['dps_number'] === '8' && (string) $db->query('SELECT last_number FROM `' . $model->table('sequences') . '`')->row_array()['last_number'] === '8', 'rollback preserva documento e sequência');
foreach ([2 => 100, 3 => 101] as $id => $number) { check($db->insert($model->table('documents'), numberRow($id, $number)), 'fixture concorrente ' . $id); }
$db->query('UPDATE `' . $model->table('sequences') . '` SET last_number=101');
$workers = [];
foreach ([2, 3] as $id) { $workers[] = proc_open([getenv('PHP_BIN') ?: PHP_BINARY, __FILE__, 'worker', (string) $id], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/tmp/nfse-numbering-worker-' . $id . '.log', 'w']], $pipes); }
foreach ($workers as $worker) { check(proc_close($worker) === 0, 'correção concorrente concluiu'); }
$numbers = [$model->document(2)['dps_number'], $model->document(3)['dps_number']]; sort($numbers);
check($numbers === ['102', '103'], 'FOR UPDATE serializa sequência compartilhada sem duplicar números');
echo 'OK: ' . ($checks - $before) . " verificações de numeração em MariaDB real descartável.\n";
