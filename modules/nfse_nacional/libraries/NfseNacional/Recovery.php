<?php
declare(strict_types=1);
namespace NfseNacional;

/** GET-only recovery of persisted DPS requests; never reserves, signs or sends a DPS. */
final class Recovery
{
    private $model;
    private $service;
    public function __construct($model, $service = null) { $this->model = $model; $this->service = $service ?? new Service($model); }
    public function run(): void
    {
        $rows = $this->model->db->where_in('status', ['uncertain', 'processing'])->where('attempts >', 0)
            ->order_by('updated_at', 'asc')->limit(25)->get($this->model->table('documents'))->result_array();
        foreach ($rows as $row) {
            $meta = FiscalStatus::metadata($row);
            if (empty($row['dps_id']) || empty($row['request_enc']) || (int) ($meta['recovery_next_at'] ?? 0) > time()) { continue; }
            if ($row['status'] === 'processing' && strtotime((string) $row['updated_at'] . ' UTC') > time() - 180) { continue; }
            $context = ['kind' => 'recovery', 'scope' => nfse_nacional_scope(), 'invoice_id' => (int) $row['invoice_id'],
                'client_id' => (int) $row['client_id'], 'staff_id' => (int) ($row['created_by'] ?? 0),
                'company_id' => (defined('PME_CONTEXT_READY') && PME_CONTEXT_READY === true) ? (string) $GLOBALS['pme_context']->companyId : 'standalone',
                'organization_id' => (defined('PME_CONTEXT_READY') && PME_CONTEXT_READY === true) ? (string) ($GLOBALS['pme_context']->organizationId ?? '') : ''];
            try {
                AutomationContext::run($context, function () use ($row) {
                    $current = $this->model->document((int) $row['id']);
                    if (!in_array($current['status'], ['uncertain', 'processing'], true)) { return; }
                    try { $this->service->reconcile((int) $row['id']); }
                    finally {
                        $current = $this->model->document((int) $row['id']);
                        if (in_array($current['status'], ['uncertain', 'processing'], true)) {
                            $meta = FiscalStatus::metadata($current);
                            $count = (int) ($meta['recovery_checks'] ?? 0) + 1;
                            $meta['recovery_checks'] = $count;
                            $meta['recovery_next_at'] = time() + min(3600, 60 * (2 ** min($count - 1, 6)));
                            $this->model->updateDocument((int) $row['id'], ['fiscal_meta_json' => \Nfse_nacional_model::json($meta)]);
                        }
                    }
                });
            } catch (\Throwable $error) { /* A later native cron retries GET; other documents continue. */ }
        }
    }
}
