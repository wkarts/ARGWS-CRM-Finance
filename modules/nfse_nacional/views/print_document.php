<?php defined('BASEPATH') or exit('No direct script access allowed');
$id = (int) $document['id'];
$escape = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Imprimir DANFSe</title>
<style>body{margin:0;background:#f3f4f6;font:14px Arial,sans-serif;color:#243344}header{display:flex;gap:12px;align-items:center;padding:12px;flex-wrap:wrap;background:#fff;border-bottom:1px solid #ddd}button,a{font:inherit;color:inherit;padding:7px 10px;border:1px solid #cbd0d8;border-radius:4px;background:#fff;text-decoration:none;cursor:pointer}p{margin:0}iframe{border:0;width:100%;height:calc(100vh - 100px)}@media print{header{display:none}iframe{height:100vh}}</style></head><body>
<header><button type="button" id="print-danfse">Imprimir</button>
<a href="<?php echo $escape(admin_url('nfse_nacional/download/' . $id . '/pdf')); ?>">Baixar PDF</a>
<a href="<?php echo $escape(admin_url('nfse_nacional/preview/' . $id)); ?>" target="_blank" rel="noopener noreferrer">Abrir PDF</a>
<p id="print-help" role="status"><?php echo $document['status'] === 'cancelled' ? 'NFS-e cancelada. ' : ''; ?>Use Imprimir ou o ícone de impressão do visualizador de PDF.</p></header>
<iframe id="danfse-pdf" title="DANFSe para impressão" src="<?php echo $escape(admin_url('nfse_nacional/preview/' . $id)); ?>#toolbar=1"><p>Abra o PDF para imprimir.</p></iframe>
<script>document.getElementById('print-danfse').addEventListener('click',function(){try{var pdf=document.getElementById('danfse-pdf').contentWindow;pdf.focus();pdf.print();}catch(e){document.getElementById('print-help').textContent='Use o ícone de impressão do visualizador ou abra o PDF em outra guia.';}});</script>
</body></html>
