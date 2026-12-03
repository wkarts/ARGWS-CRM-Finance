<?php
declare(strict_types=1);
namespace Multiempresa\Integration;

use Multiempresa\Application\{App,ExecutionLog,GlobalSettings};
use Multiempresa\Domain\Failure;
use Multiempresa\Infrastructure\{AdvisoryLock,HttpClient};

/** Publishes only explicitly registered hosts proven over HTTPS. */
final class DomainReadiness
{
    public function __construct(private App $app, private ?HttpClient $http = null)
    {
        $this->http ??= new HttpClient(null, true);
    }

    public static function normalizeHost(string $authority): string
    {
        return preg_replace('/:(?:80|443)\z/', '', strtolower($authority));
    }

    public function proof(string $host, string $challenge = ''): string
    {
        return $this->app->vault->mac('domain-ready:'.strtolower($host).($challenge === '' ? '' : ':'.$challenge));
    }

    public function ready(string $host): bool
    {
        return $this->probe($host) === 'ready';
    }

    private function probe(string $host): string
    {
        try {
            $challenge = bin2hex(random_bytes(16));
            $response = $this->http->json('GET', 'https://'.$host.'/__pme_domain_check?challenge='.$challenge, [], null, 3);
            if (is_string($response['proof'] ?? null) && hash_equals($this->proof($host, $challenge), $response['proof'])) {
                return 'ready';
            }
            return 'origin';
        } catch (Failure $failure) {
            return match ($failure->reason) {
                'http_dns', 'http_private', 'http_url' => 'dns',
                'http_transport' => 'tls',
                default => 'origin',
            };
        } catch (\Throwable) {
            return 'tls';
        }
    }

    public function reserveAll(array $addresses, string $organization): void
    {
        // The two host tables share the same namespace.
        $lock = new AdvisoryLock($this->app, 'domain-registry');
        try {
            $this->app->db->transaction(function () use ($addresses, $organization): void {
                foreach ($addresses as $address) {
                    $host = GlobalSettings::dnsDomain($address['host']);
                    HttpClient::validateUrl('https://'.$host.'/');
                    foreach (['native_url', 'base_url'] as $key) {
                        if ($host === strtolower((string)parse_url($this->app->config[$key], PHP_URL_HOST))) {
                            throw new Failure('dns_collision', 'O endereço coincide com o da instalação principal.');
                        }
                    }
                    $company = $address['company'];
                    $org = $this->app->db->one('SELECT organization_id FROM pme_organization_hosts WHERE host=?', [$host]);
                    $tenant = $this->app->db->one('SELECT company_id FROM pme_hosts WHERE host=?', [$host]);
                    if (($org && ($company !== null || $org['organization_id'] !== $organization))
                        || ($tenant && $tenant['company_id'] !== $company)) {
                        throw new Failure('dns_collision', 'Este endereço já pertence a outro cadastro.');
                    }
                    if (!$org && !$tenant) {
                        [$table, $column, $id] = self::owner($organization, $company);
                        $this->app->db->exec("INSERT INTO {$table}(host,{$column},verified) VALUES(?,?,0)", [$host,$id]);
                    }
                }
            });
        } finally {
            $lock->close();
        }
    }

    private static function owner(string $organization, ?string $company): array
    {
        return $company === null
            ? ['pme_organization_hosts', 'organization_id', $organization]
            : ['pme_hosts', 'company_id', $company];
    }

    public function refreshPending(int $limit = 3): void
    {
        $global = (new GlobalSettings($this->app))->get()['dns'];
        if (!empty($global['dry_run'])) {
            return;
        }
        $rows = $this->app->db->all("SELECT oc.organization_id FROM pme_organization_config oc JOIN pme_organizations o ON o.id=oc.organization_id WHERE o.active=1 AND oc.status IN ('pending_tls','pending_domain') ORDER BY oc.updated_at,oc.organization_id LIMIT 10");
        $remaining = max(1, $limit);
        foreach ($rows as $org) {
            if ($remaining <= 0) {
                break;
            }
            try {
                $lock = new AdvisoryLock($this->app, 'organization:'.$org['organization_id']);
            } catch (Failure $failure) {
                if ($failure->reason === 'operation_busy') {
                    continue;
                }
                throw $failure;
            }
            try {
                $attempts = 0;
                $this->refreshOrganization($org['organization_id'], $remaining, [], $global, null, $attempts);
                $remaining -= $attempts;
            } finally {
                $lock->close();
            }
        }
    }

    /** Caller holds the organization lock. A failed host does not block any other registered host. */
    public function refreshOrganization(
        string $organization,
        int $limit,
        array $focus = [],
        array $global = [],
        ?CustomHostnames $certificates = null,
        int &$attempts = 0
    ): bool {
        $row = $this->app->db->one('SELECT data,status FROM pme_organization_config WHERE organization_id=?', [$organization]);
        if (!$row || !in_array($row['status'], ['pending_tls','pending_domain'], true)) {
            return ($row['status'] ?? null) === 'ready';
        }
        $config = json_decode($row['data'], true, 32, JSON_THROW_ON_ERROR);
        $applied = $config['applied_dns'] ?? [];
        if (!GlobalSettings::customDns($applied)) {
            return false;
        }
        $cfg = array_replace($global, $applied);

        $desired = [['host' => $config['host'], 'company' => null]];
        foreach ($config['pending_company_hosts'] ?? [] as $company => $host) {
            $desired[] = ['host' => $host, 'company' => $company];
        }
        $cursor = (int)($config['readiness_cursor'] ?? 0) % count($desired);
        $rotated = array_merge(array_slice($desired, $cursor), array_slice($desired, 0, $cursor));
        $allReady = true;
        $certificatePending = false;
        $seen = [];
        $statusByHost = [];
        foreach (array_merge($focus, $rotated) as $address) {
            $host = $address['host'];
            if (isset($seen[$host])) {
                continue;
            }
            $seen[$host] = true;
            [$table, $column, $id] = self::owner($organization, $address['company']);
            $entry = $this->app->db->one("SELECT verified FROM {$table} WHERE host=? AND {$column}=?", [$host,$id]);
            if (!$entry) {
                // A company can be removed while an older deployment still has its pending metadata.
                $allReady = $allReady && $address['company'] !== null;
                continue;
            }
            $recheck = $config['recheck_hosts'][$host] ?? null;
            if ((int)$entry['verified'] && $recheck === null) {
                $statusByHost[$host] = 'ready';
                continue;
            }
            $status = $recheck !== null ? 'waiting' : ($config['domain_checks'][$host] ?? 'waiting');
            if ($attempts < $limit) {
                ++$attempts;
                $index = array_search($address, $desired, true);
                if ($index !== false) {
                    $config['readiness_cursor'] = ($index + 1) % count($desired);
                }
                $status = $this->check($cfg, $organization, $address, $certificates);
                if ($status === 'ready') {
                    $this->app->db->transaction(function () use ($table, $column, $id, $host): void {
                        $this->app->db->exec("UPDATE {$table} SET verified=0 WHERE {$column}=? AND host<>? AND verified=1", [$id,$host]);
                        $this->app->db->exec("UPDATE {$table} SET verified=1 WHERE host=? AND {$column}=?", [$host,$id]);
                    });
                } elseif ($recheck === 'legacy') {
                    $this->app->db->exec("UPDATE {$table} SET verified=0 WHERE host=? AND {$column}=?", [$host,$id]);
                }
                if ($status === 'ready' || !(int)$entry['verified'] || $recheck === 'legacy') {
                    unset($config['recheck_hosts'][$host]);
                }
            }
            $statusByHost[$host] = $status;
            $allReady = $allReady && $status === 'ready';
            $certificatePending = $certificatePending || $status === 'certificate';
        }
        $config['domain_checks'] = $statusByHost;
        $status = $allReady ? 'ready' : ($certificatePending ? 'pending_tls' : 'pending_domain');
        $this->app->db->exec('UPDATE pme_organization_config SET data=?,status=?,updated_at=? WHERE organization_id=?', [
            json_encode($config, JSON_THROW_ON_ERROR), $status, time(), $organization,
        ]);
        return $allReady;
    }

    private function check(array $cfg, string $organization, array $address, ?CustomHostnames $certificates): string
    {
        $host = $address['host'];
        if (!empty($cfg['enabled']) && !empty($cfg['custom_hostname_enabled']) && empty($cfg['company_domains'][$address['company'] ?? ''])) {
            try {
                $certificates ??= new CustomHostnames($this->app);
                if (!$certificates->ensure($cfg, $organization, $address['company'], $host)['ready']) {
                    return 'certificate';
                }
            } catch (\Throwable $failure) {
                (new ExecutionLog($this->app))->record('tls.pending', 'failed', null, $address['company'], $organization, null, ExecutionLog::exception($failure));
                return 'certificate';
            }
        }
        return $this->probe($host);
    }
}
