<?php
declare(strict_types=1);

use Multiempresa\Application\App;
use Multiempresa\Perfex\Installer;

http_response_code(403);
$domain = $_GET['domain'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !is_string($domain) || !str_contains($domain, '.')
    || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || filter_var($domain, FILTER_VALIDATE_IP)) { exit; }
try {
    require_once '/app/modules/multiempresa/autoload.php';
    if (!is_file(Installer::configPath())) { exit; }
    $app = App::environment();
    $domain = strtolower($domain);
    if (strtolower((string)parse_url($app->config['native_url'],PHP_URL_HOST)) === $domain) {
        http_response_code(200); exit;
    }
    Installer::assertEnabled($app);
    $company = $app->db->one("SELECT h.host FROM pme_hosts h JOIN pme_companies c ON c.id=h.company_id JOIN pme_organizations o ON o.id=c.organization_id WHERE h.host=? AND o.active=1 AND c.status NOT IN ('removed','suspended')",[$domain]);
    $org = $app->db->one('SELECT h.host FROM pme_organization_hosts h JOIN pme_organizations o ON o.id=h.organization_id WHERE h.host=? AND o.active=1',[$domain]);
    // A registered host needs a TLS handshake before the native HTTPS ownership challenge can succeed.
    if ($company || $org) { http_response_code(200); }
} catch (Throwable) { http_response_code(503); }
