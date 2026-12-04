<?php
declare(strict_types=1);
namespace NfseNacional;

final class MonthlySchedule
{
    public static function defaults(): array
    {
        return ['enabled'=>'0','day'=>'1','time'=>'08:00','timezone'=>'America/Bahia','direction'=>'both','format'=>'both',
            'sync_before'=>'1','recipient_ids'=>[],'staff_id'=>'0','active_from'=>'','environment'=>'2'];
    }
    public static function sanitize($input,array $previous,array $recipients): array
    {
        $allowed=['enabled','day','time','timezone','direction','format','sync_before','recipient_ids'];
        if(!is_array($input)||array_diff(array_keys($input),$allowed)){throw new \InvalidArgumentException('Configuração do fechamento mensal inválida.');}
        $c=array_replace(self::defaults(),$previous,$input);
        foreach(['enabled','sync_before'] as $key){if(!is_string($c[$key])||!in_array($c[$key],['0','1'],true)){throw new \InvalidArgumentException('Opção do fechamento mensal inválida.');}}
        if(!is_string($c['day'])||!preg_match('/^(?:[1-9]|[12][0-9]|3[01])$/D',$c['day'])){throw new \InvalidArgumentException('Selecione o dia do envio entre 1 e 31.');}
        if(!is_string($c['time'])||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$c['time'])){throw new \InvalidArgumentException('Informe um horário válido para o fechamento.');}
        if(!is_string($c['timezone'])||!in_array($c['timezone'],\DateTimeZone::listIdentifiers(),true)){throw new \InvalidArgumentException('Fuso horário inválido.');}
        if(!is_string($c['direction'])||!in_array($c['direction'],['issued','received','both','separate'],true)||!is_string($c['format'])||!in_array($c['format'],['xml','pdf','both'],true)){throw new \InvalidArgumentException('Selecione os documentos e os arquivos do fechamento.');}
        if(!is_array($c['recipient_ids'])){throw new \InvalidArgumentException('Selecione os destinatários do fechamento.');}
        $ids=[];$known=array_column($recipients,'id');
        foreach($c['recipient_ids'] as $id){if($id===''){continue;}if(!is_string($id)||!preg_match('/^[a-f0-9]{16}$/D',$id)||!in_array($id,$known,true)||in_array($id,$ids,true)){throw new \InvalidArgumentException('Revise os destinatários cadastrados do fechamento.');}$ids[]=$id;}
        sort($ids,SORT_STRING);$c['recipient_ids']=$ids;
        if($c['enabled']==='1'&&!$ids){throw new \InvalidArgumentException('Selecione ao menos um destinatário para ativar o fechamento mensal.');}
        return $c;
    }
    /** Due month follows the chosen timezone; never subtract a month from the 29th/30th/31st. */
    public static function period(array $c,\DateTimeImmutable $now): ?array
    {
        if(($c['enabled']??'0')!=='1'){return null;}
        $local=$now->setTimezone(new \DateTimeZone($c['timezone']));$first=$local->modify('first day of this month')->setTime(0,0);
        if(($c['active_from']??'')===''||$first->format('Y-m')<$c['active_from']){return null;}
        [$h,$m]=array_map('intval',explode(':',$c['time']));$due=$first->setDate((int)$first->format('Y'),(int)$first->format('m'),min((int)$c['day'],(int)$first->format('t')))->setTime($h,$m);
        if($local<$due){return null;}
        return ['month'=>$first->modify('-1 month')->format('Y-m'),'due_at'=>$due->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')];
    }
    public static function identity(array $c,array $recipients,string $reportType='synthetic'): string
    {
        // Preserve the existing campaign identity for the legacy/default compact model.
        if(ClosingReportGroups::type($reportType)!=='synthetic'){$c['closing_report']=$reportType;}
        $selected=[];foreach($recipients as $r){if(in_array($r['id'],$c['recipient_ids'],true)){$selected[$r['id']]=strtolower($r['email']);}}ksort($selected);
        return hash('sha256',json_encode([$c,$selected],JSON_THROW_ON_ERROR));
    }
}
