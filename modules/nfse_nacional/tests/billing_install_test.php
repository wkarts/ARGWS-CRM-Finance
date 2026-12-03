<?php
declare(strict_types=1);define('BASEPATH',__DIR__);require dirname(__DIR__).'/autoload.php';
$option=0;function get_option($key){return $GLOBALS['option'];}function update_option($key,$v){$GLOBALS['option']=(int)$v;}function db_prefix(){return 'install_';}function nfse_nacional_scope(){return str_repeat('a',64);}
$ci=new stdClass();$ci->db=new class {
 public array $rows=[['id'=>1,'name'=>'Carteira','active'=>1]];private array $where=[];
 function where($k,$v){$this->where[$k]=$v;return $this;}
 function select($columns){return $this;}
 function get($table){if($table==='install_options'){$this->where=[];return new class{function row_array(){return ['value'=>$GLOBALS['option']];}};} $rows=array_values(array_filter($this->rows,function($r){foreach($this->where as $k=>$v){if(($r[$k]??null)!=$v){return false;}}return true;}));$this->where=[];return new class($rows){function __construct(private array $rows){}function row_array(){return $this->rows[0]??null;}function result_array(){return $this->rows;}};}
};
$ci->payment_modes_model=new class {public int $adds=0;function add($data){$this->adds++;$GLOBALS['ci']->db->rows[]=array_replace($data,['id'=>2,'active'=>1]);return true;}};
$ci->load=new class {function model($name){}};function &get_instance(){return $GLOBALS['ci'];}
NfseNacional\InvoiceBilling::install();if($option!==2||NfseNacional\InvoiceBilling::modeId()!==2){throw new RuntimeException('Boolean success must not become native ID 1');}
NfseNacional\InvoiceBilling::install();if($ci->payment_modes_model->adds!==1){throw new RuntimeException('Install must be idempotent');}
$row=$ci->db->rows[1];if(isset($row['selected_by_default'])||$row['invoices_only']!=='on'){throw new RuntimeException('Mode must be invoice-only without global default');}
$option=1;if(NfseNacional\InvoiceBilling::modeId()!==0){throw new RuntimeException('Cash mode must never be treated as fiscal-only');}
NfseNacional\InvoiceBilling::install();if($option!==2||count($ci->db->rows)!==2){throw new RuntimeException('Repair link without duplicate or cash changes');}
echo "OK: 5 verificações de cadastro nativo booleano, ID real, padrão global, repetição e reparo.\n";
