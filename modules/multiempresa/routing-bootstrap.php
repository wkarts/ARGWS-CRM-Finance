<?php
// Included in GLOBAL scope, before the native front controller defines its context.
if (PHP_SAPI === 'cli' || defined('PME_CONTEXT_READY')) { return; }
require_once __DIR__.'/autoload.php';
if (!is_file(\Multiempresa\Perfex\Installer::configPath())) { return; }
$pmePath=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$pmeConfig=require \Multiempresa\Perfex\Installer::configPath();
$pmeMount=rtrim(parse_url($pmeConfig['native_url'],PHP_URL_PATH)??'','/');
// Custom hosts share this front controller, but may never fall through into the principal CRM.
$pmeExpected=parse_url($pmeConfig['native_url']);$pmeHost=strtolower($_SERVER['HTTP_HOST']??'');
$pmeCentral = strtolower($pmeExpected['host'].(isset($pmeExpected['port']) ? ':'.$pmeExpected['port'] : ''));
$pmeNormalized = \Multiempresa\Integration\DomainReadiness::normalizeHost($pmeHost);
if($pmeNormalized!==\Multiempresa\Integration\DomainReadiness::normalizeHost($pmeCentral)){
    try{
        $app=\Multiempresa\Application\App::environment();\Multiempresa\Perfex\Installer::assertEnabled($app);
        $pmeHost=$pmeNormalized;
        $pmeDomain=$app->db->one('SELECT verified FROM pme_hosts WHERE host=?',[$pmeHost])??$app->db->one('SELECT verified FROM pme_organization_hosts WHERE host=?',[$pmeHost]);
        if($pmeDomain&&$pmePath==='/__pme_domain_check'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
            $challenge = $_GET['challenge'] ?? '';
            if (!is_string($challenge) || ($challenge !== '' && !preg_match('/\A[a-f0-9]{32}\z/', $challenge))) {
                throw new \Multiempresa\Domain\Failure('domain_challenge', 'Solicitação inválida.', 400);
            }
            header('Content-Type: application/json');
            header('Cache-Control: no-store, private');
            echo json_encode(['proof'=>(new \Multiempresa\Integration\DomainReadiness($app))->proof($pmeHost,$challenge)]);
            exit;
        }
        if(!$pmeDomain||!(int)$pmeDomain['verified']){throw new \Multiempresa\Domain\Failure('domain_pending','Endereço ainda não disponível. Use o endereço atual da aplicação.',421);}
        $pmeRoutingApp=$app;require __DIR__.'/tenant.php';exit;
    }catch(\Throwable $e){http_response_code($e instanceof \Multiempresa\Domain\Failure?$e->status:503);header('Cache-Control: no-store');header('Content-Type: text/plain; charset=utf-8');echo \Multiempresa\Http\TenantError::message($e instanceof \Multiempresa\Domain\Failure?$e->status:503);exit;}
}
unset($pmeExpected,$pmeHost,$pmeCentral,$pmeNormalized);

if(!is_string($pmePath)||!preg_match('~\A'.preg_quote($pmeMount,'~').'/([a-f0-9]{20})(?:/(.*))?\z~D',$pmePath,$pmeMatch)){unset($pmeConfig,$pmePath,$pmeMount,$pmeMatch);return;}
try{
    $app=\Multiempresa\Application\App::environment();
    $routes=new \Multiempresa\Application\CompanyRoutes($app);
    $target=$routes->resolve($pmeMatch[1]);
    if(!$target){throw new \Multiempresa\Domain\Failure('company_not_found','Empresa não encontrada.',404);}
    $expected=parse_url($app->config['native_url']);
    if(\Multiempresa\Integration\DomainReadiness::normalizeHost($_SERVER['HTTP_HOST']??'')!==\Multiempresa\Integration\DomainReadiness::normalizeHost($expected['host'].(isset($expected['port'])?':'.$expected['port']:''))){throw new \Multiempresa\Domain\Failure('unknown_host','Domínio não cadastrado.',421);}
    if($target!==\Multiempresa\Application\Installation::ID){$pmeRoutingApp=$app;require __DIR__.'/tenant.php';exit;}
    if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&preg_match('~\A(?:assets/|modules/[a-zA-Z0-9_]+/assets/|uploads/|media/)~',$pmeMatch[2]??'')){
        \Multiempresa\Http\Response::redirect($app->config['native_url'].$pmeMatch[2].(!empty($_SERVER['QUERY_STRING'])?'?'.$_SERVER['QUERY_STRING']:''));
    }
    $GLOBALS['pme_app']=$app;
    define('PME_PRIMARY_ROUTE',true);
    $assign_to_config['base_url']=$routes->url($target);
    $_SERVER['SCRIPT_NAME']=$pmeMount.'/'.$pmeMatch[1].'/index.php';
    $_SERVER['PHP_SELF']=$_SERVER['SCRIPT_NAME'];
    require_once __DIR__.'/libraries/Perfex/url_bridge.php';
}catch(\Throwable $e){
    http_response_code($e instanceof \Multiempresa\Domain\Failure?$e->status:503);
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
    \Multiempresa\Http\TenantError::render($e);exit;
}
unset($pmeConfig,$pmePath,$pmeMount,$pmeMatch,$expected,$target,$routes);
