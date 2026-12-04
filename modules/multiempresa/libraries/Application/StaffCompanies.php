<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Context,Failure,Id};

final class StaffCompanies
{
    private const PAGE_SIZE = 20;
    private StaffAccess $access;

    public function __construct(private App $app)
    {
        $this->access = new StaffAccess($app);
    }

    public function nativeStaff(int $id, ?\PDO $pdo = null, ?string $prefix = null): ?array
    {
        if (!$id) {
            return null;
        }
        $pdo ??= $this->app->db->pdo;
        $table = Id::identifier(($prefix ?? $this->app->config['native_prefix']).'staff');
        $query = $pdo->prepare('SELECT * FROM `'.$table.'` WHERE staffid=?');
        $query->execute([$id]);
        return $query->fetch(\PDO::FETCH_ASSOC) ?: throw new Failure('staff_missing','Colaborador não encontrado.',404);
    }

    public function tenantAdministration(Context $context, array $actor): \PDO
    {
        if ($actor['company_id'] !== $context->companyId || $this->app->catalog->company($context->companyId)['status'] !== 'active') {
            throw new Failure('staff_access','Acesso indisponível.',403);
        }
        $pdo = $this->app->storage($context->mode)->connect($context->connection);
        $staff = $this->nativeStaff((int)$actor['staff_id'],$pdo,$context->prefix);
        if (!$staff || empty($staff['active']) || empty($staff['admin']) || strtolower($staff['email']) !== $actor['email']
            || (!empty($staff['two_factor_auth_enabled']) && empty($actor['mfa']))) {
            throw new Failure('staff_access','Somente administradores locais podem acessar os vínculos dos colaboradores.',403);
        }
        return $pdo;
    }

    private function identity(?array $staff, ?string $context): ?array
    {
        if (!$staff) {
            return null;
        }
        return $context
            ? $this->app->db->one('SELECT * FROM pme_users WHERE email=?', [strtolower(trim($staff['email']))])
            : $this->app->db->one('SELECT * FROM pme_users WHERE native_staff_id=?', [(int)$staff['staffid']]);
    }

    private function editable(array $actor, ?string $context): bool
    {
        return !$context || !empty($actor['platform_admin']) || (new UserPolicies($this->app))->get()['tenant_staff_management'];
    }

    public function page(array $actor, ?array $staff, ?string $context, bool $catalog, string $search, int $page): array
    {
        $page = max(1,min(10000,$page));
        $user = $this->identity($staff,$context);
        $organization = $this->access->companyScope($actor,$context,$user['id'] ?? null);
        $editable = $this->editable($actor,$context);
        $policy = !$staff ? (new UserPolicies($this->app))->get() : null;
        $rows = [];
        $term = trim(mb_substr($search,0,100));
        $orgName = $organization ? ($this->app->db->one('SELECT name FROM pme_organizations WHERE id=?',[$organization])['name'] ?? '') : '';
        if ($organization && (!$catalog || $editable)) {
            $where = "c.organization_id=? AND o.active=1 AND c.status IN ('active','suspended')";
            $args = [$user['id'] ?? '',$organization];
            if ($context) {
                $where .= ' AND c.id=?';
                $args[] = $context;
            }
            $suggested = !$staff && $context && $policy['tenant_new_staff_access'];
            if (!$suggested) {
                $where .= $catalog ? ' AND m.company_id IS NULL' : ' AND m.company_id IS NOT NULL';
            }
            if ($term !== '') {
                $needle = '%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
                $sqlMatches = ["c.name LIKE ? ESCAPE '!'", "c.slug LIKE ? ESCAPE '!'"];
                array_push($args,$needle,$needle);
                $cnpj = strtoupper((string)preg_replace('~[.\s/-]~','',$term));
                if (preg_match('/\A[A-Z0-9]{3,14}\z/',$cnpj)) {
                    $field = "JSON_EXTRACT(p.data,'$.cnpj')";
                    if ($this->app->db->driver() === 'mysql') {
                        $field = 'JSON_UNQUOTE('.$field.')';
                    }
                    $sqlMatches[] = $field.' LIKE ?';
                    $args[] = '%'.$cnpj.'%';
                }
                $where .= ' AND ('.implode(' OR ',$sqlMatches).')';
            }
            $rows = $this->app->db->all(
                'SELECT c.id,c.name,c.slug,c.status FROM pme_companies c JOIN pme_organizations o ON o.id=c.organization_id
                 LEFT JOIN pme_memberships m ON m.company_id=c.id AND m.user_id=? AND m.active=1
                 LEFT JOIN pme_profiles p ON p.company_id=c.id WHERE '.$where
                 .' ORDER BY c.name,c.id LIMIT '.(self::PAGE_SIZE+1).' OFFSET '.(($page-1)*self::PAGE_SIZE),
                $args
            );
        }
        $more = count($rows)>self::PAGE_SIZE;
        $rows = array_slice($rows,0,self::PAGE_SIZE);
        if (!$context && $page === 1 && $this->access->primaryAllowed($user['id'] ?? null) && (!$catalog || $editable)) {
            $installation = new Installation($this->app);
            $principal = $installation->get();
            $protected = !empty($user['platform_admin']) || !empty($staff['admin']);
            $linked = $protected || ($user ? $installation->canAccess($user,$principal) : ($staff !== null || (bool)($policy['central_staff_primary_default'] ?? false)));
            if (($linked !== $catalog || ($catalog && !$staff)) && ($term === '' || mb_stripos($principal['name'],$term) !== false || mb_stripos('Empresa principal',$term) !== false)) {
                array_unshift($rows,['id'=>Installation::ID,'name'=>$principal['name'],'slug'=>'','status'=>'active','protected'=>$protected]);
            }
        }
        return ['rows'=>$rows,'page'=>$page,'more'=>$more,'organization'=>$orgName,'editable'=>$editable];
    }

    public function change(array $actor, array $staff, ?string $context, string $company, bool $grant): void
    {
        if (!$this->editable($actor,$context)) {
            throw new Failure('staff_access','A alteração de vínculos desta empresa está desabilitada.',403);
        }
        if ($grant && empty($staff['active'])) {
            throw new Failure('staff_disabled','Ative o colaborador antes de adicionar uma empresa.',409);
        }
        $this->access->change($actor,$staff,$context,$this->identity($staff,$context),$company,$grant);
    }

    public function request(array $actor, ?array $staff, ?string $context, array $params, bool $write): array
    {
        if (!$write) {
            return $this->page($actor,$staff,$context,$params['view'] === 'catalog',$params['search'],$params['page']);
        }
        if (!$staff || !in_array($params['operation'],['grant','revoke'],true)) {
            throw new Failure('membership_request','Informe o colaborador, a empresa e a ação desejada.');
        }
        $this->change($actor,$staff,$context,$params['company_id'],$params['operation'] === 'grant');
        return ['saved'=>true];
    }

    public static function parameters(array $input): array
    {
        $params = [];
        foreach (['staff_id','company_id','view','search','page','operation'] as $name) {
            $value = $input[$name] ?? '';
            $params[$name] = is_scalar($value) ? (string)$value : '';
        }
        $params['page'] = (int)$params['page'];
        $id = $params['staff_id'];
        if ($id !== '' && !preg_match('/\A[1-9][0-9]{0,9}\z/',$id)) {
            throw new Failure('staff_missing','Colaborador não encontrado.',404);
        }
        $params['staff_id'] = (int)$id;
        return $params;
    }
}
