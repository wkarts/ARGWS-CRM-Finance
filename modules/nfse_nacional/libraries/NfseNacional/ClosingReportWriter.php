<?php
declare(strict_types=1);
namespace NfseNacional;

/** Paginated fiscal statement, using integer-cent totals and original XML values. */
final class ClosingReportWriter
{
    private $pdf;
    private string $month;
    private string $created;
    private array $columns=[];
    private string $title='';
    private string $group='';
    private ?array $logo;
    public function __construct(private array $report,private array $settings)
    {
        $this->pdf=PdfRuntime::create();$p=$this->pdf;
        $p->setPrintHeader(false);$p->setPrintFooter(false);$p->SetCreator('NFS-e Nacional');$p->SetTitle('Fechamento mensal de NFS-e');
        $p->SetMargins(10,10,10);$p->SetAutoPageBreak(false,12);$p->setCellPaddings(1,0.7,1,0.7);
        $this->month=substr($report['filters']['month'],5,2).'/'.substr($report['filters']['month'],0,4);
        $this->created=date('d/m/Y H:i:s');$this->logo=ReportBranding::logo();
    }
    private function page(): void
    {
        $p=$this->pdf;$p->AddPage('L','A4');$p->SetTextColor(25,25,25);
        $x=10;
        if ($this->logo) {
            $w=min(35,16*$this->logo['width']/$this->logo['height']);$h=$w*$this->logo['height']/$this->logo['width'];
            try{$p->Image('@'.$this->logo['bytes'],10,10,$w,$h,$this->logo['type']);$x+= $w+4;}
            catch(\Throwable $error){$this->logo=null;}
        }
        $issuer=$this->settings['provider'];$p->SetXY($x,10);$p->SetFont(PdfRuntime::FONT,'B',10);
        $p->MultiCell(287-$x,6,($issuer['name']??'')?:'Empresa',0,'L');$p->SetX($x);$p->SetFont(PdfRuntime::FONT,'',8);
        $id='CPF/CNPJ: '.($issuer['tax_id']??'');if(!empty($issuer['municipal_registration'])){$id.=' | IM: '.$issuer['municipal_registration'];}
        $p->MultiCell(287-$x,5,$id,0,'L');
        $address=trim(implode(' ',array_filter([$issuer['street']??'', $issuer['number']??'', $issuer['district']??'', $issuer['city']??'', $issuer['state']??''])));
        if($address!==''){$p->SetX($x);$p->MultiCell(287-$x,4,$address,0,'L');}
        $p->SetXY(10,max(28,$p->GetY()+2));$p->SetDrawColor(80,80,80);$p->Line(10,$p->GetY(),287,$p->GetY());
        $p->SetFont(PdfRuntime::FONT,'B',11);$p->MultiCell(277,7,'Fechamento e apuração de NFS-e — '.$this->month,0,'L');
        $p->SetFont(PdfRuntime::FONT,'',8);
        $filter=$this->report['filters'];$selection=['issued'=>'Emitidas','received'=>'Recebidas','both'=>'Emitidas e recebidas'][$filter['direction']];
        $env=EnvironmentDisplay::label($filter['environment'],$this->settings);
        $p->MultiCell(277,5,$selection.($env!==''?' | '.$env:'').' | '.$this->report['total'].' documentos únicos | Valores em R$',0,'L');
        $p->MultiCell(277,4,'— = não informado no XML. * = soma somente dos valores informados. Alíquotas não são somadas. Canceladas não compõem a apuração.',0,'L');
        $p->SetFont(PdfRuntime::FONT,'B',9);$p->MultiCell(277,6,$this->title,0,'L');
        if($this->group!==''){$p->SetFont(PdfRuntime::FONT,'B',8);$p->MultiCell(277,5,$this->group,0,'L');}
        $this->row(array_column($this->columns,0),true);
    }
    private function row(array $cells,bool $bold=false): void
    {
        $p=$this->pdf;$p->SetFont(PdfRuntime::FONT,$bold?'B':'',7.2);$h=6.0;
        foreach($cells as $i=>$cell){$cells[$i]=$this->wrap((string)$cell,$this->columns[$i][1]-2.4);}
        foreach($cells as $i=>$cell){$h=max($h,(float)$p->getStringHeight($this->columns[$i][1],(string)$cell));}
        if($p->GetY()+$h>188){$this->page();$p->SetFont(PdfRuntime::FONT,$bold?'B':'',7.2);}
        $h+=0.5;$y=$p->GetY();$x=10;$p->SetFillColor($bold?234:255,$bold?237:255,$bold?241:255);
        foreach($cells as $i=>$cell){$p->SetXY($x,$y);$p->MultiCell($this->columns[$i][1],$h,(string)$cell,0,($this->columns[$i][2]==='service_amount'||isset(ClosingFiscalData::MONEY[$this->columns[$i][2]])||str_ends_with($this->columns[$i][2],'_rate'))?'R':'L',$bold,0);$x+=$this->columns[$i][1];}
        $p->SetDrawColor(215,219,224);$p->Line(10,$y+$h,287,$y+$h);$p->SetXY(10,$y+$h);
    }
    /** The compatibility engine estimates by total width, which can undercount word wraps. */
    private function wrap(string $text,float $width): string
    {
        $lines=[];
        foreach(explode("\n",$text) as $paragraph){
            $line='';
            foreach(preg_split('/[ \t]+/u',$paragraph,-1,PREG_SPLIT_NO_EMPTY) as $word){
                $candidate=$line===''?$word:$line.' '.$word;
                if($this->pdf->GetStringWidth($candidate)<=$width){$line=$candidate;continue;}
                if($line!==''){$lines[]=$line;$line='';}
                foreach(mb_str_split($word) as $char){if($line!==''&&$this->pdf->GetStringWidth($line.$char)>$width){$lines[]=$line;$line='';}$line.=$char;}
            }
            $lines[]=$line;
        }
        return implode("\n",$lines);
    }
    private function total(array $documents,string $label): void
    {
        $original=$this->columns;$merged=[];$cells=[];$metaWidth=0;
        foreach($original as $column){$key=$column[2];if(!isset(ClosingFiscalData::MONEY[$key])&&$key!=='service_amount'&&!str_ends_with($key,'_rate')){$metaWidth+=$column[1];continue;}
            if(!$merged){$merged[]=['',$metaWidth,'label'];$cells[]=$label;}
            $merged[]=$column;$cells[]=str_ends_with($key,'_rate')?'':ClosingFiscalData::totalLabel($documents,$key);
        }
        // A page break must repeat the original table header, not the totals row.
        if($this->pdf->GetY()+12>188){$this->page();}
        $this->columns=$merged;$this->row($cells,true);$this->columns=$original;
    }
    public function section(string $title,array $columns,array $documents): void
    {
        $sum=array_sum(array_column($columns,1));foreach($columns as &$column){$column[1]=277*$column[1]/$sum;}unset($column);
        $this->columns=$columns;$this->title=$title;$this->group='';
        if($this->pdf->getNumPages()===0||$this->pdf->GetY()+55>188){$this->page();}
        else{$this->pdf->Ln(5);$this->pdf->SetFont(PdfRuntime::FONT,'B',9);$this->pdf->MultiCell(277,6,$title,0,'L');$this->row(array_column($columns,0),true);}
        foreach(['issued'=>'Emitidas','received'=>'Recebidas','both'=>'Emitidas e recebidas (mesma nota)'] as $direction=>$label){
            foreach(['authorized'=>'Autorizadas','cancelled'=>'Canceladas'] as $status=>$statusLabel){
                $rows=array_values(array_filter($documents,static fn($d)=>$d['direction']===$direction&&$d['status']===$status));
                if(!$rows){continue;}$this->group=$label.' — '.$statusLabel.' ('.count($rows).')';
                if($this->pdf->GetY()+18>188){$this->page();}else{$this->pdf->SetFont(PdfRuntime::FONT,'B',8);$this->pdf->MultiCell(277,6,$this->group,0,'L');}
                foreach($rows as $document){$cells=[];foreach($columns as $column){$cells[]=$this->cell($document,$column[2]);}$this->row($cells);}
                $this->total($rows,'Subtotal ('.count($rows).')');
            }
        }
        $this->group='Totais da competência';
        foreach(['authorized'=>'Total autorizadas','cancelled'=>'Total canceladas'] as $status=>$label){$rows=array_values(array_filter($documents,static fn($d)=>$d['status']===$status));if($rows){$this->total($rows,$label.' ('.count($rows).')');}}
        $this->pdf->Ln(2);$this->pdf->SetFont(PdfRuntime::FONT,'',7.5);
        if($this->pdf->GetY()+12<=188){$this->pdf->MultiCell(277,4,'Canceladas não integram os totais das autorizadas. Cada chave de acesso é contada uma única vez. Rascunhos não integram o fechamento. Bases e tributos ausentes não são recalculados. Valores de PIS/COFINS próprios não são somados às retenções.',0,'L');}
    }
    private function cell(array $d,string $key): string
    {
        $f=$d['fiscal']??[];
        if($key==='identity'){return 'NFS-e '.$d['nfse_number'].(!empty($f['dps_number'])?"\nDPS ".$f['dps_number'].' / '.$f['series']:'');}
        if($key==='date'){$date=substr($d['issued_at']??'',0,10);return ($date?self::date($date):'—')."\n".self::date($d['competence']);}
        if($key==='party'){$role=$d['direction']==='received'?'provider':'recipient';$s=$d[$role.'_name']."\n".$d[$role.'_tax_id'];if(!empty($f['service_code'])){$s.="\nServiço ".$f['service_code'];}if(!empty($f['incidence'])){$s.=' | '.$f['incidence'];}if(isset($f['retention'])&&in_array($f['retention'],['1','2','3'],true)){$s.="\nISS: ".['1'=>'não retido','2'=>'retido pelo tomador','3'=>'retido pelo intermediário'][$f['retention']];}return $s;}
        if(str_ends_with($key,'_rate')){return isset($f[$key])?str_replace('.',',',$f[$key]).'%':'—';}
        $value=ClosingFiscalData::value($d,$key);return $value===null?'—':ClosingFiscalData::money(ClosingFiscalData::minor($value));
    }
    private static function date(string $v): string{return substr($v,8,2).'/'.substr($v,5,2).'/'.substr($v,0,4);}
    public function finish(): string
    {
        $p=$this->pdf;$pages=$p->getNumPages();
        for($i=1;$i<=$pages;$i++){$p->setPage($i);$p->SetDrawColor(80,80,80);$p->Line(10,195,287,195);$p->SetXY(10,197);$p->SetFont(PdfRuntime::FONT,'',7);$p->SetTextColor(80,80,80);$p->Cell(220,5,'Fechamento '.$this->month.' | Gerado em '.$this->created,0,0,'L');$p->Cell(57,5,'Página '.$i.' de '.$pages,0,0,'R');}
        return $p->Output('fechamento-nfse.pdf','S');
    }
}
