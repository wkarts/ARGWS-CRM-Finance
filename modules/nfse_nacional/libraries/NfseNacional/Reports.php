<?php
declare(strict_types=1);
namespace NfseNacional;

/** Read-only reports: existing repositories retain company and native invoice access checks. */
final class Reports
{
    public function __construct(private $model, private $reader=null) {}
    public static function sources(): array {
        $out=[];
        foreach(['crm'=>'Documentos do CRM','issued'=>'Emitidas no ambiente nacional','received'=>'Recebidas'] as $key=>$label){
            if(nfse_nacional_can(Permissions::reportCapability($key)) && ($key==='crm'||nfse_nacional_can('national_view'))){$out[$key]=$label;}
        }
        return $out;
    }
    public static function filters(array $input): array {
        $sources=self::sources(); $f=[];
        foreach(['source','environment','status','date_from','date_to','search','basis','group'] as $key){$f[$key]=Config::text($input[$key]??'',$key==='search'?100:150);}
        $f['source']=$f['source']?: (array_key_first($sources)??'');
        if(!isset($sources[$f['source']])){throw new \RuntimeException('Sem permissão para consultar esta origem de relatório.',403);}
        if(!in_array($f['environment'],['1','2'],true)){throw new \InvalidArgumentException('Selecione o ambiente do relatório.');}
        if(!in_array($f['status'],['','draft','ready','authorized','cancelled','rejected','processing','uncertain'],true)){throw new \InvalidArgumentException('Situação inválida.');}
        $f['basis']=$f['basis']?:'competence'; $f['group']=$f['group']?:'documents';
        if(!in_array($f['basis'],['competence','emission'],true)||!in_array($f['group'],['documents','month','recipient','status'],true)){throw new \InvalidArgumentException('Selecione a data e o agrupamento do relatório.');}
        foreach(['date_from','date_to'] as $key){
            if($f[$key]===''){continue;} $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$f[$key]);
            if(!$date||$date->format('Y-m-d')!==$f[$key]){throw new \InvalidArgumentException('Informe um período válido.');}
        }
        if($f['date_from']!==''&&$f['date_to']!==''&&$f['date_from']>$f['date_to']){throw new \InvalidArgumentException('A data inicial deve anteceder a final.');}
        $f['page']=max(1,min(100000,(int)($input['page']??1))); return $f;
    }
    private function rows(array $f): \Generator {
        if($this->reader){yield from ($this->reader)($f);return;}
        if($f['source']==='crm'){
            for($offset=0;;$offset+=200){
                $page=$this->model->listDocuments(['environment'=>$f['environment'],'status'=>$f['status'],'search'=>$f['search'],'_report_scan'=>true,'_offset'=>$offset]);
                foreach($page['rows'] as $row){yield $row;} if($page['raw_count']<200){break;}
            }
        }else{
            $repository=new NationalRepository($this->model);
            $query=['environment'=>$f['environment'],'search'=>$f['search'],'status'=>in_array($f['status'],['authorized','cancelled'],true)?$f['status']:''];
            // A non-national situation yields no national documents, rather than silently changing the filter.
            if($f['status']!==''&&!in_array($f['status'],['authorized','cancelled'],true)){return;}
            for($page=1;;$page++){
                $data=$repository->list($f['source'],$query,$page,200); foreach($data['rows'] as $row){yield $row;} if($page>=$data['pages']){break;}
            }
        }
    }
    public function build(array $f,?callable $export=null): array {
        $f=self::filters($f);
        $rows=[];$groups=[];$summary=[];$total=0;$start=($f['page']-1)*50;
        foreach($this->rows($f) as $row){
            $date=substr((string)($row[$f['basis']==='competence'?'competence':($f['source']==='crm'?'created_at':'issued_at')]??''),0,10);
            if(($f['date_from']!==''&&$date<$f['date_from'])||($f['date_to']!==''&&$date>$f['date_to'])){continue;}
            $status=(string)($row['status']??'draft'); $amount=Decimal::minor($row['service_amount']??'0');
            if(!isset($summary[$status])){$summary[$status]=['count'=>0,'amount'=>0];} $summary[$status]['count']++;$summary[$status]['amount']+=$amount;
            $row['report_date']=$date; $row['recipient_name']=trim((string)($row['recipient_name']??''))?:'Tomador não registrado';
            if($f['group']==='documents'){
                if($export){$export($row);} elseif($total>=$start&&count($rows)<50){$rows[]=$row;}
            }else{
                $label=match($f['group']){'month'=>strlen($date)===10?substr($date,0,7):'Sem data','recipient'=>$row['recipient_name'],default=>nfse_nacional_status_label($status)};
                $key=$f['group']==='recipient'?$label.'|'.($row['recipient_tax_id']??''):$label;
                if(!isset($groups[$key])){$groups[$key]=['label'=>$label,'tax_id'=>$f['group']==='recipient'?($row['recipient_tax_id']??''):'','count'=>0,'authorized'=>0,'cancelled'=>0,'pending'=>0];}
                $groups[$key]['count']++;$bucket=match($status){'authorized'=>'authorized','cancelled'=>'cancelled',default=>'pending'};$groups[$key][$bucket]+=$amount;
            }
            $total++;
        }
        if($f['group']!=='documents'){
            uasort($groups,static fn($a,$b)=>strnatcasecmp($a['label'],$b['label']));$totalGroups=count($groups);
            if($export){foreach($groups as $row){$export($row);}} else {$rows=array_slice(array_values($groups),$start,50);}
        }else{$totalGroups=$total;}
        return ['rows'=>$rows,'summary'=>$summary,'total'=>$total,'groups'=>$totalGroups,'pages'=>max(1,(int)ceil($totalGroups/50)),'page'=>$f['page']];
    }
    public static function csvCell($value): string {
        $value=(string)($value??''); return preg_match('/^[\s]*[=+@\-]/u',$value)?"'".$value:$value;
    }
}
