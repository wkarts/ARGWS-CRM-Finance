<?php
declare(strict_types=1);
namespace Multiempresa\Application;

use Multiempresa\Domain\{Failure,Id};
use Multiempresa\Infrastructure\AdvisoryLock;

/** Company grants share an identity; permissions and staff roles stay local to each CRM. */
final class StaffAccess
{
    public function __construct(private App $app) {}
    public function preference(string $user): array
    {
        return $this->app->db->one('SELECT * FROM pme_user_preferences WHERE user_id=?',[$user])??[];
    }
    public function remember(string $user,string $company): void
    {
        if($company===Installation::ID){$actor=$this->app->db->one('SELECT * FROM pme_users WHERE id=?',[$user]);if(!$actor||!(new Installation($this->app))->canAccess($actor)){return;}}
        else{$this->app->catalog->membership($user,$company);}
        $this->savePreference($user,['last_company_id'=>$company]);
        if ($company !== Installation::ID) {
            (new CompanyChoices($this->app))->recordVisit($user, $company);
        }
    }
    public function savePreference(string $user,array $values): void
    {
        $values=array_intersect_key($values,array_flip(['principal_access','last_company_id','identity_company','disabled_on_uninstall']));
        if(!$values){return;}
        $fields=array_keys($values);$update=[];
        foreach($fields as $field){$update[]=$field.'='.($this->app->db->driver()==='mysql'?'VALUES('.$field.')':'excluded.'.$field);}
        $suffix=$this->app->db->driver()==='mysql'?' ON DUPLICATE KEY UPDATE ':' ON CONFLICT(user_id) DO UPDATE SET ';
        $this->app->db->exec('INSERT INTO pme_user_preferences(user_id,'.implode(',',$fields).') VALUES('.implode(',',array_fill(0,count($values)+1,'?')).')'.$suffix.implode(',',$update),array_merge([$user],array_values($values)));
    }

    public function destination(array $actor): ?string
    {
        $last=$this->preference($actor['id'])['last_company_id']??Installation::ID;
        if($last===Installation::ID&&(new Installation($this->app))->canAccess($actor)){return $last;}
        $companies=$this->app->catalog->accessible($actor['id']);
        foreach($companies as $company){if($company['id']===$last&&$this->localActive($actor,$company)){return $last;}}
        if((new Installation($this->app))->canAccess($actor)){return Installation::ID;}
        foreach($companies as $company){if($this->localActive($actor,$company)){return $company['id'];}}
        return null;
    }
    private function localActive(array $actor,array $company): bool
    {
        try{
            $pdo=$this->app->storage($company['mode'])->connect($this->app->vault->open($company['secrets'])['connection']);
            $q=$pdo->prepare('SELECT active,email FROM `'.Id::prefix($company['table_prefix'], $company['mode']).'staff` WHERE staffid=?');$q->execute([$company['staff_id']]);$local=$q->fetch(\PDO::FETCH_ASSOC);
            return $local&&(int)$local['active']&&strtolower($local['email'])===$actor['email'];
        }catch(\Throwable){return false;}
    }
    public function companyScope(array $actor, ?string $context, ?string $user): string
    {
        if ($context) {
            $company = $this->app->catalog->company($context);
            if ($user) {
                $this->app->catalog->assertUserOrganization($user, $company['organization_id']);
            }
            return $company['organization_id'];
        }
        if (empty($actor['platform_admin'])) {
            throw new Failure('membership_scope', 'Acesso restrito à administração da instalação principal.', 403);
        }
        return $user
            ? ($this->app->catalog->organizationFor($user) ?? '')
            : (new Installation($this->app))->get()['organization_id'];
    }

    public function primaryAllowed(?string $user): bool
    {
        if(!$user){return true;}
        $preference=$this->preference($user);
        if(empty($preference['identity_company'])){return true;}
        $org=$this->app->catalog->organizationFor($user);$installation=(new Installation($this->app))->get();
        return $org!==null&&$installation['active']&&$installation['organization_id']===$org;
    }
    public function validate(array $actor, ?string $context, array $selected, ?string $user = null): array
    {
        $organization = $this->companyScope($actor, $context, $user);
        $selected = array_values($selected);
        foreach ($selected as $id) {
            if (!is_string($id)
                || ($id === Installation::ID
                    ? ($context !== null || !$this->primaryAllowed($user))
                    : !$this->companyInScope($id, $organization, $context))) {
                throw new Failure('membership_scope', 'Selecione somente empresas da organização deste colaborador que você pode administrar.', 403);
            }
        }
        return array_values(array_unique($selected));
    }

    private function companyInScope(string $id, string $organization, ?string $context): bool
    {
        return $organization !== '' && (!$context || $context === $id) && (bool)$this->app->db->one(
            "SELECT c.id FROM pme_companies c JOIN pme_organizations o ON o.id=c.organization_id
             WHERE c.id=? AND c.organization_id=? AND c.status IN ('active','suspended') AND o.active=1", [$id,$organization]
        );
    }

    public function assertEmailScope(string $email,?string $context): void
    {
        if(!$context||$email===''){return;}
        $native=Id::identifier($this->app->config['native_prefix'].'staff');$q=$this->app->db->pdo->prepare('SELECT staffid FROM `'.$native.'` WHERE LOWER(email)=?');$q->execute([strtolower(trim($email))]);$id=$q->fetchColumn();
        if($id){$user=$this->app->auth->syncNative((int)$id);$this->app->catalog->assertUserOrganization($user['id'],$this->app->catalog->company($context)['organization_id']);}
    }
    public function identity(array $staff,?string $context,bool $exclusive=false): array
    {
        if(!$context){return $this->app->auth->syncNative((int)$staff['staffid']);}
        $email=Id::email($staff['email']);$table=Id::identifier($this->app->config['native_prefix'].'staff');
        $lock=new \Multiempresa\Infrastructure\AdvisoryLock($this->app,'staff-identity:'.$email);
        $q=$this->app->db->pdo->prepare('SELECT staffid,active FROM `'.$table.'` WHERE LOWER(email)=?');$q->execute([$email]);$native=$q->fetch(\PDO::FETCH_ASSOC);
        if($native){
            if(!(int)$native['active']){throw new Failure('identity_disabled','Este colaborador está desativado na instalação principal.',403);}
            $mapped=$this->app->auth->syncNative((int)$native['staffid']);$this->app->catalog->assertUserOrganization($mapped['id'],$this->app->catalog->company($context)['organization_id']);
            if($exclusive){$existing=$this->app->db->one('SELECT id FROM pme_users WHERE native_staff_id=?',[(int)$native['staffid']]);if(!$existing||($this->preference($existing['id'])['identity_company']??null)!==$context){throw new Failure('administrator_exists','Este e-mail já pertence a outro cadastro de colaborador.',409);}}
            // Never copy a tenant password or administrator bit into an existing central identity.
            return $this->app->auth->syncNative((int)$native['staffid']);
        }
        $columns=['email','firstname','lastname','password','datecreated','active','admin','is_not_staff'];
        $values=[$email,$staff['firstname'],$staff['lastname'],$staff['password'],date('Y-m-d H:i:s'),1,0,0];
        return $this->app->db->transaction(function()use($table,$columns,$values,$context){
            $q=$this->app->db->pdo->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',array_fill(0,count($columns),'?')).')');$q->execute($values);
            $user=$this->app->auth->syncNative((int)$this->app->db->pdo->lastInsertId());
            $this->savePreference($user['id'],['principal_access'=>0,'identity_company'=>$context]);
            return $user;
        });
    }
    public function apply(array $actor, array $staff, ?string $context, array $selected): void
    {
        $user = $this->identity($staff, $context);
        $selected = $this->validate($actor,$context,$selected,$user['id']);
        $organization = $this->companyScope($actor,$context,$user['id']);
        $current = array_column($this->app->db->all(
            "SELECT m.company_id FROM pme_memberships m JOIN pme_companies c ON c.id=m.company_id
             JOIN pme_organizations o ON o.id=c.organization_id WHERE m.user_id=? AND m.active=1 AND c.organization_id=?
             AND c.status IN ('active','suspended') AND o.active=1 AND (?='' OR c.id=?)",
            [$user['id'],$organization,$context??'',$context??'']
        ), 'company_id');
        $secondary = array_values(array_diff($selected,[Installation::ID]));
        foreach ($secondary as $id) {
            $this->writeGrant($actor,$staff,$context,$user,$id,true);
        }
        foreach (array_diff($current,$secondary) as $id) {
            $this->writeGrant($actor,$staff,$context,$user,$id,false);
        }
        if (!$context) {
            $this->savePreference($user['id'],['principal_access'=>(int)(!empty($user['platform_admin']) || in_array(Installation::ID,$selected,true))]);
        }
        $this->app->audit->log('staff.company_access_updated',$actor['id'],$context,['user_id'=>$user['id'],'companies'=>$selected]);
    }

    public function change(array $actor, array $staff, ?string $context, ?array $user, string $company, bool $grant): void
    {
        $this->validate($actor,$context,[$company],$user['id'] ?? null);
        if (!$user && !$grant && $company !== Installation::ID) {
            return;
        }
        if ($grant || !$user) {
            $user = $this->identity($staff,$context);
        }
        $this->validate($actor,$context,[$company],$user['id']);
        if ($company === Installation::ID) {
            if (!$grant && !empty($user['platform_admin'])) {
                throw new Failure('principal_protected','O acesso do administrador global à empresa principal é obrigatório.',403);
            }
            $this->app->db->transaction(function () use ($actor,$user,$grant) {
                $this->savePreference($user['id'],['principal_access'=>(int)$grant]);
                $this->app->audit->log('staff.principal_access_updated',$actor['id'],null,['user_id'=>$user['id'],'active'=>$grant]);
            });
            return;
        }
        $this->writeGrant($actor,$staff,$context,$user,$company,$grant);
    }

    private function writeGrant(array $actor, array $staff, ?string $context, array $user, string $id, bool $grant): void
    {
        $lock = new AdvisoryLock($this->app, 'company:'.$id);
        $organization = $this->companyScope($actor,$context,$user['id']);
        if (!$this->companyInScope($id,$organization,$context)) {
            throw new Failure('membership_scope','Esta empresa está fora do escopo do colaborador.',403);
        }
        if (!$grant) {
            $this->app->db->transaction(function () use ($actor,$user,$id) {
                $this->app->db->exec('UPDATE pme_memberships SET active=0 WHERE user_id=? AND company_id=?',[$user['id'],$id]);
                $this->app->db->exec('DELETE FROM pme_sessions WHERE user_id=? AND company_id=?',[$user['id'],$id]);
                $this->app->db->exec('UPDATE pme_tokens SET revoked=1 WHERE user_id=? AND company_id=?',[$user['id'],$id]);
                $this->app->db->exec('DELETE FROM pme_tickets WHERE user_id=? AND company_id=?',[$user['id'],$id]);
                $this->app->db->exec('DELETE FROM pme_switch_tickets WHERE user_id=? AND (source_company=? OR target_company=?)',[$user['id'],$id,$id]);
                $this->app->audit->log('membership.revoked',$actor['id'],$id,['user_id'=>$user['id']]);
            });
            return;
        }

        $localId = $context === $id ? (int)$staff['staffid'] : $this->ensureCompanyStaff($staff,$user,$this->app->catalog->company($id));
        $this->app->db->transaction(fn() => $this->saveGrant($actor,$id,$user,$localId));
    }

    private function saveGrant(array $actor, string $id, array $user, int $localId): void
    {
        $this->app->db->exec('DELETE FROM pme_memberships WHERE company_id=? AND user_id=?',[$id,$user['id']]);
        $this->app->db->exec('INSERT INTO pme_memberships(company_id,user_id,staff_id,active) VALUES(?,?,?,1)',[$id,$user['id'],$localId]);
        $this->app->audit->log('membership.granted',$actor['id'],$id,['user_id'=>$user['id'],'staff_id'=>$localId]);
    }

    /** The bulk operation holds the company lock and writes the local staff row first. */
    public function completeBulkGrant(array $actor, string $company, array $user, int $staffId): void
    {
        $this->validate($actor, null, [$company], $user['id']);
        $current = $this->app->db->one(
            'SELECT staff_id,active FROM pme_memberships WHERE company_id=? AND user_id=?', [$company,$user['id']]
        );
        if (!$current || !(int)$current['active'] || (int)$current['staff_id'] !== $staffId) {
            $this->saveGrant($actor, $company, $user, $staffId);
        }
    }

    public function ensureCompanyStaff(array $staff, array $user, array $company, ?\PDO $pdo = null): int
    {
        $pdo ??= $this->app->storage($company['mode'])->connect($this->app->vault->open($company['secrets'])['connection']);
        $table = Id::identifier($company['table_prefix'].'staff');
        $q = $pdo->prepare('SELECT staffid,active FROM `'.$table.'` WHERE LOWER(email)=?');
        $q->execute([$user['email']]);
        $local = $q->fetch(\PDO::FETCH_ASSOC);
        if ($local) {
            if (!(int)$local['active']) {
                throw new Failure('staff_disabled','Ative o colaborador em '.$company['name'].' antes de liberar o acesso.');
            }
            return (int)$local['staffid'];
        }
        $q = $pdo->prepare('INSERT INTO `'.$table.'` (email,firstname,lastname,password,datecreated,active,admin,is_not_staff) VALUES(?,?,?,?,?,1,0,0)');
        $q->execute([$user['email'],$staff['firstname'],$staff['lastname'],$staff['password'],date('Y-m-d H:i:s')]);
        return (int)$pdo->lastInsertId();
    }
}
