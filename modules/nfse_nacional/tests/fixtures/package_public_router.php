<?php
require __DIR__.'/package_public_context.php';
require dirname(__DIR__,2).'/controllers/Package_download.php';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (isset($_GET['__pme_route']) && is_string($_GET['__pme_route'])) { $path = explode('?', $_GET['__pme_route'], 2)[0]; }
$path=preg_replace('~^/tenant-a/(?:index\.php/)?~','/',$path);
if(!preg_match('~^/nfse_nacional/package_download/index/([^/]+)$~',$path,$m)){http_response_code(404);exit;}
(new Package_download())->index($m[1]);
