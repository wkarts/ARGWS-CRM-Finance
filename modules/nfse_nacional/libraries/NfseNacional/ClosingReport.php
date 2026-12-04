<?php
declare(strict_types=1);
namespace NfseNacional;

/** Monthly closing statement from the same deduplicated official snapshots as the ZIP. */
final class ClosingReport
{
    public static function totals(array $documents): array
    {
        $totals = ['issued'=>['authorized'=>0,'cancelled'=>0,'authorized_amount'=>0,'cancelled_amount'=>0],
            'received'=>['authorized'=>0,'cancelled'=>0,'authorized_amount'=>0,'cancelled_amount'=>0]];
        foreach ($documents as $document) {
            foreach (['issued','received'] as $direction) {
                if (!in_array($document['direction'], [$direction,'both'], true)) { continue; }
                $status = $document['status'];
                if (!in_array($status, ['authorized','cancelled'], true)) { throw new \InvalidArgumentException('Situação inválida no fechamento.'); }
                ++$totals[$direction][$status];
                $totals[$direction][$status . '_amount'] += Decimal::minor($document['service_amount']);
            }
        }
        return $totals;
    }

    public static function render(array $report, array $documents, array $settings): string
    {
        $selected=$report['filters']['report_type']??'';
        $report['filters']['report_type']=ClosingReportGroups::type($selected!==''?$selected:($settings['closing_report']??'synthetic'));
        $writer=new ClosingReportWriter($report,$settings);
        $writer->section('LISTAGEM DE NOTAS - VALORES EM R$',[
            ['NFS-e',14,'identity'],["Série\nDPS",10,'series'],['Data',18,'date'],['Cliente / tomador',67,'party'],
            ['Vlr. serviço',23,'service_amount'],['ISS próprio',16,'iss_own'],['ISS ret.',16,'iss_retained'],
            ['PIS',18,'pis'],['COFINS',18,'cofins'],['IBS',16,'ibs'],['CBS',16,'cbs'],
            ['Retenções',20,'total_retained'],['Vlr. líquido',25,'net'],
        ],$documents);
        $writer->summary($documents);
        $detailPage=true;
        $sections=[
            'BASES DE CÁLCULO, DESCONTOS E AJUSTES'=>[
                ['NFS-e',15,'identity'],['Cliente / tomador',70,'party'],['Desc. incond.',24,'discount_unconditional'],
                ['Desc. cond.',24,'discount_conditional'],['Ajuste BC ISS',24,'iss_adjustment'],['Benefício mun.',24,'municipal_benefit'],
                ['Base ISSQN',28,'iss_base'],['Alíq. ISS',16,'iss_rate'],['Base PIS/COFINS',28,'federal_base'],['Base IBS/CBS',28,'ibs_base']],
            'DETALHAMENTO IBS E CBS - XML AUTORIZADO'=>[
                ['NFS-e',15,'identity'],['Cliente / tomador',65,'party'],['Base IBS/CBS',25,'ibs_base'],
                ['Alíq. UF',16,'ibs_uf_rate'],['IBS UF',25,'ibs_uf'],['Alíq. mun.',16,'ibs_municipal_rate'],
                ['IBS mun.',25,'ibs_municipal'],['Total IBS',25,'ibs'],['Alíq. CBS',16,'cbs_rate'],['CBS',25,'cbs'],['Total NF',27,'total_nf']],
        ];
        if($report['filters']['report_type']==='analytical'){
            foreach($sections as $title=>$columns){
                array_splice($columns,1,0,[["Série\nDPS",10,'series'],['Número DPS',20,'dps_number']]);
                $present=false;
                foreach($columns as $column){if(!isset(ClosingFiscalData::MONEY[$column[2]])){continue;}
                    foreach($documents as $d){if(ClosingFiscalData::value($d,$column[2])!==null){$present=true;break 2;}}
                }
                if($present){$writer->section($title,$columns,$documents,$detailPage);$detailPage=false;}
            }
        }
        $retentions=ClosingFiscalData::retentionDocuments($documents);
        if($retentions){$writer->retentions($retentions);}
        return $writer->finish();
    }
}
