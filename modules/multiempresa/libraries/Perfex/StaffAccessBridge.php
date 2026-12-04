<?php
declare(strict_types=1);
namespace Multiempresa\Perfex;

use Multiempresa\Application\{App,StaffAccess,Installation};
use Multiempresa\Domain\Failure;

final class StaffAccessBridge
{
    private static bool $registered=false;
    private static string $staffId='';
    private static ?array $pending=null;
    public static function register(): void
    {
        // Installers run without an interactive identity and must not grant employee access.
        if(self::$registered||!empty($GLOBALS['pme_worker'])){return;}self::$registered=true;
        hooks()->add_action('staff_member_edit_view_profile',static function($id){self::$staffId=(string)$id;});
        hooks()->add_action('staff_render_permissions',[self::class,'render']);
        hooks()->add_filter('before_create_staff_member',[self::class,'filter'],5,1);
        hooks()->add_filter('before_update_staff_member',[self::class,'filter'],5,2);
        hooks()->add_action('before_delete_staff_member',[self::class,'guardManagement']);
        hooks()->add_filter('before_staff_status_change',static function($status){self::guardManagement();return $status;},5,2);
        hooks()->add_action('staff_member_created',[self::class,'created']);
    }
    private static function environment(): array
    {
        $app=$GLOBALS['pme_app']??App::environment();$ctx=$GLOBALS['pme_context']??null;
        if($ctx){$actor=$app->auth->refresh($ctx->principal['user_id']);}
        else{$actor=$app->auth->syncNative((int)get_staff_user_id());}
        return [$app,$actor,$ctx?->companyId];
    }
    public static function render(): void
    {
        if (!is_admin()) {
            return;
        }
        $context = $GLOBALS['pme_context'] ?? null;
        $app = $GLOBALS['pme_app'] ?? App::environment();
        $url = $context ? $context->baseUrl.'__pme/staff-companies' : admin_url('multiempresa/staff_companies');
        $security = get_instance()->security;
        $csrfName = $context ? 'csrf' : $security->get_csrf_token_name();
        $csrf = $context ? $context->principal['csrf'] : $security->get_csrf_hash();
        $assets = $app->config['native_url'].'modules/multiempresa/assets/';
        $version = Version::current();
        $staffId = (int)self::$staffId > 0 ? self::$staffId : '';
        $e = static fn($value) => htmlspecialchars((string)$value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
        include dirname(__DIR__, 2).'/views/staff_companies.php';
    }
    public static function guardManagement(): void
    {
        [$app,$actor,$context]=self::environment();if($context&&empty($actor['platform_admin'])&&!(new \Multiempresa\Application\UserPolicies($app))->get()['tenant_staff_management']){show_error(\Multiempresa\Http\TenantError::message(403),403);exit;}
    }
    public static function filter(array $data,$id=null): array
    {
        self::guardManagement();
        [$app,$actor,$context]=self::environment();$service=new StaffAccess($app);
        try{$service->assertEmailScope((string)($data['email']??''),$context);}catch(Failure $e){show_error(htmlspecialchars(self::feedback($app,$actor,$context,$e),ENT_QUOTES,'UTF-8'),$e->status);exit;}
        $present=array_key_exists('multiempresa_access_present',$data);$selected=$data['multiempresa_companies']??[];
        unset($data['multiempresa_access_present'],$data['multiempresa_companies']);
        if(!$present){return $data;}
        if(!is_admin()||!is_array($selected)){show_error('Você não pode alterar o acesso às empresas.',403);exit;}
        try{
            [$app,$actor,$context]=self::environment();$service=new StaffAccess($app);
            $target=null;if($id){$targetStaff=get_instance()->db->where('staffid',(int)$id)->get(db_prefix().'staff')->row_array();$target=$context?($app->db->one('SELECT id FROM pme_users WHERE email=?',[strtolower($targetStaff['email']??'')])['id']??null):($app->db->one('SELECT id FROM pme_users WHERE native_staff_id=?',[(int)$id])['id']??null);}
            $selected=$service->validate($actor,$context,$selected,$target);
            if($id){
                $staff=get_instance()->db->where('staffid',(int)$id)->get(db_prefix().'staff')->row_array();
                if(!$staff){throw new Failure('staff_missing','Colaborador não encontrado.',404);}
                // A permissions-only save may not emit staff_member_updated in Perfex.
                $service->apply($actor,$staff,$context,$selected);
            }else{self::$pending=[$actor,$context,$selected];}
        }catch(Failure $e){show_error(htmlspecialchars(self::feedback($app,$actor,$context,$e),ENT_QUOTES,'UTF-8'),$e->status);exit;}
        return $data;
    }
    public static function created($id): void
    {
        $app=$GLOBALS['pme_app']??App::environment();$staff=get_instance()->db->where('staffid',(int)$id)->get(db_prefix().'staff')->row_array();
        if(!self::$pending){
            [$app,$actor,$context]=self::environment();$service=new StaffAccess($app);$policy=(new \Multiempresa\Application\UserPolicies($app))->get();
            try{$user=$service->identity($staff,$context);if(!$context){$service->savePreference($user['id'],['principal_access'=>(int)(!empty($user['platform_admin'])||$policy['central_staff_primary_default'])]);}elseif($policy['tenant_new_staff_access']){$service->apply($actor,$staff,$context,[$context]);}}catch(Failure $e){set_alert('warning','Colaborador salvo. '.self::feedback($app,$actor,$context,$e));}return;
        }
        [$actor,$context,$selected]=self::$pending;self::$pending=null;
        try{(new StaffAccess($app))->apply($actor,$staff,$context,$selected);}
        catch(Failure $e){set_alert('warning','Colaborador salvo. '.self::feedback($app,$actor,$context,$e));}
    }
    private static function feedback(App $app,array $actor,?string $context,Failure $e): string
    {
        if(!$context){return $e->getMessage();}
        try{(new \Multiempresa\Application\ExecutionLog($app))->record('staff.access','failed',$actor['id'],$context,null,null,\Multiempresa\Application\ExecutionLog::exception($e));}catch(\Throwable){error_log('Staff access diagnosis could not be recorded.');}
        return \Multiempresa\Http\TenantError::message($e->status);
    }

}
