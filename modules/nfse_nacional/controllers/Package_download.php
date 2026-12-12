<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/../helpers/nfse_nacional_helper.php';

/** Public capability URL. No staff login, API credentials or fiscal mutations. */
class Package_download extends App_Controller
{
    public function index($token = ''): void
    {
        $this->output->enable_profiler(false);
        $this->output->set_header('Cache-Control: private, no-store, max-age=0')->set_header('Referrer-Policy: no-referrer')
            ->set_header('X-Robots-Tag: noindex, nofollow, noarchive')->set_header('X-Content-Type-Options: nosniff')
            ->set_header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
        if (!in_array(strtoupper($this->input->method()), ['GET','HEAD'], true)) { show_error('Use GET para baixar o pacote.', 405); return; }
        try {
            $this->load->model('nfse_nacional/nfse_nacional_model');
            $links = new \NfseNacional\PackageLinks($this->nfse_nacional_model);
            $part = $this->input->get('part');
            if ($part !== null) {
                if (!is_string($part) || !in_array($part, ['1', 'all'], true)) { throw new RuntimeException('Link indisponível ou expirado.', 404); }
                $payload = $links->downloadComplete((string) $token);
                \NfseNacional\PackageDownload::send($payload); exit;
            }
            $manifest = $links->resolve((string) $token);
            $this->load->view('nfse_nacional/package_download', ['package'=>$manifest, 'download_token'=>(string) $token]);
        } catch (Throwable $error) {
            // Never expose token, filesystem paths, SQL, document contents or company configuration.
            show_error('Link indisponível ou expirado. Solicite um novo pacote ao remetente.', $error->getCode() === 416 ? 416 : 404);
        }
    }
}
