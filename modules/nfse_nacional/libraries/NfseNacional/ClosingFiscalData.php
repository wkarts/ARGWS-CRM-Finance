<?php
declare(strict_types=1);
namespace NfseNacional;

/** Read-only projection of authorized XML. Missing values stay missing; no IBPT/defaults. */
final class ClosingFiscalData
{
    public const MONEY = [
        'discount_unconditional'=>'Desconto incondicionado', 'discount_conditional'=>'Desconto condicionado',
        'iss_adjustment'=>'Ajustes da base do ISSQN', 'municipal_benefit'=>'Benefício municipal',
        'iss_own'=>'ISSQN próprio', 'unallocated_retained'=>'Retenções sem detalhamento', 'ibs_cbs'=>'Total IBS e CBS',
        'iss_base'=>'Base do ISSQN', 'iss_amount'=>'ISSQN', 'iss_retained'=>'ISSQN retido',
        'federal_base'=>'Base PIS/COFINS', 'pis'=>'PIS - apuração própria', 'cofins'=>'COFINS - apuração própria',
        'irrf'=>'IRRF retido', 'inss'=>'Contribuição previdenciária retida', 'social_retained'=>'Contribuições sociais retidas',
        'total_retained'=>'Total de retenções', 'net'=>'Valor líquido', 'ibs_base'=>'Base IBS/CBS',
        'ibs_uf'=>'IBS estadual', 'ibs_municipal'=>'IBS municipal', 'ibs'=>'Total IBS', 'cbs'=>'CBS', 'total_nf'=>'Total com IBS/CBS',
    ];
    public static function read(NfseDocument $note): array
    {
        $dps='DPS/infDPS/'; $v=$dps.'valores/'; $fed=$v.'trib/tribFed/';
        $paths=[
            'discount_unconditional'=>$v.'vDescCondIncond/vDescIncond', 'discount_conditional'=>$v.'vDescCondIncond/vDescCond',
            'iss_adjustment'=>'valores/vCalcAjusteBCISSQN', 'municipal_benefit'=>'valores/vCalcBM',
            'iss_base'=>'valores/vBC', 'iss_amount'=>'valores/vISSQN', 'federal_base'=>$fed.'piscofins/vBCPisCofins',
            'pis'=>$fed.'piscofins/vPis', 'cofins'=>$fed.'piscofins/vCofins', 'irrf'=>$fed.'vRetIRRF',
            'inss'=>$fed.'vRetCP', 'social_retained'=>$fed.'vRetCSLL',
            'total_retained'=>'valores/vTotalRet', 'net'=>'valores/vLiq', 'ibs_base'=>'IBSCBS/valores/vBC',
            'ibs_uf'=>'IBSCBS/totCIBS/gIBS/gIBSUFTot/vIBSUF', 'ibs_municipal'=>'IBSCBS/totCIBS/gIBS/gIBSMunTot/vIBSMun',
            'ibs'=>'IBSCBS/totCIBS/gIBS/vIBSTot', 'cbs'=>'IBSCBS/totCIBS/gCBS/vCBS', 'total_nf'=>'IBSCBS/totCIBS/vTotNF',
        ];
        $result=[];
        foreach ($paths as $key=>$path) {
            $raw=$note->text($path); $result[$key]=$raw===''?null:self::normalize($raw);
        }
        foreach (['iss_rate'=>'valores/pAliqAplic','ibs_uf_rate'=>'IBSCBS/valores/uf/pAliqEfetUF',
            'ibs_municipal_rate'=>'IBSCBS/valores/mun/pAliqEfetMun','cbs_rate'=>'IBSCBS/valores/fed/pAliqEfetCBS'] as $key=>$path) {
            $value=$note->text($path);
            if ($value!=='' && !preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,4})?$/D',$value)) { throw new \RuntimeException('Alíquota inválida no XML do fechamento.'); }
            $result[$key]=$value===''?null:$value;
        }
        $result['retention']=$note->dpsText('valores/trib/tribMun/tpRetISSQN');
        $result['iss_retained']=$result['retention']==='1'?'0.00':(in_array($result['retention'],['2','3'],true)?$result['iss_amount']:null);
        foreach (['taxation'=>'valores/trib/tribMun/tribISSQN','social_retention'=>'valores/trib/tribFed/piscofins/tpRetPisCofins',
            'service_code'=>'serv/cServ/cTribNac','municipal_code'=>'serv/cServ/cTribMun','nbs'=>'serv/cServ/cNBS','series'=>'serie','dps_number'=>'nDPS'] as $key=>$path) {
            $result[$key]=$note->dpsText($path);
        }
        $result['incidence']=$note->text('xLocIncid') ?: $note->text('cLocIncid');
        return $result;
    }
    public static function minor(string $value): int
    {
        if (!preg_match('/^([0-9]{1,13})(?:\.([0-9]{1,2}))?$/D',$value,$m)) { throw new \RuntimeException('Valor monetário inválido no XML do fechamento.'); }
        return (int) ($m[1].str_pad($m[2]??'',2,'0'));
    }
    public static function normalize(string $value): string { return Decimal::fromMinor(self::minor($value)); }
    public static function money(int $minor): string
    {
        $raw=Decimal::fromMinor($minor);[$whole,$cents]=explode('.',$raw);
        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).','.$cents;
    }
    public static function value(array $document,string $key): ?string
    {
        if($key==='service_amount'){return (string)$document['service_amount'];}
        $f=$document['fiscal']??[];
        if($key==='iss_own'){
            if(($f['retention']??'')==='1'){return $f['iss_amount']??null;}
            return in_array($f['retention']??'',['2','3'],true)?'0.00':null;
        }
        if($key==='ibs_cbs'){return isset($f['ibs'],$f['cbs'])?Decimal::fromMinor(self::minor($f['ibs'])+self::minor($f['cbs'])):null;}
        if($key==='unallocated_retained'){
            if(!isset($f['total_retained'])){return null;}
            $parts=0;foreach(['iss_retained','inss','irrf','social_retained'] as $part){if(isset($f[$part])){$parts+=self::minor($f[$part]);}}
            $total=self::minor($f['total_retained']);
            return $total>=$parts?Decimal::fromMinor($total-$parts):null;
        }
        return $f[$key]??null;
    }
    /** Own PIS/COFINS never trigger the withholding annex; cancelled notes never enter it. */
    public static function retentionDocuments(array $documents): array
    {
        return array_values(array_filter($documents,static fn(array $d):bool=>($d['status']??'')==='authorized'&&ClosingReportGroups::retained($d)));
    }

    public static function retentionMismatch(array $d): bool
    {
        $f=$d['fiscal']??[];if(!isset($f['total_retained'])){return false;}
        $sum=0;foreach(['iss_retained','inss','irrf','social_retained'] as $key){if(isset($f[$key])){$sum+=self::minor($f[$key]);}}
        return $sum>self::minor($f['total_retained']);
    }
    public static function sum(array $documents,string $key): array
    {
        $sum=0;$known=0;
        foreach ($documents as $document) { $value=self::value($document,$key);if($value!==null){$sum+=self::minor($value);++$known;} }
        return ['sum'=>$sum,'known'=>$known,'missing'=>count($documents)-$known];
    }
    public static function totalLabel(array $documents,string $key): string
    {
        $s=self::sum($documents,$key);return $s['known']===0?'—':self::money($s['sum']).($s['missing']>0?'*':'');
    }
}
