<?php defined('BASEPATH') or exit('No direct script access allowed');
$e = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$period = substr($package['filters']['month'], 5, 2) . '/' . substr($package['filters']['month'], 0, 4);
$expires = (new DateTimeImmutable($package['expires_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Bahia'))->format('d/m/Y H:i');
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="referrer" content="no-referrer"><title>Pacote mensal NFS-e</title>
<style>body{font:16px Arial,sans-serif;color:#263238;background:#f5f6f8;margin:0;padding:24px}main{max-width:760px;margin:32px auto;padding:28px;background:white;border:1px solid #dfe3e8;border-radius:8px}h1{font-size:23px;margin-top:0}p{line-height:1.6}small{color:#5d6770}ul{list-style:none;padding:0}li{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:16px 0;border-top:1px solid #e6e8eb}a{background:#263238;color:white;padding:11px 16px;border-radius:5px;text-decoration:none;white-space:nowrap}a:focus{outline:3px solid #478cf0;outline-offset:3px}@media(max-width:520px){body{padding:12px}main{margin:12px auto;padding:20px}li{align-items:flex-start;flex-direction:column}}</style></head>
<body><main><h1>Pacote mensal NFS-e — <?php echo $e($period); ?></h1>
<p><strong><?php echo $e($package['company']['name']); ?></strong><br>CPF/CNPJ: <?php echo $e($package['company']['tax_id_label']); ?></p>
<p><?php echo (int) $package['documents']; ?> notas · <?php echo $package['filters']['environment'] === '1' ? 'Produção' : 'Homologação — sem validade jurídica'; ?><br><small>Download disponível até <?php echo $e($expires); ?> (horário de Brasília).</small></p>
<p>O ZIP reúne todos os arquivos selecionados e o relatório de fechamento consolidado.</p>
<ul><li><div><strong>Pacote completo</strong><br><small><?php echo (int) $package['documents']; ?> notas · ZIP</small></div>
<a href="<?php echo $e(\NfseNacional\PackageLinks::url($download_token, count($package['parts']) === 1 ? 1 : 'all')); ?>" download>Baixar pacote</a></li></ul>
<small>Você pode baixar novamente durante a validade do link. Após o vencimento, solicite um novo pacote ao remetente.</small></main></body></html>
