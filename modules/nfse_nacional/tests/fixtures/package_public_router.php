<?php
require __DIR__.'/package_public_context.php';
require dirname(__DIR__,2).'/controllers/Package_download.php';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(!preg_match('~^/nfse_nacional/package_download/index/([^/]+)$~',$path,$m)){http_response_code(404);exit;}
(new Package_download())->index($m[1]);
