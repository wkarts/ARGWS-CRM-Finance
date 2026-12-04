<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\Failure;

final class CompanyChoices
{
    private const PAGE_SIZE = 20;
    private const FROM = " FROM pme_companies c JOIN pme_memberships m ON m.company_id=c.id
        JOIN pme_users u ON u.id=m.user_id AND u.active=1
        JOIN pme_organizations o ON o.id=c.organization_id";
    private const ALLOWED = " WHERE m.user_id=? AND c.organization_id=? AND m.active=1 AND c.status='active' AND o.active=1";

    public function __construct(private App $app) {}

    public function recent(string $user, string $organization): array
    {
        if (!$this->inOrganization($user, $organization)) {
            return [];
        }
        $last = (new StaffAccess($this->app))->preference($user)['last_company_id'] ?? '';
        try {
            return $this->app->db->all('SELECT c.id,c.name'.self::FROM
                .' LEFT JOIN pme_company_visits v ON v.company_id=c.id AND v.user_id=m.user_id'
                .self::ALLOWED.' AND (v.visited_at IS NOT NULL OR c.id=?) ORDER BY v.visited_at DESC,c.id LIMIT 3',
                [$user,$organization,$last]);
        } catch (\PDOException $error) {
            $this->requireMissingVisitsTable($error);
            return $this->app->db->all('SELECT c.id,c.name'.self::FROM.self::ALLOWED.' AND c.id=?', [$user,$organization,$last]);
        }
    }

    public function recordVisit(string $user, string $company): void
    {
        $update = $this->app->db->driver() === 'mysql'
            ? ' ON DUPLICATE KEY UPDATE visited_at=GREATEST(visited_at,VALUES(visited_at))'
            : ' ON CONFLICT(user_id,company_id) DO UPDATE SET visited_at=MAX(visited_at,excluded.visited_at)';
        try {
            $this->app->db->exec('INSERT INTO pme_company_visits(user_id,company_id,visited_at) VALUES(?,?,?)'.$update,
                [$user,$company,(int)(microtime(true)*1000000)]);
        } catch (\PDOException $error) {
            $this->requireMissingVisitsTable($error);
        }
    }

    public function search(string $user, string $organization, string $search, int $page): array
    {
        $page = max(1, min(10000, $page));
        if (!$this->inOrganization($user, $organization)) {
            return ['rows'=>[], 'page'=>$page, 'more'=>false];
        }
        $field = fn(string $name): string => $this->app->db->driver() === 'mysql'
            ? "JSON_UNQUOTE(JSON_EXTRACT(p.data,'$.$name'))"
            : "JSON_EXTRACT(p.data,'$.$name')";
        $cnpj = $field('cnpj');
        $where = self::ALLOWED;
        $parameters = [$user,$organization];
        $search = trim(mb_substr($search, 0, 100));
        if ($search !== '') {
            $needle = '%'.strtr($search, ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $document = strtoupper(preg_replace('~[.\s/\-]~', '', $search));
            $matches = ["c.name LIKE ? ESCAPE '!'", "c.slug LIKE ? ESCAPE '!'", $field('legal_name')." LIKE ? ESCAPE '!'", $field('trade_name')." LIKE ? ESCAPE '!'"];
            array_push($parameters, $needle, $needle, $needle, $needle);
            if (preg_match('/\A[A-Z0-9]{3,14}\z/', $document)) {
                $matches[] = $cnpj.' LIKE ?';
                $parameters[] = '%'.$document.'%';
            }
            $where .= ' AND ('.implode(' OR ', $matches).')';
        }
        $offset = ($page - 1) * self::PAGE_SIZE;
        $rows = $this->app->db->all('SELECT c.id,c.name,c.slug,'.$cnpj.' AS cnpj'.self::FROM
            .' LEFT JOIN pme_profiles p ON p.company_id=c.id'.$where
            .' ORDER BY c.name,c.id LIMIT '.(self::PAGE_SIZE + 1).' OFFSET '.$offset, $parameters);
        return ['rows'=>array_slice($rows, 0, self::PAGE_SIZE), 'page'=>$page, 'more'=>count($rows)>self::PAGE_SIZE];
    }

    public function fromInstallation(array $actor, string $search, int $page): array
    {
        $service = new Installation($this->app);
        $primary = $service->get();
        if (!$service->canAccess($actor, $primary)) {
            throw new Failure('installation_access', 'Acesso à instalação principal não autorizado.', 403);
        }
        return $this->search($actor['id'], $primary['active'] ? $primary['organization_id'] : '', $search, $page);
    }

    private function inOrganization(string $user, string $organization): bool
    {
        return $organization !== '' && $this->app->catalog->organizationFor($user) === $organization;
    }

    private function requireMissingVisitsTable(\PDOException $error): void
    {
        // A tenant can receive a request before the central administrator loads the migration.
        if ($error->getCode() !== '42S02' && !str_contains($error->getMessage(), 'no such table')) {
            throw $error;
        }
    }
}
