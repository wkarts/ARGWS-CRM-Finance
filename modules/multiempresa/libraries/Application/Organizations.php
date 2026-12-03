<?php
declare(strict_types=1);
namespace Multiempresa\Application;
use Multiempresa\Domain\Failure;
use Multiempresa\Integration\{Cloudflare,CustomHostnames,DomainReadiness};
use Multiempresa\Infrastructure\{AdvisoryLock,HttpClient};

final class Organizations
{
    public function __construct(
        private App $app,
        private ?DomainReadiness $readiness = null,
        private ?Cloudflare $cloudflare = null
    ) {}
    public function detail(array $actor,string $id): array
    {
        $this->app->catalog->assertManager($actor,$id);$r=$this->app->db->one('SELECT * FROM pme_organizations WHERE id=?',[$id])??throw new Failure('organization_missing','Organização não encontrada.',404);
        $c=$this->app->db->one('SELECT * FROM pme_organization_config WHERE organization_id=?',[$id]);$r['configuration']=$c?json_decode($c['data'],true,32,JSON_THROW_ON_ERROR):[];$r['status']=$c['status']??'draft';$r['resources']=(new Resources($this->app))->publicList($id);$r['companies']=$this->app->db->all('SELECT id,name,slug,status FROM pme_companies WHERE organization_id=? ORDER BY name',[$id]);$installation=(new Installation($this->app))->get();$r['installation']=$installation['organization_id']===$id?$installation:null;return $r;
    }
    public function grid(array $actor,array $query): array
    {
        $where=['1=1'];$args=[];if(empty($actor['platform_admin'])){$where[]="EXISTS(SELECT 1 FROM pme_org_members om WHERE om.organization_id=o.id AND om.user_id=? AND om.role='admin')";$args[]=$actor['id'];$where[]='o.id=?';$args[]=$this->app->catalog->organizationFor($actor['id'])??'';}
        if(!empty($query['search'])){$where[]="(LOWER(o.name) LIKE ? ESCAPE '!' OR LOWER(o.slug) LIKE ? ESCAPE '!')";$q='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower(mb_substr($query['search'],0,120))).'%';array_push($args,$q,$q);}
        if(($query['status']??'')!==''){$where[]="COALESCE(oc.status,'draft')=?";$args[]=$query['status'];}else{$where[]="COALESCE(oc.status,'draft')<>'removed'";}
        $from=' FROM pme_organizations o LEFT JOIN pme_organization_config oc ON oc.organization_id=o.id WHERE '.implode(' AND ',$where);$total=(int)$this->app->db->one('SELECT COUNT(*) AS total'.$from,$args)['total'];
        $size=in_array((int)($query['size']??20),[10,20,50,100],true)?(int)($query['size']??20):20;$pages=max(1,(int)ceil($total/$size));$page=max(1,min($pages,(int)($query['page']??1)));$sort=['name'=>'o.name','slug'=>'o.slug','status'=>"COALESCE(oc.status,'draft')"][$query['sort']??'name']??'o.name';$direction=($query['direction']??'asc')==='desc'?'DESC':'ASC';
        $rows=$this->app->db->all("SELECT o.*,COALESCE(oc.status,'draft') AS status,oc.data,(SELECT COUNT(*) FROM pme_companies c WHERE c.organization_id=o.id AND c.status<>'removed') AS company_count".$from.' ORDER BY '.$sort.' '.$direction.',o.id LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args);
        $installation=(new Installation($this->app))->get();foreach($rows as &$row){$row['installation']=$installation['organization_id']===$row['id']?$installation:null;$row['configuration']=$row['data']?json_decode($row['data'],true,32,JSON_THROW_ON_ERROR):[];unset($row['data']);}return ['rows'=>$rows,'total'=>$total,'pages'=>$pages,'page'=>$page,'size'=>$size];
    }
    public function save(array $actor,array $input): array
    {
        $externalBase = null;
        if (array_key_exists('external_base_domain', $input)) {
            if (empty($actor['platform_admin'])) {
                throw new Failure('platform_admin', 'Somente o administrador global pode definir o domínio da organização.', 403);
            }
            $externalBase = trim((string)$input['external_base_domain']);
            if ($externalBase !== '') {
                $externalBase = GlobalSettings::dnsDomain($externalBase);
                HttpClient::validateUrl('https://'.$externalBase.'/');
            }
        }
        $companyDomains = null;
        if (array_key_exists('company_domains', $input)) {
            if (empty($actor['platform_admin']) || !is_array($input['company_domains'])) {
                throw new Failure('dns_company_domains', 'Somente o administrador global pode definir domínios de empresas.', 403);
            }
            $companyDomains = [];
            foreach ($input['company_domains'] as $companyId => $hostname) {
                if (!is_string($hostname)) {
                    throw new Failure('dns_domain', 'Informe um domínio por empresa.');
                }
                if (trim($hostname) !== '') {
                    $hostname = GlobalSettings::dnsDomain($hostname);
                    HttpClient::validateUrl('https://'.$hostname.'/');
                    $companyDomains[(string)$companyId] = $hostname;
                }
            }
        }
        $id=(string)($input['id']??'');$lock=new AdvisoryLock($this->app,'organizations');
        if($id===''){$id=$this->app->catalog->createOrganization($actor,(string)($input['name']??''),(string)($input['slug']??''));}
        $organizationLock=new AdvisoryLock($this->app,'organization:'.$id);
        $row=$this->detail($actor,$id);if($row['status']==='removed'){throw new Failure('organization_removed','Organização removida.');}
        $name=Catalog::name((string)($input['name']??$row['name']));$config=$row['configuration'];
        $cfg=(new GlobalSettings($this->app))->get()['dns'];if($cfg['enabled']&&$cfg['per_organization_target']&&array_key_exists('target',$input)&&trim((string)$input['target'])!==''){$config['target']=GlobalSettings::target($cfg['type'],(string)$input['target']);}
        // DNS changes are applied only by the explicit DNS operation, with its own preview.
        if ($externalBase !== null) {
            $config['external_base_domain'] = $externalBase;
        }
        if ($companyDomains !== null) {
            $ids = array_column($row['companies'], 'id');
            if (array_diff(array_keys($companyDomains), $ids)) {
                throw new Failure('organization_scope', 'Empresa de outra organização.', 403);
            }
            $config['company_domains'] = $companyDomains;
        }
        if (empty($config['applied_dns'])) {
            $config['host'] = $this->hostname($this->effectiveDns(['configuration' => $config], $cfg, true), $row['slug']);
        }
        $this->app->db->transaction(function()use($id,$name,$input,$row,$config){$this->app->db->exec('UPDATE pme_organizations SET name=?,active=? WHERE id=?',[$name,array_key_exists('active',$input)?(int)(bool)$input['active']:(int)$row['active'],$id]);$this->app->db->exec('DELETE FROM pme_organization_config WHERE organization_id=?',[$id]);$this->app->db->exec('INSERT INTO pme_organization_config(organization_id,data,status,updated_at) VALUES(?,?,?,?)',[$id,json_encode($config,JSON_THROW_ON_ERROR),$row['status'],time()]);});
        $this->app->audit->log('organization.updated',$actor['id'],null,['organization_id'=>$id,'fields'=>['name','active','target']]);return $this->detail($actor,$id);
    }
    public function hostname(array $cfg,string $org,?string $company=null): string
    {
        if(!GlobalSettings::customDns($cfg)||$cfg['base_domain']===''){return '';}$pattern=$company===null?$cfg['organization_pattern']:$cfg['company_pattern'];$label=str_replace(['{org}','{company}'],[$org,$company??''],$pattern);$host=$label.'.'.$cfg['base_domain'];
        if(strlen($label)>63||strlen($host)>190||!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)){throw new Failure('dns_name','O endereço gerado é inválido. Reduza os identificadores ou ajuste o padrão global.');}return $host;
    }
    /** Preserve the applied organization routing until an organization-wide impact plan changes it. */
    public function effectiveDns(array $organization,array $cfg,bool $applyChanges=false): array
    {
        $applied=$organization['configuration']['applied_dns']??null;
        if(!$applyChanges&&$applied){
            if(!empty($applied['enabled'])&&$cfg['zone_id']!==$applied['zone_id']){throw new Failure('dns_zone_changed','A zona global mudou. Revise os endereços na organização antes de continuar.');}
            $effective=array_replace($cfg,$applied);
            // A shared wildcard always uses the current installation-wide destination.
            if(!empty($effective['managed_wildcard_dns'])&&!empty($cfg['managed_wildcard_dns'])&&$effective['base_domain']===$cfg['base_domain']){foreach(['type','target','ttl','proxied','managed_wildcard_target'] as $key){$effective[$key]=$cfg[$key];}}
            return $effective;
        }
        $cfg['company_domains'] = $organization['configuration']['company_domains'] ?? [];
        $externalBase = $organization['configuration']['external_base_domain'] ?? '';
        if ($externalBase !== '') {
            return array_replace($cfg, [
                'base_domain' => $externalBase,
                'address_mode' => 'company',
                'enabled' => false,
                'manual_confirmed' => true,
                'custom_hostname_enabled' => false,
                'managed_wildcard_dns' => false,
                'per_organization_target' => false,
                'target' => '',
            ]);
        }
        $cfg['target']=$cfg['per_organization_target']?($organization['configuration']['target']??''):$cfg['target'];
        return $cfg;
    }
    public function dnsAddresses(array $organization, array $cfg, array $companies): array
    {
        $hosts = [['host' => $this->hostname($cfg, $organization['slug']), 'company' => null]];
        if ($cfg['address_mode'] === 'company') {
            foreach ($companies as $company) {
                if ($company['organization_id'] !== $organization['id']) {
                    throw new Failure('organization_scope', 'Empresa de outra organização.', 403);
                }
                $external = $cfg['company_domains'][$company['id']] ?? '';
                $hosts[] = ['host' => $external ?: $this->hostname($cfg, $organization['slug'], $company['slug']), 'company' => $company['id']];
            }
        }
        if (count(array_unique(array_column($hosts, 'host'))) !== count($hosts)) {
            throw new Failure('dns_collision', 'Dois cadastros foram configurados com o mesmo endereço.');
        }
        return $hosts;
    }

    public function provisionDns(
        array $actor,
        string $org,
        ?string $company = null,
        ?string $execution = null,
        ?array $snapshot = null,
        bool $applyChanges = false
    ): array {
        $organization = $this->detail($actor, $org);
        $cfg = $this->effectiveDns($organization, $snapshot ?? (new GlobalSettings($this->app))->get()['dns'], $applyChanges);
        if (!GlobalSettings::customDns($cfg)) {
            return ['configured' => true, 'managed' => false, 'message' => 'DNS opcional desativado. Acesso pelo endereço atual da aplicação.'];
        }
        if (!empty($cfg['dry_run'])) {
            return ['configured' => true, 'managed' => false, 'simulated' => true, 'message' => 'Simulação concluída. Nenhum registro ou endereço de acesso foi alterado.'];
        }

        $companies = [];
        if ($company !== null) {
            $companies[] = $this->app->catalog->company($company);
        } elseif ($applyChanges) {
            $companies = $this->app->db->all("SELECT id,slug,organization_id FROM pme_companies WHERE organization_id=? AND status IN ('active','suspended') ORDER BY id", [$org]);
        }
        $addresses = $this->dnsAddresses($organization, $cfg, $companies);
        $readiness = $this->readiness ?? new DomainReadiness($this->app);
        $cloudflare = $this->cloudflare ?? new Cloudflare($this->app);
        $configuration = $organization['configuration'];
        if ($cfg['address_mode'] === 'organization') {
            $configuration['pending_company_hosts'] = [];
        }

        // Reserve exact names before publishing DNS. An existing route keeps its verification.
        $readiness->reserveAll($addresses, $org);
        $wildcard = !empty($cfg['managed_wildcard_dns']);
        if ($cfg['enabled'] && $wildcard) {
            $cloudflare->ensure($cfg, $org, null, $addresses[0]['host'], $cfg['target'], $actor['id'], $execution);
        }
        foreach ($addresses as $address) {
            if ($cfg['enabled'] && !$wildcard && empty($cfg['company_domains'][$address['company'] ?? ''])) {
                $cloudflare->ensure($cfg, $org, $address['company'], $address['host'], $cfg['target'], $actor['id'], $execution);
            }
            if ($address['company'] !== null) {
                $configuration['pending_company_hosts'][$address['company']] = $address['host'];
            }
        }
        if ($applyChanges) {
            // Older manual records did not prove the HTTPS origin. Recheck them on explicit application.
            $mode = $organization['status'] === 'manual' ? 'legacy' : 'diagnostic';
            $configuration['recheck_hosts'] = array_fill_keys(array_column($addresses, 'host'), $mode);
        }
        $configuration['host'] = $addresses[0]['host'];
        $configuration['address_mode'] = $cfg['address_mode'];
        // Store the applied routing, without copying the token into the organization record.
        $configuration['applied_dns'] = array_intersect_key($cfg, array_flip([
            'enabled', 'manual_confirmed', 'zone_id', 'base_domain', 'organization_pattern', 'company_pattern',
            'address_mode', 'type', 'target', 'ttl', 'proxied', 'per_organization_target', 'managed_wildcard_dns',
            'managed_wildcard_target', 'custom_hostname_enabled', 'custom_hostname_origin', 'custom_hostname_ca', 'company_domains',
        ]));
        $state = $this->app->db->one('SELECT organization_id FROM pme_organization_config WHERE organization_id=?', [$org]);
        $status = empty($cfg['custom_hostname_enabled']) ? 'pending_domain' : 'pending_tls';
        $parameters = [json_encode($configuration, JSON_THROW_ON_ERROR), $status, time(), $org];
        if ($state) {
            $this->app->db->exec('UPDATE pme_organization_config SET data=?,status=?,updated_at=? WHERE organization_id=?', $parameters);
        } else {
            $this->app->db->exec('INSERT INTO pme_organization_config(data,status,updated_at,organization_id) VALUES(?,?,?,?)', $parameters);
        }

        // Check the newly created company first. Large bulk changes continue on the native cron.
        $focus = $company !== null && count($addresses) > 1 ? [$addresses[1], $addresses[0]] : $addresses;
        $pending = !$readiness->refreshOrganization($org, 2, $focus, $cfg, new CustomHostnames($this->app, $cloudflare));
        return [
            'configured' => true, 'organization_host' => $addresses[0]['host'],
            'company_host' => $configuration['pending_company_hosts'][$company ?? ''] ?? null,
            'managed' => $cfg['enabled'], 'https_pending' => $pending,
            'message' => $pending ? 'Endereços cadastrados. A validação de DNS e HTTPS continua automaticamente.' : 'Endereços validados e disponíveis.',
        ];
    }
}
