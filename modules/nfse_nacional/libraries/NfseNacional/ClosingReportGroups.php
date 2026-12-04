<?php
declare(strict_types=1);
namespace NfseNacional;

/** Stable grouping of immutable XML snapshots. Every invoice belongs to exactly one leaf. */
final class ClosingReportGroups
{
    public const TYPES=['synthetic'=>'Sintético','analytical'=>'Analítico'];
    public static function type($value): string
    {
        if(!is_string($value)||!isset(self::TYPES[$value])){throw new \InvalidArgumentException('Selecione o relatório sintético ou analítico.');}
        return $value;
    }
    public static function retained(array $document): bool
    {
        $f=$document['fiscal']??[];
        if(in_array($f['retention']??'',['2','3'],true)||in_array($f['social_retention']??'',['1','3','4','5','6','7','8','9'],true)){return true;}
        foreach(['iss_retained','inss','irrf','social_retained','total_retained'] as $key){if(isset($f[$key])&&ClosingFiscalData::minor($f[$key])>0){return true;}}
        return false;
    }
    public static function groups(array $documents): array
    {
        $tree=[];
        foreach($documents as $d){
            if(!in_array($d['direction']??'',['issued','received','both'],true)||!in_array($d['status']??'',['authorized','cancelled'],true)){throw new \InvalidArgumentException('Papel ou situação inválidos no fechamento.');}
            $f=$d['fiscal']??[];$key=json_encode([(string)($f['service_code']??''),(string)($f['municipal_code']??'')],JSON_THROW_ON_ERROR);
            $tree[$d['direction']][$d['status']][$key][self::retained($d)?'with':'without'][]=$d;
        }
        $result=[];
        foreach(['issued'=>'Emitidas','received'=>'Recebidas','both'=>'Emitidas e recebidas (documento único)'] as $direction=>$directionLabel){
            foreach(['authorized'=>'Autorizadas','cancelled'=>'Canceladas - fora da apuração'] as $status=>$statusLabel){
                $services=$tree[$direction][$status]??[];if(!$services){continue;}
                uksort($services,static function($a,$b){[$an,$am]=json_decode($a,true);[$bn,$bm]=json_decode($b,true);return strnatcmp($an,$bn)?:strcmp($an,$bn)?:strnatcmp($am,$bm)?:strcmp($am,$bm);});
                $group=['direction'=>$direction,'status'=>$status,'label'=>$directionLabel.' / '.$statusLabel,'services'=>[],'documents'=>[]];
                foreach($services as $key=>$buckets){
                    [$national,$municipal]=json_decode($key,true);
                    $label='Serviço '.($national!==''?$national:'não informado no XML').($municipal!==''?' | Municipal '.$municipal:'');
                    $service=['label'=>$label,'national_code'=>$national,'municipal_code'=>$municipal,'retentions'=>[],'documents'=>[]];
                    foreach(['without'=>'Sem retenção informada','with'=>'Com retenção'] as $retention=>$retentionLabel){
                        $rows=$buckets[$retention]??[];if(!$rows){continue;}
                        usort($rows,static fn($a,$b)=>strnatcmp((string)$a['nfse_number'],(string)$b['nfse_number'])
                            ?:strcmp((string)$a['nfse_number'],(string)$b['nfse_number'])
                            ?:strnatcmp((string)($a['fiscal']['series']??''),(string)($b['fiscal']['series']??''))
                            ?:strcmp((string)($a['fiscal']['series']??''),(string)($b['fiscal']['series']??''))
                            ?:strcmp((string)($a['access_key']??''),(string)($b['access_key']??'')));
                        $service['retentions'][]=['label'=>$retentionLabel,'documents'=>$rows];
                        $service['documents']=array_merge($service['documents'],$rows);
                    }
                    $group['services'][]=$service;$group['documents']=array_merge($group['documents'],$service['documents']);
                }$result[]=$group;
            }
        }return $result;
    }
}
