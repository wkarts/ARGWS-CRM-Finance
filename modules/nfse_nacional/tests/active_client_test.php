<?php
declare(strict_types=1);
define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';class App_Model{public $db;}
require dirname(__DIR__).'/models/Nfse_nacional_model.php';
class ActiveClientModel extends Nfse_nacional_model {
    public $active=1;
    public function client(int $id):object{return (object)['active'=>$this->active];}
    public function recipientSelectionData(int $clientId,string $selection):array {if($selection==='recipient:999')throw new RuntimeException('missing');return ['recipient'=>['name'=>'TOMADOR REAL']];}
    public function document(int $id):array {return ['client_id'=>7,'draft_json'=>json_encode(['recipient'=>['name'=>'TOMADOR SALVO NO DOCUMENTO']])];}
}
$m=(new ReflectionClass(ActiveClientModel::class))->newInstanceWithoutConstructor();$m->db=new class{function where(...$x){return $this;}function get($t){return new class{function row_array(){return ['name'=>'BRL'];}};}};
function db_prefix(){return 'test_';}
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
$m->assertActiveClient(7);$m->assertInvoice((object)['clientid'=>7,'status'=>2,'currency'=>1]);
foreach([0,'0',null,'',2] as $active){$m->active=$active;$refused=false;try{$m->assertInvoice((object)['clientid'=>7,'status'=>2,'currency'=>1]);}catch(RuntimeException $e){$refused=str_contains($e->getMessage(),'Ative o cliente');}check($refused,'inactive/missing client must not emit');}
check($m->automationRecipientLabel(7,'recipient:8')==='TOMADOR REAL','resolve actual target name');
check($m->automationRecipientLabel(7,'recipient:8',6)==='TOMADOR SALVO NO DOCUMENTO','queue retains fiscal snapshot name');
check($m->automationRecipientLabel(7,'recipient:999')==='Tomador indisponível','missing recipient does not expose raw key');
check($m->automationRecipientLabel(7,'*')==='Todos os tomadores','all recipients selection preserved');
check($m->automationRecipientLabel(8,'recipient:8',6)==='Tomador indisponível','do not display another client snapshot');
echo "OK: active-client submission guards, recipient names, snapshots and client isolation.\n";
