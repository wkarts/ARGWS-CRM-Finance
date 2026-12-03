<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/service_test.php';
use NfseNacional\{ApiClient, ApiException, DpsBuilder, Service, XmlSigner};
$start = $checks;

/** Transaction adapter only; production deletion policy, locks, service and API response parser run unchanged. */
final class DiscardDatabase
{
    public array $tables = [];
    public ?string $failDelete = null;
    private array $conditions = [];
    private array $snapshot = [];
    public function where(string $field, $value): self { $this->conditions[] = [$field, [$value]]; return $this; }
    public function where_in(string $field, array $values): self { $this->conditions[] = [$field, $values]; return $this; }
    public function limit(int $limit): self { return $this; }
    private function matches(array $row): bool {
        foreach ($this->conditions as [$field, $values]) {
            if (!in_array((string) ($row[$field] ?? ''), array_map('strval', $values), true)) { return false; }
        }
        return true;
    }
    public function get(string $table): object {
        $rows = array_values(array_filter($this->tables[$table] ?? [], fn($row) => $this->matches($row))); $this->conditions = [];
        return new class($rows) { public function __construct(private array $rows) {} public function row_array(): array { return $this->rows[0] ?? []; } };
    }
    public function table_exists(string $table): bool { return isset($this->tables[$table]); }
    public function update(string $table, array $changes): bool {
        foreach ($this->tables[$table] as &$row) { if ($this->matches($row)) { $row = array_replace($row, $changes); } }
        unset($row); $this->conditions = []; return true;
    }
    public function delete(string $table): bool {
        if ($this->failDelete === $table) { $this->conditions = []; return false; }
        $this->tables[$table] = array_values(array_filter($this->tables[$table] ?? [], fn($row) => !$this->matches($row)));
        $this->conditions = []; return true;
    }
    public function trans_begin(): bool { $this->snapshot = $this->tables; return true; }
    public function trans_status(): bool { return true; }
    public function trans_commit(): bool { return true; }
    public function trans_rollback(): bool { $this->tables = $this->snapshot; return true; }
}

$base = $draft; $base['environment'] = '2'; $base['ibscbs']['enabled'] = '0';
foreach (['absent', 'rollback', 'found', 'different_note', 'timeout', 'generic_404', 'wrong_environment', 'malformed', 'throttled', 'unavailable'] as $case) {
    $model = new ServiceMemoryModel($base, $pfx, 'only-in-memory');
    (new ReflectionProperty(Nfse_nacional_model::class, 'prefix'))->setValue($model, db_prefix());
    $certificate = (new Service($model))->certificate($base['provider']['tax_id'], '2');
    $model->reserve($model->doc, $base, $model->config);
    $signed = XmlSigner::sign((new DpsBuilder())->build(Nfse_nacional_model::decode($model->doc['draft_json']), '1', '1'), $certificate);
    $model->doc = array_replace($model->doc, ['status' => 'rejected', 'attempts' => 1,
        'request_enc' => $model->crypto()->encrypt($signed),
        'fiscal_meta_json' => json_encode(['transmission_diagnostic' => ['http_status' => 400, 'uncertain' => false,
            'errors' => [['code' => 'E0039', 'message' => 'Município sem habilitação para esta competência']]]])]);
    $db = $model->db = new DiscardDatabase();
    $documents = $model->table('documents'); $jobs = $model->table('automation_jobs'); $eventsTable = $model->table('events');
    $db->tables[$documents] = [$model->doc]; $db->tables[$eventsTable] = [['document_id' => 1]];
    $job = ['scope' => nfse_nacional_scope(), 'invoice_id' => 41, 'client_id' => 7, 'environment' => '2', 'document_id' => 1, 'status' => 'review'];
    $db->tables[$jobs] = [$job, array_replace($job, ['environment' => '1', 'document_id' => 90])];
    $db->tables[$model->table('sequences')] = [['last_number' => 1]];
    $before = $db->tables; $gets = 0; $posts = 0;
    $permissions['transmit'] = true;
    $service = new Service($model, function ($env, $cert) use ($case, $signed, $base, &$gets, &$posts) {
        return new ApiClient($env, $cert, function ($method) use ($case, $signed, $base, $cert, &$gets, &$posts) {
            if ($method !== 'GET') { ++$posts; throw new LogicException('Deletion must never transmit'); }
            ++$gets;
            if ($case === 'timeout') { throw new RuntimeException('synthetic timeout'); }
            if (in_array($case, ['found', 'different_note'], true)) {
                $xml = $signed;
                if ($case === 'different_note') { $other = $base; $other['recipient']['tax_id'] = '11144477735'; $xml = XmlSigner::sign((new DpsBuilder())->build($other, '1', '1'), $cert); }
                return ['status' => 200, 'body' => json_encode(authorizedResponse($xml))];
            }
            $body = ['tipoAmbiente' => $case === 'wrong_environment' ? 1 : 0,
                'erros' => [['codigo' => 'E2404', 'descricao' => 'Não foi gerada uma NFS-e com o identificador de DPS informado']]];
            if ($case === 'generic_404') { return ['status' => 404, 'body' => '<html>not found</html>']; }
            if ($case === 'malformed') { return ['status' => 404, 'body' => '{invalid']; }
            return ['status' => $case === 'throttled' ? 429 : ($case === 'unavailable' ? 503 : 404), 'body' => json_encode($body)];
        });
    });
    assertion(Nfse_nacional_model::canDeleteRejectedDraft($model->doc), $case . ': rejeição definitiva permite solicitar consulta para exclusão');
    expectFailure(fn() => $model->deleteDraft(1), $case . ': modelo não aceita excluir tentativa sem verificação do serviço');
    if ($case === 'rollback') { $db->failDelete = $documents; }
    if ($case === 'absent') {
        assertion($service->deleteUnissued(1) === 7 && !$db->tables[$documents], 'E2404 fiscal confirmado permite excluir documento rejeitado');
        assertion($db->tables[$jobs][0]['status'] === 'cancelled' && $db->tables[$jobs][0]['document_id'] === null
            && $db->tables[$jobs][1] === $before[$jobs][1], 'Exclusão encerra fila do mesmo ambiente, sem afetar outra empresa/ambiente');
        assertion($db->tables[$model->table('sequences')] === $before[$model->table('sequences')]
            && $model->testInvoice->id === 41, 'Exclusão não retrocede a sequência nem remove a fatura');
    } else {
        expectFailure(fn() => $service->deleteUnissued(1), $case . ': recuperação, consulta inconclusiva ou falha de persistência impedem a exclusão');
        if ($case === 'found') {
            assertion($model->doc['status'] === 'authorized' && $db->tables[$documents] === $before[$documents]
                && $db->tables[$eventsTable] === $before[$eventsTable], 'XML oficial correspondente é recuperado em vez de excluído');
        } else { assertion($db->tables === $before, $case . ': documento e filas permanecem preservados'); }
    }
    assertion($gets === 1 && $posts === 0, $case . ': apenas uma consulta, nenhum envio fiscal');
}

foreach ([['status' => 'uncertain'], ['status' => 'processing'], ['status' => 'authorized'], ['status' => 'cancelled'],
    ['access_key' => str_repeat('1', 50)], ['nfse_number' => '99'], ['response_enc' => 'official'],
    ['authorized_at' => '2026-11-01'], ['cancellation_event_enc' => 'event'], ['replacement_of_id' => 90],
    ['fiscal_meta_json' => '{broken'], ['fiscal_meta_json' => '{"transmission_diagnostic":{"http_status":400,"uncertain":true,"errors":[{"code":"E0039"}]}}'],
    ['fiscal_meta_json' => '{"numbering_history":[{"number":1}],"transmission_diagnostic":{"http_status":400,"uncertain":false,"errors":[{"code":"E0039"}]}}']
] as $protected) {
    assertion(!Nfse_nacional_model::canDeleteRejectedDraft(array_replace($model->doc, $protected)), 'Estado/evidência protegida não permite exclusão: ' . json_encode($protected));
}
$permissions['transmit'] = false;
expectFailure(fn() => $service->deleteUnissued(1), 'Sem permissão de consulta fiscal, tentativa rejeitada não é excluída');
assertion($gets === 1 && $posts === 0, 'Permissão negada não consulta nem transmite');
echo 'OK: ' . ($checks - $start) . " verificações de exclusão de DPS rejeitada com API simulada e política real.\n";
