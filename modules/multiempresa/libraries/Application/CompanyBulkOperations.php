<?php
declare(strict_types=1);

namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure, Id};
use Multiempresa\Infrastructure\AdvisoryLock;
use PDO;

final class CompanyBulkOperations
{
    public function __construct(private App $app) {}

    public function targets(): array
    {
        $main = (new Installation($this->app))->get();
        return [
            ['id' => $main['id'], 'name' => $main['name'].' (empresa principal)', 'organization' => $main['organization_name']],
            ...$this->app->db->all("SELECT c.id,c.name,o.name AS organization FROM pme_companies c
                JOIN pme_organizations o ON o.id=c.organization_id
                WHERE c.status IN ('active','suspended') AND c.schema_version>0 AND o.active=1
                ORDER BY o.name,c.name,c.id"),
        ];
    }

    public function choices(string $kind, string $search): array
    {
        $search = trim(substr($search, 0, 150));
        $like = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        if ($kind === 'targets') {
            return $this->targets();
        }
        $prefix = Id::prefix($this->app->config['native_prefix']);
        if ($kind === 'roles') {
            return $this->app->db->all('SELECT roleid AS id, name FROM `'.$prefix.'roles` WHERE name LIKE ? ESCAPE \'!\' ORDER BY name,roleid LIMIT 50', [$like]);
        }
        if ($kind === 'staff') {
            return $this->app->db->all('SELECT staffid AS id,firstname,lastname,email FROM `'.$prefix.'staff`
                WHERE active=1 AND (firstname LIKE ? ESCAPE \'!\' OR lastname LIKE ? ESCAPE \'!\' OR email LIKE ? ESCAPE \'!\'
                OR CONCAT(firstname,\' \',lastname) LIKE ? ESCAPE \'!\') ORDER BY firstname,lastname,staffid LIMIT 50', [$like,$like,$like,$like]);
        }
        throw new Failure('bulk_choices', 'Seleção inválida.');
    }

    public function staff(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $native = Id::identifier($this->app->config['native_prefix'].'staff');
        $rows = $this->app->db->all('SELECT s.staffid,s.email,s.firstname,s.lastname,s.active,s.admin,s.password,u.id AS user_id
            FROM `'.$native.'` s LEFT JOIN pme_users u ON u.native_staff_id=s.staffid
            WHERE s.staffid IN ('.implode(',',array_fill(0,count($ids),'?')).')', $ids);
        return array_column($rows, null, 'staffid');
    }

    public function role(int $id): array
    {
        $table = Id::identifier($this->app->config['native_prefix'].'roles');
        $role = $this->app->db->one('SELECT roleid,name,permissions FROM `'.$table.'` WHERE roleid=?', [$id]);
        if (!$role) {
            throw new Failure('role_missing', 'Selecione uma função existente na empresa principal.');
        }
        NativeRoles::permissions($role['permissions']);
        return $role;
    }

    private function target(string $id): array
    {
        if ($id === Installation::ID) {
            return (new Installation($this->app))->get();
        }
        $company = $this->app->db->one("SELECT c.* FROM pme_companies c JOIN pme_organizations o ON o.id=c.organization_id
            WHERE c.id=? AND c.schema_version>0 AND c.status IN ('active','suspended') AND o.active=1", [$id]);
        if (!$company) {
            throw new Failure('company_unavailable', 'A empresa está indisponível para esta operação.');
        }
        if ((new RestoreJobs($this->app))->activeFor($id)) {
            throw new Failure('restore_pending', 'Aguarde a restauração desta empresa e tente novamente.');
        }
        return $company;
    }

    private function connection(array $company): array
    {
        if ($company['id'] === Installation::ID) {
            return [$this->app->db->pdo, Id::prefix($this->app->config['native_prefix'])];
        }
        $prefix = Id::prefix($company['table_prefix'], $company['mode']);
        $pdo = $this->app->storage($company['mode'])->connect($this->app->vault->open($company['secrets'])['connection']);
        if ($pdo->query('SELECT company_id FROM `'.$prefix.'pme_owner` WHERE id=1')->fetchColumn() !== $company['id']) {
            throw new Failure('storage_owner', 'A conexão cadastrada não pertence à empresa selecionada.');
        }
        return [$pdo, $prefix];
    }

    public function process(array $actor, string $id, string $operation, array $staff, ?array $role, ?array $approved = null): array
    {
        $apply = $approved !== null;
        $lock = new AdvisoryLock($this->app, 'company:'.$id);
        $company = $this->target($id);
        [$pdo, $prefix] = $this->connection($company);
        $primary = $id === Installation::ID;
        $access = new StaffAccess($this->app);

        $skipped = 0;
        $eligible = [];
        foreach ($staff as $person) {
            $uid = $person['user_id'];
            if ($primary) {
                $inScope = !$uid || $access->primaryAllowed($uid);
                if ($operation === 'demote' && (int)$person['staffid'] === 1) {
                    throw new Failure('installer_admin', 'O instalador precisa manter a administração da empresa principal.');
                }
                if ($operation === 'demote' && (int)$person['staffid'] === (int)$actor['native_staff_id']) {
                    throw new Failure('bulk_self_demote', 'Outro administrador global deve revogar seu perfil na empresa principal.');
                }
            } else {
                $organization = $uid ? $this->app->catalog->organizationFor($uid) : (new Installation($this->app))->get()['organization_id'];
                $inScope = $organization === $company['organization_id'];
            }
            if (!$inScope) {
                $skipped++;
                continue;
            }
            $eligible[(int)$person['staffid']] = $person;
        }
        if ($apply && array_diff(array_keys($staff), array_keys($eligible))) {
            throw new Failure('bulk_scope_changed', 'O acesso à instalação ou a organização de um colaborador mudou. Revise um novo lote.');
        }
        if ($staff && !$eligible && !$role) {
            return ['status'=>'review','detail'=>'Nenhum dos colaboradores selecionados pode ser alterado nesta empresa.'];
        }

        if ($operation === 'currency') {
            if ($apply) {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            return $this->atomic($pdo, $apply, function () use ($pdo, $prefix, $apply, $approved) {
                $result = BrlCurrency::normalize($pdo, $prefix, $apply, $approved['checksum'] ?? null);
                return ['status'=>$apply ? 'done' : 'ready'] + $result;
            });
        }

        if ($apply) {
            foreach ($eligible as &$person) {
                $identity = $this->app->auth->syncNative((int)$person['staffid']);
                if ($identity['email'] !== Id::email($person['email'])) {
                    throw new Failure('bulk_staff_changed', 'O e-mail de um colaborador mudou. Gere uma nova prévia.');
                }
                $person['user_id'] = $identity['id'];
                if (!$primary) {
                    $access->validate($actor, null, [$id], $identity['id']);
                }
            }
            unset($person);
        }

        $change = function () use ($actor, $id, $operation, $role, $primary, $eligible, $pdo, $prefix, $apply, $access, $company, $skipped) {
            $roleId = null;
            if ($role) {
                if ($primary) {
                    $q = $pdo->prepare('SELECT name,permissions FROM `'.$prefix.'roles` WHERE roleid=?'.($apply ? ' FOR UPDATE' : ''));
                    $q->execute([$role['roleid']]);
                    $current = $q->fetch(PDO::FETCH_ASSOC);
                    if (!$current || $current['name'] !== $role['name'] || $current['permissions'] !== $role['permissions']) {
                        throw new Failure('role_changed', 'A função da empresa principal mudou. Gere uma nova prévia.');
                    }
                    $roleId = (int)$role['roleid'];
                } else {
                    $roleId = NativeRoles::copy($pdo, $prefix, $role, $apply);
                }
            }
            $adminChange = $operation === 'promote' || $operation === 'demote';
            $staffTable = '`'.$prefix.'staff`';
            $local = [];
            $grants = [];
            $demotions = [];

            foreach ($eligible as $staffId => $person) {
                $mapping = $primary ? null : $this->app->db->one(
                    'SELECT m.staff_id,m.active FROM pme_memberships m WHERE company_id=? AND user_id=?',
                    [$id,$person['user_id'] ?? '']
                );
                $account = $this->account($pdo, $staffTable, $person, $primary, $apply);
                if ($primary && !(int)$account['active']) {
                    throw new Failure('staff_disabled', 'O cadastro na empresa principal está desativado.');
                }
                if ($mapping && (!$account || (int)$mapping['staff_id'] !== (int)$account['staffid'])) {
                    throw new Failure('staff_identity_conflict', 'O vínculo cadastrado diverge do colaborador encontrado pelo e-mail nesta empresa.');
                }
                if (!$primary && $account) {
                    $owner = $this->app->db->one('SELECT user_id FROM pme_memberships WHERE company_id=? AND staff_id=?', [$id,$account['staffid']]);
                    if ($owner && $owner['user_id'] !== $person['user_id']) {
                        throw new Failure('staff_identity_conflict', 'Um cadastro encontrado pertence a outra identidade. Confira os vínculos na empresa.');
                    }
                }
                if ($operation === 'demote' && (!$account || (!$primary && !$mapping))) {
                    continue;
                }
                if ($account && !(int)$account['active'] && $operation !== 'demote') {
                    throw new Failure('staff_disabled', 'Há um colaborador desativado no destino. Confira o cadastro antes de conceder acesso.');
                }
                $local[$staffId] = $account;
                if ($operation === 'demote' && $account && (int)$account['active'] && (int)$account['admin']) {
                    $demotions[] = (int)$account['staffid'];
                }
            }

            if ($demotions) {
                $admins = $pdo->query('SELECT staffid FROM '.$staffTable.' WHERE active=1 AND admin=1'.($apply ? ' FOR UPDATE' : ''))->fetchAll(PDO::FETCH_COLUMN);
                if (!array_diff($admins, $demotions)) {
                    throw new Failure('last_administrator', 'A revogação deixaria a empresa sem um administrador ativo.');
                }
            }

            if ($apply) {
                $revokeDatabaseGrant = null;
                if ($primary && $operation === 'demote') {
                    $grantTable = Id::identifier($prefix.'staff_database_access');
                    $exists = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                    $exists->execute([$grantTable]);
                    if ($exists->fetchColumn()) {
                        $revokeDatabaseGrant = $pdo->prepare('DELETE FROM `'.$grantTable.'` WHERE staff_id=?');
                    }
                }
                foreach ($local as $staffId => $account) {
                    $person = $eligible[$staffId];
                    $uid = ['id'=>$person['user_id'], 'email'=>Id::email($person['email'])];
                    $localId = $account ? (int)$account['staffid'] : $access->ensureCompanyStaff($person, $uid, $company, $pdo);
                    if ($adminChange) {
                        $q = $pdo->prepare('UPDATE '.$staffTable.' SET admin=? WHERE staffid=?');
                        $q->execute([(int)($operation === 'promote'),$localId]);
                        if ($primary) {
                            $revokeDatabaseGrant?->execute([$localId]);
                            $this->app->auth->syncNative($localId);
                        }
                    } elseif ($roleId !== null) {
                        NativeRoles::assign($pdo, $prefix, $localId, $roleId, NativeRoles::permissions($role['permissions']));
                    }
                    if ($operation !== 'demote') {
                        if ($primary) {
                            $access->savePreference($uid['id'], ['principal_access'=>1]);
                        } else {
                            $grants[] = [$uid,$localId];
                        }
                    }
                }
            }

            $detail = $role ? 'Função '.$role['name'].($roleId === null ? ' será copiada.' : ' disponível no destino.') : '';
            $affected = count($local);
            if ($affected) {
                $detail .= ($detail ? ' ' : '').$affected.' colaborador(es) no escopo.';
            }
            $notApplied = $skipped + count($eligible) - count($local);
            if ($notApplied) {
                $detail .= ' '.$notApplied.' colaborador(es) fora do escopo ou sem vínculo aplicável.';
            }

            return [
                'status'=>$apply ? 'done' : ($role || $local ? 'ready' : 'review'),
                'detail'=>trim($detail) ?: 'Nenhum colaborador com vínculo aplicável.',
                'eligible'=>array_keys($local),
                'grants'=>$grants,
            ];
        };

        if ($primary || !$apply) {
            return $this->atomic($pdo, $apply, $change);
        }
        $result = $this->atomic($pdo, true, $change);
        $this->app->db->transaction(function () use ($result, $access, $actor, $id) {
            foreach ($result['grants'] as [$user,$staffId]) {
                $access->completeBulkGrant($actor, $id, $user, $staffId);
            }
        });
        unset($result['grants']);
        return $result;
    }

    private function account(PDO $pdo, string $table, array $person, bool $primary, bool $apply): ?array
    {
        $q = $pdo->prepare('SELECT staffid,active,admin FROM '.$table.' WHERE '.($primary ? 'staffid=? AND ' : '').'LOWER(email)=?'.($apply ? ' FOR UPDATE' : ''));
        $email = Id::email($person['email']);
        $q->execute($primary ? [$person['staffid'],$email] : [$email]);
        $accounts = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($accounts) > 1 || ($primary && !$accounts)) {
            throw new Failure('staff_identity_conflict', 'Confira os cadastros de colaboradores com e-mails conflitantes.');
        }
        return $accounts[0] ?? null;
    }

    private function atomic(PDO $pdo, bool $apply, callable $operation): array
    {
        if (!$apply) {
            return $operation();
        }
        $pdo->beginTransaction();
        try {
            $result = $operation();
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
