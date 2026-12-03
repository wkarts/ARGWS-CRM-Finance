<?php
declare(strict_types=1);
namespace NfseNacional;

/** Independent, offline report renderer. Receives only already authorized report rows. */
final class ReportPdf
{
    private $pdf;
    private array $widths;
    private array $headings;
    private bool $grouped;
    private string $title;
    private string $issuedAt;
    private array $filters;
    private array $settings;
    private const MONEY = ['authorized', 'cancelled', 'pending'];

    private function __construct(array $filters, array $settings)
    {
        $this->filters=$filters; $this->settings=$settings;
        $this->grouped=$filters['group']!=='documents';
        $this->title=match($filters['group']) {'month'=>'Consolidado mensal de NFS-e','recipient'=>'NFS-e por tomador','status'=>'NFS-e por situação',default=>'Relatório detalhado de NFS-e'};
        $this->issuedAt=function_exists('_dt') ? (string) _dt(date('Y-m-d H:i:s')) : date('d/m/Y H:i:s');
        $this->widths=$this->grouped ? [105,25,49,49,49] : [35,117,28,43,54];
        $this->headings=$this->grouped ? ['Agrupamento','Documentos','Autorizadas (R$)','Canceladas (R$)','Pendentes (R$)'] : ['Documento','Tomador / cliente / fatura','Data','Situação','Serviços (R$)'];
        $this->pdf=PdfRuntime::create();
        $this->pdf->setPrintHeader(false); $this->pdf->setPrintFooter(false);
        $this->pdf->SetCreator('NFS-e Nacional'); $this->pdf->SetTitle($this->title);
        $this->pdf->SetMargins(10,10,10); $this->pdf->SetAutoPageBreak(false,12);
        $this->pdf->SetFont(PdfRuntime::FONT,'',9);
        $this->pdf->setCellPaddings(2,1.5,2,1.5); $this->pdf->setCellHeightRatio(1.15);
        $this->page();
    }
    public static function render(Reports $reports, array $filters, array $settings): string
    {
        $filters=Reports::filters($filters); // Recheck the same source permission before every export.
        $renderer=new self($filters,$settings);
        $result=$reports->build($filters,fn(array $row)=>$renderer->row($row));
        if(!$result['total']) { $renderer->pdf->MultiCell(277,10,'Nenhum documento corresponde aos filtros informados.',0,'L'); }
        $renderer->totals($result);
        $pages=$renderer->pdf->getNumPages();
        for($page=1;$page<=$pages;$page++) {
            $renderer->pdf->setPage($page); $renderer->pdf->SetFont(PdfRuntime::FONT,'',8);
            $renderer->pdf->SetTextColor(95,95,95); $renderer->pdf->SetXY(10,199);
            $renderer->pdf->Cell(220,5,'NFS-e Nacional | Relatório gerencial | Gerado em '.$renderer->issuedAt,0,0,'L');
            $renderer->pdf->Cell(57,5,'Página '.$page.' de '.$pages,0,0,'R');
        }
        return $renderer->pdf->Output('relatorio-nfse.pdf','S');
    }
    private static function date(string $date): string
    {
        if(!preg_match('/^\d{4}-\d{2}-\d{2}/',$date)) { return 'Não informada'; }
        return substr($date,8,2).'/'.substr($date,5,2).'/'.substr($date,0,4);
    }
    private static function money(int $minor): string { return number_format($minor/100,2,',','.'); }
    private function page(): void
    {
        $p=$this->pdf; $p->AddPage('L','A4'); $p->SetTextColor(30,30,30);
        $p->SetFont(PdfRuntime::FONT,'B',12); $p->MultiCell(277,7,$this->title,0,'L');
        $p->SetFont(PdfRuntime::FONT,'',9);
        $provider=$this->settings['provider']??[];
        $p->MultiCell(277,6,trim(($provider['name']??'').'  '.(($provider['tax_id']??'')!==''?'CNPJ: '.$provider['tax_id']:'')),0,'L');
        $source=Reports::sources()[$this->filters['source']]??'';
        $environment=EnvironmentDisplay::label($this->filters['environment'],$this->settings);
        $p->MultiCell(277,6,$source.($environment!==''?' | '.$environment:'').' | Período: '.self::date($this->filters['date_from']).' a '.self::date($this->filters['date_to']).' | '.($this->filters['basis']==='competence'?'Competência':'Emissão / criação'),0,'L');
        $status=$this->filters['status']!==''?nfse_nacional_status_label($this->filters['status']):'Todas';
        $p->MultiCell(277,6,'Situação: '.$status.($this->filters['search']!==''?' | Busca: '.$this->filters['search']:''),0,'L');
        $p->Ln(2); $p->SetFillColor(240,242,245); $p->SetFont(PdfRuntime::FONT,'B',9);
        $y=$p->GetY();$x=10;
        foreach($this->headings as $i=>$text) { $p->SetXY($x,$y);$p->Cell($this->widths[$i],8,$text,0,0,$i===4||($this->grouped&&$i>0)?'R':'L',true);$x+=$this->widths[$i]; }
        $p->SetXY(10,$y+8); $p->SetFont(PdfRuntime::FONT,'',9);
    }
    private function row(array $row): void
    {
        if($this->grouped) {
            $cells=[$row['label'].($row['tax_id']!==''?"\n".$row['tax_id']:''),(string)$row['count']];
            foreach(self::MONEY as $key) { $cells[]=self::money($row[$key]); }
        } else {
            $document=($row['nfse_number']??'')!=='' ? 'NFS-e '.$row['nfse_number'] : 'Rascunho #'.$row['id'];
            $recipient=$row['recipient_name'];
            if(!empty($row['recipient_tax_id'])) { $recipient.="\nCPF/CNPJ: ".$row['recipient_tax_id']; }
            if($this->filters['source']==='crm') { $recipient.="\nCliente: ".($row['client_name']??'Cadastro indisponível')."\nFatura #".($row['invoice_id']??''); }
            elseif($this->filters['source']==='received') { $recipient.="\nPrestador: ".($row['provider_name']??''); }
            $cells=[$document,$recipient,self::date($row['report_date']),nfse_nacional_status_label($row['status']),self::money(Decimal::minor($row['service_amount']??'0'))];
        }
        $this->cells($cells);
    }
    /** Draw row fragments with horizontal rules only, repeating column and issuer headers. */
    private function cells(array $cells): void
    {
        $p=$this->pdf; $height=8.0;
        foreach($cells as $i=>$text) { $height=max($height,(float)$p->getStringHeight($this->widths[$i],$text)); }
        if($p->GetY()+$height>190) { $this->page(); }
        $y=$p->GetY();$x=10;
        foreach($cells as $i=>$text) {
            $p->SetXY($x,$y);$p->MultiCell($this->widths[$i],$height,$text,0,($i===4||($this->grouped&&$i>0))?'R':'L',false,0);
            $x+=$this->widths[$i];
        }
        $p->SetDrawColor(220,223,228);$p->Line(10,$y+$height,287,$y+$height);$p->SetXY(10,$y+$height);
    }
    private function totals(array $result): void
    {
        $p=$this->pdf;
        if($p->GetY()+45>190) { $this->page(); }
        $p->Ln(5);$p->SetFont(PdfRuntime::FONT,'B',10);
        $p->MultiCell(277,7,'Totais da consulta: '.$result['total'].($result['total']===1?' documento':' documentos'),0,'L');
        $p->SetFont(PdfRuntime::FONT,'',9);
        foreach($result['summary'] as $status=>$summary) {
            if($p->GetY()+8>190) { $this->page(); }
            $p->Cell(160,6,nfse_nacional_status_label($status).' - '.$summary['count'].($summary['count']===1?' documento':' documentos'),0,0,'L');
            $p->Cell(117,6,'R$ '.self::money($summary['amount']),0,1,'R');
        }
        if($p->GetY()+15>190) { $this->page(); }
        $p->Ln(3);$p->SetFont(PdfRuntime::FONT,'',8);
        $p->MultiCell(277,5,'Valores separados por situação. Canceladas, rascunhos e pendências não integram o total das autorizadas. Origens são apuradas separadamente para evitar dupla contagem. O relatório inclui todos os registros dos filtros, independentemente da página exibida no CRM.',0,'L');
    }
}
