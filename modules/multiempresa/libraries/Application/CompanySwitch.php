<?php
declare(strict_types=1);
namespace Multiempresa\Application;
use Multiempresa\Domain\{Failure,Id};
use Multiempresa\Http\Entry;

/** Company switches require explicit membership and a one-use authorization. */
final class CompanySwitch
{
    public function __construct(private App $app) {}
    public function issue(array $session,string $source,string $target): string
    {
        $to = $this->validateSwitch($session, $source, $target);
        $raw=Id::token();$this->app->db->exec('INSERT INTO pme_switch_tickets(token_hash,user_id,organization_id,source_company,target_company,auth_version,mfa,expires_at) VALUES(?,?,?,?,?,?,?,?)',[hash('sha256',$raw),$session['user_id'],$to['organization_id'],$source,$target,(int)$session['auth_version'],(int)$session['mfa'],time()+90]);return $raw;
    }

    public function fromInstallation(array $actor, string $target, string $requestHost): array
    {
        return $this->app->db->transaction(function () use ($actor, $target, $requestHost) {
            $company = (new Installation($this->app))->switchTarget($actor, $target);
            $url = $this->app->catalog->url($company);
            $local = Entry::localSwitch($this->app->config['native_url'], $url, $requestHost);
            return ['url' => $url, 'session' => $local ? $this->enter($actor, $target) : null];
        });
    }

    public function withinOrigin(array $session, string $source, string $target): array
    {
        return $this->app->db->transaction(function () use ($session, $source, $target) {
            $company = $this->validateSwitch($session, $source, $target);
            $destination = $this->enter($session, $target);
            if ($this->app->db->exec('DELETE FROM pme_sessions WHERE token_hash=? AND user_id=? AND company_id=? AND expires_at>?',
                [$session['token_hash'],$session['user_id'],$source,time()]) !== 1) {
                throw new Failure('switch_session', 'A sessão de origem expirou.', 403);
            }
            $this->app->audit->log('company.switched',$session['user_id'],$target,[
                'source_company'=>$source,'organization_id'=>$company['organization_id']
            ]);
            return $destination;
        });
    }

    private function enter(array $actor, string $target): array
    {
        // Both applications share this browser origin, so the proof stays on the server.
        $verifier = Id::token();
        $code = $this->app->auth->issueTicket($actor, $target, hash('sha256', $verifier));
        return $this->app->auth->consumeTicket($code, $target, $verifier);
    }

    private function validateSwitch(array $session, string $source, string $target): array
    {
        if($session['company_id']!==$source){throw new Failure('switch_source','Contexto de origem inválido.',403);}
        $from=$this->app->catalog->company($source);$to=$this->app->catalog->company($target);
        if($from['organization_id']!==$to['organization_id']){throw new Failure('organization_scope','A alternância permite somente empresas da mesma organização.',403);}
        $this->app->catalog->membership($session['user_id'],$source);
        $this->app->catalog->membership($session['user_id'],$target);if($to['status']!=='active'){throw new Failure('company_unavailable','Empresa indisponível.');}
        return $to;
    }
    public function pending(string $raw): array
    {
        return $this->app->db->one('SELECT * FROM pme_switch_tickets WHERE token_hash=? AND consumed=0 AND expires_at>?',[hash('sha256',$raw),time()])??throw new Failure('switch_expired','Seleção expirada. Selecione a empresa novamente.',403);
    }
    public function authorize(array $session,string $raw,string $challenge): array
    {
        $t=$this->pending($raw);if($t['user_id']!==$session['user_id']||$t['source_company']!==$session['company_id']||(int)$t['auth_version']!==(int)$session['auth_version']){throw new Failure('switch_identity','A seleção pertence a outra sessão.',403);}
        $target=$this->app->catalog->company($t['target_company']);$source=$this->app->catalog->company($t['source_company']);
        $this->app->catalog->membership($session['user_id'],$source['id']);
        if($target['organization_id']!==$t['organization_id']||$source['organization_id']!==$target['organization_id']){throw new Failure('organization_scope','A organização da empresa mudou. Selecione novamente dentro do mesmo grupo.',403);}
        return $this->app->db->transaction(function()use($session,$t,$target,$challenge){
            if($this->app->db->exec('UPDATE pme_switch_tickets SET consumed=1 WHERE token_hash=? AND consumed=0',[$t['token_hash']])!==1){throw new Failure('switch_expired','Seleção já utilizada.',403);}
            $code=$this->app->auth->issueTicket($session,$t['target_company'],$challenge);
            $this->app->db->exec('DELETE FROM pme_sessions WHERE token_hash=?',[$session['token_hash']]);
            $this->app->audit->log('company.switched',$session['user_id'],$target['id'],['source_company'=>$t['source_company'],'organization_id'=>$t['organization_id']]);return ['code'=>$code,'company'=>$target];
        });
    }
}
