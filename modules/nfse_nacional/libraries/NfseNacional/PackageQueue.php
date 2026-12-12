<?php
declare(strict_types=1);
namespace NfseNacional;

/** Resumable accounting packages. This class never writes fiscal archives or NSU state. */
final class PackageQueue
{
    private string $prefix;
    private string $scope;
    private NationalRepository $repository;
    private MonthlyPackage $package;
    private MonthlyDelivery $delivery;
    public function __construct(private $model, ?MonthlyPackage $package = null, ?MonthlyDelivery $delivery = null)
    {
        $this->prefix = db_prefix(); $this->scope = nfse_nacional_scope();
        $this->repository = new NationalRepository($model);
        $this->package = $package ?? new MonthlyPackage($model);
        $this->delivery = $delivery ?? new MonthlyDelivery($model);
    }
    public static function schema(): array
    {
        return [
            'package_jobs' => "id CHAR(32) NOT NULL, scope CHAR(64) NOT NULL, issuer_tax_id VARCHAR(14) NOT NULL,
                staff_id INT NOT NULL, filters_json TEXT NOT NULL, delegation_hash CHAR(64) NOT NULL DEFAULT '', status VARCHAR(16) NOT NULL,
                national_ceiling BIGINT NOT NULL, local_ceiling BIGINT NOT NULL, cursor_id BIGINT NOT NULL DEFAULT 0,
                document_count INT NOT NULL DEFAULT 0, prepared_count INT NOT NULL DEFAULT 0, part_count INT NOT NULL DEFAULT 0,
                sent_count INT NOT NULL DEFAULT 0, rendered_count INT NOT NULL DEFAULT 0,
                mail_request_id CHAR(32) NOT NULL DEFAULT '', summary_json TEXT NULL,
                delivery_mode VARCHAR(12) NOT NULL DEFAULT 'attachment', retention_days INT NOT NULL DEFAULT 30, recipients_enc LONGTEXT NULL, error_message TEXT NULL,
                created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, expires_at DATETIME NOT NULL,
                PRIMARY KEY(id), KEY owner_jobs(scope,issuer_tax_id,staff_id,created_at), KEY expiry(expires_at)",
            'package_mail_requests' => "id CHAR(32) NOT NULL, job_id CHAR(32) NOT NULL, scope CHAR(64) NOT NULL,
                issuer_tax_id VARCHAR(14) NOT NULL, staff_id INT NOT NULL, recipients_hash CHAR(64) NOT NULL,
                created_at DATETIME NOT NULL, PRIMARY KEY(id), KEY package_requests(job_id)",
            'package_items' => "id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, job_id CHAR(32) NOT NULL, key_hash CHAR(64) NOT NULL,
                payload_enc LONGTEXT NOT NULL, part_number INT NOT NULL DEFAULT 0,
                PRIMARY KEY(id), UNIQUE KEY item_identity(job_id,key_hash), KEY pending_items(job_id,part_number,id)",
            'package_parts' => "id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, job_id CHAR(32) NOT NULL, part_number INT NOT NULL,
                sha256 CHAR(64) NOT NULL, fingerprint CHAR(64) NOT NULL,
                byte_size INT NOT NULL, document_count INT NOT NULL, file_name VARCHAR(191) NOT NULL,
                storage VARCHAR(8) NOT NULL DEFAULT 'db', status VARCHAR(16) NOT NULL DEFAULT 'ready', delivery_id BIGINT NULL,
                PRIMARY KEY(id), UNIQUE KEY part_identity(job_id,part_number)",
            'package_renders' => "id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, job_id CHAR(32) NOT NULL, item_id BIGINT UNSIGNED NOT NULL,
                chunk_number INT NOT NULL, payload_enc MEDIUMTEXT NOT NULL,
                PRIMARY KEY(id), UNIQUE KEY render_identity(job_id,item_id,chunk_number)",
            'package_chunks' => "id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, job_id CHAR(32) NOT NULL, part_number INT NOT NULL,
                chunk_number INT NOT NULL, payload_enc MEDIUMTEXT NOT NULL,
                PRIMARY KEY(id), UNIQUE KEY chunk_identity(job_id,part_number,chunk_number)"
        ];
    }
    public function start(array $filters, bool $fresh = false): array
    {
        $this->assertAccess(); $issuer = $this->repository->contextTaxId(); $filters = MonthlyPackage::filters($filters);
        if ($filters['report_type'] === '') { $filters['report_type'] = ClosingReportGroups::type($this->model->settings()['closing_report'] ?? 'synthetic'); }
        $settings = $this->model->settings(); $mode = PackageLinks::mode($settings); $days = PackageLinks::days($settings['package_link_days'] ?? '30');
        $encoded = json_encode($filters, JSON_THROW_ON_ERROR); $delegation = '';
        if ((AutomationContext::current()['kind'] ?? '') === 'monthly_accounting') {
            $settings = $this->model->settings();
            if (($settings['monthly_closing']['enabled'] ?? '0') !== '1') { throw new \RuntimeException('Fechamento automático desativado.'); }
            $delegation = MonthlySchedule::identity($settings['monthly_closing'], $settings['accounting_recipients'], $settings['closing_report'] ?? 'synthetic');
        }
        return $this->model->lock('package-start:' . $issuer . ':' . $this->staff(), function () use ($filters, $issuer, $encoded, $delegation, $fresh, $mode, $days) {
            // A lost POST response resumes the same preparation instead of starting it again.
            $prior = $this->rows($this->owned()->where('filters_json', $encoded)->where('delegation_hash', $delegation)->where('delivery_mode', $mode)->where_in('status', ['national', 'local', 'building', 'ready', 'sending', 'sent', 'blocked'])
                ->where('expires_at >', gmdate('Y-m-d H:i:s'))->order_by('created_at', 'desc')->limit(1)->get($this->table('jobs')));
            // A completed package is a retained snapshot. New notes in any month
            // do not silently invalidate or regenerate files already prepared.
            if ($prior && !$fresh) { return $this->progress($prior[0]['id']); }
            $nationalCeiling = $this->repository->packageCeiling($filters['environment']);
            $rows = $this->rows($this->model->db->select('id')->where('environment', $filters['environment'])->order_by('id', 'desc')->limit(1)->get($this->model->table('documents')));
            $now = gmdate('Y-m-d H:i:s'); $id = bin2hex(random_bytes(16));
            $row = ['id' => $id, 'scope' => $this->scope, 'issuer_tax_id' => $issuer, 'staff_id' => $this->staff(), 'filters_json' => $encoded,
                'delegation_hash' => $delegation, 'status' => 'national', 'national_ceiling' => $nationalCeiling, 'local_ceiling' => (int) ($rows[0]['id'] ?? 0),
                'cursor_id' => 0, 'document_count' => 0, 'prepared_count' => 0, 'part_count' => 0, 'sent_count' => 0,
                'delivery_mode' => $mode, 'retention_days' => $days, 'rendered_count' => 0, 'mail_request_id'=>'', 'summary_json'=>null,
                'recipients_enc' => null, 'error_message' => null, 'created_at' => $now, 'updated_at' => $now, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 7 * 86400)];
            $this->must($this->model->db->insert($this->table('jobs'), $row));
            return $this->progress($id);
        });
    }
    public function progress(string $id): array
    {
        $job = $this->job($id);
        $parts = $this->rows($this->model->db->select('part_number,byte_size,document_count,status,delivery_id')->where('job_id', $id)->order_by('part_number', 'asc')->get($this->table('parts')));
        $rendered = $this->isLink($job) ? (int) ($job['rendered_count'] ?? 0) : $this->model->db->where('job_id', $id)->where('chunk_number', 1)->count_all_results($this->table('renders'));
        if ($rendered === false) { throw new \RuntimeException('Não foi possível consultar os arquivos preparados.'); }
        $summary = null;
        if (in_array($job['status'], ['building', 'ready', 'sending', 'sent', 'blocked'], true) || ($job['status'] === 'failed' && $parts)) {
            $summary = $this->jobSummary($job);
            unset($summary['saved_package']);
        }
        return ['id' => $id, 'delivery_mode' => $job['delivery_mode'] ?? 'attachment', 'retention_days' => (int) ($job['retention_days'] ?? 30), 'status' => $job['status'], 'rendered' => (int) $rendered, 'filters' => json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR),
            'documents' => (int) $job['document_count'], 'prepared' => (int) $job['prepared_count'], 'sent' => (int) $job['sent_count'],
            'email_requested' => !empty($job['recipients_enc']), 'mail_request_id'=>$job['mail_request_id'] ?? '',
            'error' => $job['error_message'], 'expires_at' => $job['expires_at'], 'parts' => $parts,
            'summary' => $summary];
    }
    public function recent(array $filters): array
    {
        $filters = MonthlyPackage::filters($filters);
        // settings() queries the same CI connection. Resolve it before owned()
        // starts a SELECT, otherwise the package filters leak into settingsRow().
        $settings = $this->model->settings();
        $mode = PackageLinks::mode($settings);
        if ($filters['report_type'] === '') { $filters['report_type'] = ClosingReportGroups::type($settings['closing_report'] ?? 'synthetic'); }
        $rows = $this->rows($this->owned()->where('filters_json', json_encode($filters, JSON_THROW_ON_ERROR))
            ->where('delegation_hash', '')->where('delivery_mode', $mode)
            ->where('expires_at >', gmdate('Y-m-d H:i:s'))->order_by('created_at', 'desc')->limit(1)->get($this->table('jobs')));
        return array_map(static fn($row) => ['id'=>$row['id'], 'status'=>$row['status']], $rows);
    }
    /** Read the retained composition, without scanning/re-rendering current fiscal archives. */
    public function summary(string $id): ?array
    {
        $job = $this->job($id);
        if (!in_array($job['status'], ['ready','sending','sent','blocked'], true)) { return null; }
        return $this->jobSummary($job);
    }
    private function jobSummary(array $job): array
    {
        return !empty($job['summary_json']) ? json_decode($job['summary_json'], true, 16, JSON_THROW_ON_ERROR) : $this->snapshotSummary($job);
    }
    private function snapshotSummary(array $job): array
    {
        $summary = ['total'=>0, 'issued'=>0, 'received'=>0, 'cancelled'=>0, 'local'=>0, 'national'=>0, 'saved_package'=>true];
        $after = '';
        do {
            $query = $this->model->db->where('job_id', $job['id']);
            if ($after !== '') { $query->where('key_hash >', $after); }
            $rows = $this->rows($query->order_by('key_hash', 'asc')->limit(200)->get($this->table('items')));
            foreach ($rows as $row) {
                $doc = $this->decode($row['payload_enc']); $after = $row['key_hash']; ++$summary['total'];
                if (in_array($doc['direction'], ['issued','both'], true)) { ++$summary['issued']; }
                if (in_array($doc['direction'], ['received','both'], true)) { ++$summary['received']; }
                if ($doc['status'] === 'cancelled') { ++$summary['cancelled']; }
                ++$summary[$doc['source']];
            }
        } while (count($rows) === 200);
        if ($summary['total'] !== (int) $job['document_count']) { throw new \RuntimeException('A composição salva do pacote está incompleta.'); }
        return $summary;
    }
    /** One user action authorizes preparation and delivery; no API/ADN call is involved. */
    public function enqueueSend(array $filters, array $recipientIds, string $requestId = '', string $jobId = ''): array
    {
        $this->assertSend(); $recipients = $this->delivery->recipients($recipientIds); Mailer::assertReady();
        if ($requestId !== '') {
            if (!preg_match('/^[a-f0-9]{32}$/D', $requestId)) { throw new \InvalidArgumentException('Solicitação de envio inválida.'); }
            if ($jobId === '') { $jobId = $this->start($filters)['id']; }
            $job = $this->job($jobId); $normalized = MonthlyPackage::filters($filters);
            if ($normalized['report_type'] === '') { $normalized['report_type'] = ClosingReportGroups::type($this->model->settings()['closing_report'] ?? 'synthetic'); }
            if (json_decode($job['filters_json'], true) !== $normalized) { throw new \RuntimeException('O pacote selecionado pertence a outros filtros. Reabra a competência.'); }
            return $this->requestSend($jobId, $recipientIds, $requestId);
        }
        $progress = $this->start($filters); $job = $this->job($progress['id']);
        // Compatibility with older callers: changing recipients reuses the retained artifacts.
        if (!empty($job['recipients_enc']) && $this->decode($job['recipients_enc']) !== $recipients) {
            return $this->requestSend($progress['id'], $recipientIds, bin2hex(random_bytes(16)));
        }
        return $this->send($progress['id'], $recipientIds);
    }
    /** Explicit send/resend intent. Replaying the same POST never repeats SMTP or rebuilds files. */
    private function requestSend(string $id, array $recipientIds, string $requestId): array
    {
        return $this->model->lock('package:' . $id, function () use ($id, $recipientIds, $requestId) {
            $job = $this->job($id); $recipients = $this->delivery->recipients($recipientIds);
            $hash = hash('sha256', json_encode($recipients, JSON_THROW_ON_ERROR));
            $prior = $this->rows($this->model->db->where('id', $requestId)->get($this->table('mail_requests')));
            if ($prior) {
                $r = $prior[0];
                if ($r['job_id'] !== $id || $r['scope'] !== $this->scope || $r['issuer_tax_id'] !== $job['issuer_tax_id']
                    || (int) $r['staff_id'] !== $this->staff() || !hash_equals($r['recipients_hash'], $hash)) { throw new \RuntimeException('A solicitação de envio já está vinculada a outra seleção.', 409); }
                return $this->progress($id);
            }
            if (!in_array($job['status'], ['national','local','building','ready','sent'], true)
                || (!empty($job['recipients_enc']) && $job['status'] !== 'sent')) {
                throw new \RuntimeException('Já existe um envio em andamento ou sem confirmação. Aguarde e consulte o histórico.', 409);
            }
            if (($job['delegation_hash'] ?? '') !== '') { throw new \RuntimeException('Este envio pertence ao fechamento automático. Aguarde a conclusão.', 409); }
            $this->transaction(function () use (&$job, $id, $requestId, $recipients, $hash) {
                $this->must($this->model->db->insert($this->table('mail_requests'), ['id'=>$requestId, 'job_id'=>$id,
                    'scope'=>$this->scope, 'issuer_tax_id'=>$job['issuer_tax_id'], 'staff_id'=>$this->staff(), 'recipients_hash'=>$hash, 'created_at'=>gmdate('Y-m-d H:i:s')]));
                $this->write($job, ['mail_request_id'=>$requestId, 'recipients_enc'=>$this->encode($recipients), 'sent_count'=>0,
                    'status'=>in_array($job['status'], ['ready','sent'], true) && (int) $job['document_count'] > 0 ? 'sending' : $job['status'], 'error_message'=>null]);
            }, $job);
            return $this->progress($id);
        });
    }
    /** Short local collection/rendering slices, or one bounded ZIP/SMTP operation. */
    public function process(string $id): array
    {
        $this->job($id);
        return $this->model->lock('package:' . $id, function () use ($id) {
            $job = $this->job($id); $started = microtime(true);
            try {
                if (($job['delegation_hash'] ?? '') !== '') {
                    $settings = $this->model->settings(); $schedule = $settings['monthly_closing'] ?? [];
                    $actor = $this->rows($this->model->db->where('staffid', (int) $job['staff_id'])->where('active', 1)->get(db_prefix() . 'staff'));
                    if (!$actor || empty($actor[0]['admin']) || ($schedule['enabled'] ?? '0') !== '1' || (int) ($schedule['staff_id'] ?? 0) !== (int) $job['staff_id']
                        || !hash_equals($job['delegation_hash'], MonthlySchedule::identity($schedule, $settings['accounting_recipients'], $settings['closing_report'] ?? 'synthetic'))) {
                        throw new \RuntimeException('O agendamento ou os destinatários mudaram. Nenhuma nova parte foi enviada.');
                    }
                }
                do {
                    if (in_array($job['status'], ['national', 'local'], true)) { $this->collectPage($job); }
                    elseif ($job['status'] === 'building') { $this->buildPart($job); if (!$this->isLink($job)) { break; } }
                    elseif ($job['status'] === 'sending') { if ($this->isLink($job)) { $this->sendLinks($job); } else { $this->sendPart($job); } break; }
                    else { break; }
                } while (microtime(true) - $started < ($this->isLink($job) ? 10 : 3));
                if ($job['status'] === 'ready' && !empty($job['recipients_enc']) && (int) $job['document_count'] > 0) {
                    $this->assertSend(); $this->write($job, ['status' => 'sending']);
                }
            } catch (\Throwable $error) {
                // The transaction is rolled back before this update. Ready parts remain downloadable.
                $this->write($job, ['error_message' => $error->getMessage(), 'status' => $job['status'] === 'sending' ? 'blocked' : 'failed']);
                try { OperationalLog::current()->record('error', 'accounting.package', 'Processamento do pacote interrompido.', ['exception_class' => get_class($error), 'document_count' => (int) $job['document_count']]); } catch (\Throwable $ignored) {}
            }
            return $this->progress($id);
        });
    }
    public function send(string $id, array $recipientIds): array
    {
        $this->assertSend();
        return $this->model->lock('package:' . $id, function () use ($id, $recipientIds) {
            $job = $this->job($id);
            if (!in_array($job['status'], ['national', 'local', 'building', 'ready', 'sending', 'sent'], true)) { throw new \RuntimeException('Este pacote está interrompido. Confira o diagnóstico antes de enviar.'); }
            $recipients = $this->delivery->recipients($recipientIds); Mailer::assertReady();
            if ($job['recipients_enc']) {
                if ($this->decode($job['recipients_enc']) !== $recipients) { throw new \RuntimeException('Este envio já possui destinatários definidos.'); }
            } else { $this->write($job, ['recipients_enc' => $this->encode($recipients), 'status' => $job['status'] === 'ready' && (int) $job['document_count'] > 0 ? 'sending' : $job['status']]); }
            return $this->progress($id);
        });
    }
    public function download(string $id, int $number): array
    {
        $this->assertAccess();
        if (!nfse_nacional_can('report_export')) { throw new \RuntimeException('Sem permissão para baixar arquivos.', 403); }
        $job = $this->job($id);
        if (!in_array($job['status'], ['building', 'ready', 'sending', 'sent', 'blocked', 'failed'], true)) { throw new \RuntimeException('Aguarde a conferência completa do pacote.'); }
        $part = $this->part($id, $number);
        $this->package->verifySnapshot($this->partDocuments($id, $number));
        return $this->partPayload($job, $part);
    }
    /** One download for the entire selection; e-mail parts remain an internal delivery detail. */
    public function downloadComplete(string $id, bool $reportOnly = false): array
    {
        $this->assertAccess();
        if (!nfse_nacional_can('report_export')) { throw new \RuntimeException('Sem permissão para baixar arquivos.', 403); }
        return $this->model->lock('package:' . $id, function () use ($id, $reportOnly) {
            $job = $this->job($id);
            $allowed = ['ready', 'sending', 'sent', 'blocked'];
            if ($reportOnly) { $allowed[] = 'building'; }
            if (!in_array($job['status'], $allowed, true)) { throw new \RuntimeException('Aguarde a conferência completa da seleção.'); }
            if (!$reportOnly && (int) $job['prepared_count'] !== (int) $job['document_count']) { throw new \RuntimeException('Aguarde a preparação completa do pacote.'); }
            $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
            if ($reportOnly && $job['status'] !== 'building') {
                if ((int) $job['part_count'] === 1) { return $this->savedReport($id, 1); }
                if ($this->isLink($job)) {
                    $name = 'Fechamento_NFSe_' . $filters['month'] . '.pdf';
                    $files = new PackageFiles($this->model, $id);
                    return ['bytes' => $files->consolidatedReport($this->linkParts($job), $name), 'filename' => $name];
                }
            }
            $documents = $this->snapshotDocuments($job);
            if ($reportOnly) { return $this->package->closingSnapshot($filters, $documents); }
            if ($this->isLink($job)) {
                $this->package->verifySnapshot($documents);
                return (new PackageFiles($this->model, $id))->completeDownload($this->linkParts($job));
            }
            return $this->package->buildSnapshot($filters, $documents, fn($doc) => $this->renderPayload($id, $doc), true);
        });
    }

    private function snapshotDocuments(array $job): array
    {
        $id = $job['id'];
        $documents = []; $after = '';
        do {
            $query = $this->model->db->where('job_id', $id);
            if ($after !== '') { $query->where('key_hash >', $after); }
            $rows = $this->rows($query->order_by('key_hash', 'asc')->limit(100)->get($this->table('items')));
            foreach ($rows as $row) { $after = $row['key_hash']; $documents[] = $this->decode($row['payload_enc']); }
        } while (count($rows) === 100);
        if (!$documents || count($documents) !== (int) $job['document_count']) { throw new \RuntimeException('A seleção do pacote está incompleta. Confira novamente os documentos.'); }
        return $documents;
    }

    private function linkParts(array $job): array
    {
        $parts = $this->rows($this->model->db->where('job_id', $job['id'])->order_by('part_number', 'asc')->get($this->table('parts')));
        if (!$parts || count($parts) !== (int) $job['part_count'] || array_sum(array_column($parts, 'document_count')) !== (int) $job['document_count']) {
            throw new \RuntimeException('O pacote está incompleto.');
        }
        return $parts;
    }

    /** Download the exact report already included in a validated, completed ZIP part. */
    public function closing(string $id, int $number): array
    {
        $payload = $this->download($id, $number);
        $job = $this->job($id);
        $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
        $name = 'Fechamento_NFSe_' . $filters['month'] . '.pdf';
        $path = tempnam(sys_get_temp_dir(), 'nfse_report_');
        if ($path === false) { throw new \RuntimeException('Não foi possível abrir o relatório preparado.'); }
        $zip = new \ZipArchive(); $opened = false;
        try {
            if (!chmod($path, 0600) || file_put_contents($path, $payload['bytes']) !== strlen($payload['bytes'])) {
                throw new \RuntimeException('Não foi possível ler o relatório preparado.');
            }
            $opened = $zip->open($path) === true;
            $stat = $opened ? $zip->statName($name) : false;
            if (!$stat || $stat['size'] > 16777216) { throw new \RuntimeException('Relatório do pacote indisponível.'); }
            $bytes = $zip->getFromName($name);
            if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) { throw new \RuntimeException('Relatório do pacote inválido.'); }
            return ['bytes' => $bytes, 'filename' => substr($payload['filename'], 0, -4) . '_Fechamento.pdf'];
        } finally {
            if ($opened) { $zip->close(); }
            unlink($path);
        }
    }

    /** Native cron may resume only jobs initiated by a still-authorized staff member. */
    public function cron(): void
    {
        if ($this->scope !== nfse_nacional_scope() || $this->prefix !== db_prefix()) { return; }
        $this->cleanupExpired();
        $settings = $this->model->settings(); $issuer = Config::taxId($settings['provider']['tax_id'] ?? '');
        if (!Validator::taxId($issuer) || $this->scope !== nfse_nacional_scope() || $this->prefix !== db_prefix()) { return; }
        $jobs = $this->rows($this->model->db->where('scope', $this->scope)->where('issuer_tax_id', $issuer)
            ->where_in('status', ['national', 'local', 'building', 'sending'])->where('expires_at >', gmdate('Y-m-d H:i:s'))
            ->order_by('updated_at', 'asc')->limit(1)->get($this->table('jobs')));
        foreach ($jobs as $job) {
            $actor = $this->rows($this->model->db->where('staffid', (int) $job['staff_id'])->where('active', 1)->get(db_prefix() . 'staff'));
            if (!$actor) { continue; }
            if (empty($actor[0]['admin'])) {
                $grants = $this->rows($this->model->db->where('staff_id', (int) $job['staff_id'])->where('feature', 'nfse_nacional')->get(db_prefix() . 'staffpermissions'));
                $required = ['view', 'report_package'];
                if (!empty($job['recipients_enc'])) { $required[] = 'accounting_send'; }
                if (array_diff($required, array_column($grants, 'capability'))) { continue; }
            }
            $context = ['kind' => 'monthly_accounting', 'scope' => $this->scope, 'staff_id' => (int) $job['staff_id'], 'invoice_id' => 0, 'client_id' => 0,
                'company_id' => (defined('PME_CONTEXT_READY') && PME_CONTEXT_READY === true) ? (string) $GLOBALS['pme_context']->companyId : 'standalone',
                'organization_id' => (defined('PME_CONTEXT_READY') && PME_CONTEXT_READY === true) ? (string) ($GLOBALS['pme_context']->organizationId ?? '') : ''];
            AutomationContext::run($context, function () use ($job): void {
                $started = microtime(true); $linked = $this->isLink($job); $oldTimeout = (int) ini_get('max_execution_time');
                try {
                    // A cron worker continues consecutive local slices instead of waiting another
                    // whole cron interval after just a few PDFs. Web requests remain short.
                    for ($pass = 0; $pass < ($linked ? 200 : 6); ++$pass) {
                        if ($linked && function_exists('set_time_limit')) { @set_time_limit(max(30, $oldTimeout)); }
                        $progress = $this->process($job['id']);
                        if (!in_array($progress['status'], ['national', 'local', 'building', 'sending'], true) || microtime(true) - $started >= ($linked ? 180 : 15)) { break; }
                    }
                } finally { if ($linked && function_exists('set_time_limit')) { @set_time_limit($oldTimeout); } }
            });
        }
    }

    private function cleanupExpired(): void
    {
        // Remove only expired temporary preparations. Fiscal archives and mail history are untouched.
        $expired = $this->rows($this->model->db->where('scope', $this->scope)
            ->where('expires_at <=', gmdate('Y-m-d H:i:s'))->limit(3)->get($this->table('jobs')));
        foreach ($expired as $job) {
            try {
            $this->model->lock('package:' . $job['id'], function () use ($job) {
                if ($this->isLink($job)) { (new PackageFiles($this->model, $job['id']))->remove(); }
                $this->transaction(function () use ($job) {
                    if ($this->isLink($job)) { $this->must($this->model->db->where('job_id', $job['id'])->where('scope', $this->scope)->delete($this->table('links'))); }
                    foreach (['items', 'parts', 'chunks', 'renders', 'mail_requests'] as $suffix) { $this->must($this->model->db->where('job_id', $job['id'])->delete($this->table($suffix))); }
                    $this->must($this->model->db->where('id', $job['id'])->where('scope', $this->scope)->where('issuer_tax_id', $job['issuer_tax_id'])->delete($this->table('jobs')));
                }, $job);
            });
            } catch (\Throwable $error) {
                // A current download or a temporary disk/DB failure must not stop other jobs.
                if (function_exists('log_message')) { log_message('error', 'NFS-e: limpeza de pacote temporário pendente; será repetida pelo cron.'); }
            }
        }
    }

    private function collectPage(array &$job): void
    {
        $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
        $source = $job['status']; $pageSize = $this->isLink($job) ? 50 : 10;
        if ($source === 'national') { $rows = $this->repository->packagePage($filters, (int) $job['cursor_id'], (int) $job['national_ceiling'], $pageSize); }
        else {
            $rows = $this->rows($this->model->db->select('id,draft_json')->where('environment', $filters['environment'])->where_in('status', ['authorized', 'cancelled'])
                ->where('id >', (int) $job['cursor_id'])->where('id <=', (int) $job['local_ceiling'])->order_by('id', 'asc')->limit($pageSize)->get($this->model->table('documents')));
        }
        $entries = []; $cursor = (int) $job['cursor_id'];
        foreach ($rows as $row) {
            $cursor = (int) $row['id'];
            if ($source === 'local') {
                $draft = json_decode((string) ($row['draft_json'] ?? ''), true); $competence = $draft['competence'] ?? '';
                if (is_string($competence) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $competence) && substr($competence, 0, 7) !== $filters['month']) { continue; }
            }
            if ($source === 'national') { $row = $this->repository->document($cursor); }
            else {
                $full = $this->rows($this->model->db->where('id', $cursor)->where('environment', $filters['environment'])
                    ->where_in('status', ['authorized', 'cancelled'])->get($this->model->table('documents')));
                if (!$full) { throw new \RuntimeException('Uma nota mudou durante a conferência. Prepare novamente o pacote.'); }
                $row = $full[0]; unset($full);
            }
            $entry = $this->package->snapshot($row, $source, $filters);
            if ($entry !== null) { $entries[] = $entry; }
            unset($row);
        }
        $this->transaction(function () use (&$job, $entries, $rows, $cursor, $source, $pageSize) {
            $added = 0;
            foreach ($entries as $entry) {
                $key = hash('sha256', $entry['access_key']);
                $existing = $this->rows($this->model->db->where('job_id', $job['id'])->where('key_hash', $key)->get($this->table('items')));
                if ($existing) {
                    $previous = $this->decode($existing[0]['payload_enc']);
                    if ($entry['status'] === 'cancelled' && $previous['status'] !== 'cancelled') {
                        foreach (['status', 'event_source', 'event_record_id', 'event_bytes', 'event_hash', 'fiscal_status'] as $field) { $previous[$field] = $entry[$field]; }
                        $this->must($this->model->db->where('id', $existing[0]['id'])->where('job_id', $job['id'])->update($this->table('items'), ['payload_enc' => $this->encode($previous)]));
                    }
                } else {
                    $this->must($this->model->db->insert($this->table('items'), ['job_id' => $job['id'], 'key_hash' => $key, 'payload_enc' => $this->encode($entry), 'part_number' => 0])); ++$added;
                }
            }
            $changes = ['cursor_id' => $cursor, 'document_count' => (int) $job['document_count'] + $added];
            if (count($rows) < $pageSize) { $changes['status'] = $source === 'national' ? 'local' : 'building'; $changes['cursor_id'] = 0; }
            $this->write($job, $changes);
        }, $job);
    }
    private function buildPart(array &$job): void
    {
        $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
        $rows = $this->pendingRows($job['id']); $linked = $this->isLink($job);
        $files = $linked ? new PackageFiles($this->model, $job['id']) : null;
        $partLimit = $linked ? 33554432 : 16777216;
        $documents = []; $chosen = []; $bytes = 0; $renderStarted = microtime(true); $rendered = 0;
        foreach ($rows as $row) {
            $doc = $this->decode($row['payload_enc']);
            if ($documents && $bytes + $doc['xml_bytes'] + $doc['event_bytes'] + ($doc['pdf_bytes'] ?? 0) > $partLimit) { break; }
            if ($filters['format'] !== 'xml' && empty($doc['pdf_hash'])) {
                // Never render dozens of PDFs in a single web request, nor re-render
                // them each time a part must be reduced to fit its compressed limit.
                if ($rendered >= ($linked ? 80 : 20) || ($rendered > 0 && microtime(true) - $renderStarted >= ($linked ? 6 : 3))) { return; }
                $pdf = $this->package->renderSnapshotPdf($doc);
                if (strlen($pdf) > 5242880) { throw new \RuntimeException('Um DANFSe ultrapassa 5 MB. Selecione somente XML ou baixe essa nota individualmente.'); }
                $doc['pdf_hash'] = hash('sha256', $pdf); $doc['pdf_bytes'] = strlen($pdf); $doc['pdf_item_id'] = (int) $row['id'];
                if ($files) { $files->put('pdf-' . $row['id'], $pdf); }
                $this->transaction(function () use (&$job, $row, $doc, $pdf, $files) {
                    if (!$files) {
                    $this->must($this->model->db->where('job_id', $job['id'])->where('item_id', (int) $row['id'])->delete($this->table('renders')));
                    for ($offset = 0, $chunk = 1; $offset < strlen($pdf); $offset += 524288, ++$chunk) {
                        $this->must($this->model->db->insert($this->table('renders'), ['job_id' => $job['id'], 'item_id' => (int) $row['id'], 'chunk_number' => $chunk,
                            'payload_enc' => $this->model->crypto()->encrypt(substr($pdf, $offset, 524288))]));
                    }
                    }
                    $this->must($this->model->db->where('id', $row['id'])->where('job_id', $job['id'])->update($this->table('items'), ['payload_enc' => $this->encode($doc)]));
                    $this->write($job, $files ? ['rendered_count'=>(int) ($job['rendered_count'] ?? 0) + 1] : []);
                }, $job);
                unset($pdf); ++$rendered;
            }
            $docBytes = $doc['xml_bytes'] + $doc['event_bytes'] + ($doc['pdf_bytes'] ?? 0);
            if ($documents && $bytes + $docBytes > $partLimit) { break; }
            $documents[] = $doc; $chosen[] = (int) $row['id']; $bytes += $docBytes;
        }
        if (!$documents) {
            $this->write($job, ['status'=>'ready', 'summary_json'=>json_encode($this->snapshotSummary($job), JSON_THROW_ON_ERROR),
                'expires_at'=>gmdate('Y-m-d H:i:s', time() + (int) ($job['retention_days'] ?? 30) * 86400)]);
            return;
        }
        // Reduce a part by actual bytes, never by an arbitrary document count.
        while (true) {
            try { $package = $this->package->buildSnapshot($filters, $documents, fn($doc) => $files ? $this->filePdf($files, $doc) : $this->renderPayload($job['id'], $doc), compression: $linked ? 1 : 6, indexed: $linked); }
            catch (\RuntimeException $error) {
                if (!str_contains($error->getMessage(), '100 MB') || count($documents) === 1) { throw $error; }
                $package = null;
            }
            if ($package && ($linked || strlen($package['bytes']) <= 5242880)) { break; }
            if (count($documents) <= 1) { throw new \RuntimeException('Uma nota isolada ultrapassa 5 MB compactados. Prepare somente XML ou baixe o documento individualmente. Nenhuma nota foi descartada.'); }
            $size = $package ? max(1, min(count($documents) - 1, (int) floor(count($documents) * 5242880 / strlen($package['bytes']) * 0.95))) : max(1, intdiv(count($documents), 2)); $documents = array_slice($documents, 0, $size); $chosen = array_slice($chosen, 0, $size);
        }
        $number = (int) $job['part_count'] + 1;
        if ($files) {
            $files->put('part-' . $number, $package['bytes']);
            $last = (int) $job['prepared_count'] + count($chosen) === (int) $job['document_count'];
            if (!$last || $number > 1) {
                $files->put('index-' . $number, json_encode($package['index'] + ['sha256' => $package['sha256']], JSON_THROW_ON_ERROR));
                if ($last) {
                    $this->package->prepareConsolidated($files, $filters, $this->snapshotDocuments($job), $number);
                }
            }
        }
        $this->transaction(function () use (&$job, $number, $package, $chosen, $files) {
            $this->must($this->model->db->insert($this->table('parts'), ['job_id' => $job['id'], 'part_number' => $number,
                'sha256' => $package['sha256'],
                'fingerprint' => $package['report']['fingerprint'], 'byte_size' => strlen($package['bytes']), 'document_count' => $package['count'],
                'file_name' => $package['filename'], 'storage' => $files ? 'file' : 'db', 'status' => 'ready', 'delivery_id' => null]));
            // Keep individual SQL packets below 1 MB even with authenticated encryption/base64.
            if (!$files) {
            for ($offset = 0, $chunk = 1, $length = strlen($package['bytes']); $offset < $length; $offset += 524288, ++$chunk) {
                $this->must($this->model->db->insert($this->table('chunks'), ['job_id' => $job['id'], 'part_number' => $number,
                    'chunk_number' => $chunk, 'payload_enc' => $this->model->crypto()->encrypt(substr($package['bytes'], $offset, 524288))]));
            }
            }
            $this->must($this->model->db->where('job_id', $job['id'])->where_in('id', $chosen)->where('part_number', 0)->update($this->table('items'), ['part_number' => $number]));
            $prepared = (int) $job['prepared_count'] + count($chosen);
            $complete = $prepared === (int) $job['document_count'];
            $changes = ['part_count'=>$number, 'prepared_count'=>$prepared, 'status'=>$complete ? 'ready' : 'building'];
            if ($complete) {
                $changes['summary_json'] = json_encode($this->snapshotSummary($job), JSON_THROW_ON_ERROR);
                $changes['expires_at'] = gmdate('Y-m-d H:i:s', time() + (int) ($job['retention_days'] ?? 30) * 86400);
            }
            $this->write($job, $changes);
        }, $job);
        if ($files && $filters['format'] !== 'xml') {
            // The committed ZIP is now authoritative for this preparation. A failed cache
            // cleanup is harmless and is retried by expiration; never undo the checkpoint.
            foreach ($chosen as $itemId) { try { $files->discard('pdf-' . $itemId); } catch (\Throwable $ignored) {} }
        }
    }
    /** Query pages bound database memory; they do not impose a per-ZIP count limit. */
    private function pendingRows(string $id): \Generator
    {
        $after = '';
        do {
            $query = $this->model->db->where('job_id', $id)->where('part_number', 0);
            if ($after !== '') { $query->where('key_hash >', $after); }
            $rows = $this->rows($query->order_by('key_hash', 'asc')->limit(100)->get($this->table('items')));
            foreach ($rows as $row) { $after = $row['key_hash']; yield $row; }
        } while (count($rows) === 100);
    }

    private function renderPayload(string $id, array $doc): string
    {
        $rows = $this->rows($this->model->db->where('job_id', $id)->where('item_id', $doc['pdf_item_id'])
            ->order_by('chunk_number', 'asc')->limit(11)->get($this->table('renders')));
        $bytes = ''; $expected = 1;
        foreach ($rows as $row) {
            if ((int) $row['chunk_number'] !== $expected++ || $expected > 11) { throw new \RuntimeException('O DANFSe temporário está incompleto.'); }
            $bytes .= $this->model->crypto()->decrypt($row['payload_enc']);
            if (strlen($bytes) > 5242880) { throw new \RuntimeException('Tamanho do DANFSe temporário inválido.'); }
        }
        if (strlen($bytes) !== $doc['pdf_bytes'] || !hash_equals($doc['pdf_hash'], hash('sha256', $bytes))) { throw new \RuntimeException('A integridade do DANFSe temporário não foi confirmada.'); }
        return $bytes;
    }

    private function sendPart(array &$job): void
    {
        $this->assertSend(); $recipients = $this->decode($job['recipients_enc']); $ids = array_column($recipients, 'id');
        if ($this->delivery->recipients($ids) !== $recipients) { throw new \RuntimeException('Os destinatários mudaram. O envio foi interrompido.'); }
        $number = (int) $job['sent_count'] + 1;
        if ($number > (int) $job['part_count']) { $this->write($job, ['status' => 'sent']); return; }
        $part = $this->part($job['id'], $number); $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
        // Recover an accepted SMTP delivery even if a worker died before updating the job.
        $fingerprint = $this->mailFingerprint($job, $part['fingerprint']);
        $result = $this->delivery->resultFor($filters, $fingerprint, $ids);
        if ($result && $result['status'] !== 'sent') { throw new \RuntimeException('A parte ' . $number . ' possui tentativa SMTP sem confirmação. As partes já aceitas não serão reenviadas. Confira o histórico SMTP.'); }
        if (!$result) {
            $documents = $this->partDocuments($job['id'], $number); $payload = $this->partPayload($job, $part);
            $result = $this->delivery->deliverPrepared($filters, $fingerprint, $ids, $payload, fn() => $this->package->verifySnapshot($documents));
        }
        $this->transaction(function () use (&$job, $number, $result) {
            $this->must($this->model->db->where('job_id', $job['id'])->where('part_number', $number)->update($this->table('parts'), ['status' => 'sent', 'delivery_id' => $result['id']]));
            $this->write($job, ['sent_count' => $number, 'status' => $number === (int) $job['part_count'] ? 'sent' : 'sending']);
        }, $job);
    }
    private function partDocuments(string $id, int $number): array
    {
        $rows = $this->rows($this->model->db->where('job_id', $id)->where('part_number', $number)->order_by('key_hash', 'asc')->get($this->table('items')));
        if (!$rows) { throw new \RuntimeException('A composição da parte está indisponível.'); }
        return array_map(fn($row) => $this->decode($row['payload_enc']), $rows);
    }
    private function part(string $id, int $number): array
    {
        $rows = $this->rows($this->model->db->where('job_id', $id)->where('part_number', $number)->get($this->table('parts')));
        if (!$rows) { throw new \RuntimeException('Parte do pacote indisponível.'); } return $rows[0];
    }
    private function partPayload(array $job, array $part): array
    {
        if (($part['storage'] ?? 'db') === 'file') {
            $files = new PackageFiles($this->model, $job['id']); $bytes = $files->get('part-' . $part['part_number']);
            if (strlen($bytes) !== (int) $part['byte_size'] || !hash_equals($part['sha256'], hash('sha256', $bytes))) { throw new \RuntimeException('A integridade do pacote não foi confirmada.'); }
            return ['bytes'=>$bytes, 'sha256'=>$part['sha256'], 'count'=>(int) $part['document_count'], 'filename'=>PackageLinks::filename($part, (int) $job['part_count'])];
        }
        $chunks = $this->rows($this->model->db->where('job_id', $job['id'])->where('part_number', (int) $part['part_number'])
            ->order_by('chunk_number', 'asc')->limit(11)->get($this->table('chunks')));
        if (!$chunks || count($chunks) > 10) { throw new \RuntimeException('Armazenamento da parte incompleto. Prepare novamente o pacote.'); }
        $bytes = ''; $number = 1;
        foreach ($chunks as $chunk) {
            if ((int) $chunk['chunk_number'] !== $number++) { throw new \RuntimeException('Armazenamento da parte incompleto.'); }
            $bytes .= $this->model->crypto()->decrypt($chunk['payload_enc']);
            if (strlen($bytes) > 5242880) { throw new \RuntimeException('Tamanho da parte inconsistente.'); }
        }
        if (!hash_equals($part['sha256'], hash('sha256', $bytes))) { throw new \RuntimeException('A integridade do pacote não foi confirmada.'); }
        return ['bytes' => $bytes, 'sha256' => $part['sha256'], 'count' => (int) $part['document_count'],
            'filename' => substr($part['file_name'], 0, -4) . '_Parte' . str_pad((string) $part['part_number'], 4, '0', STR_PAD_LEFT)
                . (in_array($job['status'], ['ready', 'sending', 'sent', 'blocked'], true) ? '_de' . str_pad((string) $job['part_count'], 4, '0', STR_PAD_LEFT) : '') . '.zip'];
    }
    private function isLink(array $job): bool { return ($job['delivery_mode'] ?? 'attachment') === 'link'; }
    private function filePdf(PackageFiles $files, array $doc): string
    {
        $pdf = $files->get('pdf-' . $doc['pdf_item_id']);
        if (strlen($pdf) !== $doc['pdf_bytes'] || !hash_equals($doc['pdf_hash'], hash('sha256', $pdf))) { throw new \RuntimeException('A integridade do DANFSe temporário não foi confirmada.'); }
        return $pdf;
    }
    /** One message for the entire selection, regardless of how many download parts it contains. */
    private function sendLinks(array &$job): void
    {
        $this->assertSend(); $recipients = $this->decode($job['recipients_enc']); $ids = array_column($recipients, 'id');
        if ($this->delivery->recipients($ids) !== $recipients) { throw new \RuntimeException('Os destinatários mudaram. Confira o envio.'); }
        $parts = $this->linkParts($job);
        $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
        $fingerprint = $this->mailFingerprint($job, hash('sha256', 'monthly-link-v1:' . json_encode([$job['id'], $filters, array_column($parts, 'fingerprint')], JSON_THROW_ON_ERROR)));
        $result = $this->delivery->resultFor($filters, $fingerprint, $ids);
        if ($result && $result['status'] !== 'sent') { throw new \RuntimeException('O envio anterior está sem confirmação SMTP. Confira o histórico antes de reenviar.'); }
        if (!$result) {
            $files = new PackageFiles($this->model, $job['id']);
            $download = $files->completeDownload($parts);
            unset($download['chunks']);
            $link = (new PackageLinks($this->model))->publish($job);
            $this->write($job, ['expires_at'=>$link['expires_at']]);
            $payload = ['link'=>$link, 'bytes'=>'', 'sha256'=>$download['sha256'],
                'byte_size'=>$download['size'], 'count'=>(int) $job['document_count'], 'filename'=>$parts[0]['file_name']];
            $result = $this->delivery->deliverPrepared($filters, $fingerprint, $ids, $payload, function () use ($job, $parts): void {
                foreach ($parts as $part) { $this->package->verifySnapshot($this->partDocuments($job['id'], (int) $part['part_number'])); }
            });
        }
        $this->transaction(function () use (&$job, $result): void {
            $this->must($this->model->db->where('job_id', $job['id'])->update($this->table('parts'), ['status'=>'sent', 'delivery_id'=>$result['id']]));
            $this->write($job, ['sent_count'=>1, 'status'=>'sent', 'error_message'=>null]);
        }, $job);
    }
    /** Authorized local streaming download; public downloads use PackageLinks instead. */
    public function downloadStream(string $id, int $number): array
    {
        $this->assertAccess();
        if (!nfse_nacional_can('report_export')) { throw new \RuntimeException('Sem permissão para baixar arquivos.', 403); }
        $job = $this->job($id); $part = $this->part($id, $number);
        if (($part['storage'] ?? '') !== 'file') { return $this->download($id, $number); }
        if (!in_array($job['status'], ['ready','sending','sent','blocked'], true)) { throw new \RuntimeException('Aguarde a conferência completa do pacote.'); }
        $files = new PackageFiles($this->model, $id); $name = 'part-' . $number;
        $lease = $files->lease();
        try { $files->verify($name, (int) $part['byte_size'], $part['sha256']); }
        catch (\Throwable $e) { fclose($lease); throw $e; }
        return ['filename'=>PackageLinks::filename($part, (int) $job['part_count']), 'size'=>(int) $part['byte_size'], 'chunks'=>$files->leasedChunks($name, $lease)];
    }

    private function job(string $id): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) { throw new \InvalidArgumentException('Pacote inválido.'); }
        $rows = $this->rows($this->owned()->where('id', $id)->get($this->table('jobs')));
        if (!$rows || $rows[0]['expires_at'] <= gmdate('Y-m-d H:i:s')) { throw new \RuntimeException('Pacote indisponível ou expirado. Prepare novamente os arquivos.', 404); }
        return $rows[0];
    }
    private function mailFingerprint(array $job, string $original): string
    {
        return empty($job['mail_request_id']) ? $original : hash('sha256', 'monthly-explicit-v1:' . $job['id'] . ':' . $job['mail_request_id'] . ':' . $original);
    }
    public function savedReport(string $id, int $number): array
    {
        $this->assertAccess();
        if (!nfse_nacional_can('report_export')) { throw new \RuntimeException('Sem permissão para baixar arquivos.', 403); }
        $job = $this->job($id);
        if (!in_array($job['status'], ['ready','sending','sent','blocked'], true)) { throw new \RuntimeException('Aguarde a preparação do pacote.'); }
        $filters = json_decode($job['filters_json'], true, 16, JSON_THROW_ON_ERROR);
        $name = 'Fechamento_NFSe_' . $filters['month'] . '.pdf';
        $payload = $this->partPayload($job, $this->part($id, $number));
        $bytes = ZipBuilder::storedEntry($payload['bytes'], $name);
        if (!str_starts_with($bytes, '%PDF-')) { throw new \RuntimeException('Relatório inválido.'); }
        return ['bytes'=>$bytes, 'filename'=>substr($name, 0, -4) . ((int) $job['part_count'] > 1 ? '_Parte' . $number : '') . '.pdf'];
    }
    private function owned()
    {
        $this->assertAccess(); $issuer = $this->repository->contextTaxId(); $staff = $this->staff();
        return $this->model->db->where('scope', $this->scope)->where('issuer_tax_id', $issuer)->where('staff_id', $staff);
    }
    private function staff(): int { return (int) (AutomationContext::current()['staff_id'] ?? get_staff_user_id()); }
    private function assertAccess(): void
    {
        if ($this->prefix !== db_prefix() || $this->scope !== nfse_nacional_scope()) { throw new \RuntimeException('A empresa ativa mudou.', 403); }
        Permissions::assertReport('accounting');
        if (!nfse_nacional_can('national_view') || $this->staff() < 1) { throw new \RuntimeException('Sem permissão para o pacote.', 403); }
    }
    private function assertSend(): void
    {
        $this->assertAccess(); if (!nfse_nacional_can('accounting_send')) { throw new \RuntimeException('Sem permissão para enviar.', 403); }
    }
    private function table(string $suffix): string { return $this->prefix . 'nfse_nacional_package_' . $suffix; }
    private function rows($query): array { if (!$query) { throw new \RuntimeException('Não foi possível consultar o processamento do pacote.'); } return $query->result_array(); }
    private function must($result): void { if ($result === false) { throw new \RuntimeException('Não foi possível gravar o processamento do pacote. Nenhum documento fiscal foi alterado.'); } }
    private function encode(array $data): string { return $this->model->crypto()->encrypt(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)); }
    private function decode(string $data): array { return json_decode($this->model->crypto()->decrypt($data), true, 64, JSON_THROW_ON_ERROR); }
    private function write(array &$job, array $changes): void
    {
        $changes['updated_at'] = gmdate('Y-m-d H:i:s');
        $this->must($this->model->db->where('id', $job['id'])->where('issuer_tax_id', $job['issuer_tax_id'])->where('scope', $this->scope)->update($this->table('jobs'), $changes));
        $job = array_replace($job, $changes);
    }
    private function transaction(callable $work, array &$job): void
    {
        $before = $job; $this->must($this->model->db->trans_begin());
        try {
            $work(); if ($this->model->db->trans_status() === false) { throw new \RuntimeException('Falha ao confirmar a etapa do pacote.'); }
            $this->must($this->model->db->trans_commit());
        } catch (\Throwable $error) { $this->model->db->trans_rollback(); $job = $before; throw $error; }
    }
}
