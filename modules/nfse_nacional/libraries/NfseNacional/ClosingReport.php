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
        $writer = new ClosingReportWriter($report, $settings);
        $writer->section('Serviços, ISSQN e retenções', [
            ['NFS-e / DPS',20,'identity'], ['Emissão / competência',24,'date'], ['Tomador / prestador',58,'party'],
            ['Serviços',23,'service_amount'], ['Desc. incond.',19,'discount_unconditional'], ['Desc. cond.',19,'discount_conditional'],
            ['Base ISSQN',23,'iss_base'], ['Alíquota',15,'iss_rate'], ['ISSQN',22,'iss_amount'], ['ISS retido',22,'iss_retained'],
            ['Retenções',24,'total_retained'], ['Líquido',24,'net'],
        ], $documents);
        $sections = [
            'Ajustes da base de cálculo do ISSQN'=>[
                ['NFS-e / DPS',25,'identity'], ['Tomador / prestador',90,'party'], ['Serviços',35,'service_amount'],
                ['Ajustes da base ISSQN',45,'iss_adjustment'], ['Benefício municipal',40,'municipal_benefit'], ['Base ISSQN',42,'iss_base']],
            'Tributos federais — valores informados no XML'=>[
                ['NFS-e / DPS',20,'identity'], ['Tomador / prestador',60,'party'], ['Base PIS/COFINS',30,'federal_base'],
                ['PIS próprio',29,'pis'], ['COFINS próprio',29,'cofins'], ['IRRF retido',30,'irrf'],
                ['Previdência retida',35,'inss'], ['Contrib. sociais retidas',44,'social_retained']],
            'IBS e CBS — valores informados no XML'=>[
                ['NFS-e / DPS',20,'identity'], ['Tomador / prestador',45,'party'], ['Base IBS/CBS',25,'ibs_base'],
                ['Alíq. UF',15,'ibs_uf_rate'], ['IBS UF',24,'ibs_uf'], ['Alíq. mun.',15,'ibs_municipal_rate'],
                ['IBS mun.',24,'ibs_municipal'], ['Total IBS',24,'ibs'], ['Alíq. CBS',15,'cbs_rate'],
                ['CBS',24,'cbs'], ['Total c/ IBS/CBS',32,'total_nf']],
        ];
        foreach ($sections as $title=>$columns) {
            $present=false;
            foreach ($columns as $column) {
                if (!isset(ClosingFiscalData::MONEY[$column[2]])) { continue; }
                foreach ($documents as $document) { if (ClosingFiscalData::value($document,$column[2])!==null) { $present=true;break 2; } }
            }
            if ($present) { $writer->section($title,$columns,$documents); }
        }
        return $writer->finish();
    }
}
