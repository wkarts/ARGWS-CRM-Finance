<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../autoload.php';
use Multiempresa\Application\{App,GlobalSettings,GlobalSmtp};
use Multiempresa\Perfex\SmtpBridge;
use Multiempresa\Infrastructure\Schema;
use Multiempresa\Domain\Failure;

function verify($ok, string $name): void {
    if (!$ok) { throw new RuntimeException($name); }
}
function refuse(callable $action): void {
    try { $action(); } catch (Failure $e) { return; }
    throw new RuntimeException('Uma configuração não autorizada ou inválida foi aceita.');
}
function &get_instance() { return $GLOBALS['ci']; }
function log_message($level, $message) { $GLOBALS['smtp_log'][] = $message; }
function hooks() { return $GLOBALS['hooks']; }
function get_option($name) {
    $value = $GLOBALS['options'][$name] ?? '';
    return hooks()->apply_filters('get_option', $value, $name);
}
$mode = $argv[1] ?? 'global';
$state = sys_get_temp_dir().'/pme-smtp-'.bin2hex(random_bytes(8));
$app = new App(['central'=>['dsn'=>'sqlite::memory:'], 'state_dir'=>$state, 'root'=>dirname(__DIR__),
    'native_url'=>'https://primary.test/', 'master_key'=>base64_encode(random_bytes(32))]);
Schema::install($app->db,143);
$GLOBALS['test_app']=$app;
function multiempresa_app() { return $GLOBALS['test_app']; }
if (!in_array($mode, ['primary','primary-local'], true)) { $GLOBALS['pme_app']=$app; }
$GLOBALS['hooks'] = new class {
    private array $filters = [];
    function add_filter($name,$fn,...$unused) { $this->filters[$name][]=$fn; }
    function apply_filters($name,$value,...$args) {
        foreach ($this->filters[$name] ?? [] as $fn) { $value=$fn($value,...$args); }
        return $value;
    }
};
$GLOBALS['options'] = ['email_protocol'=>'smtp'];
if ($mode === 'local' || $mode === 'primary-local') { $GLOBALS['options'] += ['smtp_host'=>'empresa.test','smtp_email'=>'loja@empresa.test','smtp_password'=>'local-encrypted']; }
if ($mode === 'oauth') { $GLOBALS['options']['email_protocol']='google'; }
if ($mode === 'mail') { $GLOBALS['options']['email_protocol']='mail'; }
$GLOBALS['ci'] = (object) ['router'=>new class($mode) {
    public function __construct(private string $mode) {}
    function fetch_class() { return $this->mode === 'editor' ? 'settings' : 'emails'; }
    function fetch_method() { return 'index'; }
},'load'=>new class { function library($name) {} function helper($name) {} },
'email'=>new class { public array $config=[]; function initialize($config) { $this->config=$config; } }];
if ($mode === 'native-file') {
    get_instance()->email = new class {
        public string $smtp_host = 'mail.instalacao.test';
        public string $protocol = 'smtp';
        public array $config = [];
    };
}
if ($mode === 'empty-protocol') {
    $GLOBALS['options']['email_protocol'] = '';
    get_instance()->email = new class {
        public string $protocol = 'mail';
        public array $config = [];
        function initialize($config) { $this->config = $config; }
    };
}
$settings = new GlobalSettings($app);
if ($mode === 'environment') {
    $actor = ['platform_admin'=>true,'id'=>null];
    putenv('SMTP_ADDRESS=smtp.example.test');
    putenv('SMTP_PORT=465');
    putenv('SMTP_USERNAME=conta');
    putenv('MAILER_SENDER_EMAIL=Financeiro <contato@example.test>');
    putenv('SMTP_PASSWORD=');
    verify(!$settings->get(true)['smtp']['enabled'], 'SMTP autenticado incompleto fica desligado');
    putenv('SMTP_PASSWORD=temporary-one');
    $smtp = $settings->get(true)['smtp'];
    verify($smtp['enabled'] && $smtp['password_set'] && !isset($smtp['password']) && $smtp['sender_name']==='Financeiro'
        && $smtp['sender']==='contato@example.test' && $smtp['encryption']==='ssl', 'SMTP seguro herdado do ambiente');
    $settings->save($actor, ['smtp'=>$smtp + ['password'=>'']]);
    putenv('SMTP_PASSWORD=temporary-two');
    verify(GlobalSmtp::read($app)['password']==='temporary-two', 'Salvar formulário mantém rotação pelo ambiente');
    $app->db->exec('INSERT INTO pme_settings(name,value) VALUES(?,?)',['smtp_default',$app->vault->seal(GlobalSmtp::defaults())]);
    verify(GlobalSmtp::read($app)['enabled'], 'Padrão legado vazio também herda o ambiente');
    $settings->save($actor,['smtp'=>['enabled'=>false]]);
    verify(!GlobalSmtp::read($app)['enabled'], 'Desativação explícita preservada');
    $settings->save($actor,['smtp'=>['host'=>'manual.example.test','password'=>'manual-test','enabled'=>true]]);
    verify(GlobalSmtp::read($app)['host']==='manual.example.test', 'Personalização tem prioridade');
    $app->db->exec('DELETE FROM pme_settings WHERE name=?',['smtp_default']);
    putenv('SMTP_PORT=invalid');
    verify(!GlobalSmtp::read($app)['enabled'] && !empty($settings->get(true)['smtp']['environment_error']), 'Ambiente inválido mantém acesso ao painel');
    echo "OK SMTP ambiente\n"; exit;
}
verify(!$settings->get(true)['smtp']['enabled'], 'Padrão inicial desligado');
$actor=['platform_admin'=>true,'id'=>null];
$password='synthetic-secret-'.bin2hex(random_bytes(10));
$sample=['enabled'=>true,'host'=>'smtp.example.test','username'=>'service','sender'=>'finance@example.test','password'=>$password];
refuse(fn()=>$settings->save(['platform_admin'=>false],['smtp'=>$sample]));
refuse(fn()=>$settings->save($actor,['smtp'=>array_replace($sample,['password'=>''])]));
$saved=$settings->save($actor,['smtp'=>$sample])['smtp'];
verify($saved['password_set'] && !isset($saved['password']), 'Resposta sem senha');
verify(!str_contains(json_encode($app->db->all('SELECT value FROM pme_settings')), $password), 'Cofre cifrado');
$settings->save($actor,['smtp'=>['password'=>'','port'=>465]]);
verify(GlobalSmtp::read($app)['password']===$password, 'Edição mantém senha');
refuse(fn()=>$settings->save($actor,['smtp'=>['host'=>'outro.test']]));
if ($mode === 'relay') {
    $settings->save($actor,['smtp'=>['enabled'=>true,'username'=>'','clear_password'=>true,'encryption'=>'none']]);
    verify(!GlobalSmtp::visible(GlobalSmtp::read($app))['password_set'], 'Remoção explícita da senha');
    SmtpBridge::register();
    verify(get_instance()->email->config['smtp_auth'] === false && get_option('smtp_password') === '', 'Relay sem autenticação');
    echo "OK SMTP relay\n"; exit;
}
if ($mode === 'perfex-import') {
    $legacy = ['enabled'=>true, 'host'=>'smtp.perfex.test','port'=>587,'encryption'=>'tls',
        'username'=>'', 'password'=>$password, 'sender'=>'legacy@example.test'];
    $app->db->exec('DELETE FROM pme_settings WHERE name=?',['smtp_default']);
    $app->db->exec('UPDATE pme_settings SET value=? WHERE name=?',
        [$app->vault->seal(['smtp'=>$legacy,'users'=>['initial_admin'=>'current']]),'global_configuration']);
    GlobalSmtp::importLegacy($app); GlobalSmtp::importLegacy($app);
    $stored = GlobalSmtp::read($app);
    verify($stored['password']===$password && $stored['host']===$legacy['host'], 'Upgrade do SMTP Perfex');
    verify($settings->get()['users']['initial_admin']==='current' && !$settings->get(true)['smtp']['username'], 'Preferências preservadas');
    SmtpBridge::register();
    verify(get_instance()->email->config['smtp_user']===$legacy['sender'], 'Autenticação com o remetente');
    echo "OK SMTP perfex-import\n"; exit;
}
if ($mode === 'disabled') { $settings->save($actor,['smtp'=>['enabled'=>false]]); }
if ($mode === 'vault-error') {
    $app->db->exec('UPDATE pme_settings SET value=? WHERE name=?', ['invalido','smtp_default']);
}
SmtpBridge::register();
if ($mode === 'vault-error') { verify(count($GLOBALS['smtp_log']) === 1, 'Falha central registrada'); }
$inherit = in_array($mode,['global','primary','empty-protocol'],true);
verify((get_instance()->email->config['smtp_pass']??null)===($inherit?$password:null), 'Seleção do transporte');
verify(get_option('smtp_password') !== $password,'Segredo fora das opções públicas');
verify(get_option('smtp_email')===($inherit?$sample['sender']:($GLOBALS['options']['smtp_email']??'')), 'Remetente e edição local');
verify((hooks()->apply_filters('before_send_simple_email',['from_name'=>'Local'])['from_name']==='CRM')===$inherit, 'Nome do envio simples');
verify((hooks()->apply_filters('email_template_from_headers',['fromemail'=>'original'])['fromemail']===$sample['sender'])===$inherit,'Cabeçalho dos modelos');
echo "OK SMTP $mode\n";
