<?php
// Test-only adapter: Router.php is unmodified upstream HMVC (MIT), fetched 2026-12-12.
// https://github.com/N3Cr0N/HMVC/blob/master/third_party/MX/Router.php
if (!in_array(PHP_SAPI, ['cli','cli-server'], true) || !getenv('NFSE_PUBLIC_FIXTURE')) { exit; }
class Modules { public static array $locations=[]; public static function parse_routes($module,$route){return false;} }
