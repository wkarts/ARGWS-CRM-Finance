<?php
// HTTP regression harness. Uses the upstream MX router and real module controllers;
// only Perfex session, output and database services are synthetic and read-only.
require __DIR__.'/package_public_context.php';
define('APPPATH',__DIR__.'/');define('EXT','.php');
class CI_Router {public $directory,$config;}
define('ADMIN_URI', 'admin');
define('APP_MODULES_PATH', dirname(__DIR__, 3) . '/');
$CFG = new class { public function item($key) { return null; } };
$nativeRouter = dirname(__DIR__, 4) . '/application/third_party/MX/Router.php';
$finance = is_file($nativeRouter);
require $finance ? $nativeRouter : __DIR__ . '/mx/Router.php';
header('X-Fixture-Router: ' . ($finance ? 'Finance' : 'MX'));
Modules::$locations=[dirname(__DIR__,3).'/'=>'../'];
function is_staff_logged_in(){return ($GLOBALS['fixture147']['logged_in']??true)===true;}
function is_admin(){return ($GLOBALS['fixture147']['allowed']??true)===true;}
function staff_can($action,$module){return false;}
function get_staff_user_id(){return $GLOBALS['fixture147']['staff']??7;}
function access_denied($area){http_response_code(403);echo 'Sem permissão';}
function html_escape($value){return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
class AdminController {public $input,$output;}
require dirname(__DIR__,2).'/controllers/Nfse_nacional.php';
require dirname(__DIR__,2).'/controllers/Package_download.php';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(isset($_GET['__pme_route'])&&is_string($_GET['__pme_route'])){$path=explode('?',$_GET['__pme_route'],2)[0];}
$path=preg_replace('~^/tenant-a/(?:index\.php/)?~','/',$path);
$admin=str_starts_with($path,'/admin/');if($admin && !$finance){$path=substr($path,6);}
$router=new MX_Router();$router->config=new class {function item($name){return '';}};
$segments=$router->locate(explode('/',trim($path,'/')));
if(!$segments){http_response_code(404);exit;}
$class=ucfirst($segments[0]);$method=$segments[1]??'index';
header('X-Fixture-Controller: '.$class.'::'.$method);
if($class==='Package_download'&&$method==='index'){(new Package_download())->index($segments[2]??'');exit;}
if(!$admin||$class!=='Nfse_nacional'||!in_array($method,['package_download','package_report'],true)){http_response_code(404);exit;}
if(!is_staff_logged_in()){http_response_code(403);exit;}
$reflection=new ReflectionClass(Nfse_nacional::class);$controller=$reflection->newInstanceWithoutConstructor();
$controller->input=new PublicInput147();$controller->output=new PublicOutput147();
$reflection->getProperty('fiscal')->setValue($controller,new PublicModel147());
$controller->$method();echo $controller->output->body;
