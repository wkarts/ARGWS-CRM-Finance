<?php
declare(strict_types=1);
namespace NfseNacional;

/** Compact A4 fiscal statement. Every total is in cents; no current tax defaults are applied. */
final class ClosingReportWriter
{
    private $pdf;
    private string $month;
    private string $period;
    private string $created;
    private array $columns=[];
    private string $title='';
    private string $group='';
    private string $mode='table';
    private ?array $logo;
    private const LEFT=10.0;
    private const WIDTH=277.0;
    private const BOTTOM=190.0;
    public function __construct(private array $report,private array $settings)
    {
        $this->pdf=PdfRuntime::create();$p=$this->pdf;
        $p->setPrintHeader(false);$p->setPrintFooter(false);$p->SetCreator('NFS-e Nacional');$p->SetTitle('Fechamento e apuração de NFS-e');
        $p->SetMargins(10,8,10);$p->SetAutoPageBreak(false,12);$p->setCellPaddings(0.8,0.5,0.8,0.5);
        $first=\DateTimeImmutable::createFromFormat('!Y-m-d',$report['filters']['month'].'-01');
        if(!$first){throw new \InvalidArgumentException('Competência do relatório inválida.');}
        $this->month=$first->format('m/Y');$this->period=$first->format('d/m/Y').' a '.$first->modify('last day of this month')->format('d/m/Y');
        $this->created=(new \DateTimeImmutable('now',new \DateTimeZone('America/Bahia')))->format('d/m/Y H:i');
        $this->logo=ReportBranding::logo();
    }
    private function page(): void
    {
        $p=$this->pdf;$p->AddPage('L','A4');$p->SetTextColor(25,31,39);$x=self::LEFT;
        if($this->logo){$w=min(25,12*$this->logo['width']/$this->logo['height']);$h=$w*$this->logo['height']/$this->logo['width'];
            try{$p->Image('@'.$this->logo['bytes'],10,8,$w,$h,$this->logo['type']);$x+=$w+3;}catch(\Throwable $e){$this->logo=null;}}
        $p->SetFont(PdfRuntime::FONT,'B',10);$p->SetXY($x,8);
        $kind=$this->report['filters']['direction']==='received'?'SERVIÇOS TOMADOS':'PRESTAÇÃO DE SERVIÇOS';
        $p->MultiCell(180-($x-10),5,'RELATÓRIO DE '.$kind.' (NFS-e)',0,'L');
        $p->SetFont(PdfRuntime::FONT,'',6.8);$p->SetXY(190,8);$p->MultiCell(97,4,'Período (competência): '.$this->period,0,'R');
        $p->SetXY(190,12);$p->MultiCell(97,4,'Emissão: '.$this->created.' - America/Bahia',0,'R');
        $provider=$this->settings['provider'];$p->SetFont(PdfRuntime::FONT,'B',7.4);$p->SetXY($x,14);
        $p->MultiCell(180-($x-10),4,$provider['name']?:'Empresa',0,'L');$bottom=$p->GetY();
        $p->SetFont(PdfRuntime::FONT,'',6.8);$p->SetXY($x,$bottom);
        $id='CPF/CNPJ: '.self::taxId($provider['tax_id']??'');if(!empty($provider['municipal_registration'])){$id.=' | IM: '.$provider['municipal_registration'];}
        $p->MultiCell(277-($x-10),4,$id,0,'L');$bottom=max(24,$p->GetY()+1);
        $p->SetDrawColor(47,57,70);$p->Line(10,$bottom,287,$bottom);$p->SetXY(10,$bottom+1);
        $selection=['issued'=>'Emitidas','received'=>'Recebidas','both'=>'Emitidas e recebidas'][$this->report['filters']['direction']];
        $env=EnvironmentDisplay::label($this->report['filters']['environment'],$this->settings);
        $p->SetFont(PdfRuntime::FONT,'',7);$p->MultiCell(277,4,$selection.($env!==''?' | '.$env:'').' | Fechamento '.$this->month.' | '.$this->report['total'].' documentos únicos'.(!empty($this->report['scope_label'])?' | '.$this->report['scope_label']:'').' | '.ClosingReportGroups::TYPES[$this->report['filters']['report_type']??'synthetic'],0,'L');
        $p->SetFont(PdfRuntime::FONT,'B',7.4);$p->MultiCell(277,4,$this->title.($this->group!==''?' - '.$this->group:''),0,'L');
        if($this->mode==='table'){$this->row(array_column($this->columns,0),'header');}
    }
    private function setColumns(array $columns): void
    {
        $sum=array_sum(array_column($columns,1));foreach($columns as &$c){$c[1]=self::WIDTH*$c[1]/$sum;}unset($c);$this->columns=$columns;
    }
    private function text(string $text,float $width): string
    {
        $lines=[];
        foreach(explode("\n",$text) as $paragraph){$line='';
            foreach(preg_split('/[ \t]+/u',$paragraph,-1,PREG_SPLIT_NO_EMPTY) as $word){
                $candidate=$line===''?$word:$line.' '.$word;
                if($this->pdf->GetStringWidth($candidate)<=$width){$line=$candidate;continue;}
                if($line!==''){$lines[]=$line;$line='';}
                foreach(mb_str_split($word) as $char){if($line!==''&&$this->pdf->GetStringWidth($line.$char)>$width){$lines[]=$line;$line='';}$line.=$char;}
            }$lines[]=$line;
        }return implode("\n",$lines);
    }
    private function row(array $cells,string $style='body'): void
    {
        $p=$this->pdf;$bold=$style!=='body';$p->SetFont(PdfRuntime::FONT,$bold?'B':'',6.9);$height=5.6;
        foreach($cells as $i=>$cell){$cells[$i]=$this->text((string)$cell,$this->columns[$i][1]-2.1);$height=max($height,(float)$p->getStringHeight($this->columns[$i][1],$cells[$i])+0.5);}
        if($p->GetY()+$height>self::BOTTOM){$this->page();$p->SetFont(PdfRuntime::FONT,$bold?'B':'',6.9);}
        $y=$p->GetY();$x=self::LEFT;$p->SetFillColor($bold?231:250,$bold?235:251,$bold?240:252);
        // Draw the row background once; blank cells and rate totals keep the same fill.
        $p->Rect($x,$y,self::WIDTH,$height,'F');
        foreach($cells as $i=>$cell){$key=$this->columns[$i][2];$numeric=$key==='service_amount'||isset(ClosingFiscalData::MONEY[$key])||str_ends_with($key,'_rate');
            $p->SetXY($x,$y);$p->MultiCell($this->columns[$i][1],$height,(string)$cell,0,$numeric?'R':'L',false,0);$x+=$this->columns[$i][1];}
        $p->SetDrawColor(212,218,225);$p->Line(10,$y+$height,287,$y+$height);$p->SetXY(10,$y+$height);
    }
    private function total(array $documents,string $label): void
    {
        $original=$this->columns;$meta=0;$cols=[];$values=[];
        foreach($original as $c){$key=$c[2];if(!isset(ClosingFiscalData::MONEY[$key])&&$key!=='service_amount'&&!str_ends_with($key,'_rate')){$meta+=$c[1];continue;}
            if(!$cols){$cols[]=['',$meta,'label'];$values[]=$label;}$cols[]=$c;$values[]=str_ends_with($key,'_rate')?'':ClosingFiscalData::totalLabel($documents,$key);}
        // Measure the merged subtotal row while the original table columns are still active.
        // A wrapped high-value total must not repeat a merged/blank table header on the next page.
        $p=$this->pdf;$p->SetFont(PdfRuntime::FONT,'B',6.9);$height=5.6;
        foreach($values as $i=>$value){$wrapped=$this->text((string)$value,$cols[$i][1]-2.1);$height=max($height,$p->getStringHeight($cols[$i][1],$wrapped)+0.5);}
        if($p->GetY()+$height>self::BOTTOM){$this->page();}
        $this->columns=$cols;$this->row($values,'total');$this->columns=$original;
    }
    public function section(string $title,array $columns,array $documents,bool $forcePage=false): void
    {
        $this->setColumns($columns);$this->mode='table';$this->title=$title;$this->group='';$p=$this->pdf;
        if($forcePage||$p->getNumPages()===0||$p->GetY()+30>self::BOTTOM){$this->page();}
        else{$p->Ln(3);$p->SetFont(PdfRuntime::FONT,'B',7.4);$p->MultiCell(277,4,$title,0,'L');$this->row(array_column($this->columns,0),'header');}
        foreach(ClosingReportGroups::groups($documents) as $statusGroup){
            foreach($statusGroup['services'] as $service){
                foreach($service['retentions'] as $retained){
                    $rows=$retained['documents'];$this->group=$statusGroup['label'].' | '.$service['label'].' | '.$retained['label'].' ('.count($rows).')';
                    $p->SetFont(PdfRuntime::FONT,'B',7);$heading=$this->text($this->group,275);$headingHeight=$p->getStringHeight(277,$heading)+1;
                    if($p->GetY()+$headingHeight+14>self::BOTTOM){$this->page();}else{$p->MultiCell(277,$headingHeight,$heading,0,'L');}
                    foreach($rows as $d){$cells=[];foreach($this->columns as $column){$cells[]=$this->cell($d,$column[2]);}$this->row($cells);}
                    $this->total($rows,'Subtotal - '.$retained['label'].' ('.count($rows).')');
                }
                if(count($service['retentions'])>1){$this->total($service['documents'],'Subtotal serviço '.($service['national_code']?:'não informado').' ('.count($service['documents']).')');}
            }
            if(count($statusGroup['services'])>1&&count(array_unique(array_column($documents,'direction')))>1){$this->total($statusGroup['documents'],'Subtotal '.$statusGroup['label'].' ('.count($statusGroup['documents']).')');}
        }
        $this->group='Totais por situação';
        foreach(['authorized'=>'Total autorizadas','cancelled'=>'Total canceladas - excluído'] as $status=>$label){$rows=array_values(array_filter($documents,static fn($d)=>$d['status']===$status));if($rows){$this->total($rows,$label.' ('.count($rows).')');}}
    }
    private function cell(array $d,string $key): string
    {
        $f=$d['fiscal']??[];
        if($key==='identity'){return '#'.$d['nfse_number'];}
        if($key==='series'||$key==='dps_number'){return isset($f[$key])&&$f[$key]!==''?(string)$f[$key]:'—';}
        if($key==='date'){$date=substr($d['issued_at']??'',0,10);return self::date($date!==''?$date:$d['competence']);}
        if($key==='party'){$role=$d['direction']==='received'?'provider':'recipient';return $d[$role.'_name']."\n".self::taxId($d[$role.'_tax_id']);}
        if($key==='status'){return $d['status']==='cancelled'?'Cancelada':'Autorizada';}
        if(str_ends_with($key,'_rate')){return isset($f[$key])?str_replace('.',',',$f[$key]).'%':'—';}
        $value=ClosingFiscalData::value($d,$key);return $value===null?'—':ClosingFiscalData::money(ClosingFiscalData::minor($value));
    }
    private static function date(string $v): string{return substr($v,8,2).'/'.substr($v,5,2).'/'.substr($v,0,4);}
    private static function taxId(string $id): string
    {
        if(preg_match('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/D',$id,$m)){return "$m[1].$m[2].$m[3]/$m[4]-$m[5]";}
        if(preg_match('/^(\d{3})(\d{3})(\d{3})(\d{2})$/D',$id,$m)){return "$m[1].$m[2].$m[3]-$m[4]";}return $id;
    }
    private function money(array $documents,string $key): string
    {
        $v=ClosingFiscalData::totalLabel($documents,$key);return $v==='—'?$v:'R$ '.$v;
    }
    /** Four aligned summary cards, never split between pages. */
    private function cards(string $caption,array $cards): void
    {
        $p=$this->pdf;$height=0;$prepared=[];$width=(277-3*(count($cards)-1))/count($cards);
        foreach($cards as [$title,$rows]){
            $p->SetFont(PdfRuntime::FONT,'B',6.8);$title=$this->text($title,$width-5);
            $titleHeight=max(6,$p->getStringHeight($width-3,$title)+1);$body=[];$cardHeight=2+$titleHeight;
            foreach($rows as [$label,$value]){
                $p->SetFont(PdfRuntime::FONT,'',6.5);$label=$this->text($label,$width*0.55-2);
                $rowHeight=max(4.5,$p->getStringHeight($width*0.55,$label)+0.5);
                $p->SetFont(PdfRuntime::FONT,'B',6.5);$value=$this->text($value,$width*0.43-3);
                $rowHeight=max($rowHeight,$p->getStringHeight($width*0.43-1.5,$value)+0.5);
                $body[]=[$label,$value,$rowHeight];$cardHeight+=$rowHeight;
            }
            $prepared[]=[$title,$titleHeight,$body];$height=max($height,$cardHeight);
        }
        if($p->GetY()+$height+19>self::BOTTOM){$this->mode='summary';$this->group=$caption;$this->page();}
        else{$p->Ln(3);$p->SetFont(PdfRuntime::FONT,'B',8);$p->MultiCell(277,5,$caption,0,'L');}
        $y=$p->GetY();
        foreach($prepared as $index=>[$title,$titleHeight,$rows]){$x=10+$index*($width+3);$p->SetFillColor(247,249,251);$p->SetDrawColor(203,211,220);$p->Rect($x,$y,$width,$height,'DF');
            $p->SetFont(PdfRuntime::FONT,'B',6.8);$p->SetXY($x+1.5,$y+1);$p->MultiCell($width-3,$titleHeight,$title,0,'L');$lineY=$y+1+$titleHeight;
            foreach($rows as [$label,$value,$rowHeight]){$p->SetFont(PdfRuntime::FONT,'',6.5);$p->SetXY($x+1.5,$lineY);$p->MultiCell($width*0.55,$rowHeight,$label,0,'L');$p->SetFont(PdfRuntime::FONT,'B',6.5);$p->SetXY($x+$width*0.57,$lineY);$p->MultiCell($width*0.43-1.5,$rowHeight,$value,0,'R');$lineY+=$rowHeight;}
        }$p->SetXY(10,$y+$height+1);$this->mode='summary';
    }
    public function summary(array $documents): void
    {
        $this->mode='summary';$this->title='RESUMO FINAL DO FECHAMENTO';$this->group='';
        foreach(['issued'=>'Emitidas','received'=>'Recebidas','both'=>'Emitidas e recebidas - documento único'] as $direction=>$label){
            $authorized=array_values(array_filter($documents,static fn($d)=>$d['direction']===$direction&&$d['status']==='authorized'));
            if($authorized){$money=fn($key)=>$this->money($authorized,$key);
                $this->cards($label.' - somente autorizadas',[
                    ['RESUMO FINANCEIRO',[['Total de notas',(string)count($authorized)],['Valor bruto',$money('service_amount')],['Desc. incondicionado',$money('discount_unconditional')],['Desc. condicionado',$money('discount_conditional')],['Total retido (XML)',$money('total_retained')],['Valor líquido',$money('net')]]],
                    ['IMPOSTOS SEPARADOS',[['ISS próprio',$money('iss_own')],['ISS retido',$money('iss_retained')],['PIS próprio',$money('pis')],['COFINS próprio',$money('cofins')]]],
                    ['RETENÇÕES FEDERAIS E OUTRAS',[['INSS / previdência',$money('inss')],['IRRF',$money('irrf')],['Contribuições sociais',$money('social_retained')],['Sem detalhamento',$money('unallocated_retained')]]],
                    ['IBS E CBS - XML AUTORIZADO',[['Base IBS/CBS',$money('ibs_base')],['IBS estadual',$money('ibs_uf')],['IBS municipal',$money('ibs_municipal')],['Total IBS',$money('ibs')],['CBS',$money('cbs')],['Total IBS + CBS',$money('ibs_cbs')]]],
                ]);
            }
            $cancelled=array_values(array_filter($documents,static fn($d)=>$d['direction']===$direction&&$d['status']==='cancelled'));
            if($cancelled){$this->cards($label.' - canceladas, fora da apuração',[
                ['NOTAS CANCELADAS',[['Quantidade',(string)count($cancelled)],['Serviços',$this->money($cancelled,'service_amount')],['Retenções do XML',$this->money($cancelled,'total_retained')],['Líquido do XML',$this->money($cancelled,'net')]]],
                ['TRATAMENTO NO FECHAMENTO',[['Apuração das autorizadas','Não compõe'],['Base de dados','XML original'],['Contagem','Uma por chave'],['Rascunhos','Não incluídos']]],
            ]);}
        }
        if(!$documents){$this->note('Nenhuma nota autorizada ou cancelada encontrada para esta seleção.');}
        $this->note('— = não informado no XML. * = total parcial, somente dos valores informados. Não são aplicados percentuais da IBPT ou dos parâmetros atuais. PIS/COFINS próprios não integram as retenções. Canceladas não compõem a apuração.');
    }
    public function retentions(array $documents): void
    {
        $this->section('ANEXO EXCLUSIVO - RETENÇÕES DAS NFS-e AUTORIZADAS',[
            ['NFS-e',12,'identity'],["Série\nDPS",10,'series'],['Data',18,'date'],['Cliente / tomador',62,'party'],['Serviços',24,'service_amount'],
            ['ISS retido',22,'iss_retained'],['INSS / previd.',22,'inss'],['IRRF',22,'irrf'],['Contrib. sociais',25,'social_retained'],
            ['Sem detalhamento',25,'unallocated_retained'],['Total retido (XML)',25,'total_retained'],['Vlr. líquido',25,'net'],
        ],$documents,true);
        $this->mode='summary';$this->title='RESUMO DAS RETENÇÕES';$this->group='';
        foreach(['issued'=>'Emitidas','received'=>'Recebidas','both'=>'Emitidas e recebidas - documento único'] as $direction=>$label){
            $rows=array_values(array_filter($documents,static fn($d)=>$d['direction']===$direction));if(!$rows){continue;}$m=fn($key)=>$this->money($rows,$key);
            $mismatches=count(array_filter($rows,[ClosingFiscalData::class,'retentionMismatch']));
            $this->cards('Resumo das retenções - '.$label,[
                ['NOTAS COM RETENÇÃO',[['Quantidade',(string)count($rows)],['Valor dos serviços',$m('service_amount')],['Total retido (XML)',$m('total_retained')],['Valor líquido',$m('net')]]],
                ['RETENÇÕES POR TRIBUTO',[['ISS retido',$m('iss_retained')],['INSS / previdência',$m('inss')],['IRRF',$m('irrf')],['Contribuições sociais',$m('social_retained')]]],
                ['CONFERÊNCIA DO DETALHAMENTO',[['Saldo sem detalhamento',$m('unallocated_retained')],['Divergências de soma',(string)$mismatches],['Notas canceladas','Não incluídas'],['Valores ausentes','Não recalculados']]],
            ]);
        }
        $this->note('Este anexo contém somente notas autorizadas com valor retido ou indicação de retenção. Contribuições sociais retidas são apresentadas em conjunto como registradas no XML, sem desmembrar PIS, COFINS ou CSLL. Sem detalhamento é a diferença não negativa entre o total retido informado e os componentes individualizados; não representa um novo tributo.');
    }
    private function note(string $text): void
    {
        $p=$this->pdf;$p->SetFont(PdfRuntime::FONT,'',6.6);$wrapped=$this->text($text,275);$height=$p->getStringHeight(277,$wrapped)+1;
        if($p->GetY()+$height>self::BOTTOM){$this->mode='summary';$this->group='Observações';$this->page();$p->SetFont(PdfRuntime::FONT,'',6.6);}
        $p->MultiCell(277,$height,$wrapped,0,'L');
    }
    public function finish(): string
    {
        $p=$this->pdf;$pages=$p->getNumPages();
        for($i=1;$i<=$pages;$i++){$p->setPage($i);$p->SetDrawColor(80,90,105);$p->Line(10,195,287,195);$p->SetXY(10,197);$p->SetFont(PdfRuntime::FONT,'',6.7);$p->SetTextColor(80,85,95);$p->Cell(220,4,'Fechamento '.$this->month.' | Valores do XML autorizado | Gerado em '.$this->created.' (Bahia)',0,0,'L');$p->Cell(57,4,'Página '.$i.' de '.$pages,0,0,'R');}
        return $p->Output('fechamento-nfse.pdf','S');
    }
}
