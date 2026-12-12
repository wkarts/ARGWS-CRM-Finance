<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
ob_start(); require __DIR__ . '/service_test.php'; ob_end_clean();
use NfseNacional\{CertificateAccess,CertificateResolver,ApiClient,Service,DpsBuilder,XmlSigner,NfseDocument,EventRequest};

$cfg = tempnam(sys_get_temp_dir(), 'nfse_rep_');
file_put_contents($cfg, "[req]\ndistinguished_name=dn\nprompt=no\n[dn]\nCN=OFFLINE REPRESENTATIVE\n");
try {
    $private = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cfg]);
    $csr = openssl_csr_new(['commonName' => 'OFFLINE:11144477735'], $private, ['config' => $cfg, 'digest_alg' => 'sha256']);
    $cert = openssl_csr_sign($csr, null, $private, 2, ['config' => $cfg, 'digest_alg' => 'sha256']);
    $repPfx = ''; openssl_pkcs12_export($cert, $repPfx, $private, 'representative-offline');
} finally { unlink($cfg); }
$base = $draft;
foreach ([['1','1.01'], ['1','1.02'], ['2','1.01'], ['2','1.02']] as [$env, $layout]) {
    $d = $base; $d['environment'] = $env; $d['layout_version'] = $layout; $d['ibscbs']['enabled'] = '0';
    $m = new ServiceMemoryModel($d, $repPfx, 'representative-offline');
    $m->config['certificate_role'] = 'representative'; $m->config['production_enabled'] = '1'; $m->config['integration_layout'] = $layout;
    $calls = []; $signed = '';
    $service = new Service($m, function ($env, $certificate, $version) use (&$calls, &$signed) {
        return new ApiClient($env, $certificate, function ($method, $url, $body, $connection) use ($env, &$calls, &$signed) {
            $calls[] = [$method, $url];
            assertion($connection->metadata()['tax_id'] === '11144477735', 'conexão apresenta certificado do representante');
            if ($method === 'GET') { return ['status' => 404, 'body' => json_encode(['tipoAmbiente' => (int) $env, 'erro' => ['codigo' => 'E2404', 'descricao' => 'Não foi gerada uma NFS-e com o identificador de DPS informado']])]; }
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
            $signed = gzdecode(base64_decode($payload['dpsXmlGZipB64']));
            $response = authorizedResponse($signed); $response['tipoAmbiente'] = (int) $env;
            return ['status' => 201, 'body' => json_encode($response)];
        }, null, $version);
    });
    $out = $service->transmit(1);
    assertion($out['status'] === 'authorized' && count(array_filter($calls, fn($c) => $c[0] === 'POST')) === 1, 'uma transmissão com representação em ' . $env . '/' . $layout);
    assertion(XmlSigner::verify($signed) && (new DpsBuilder())->validateSchema($signed, $env) === [], 'assinatura e XSD corretos com representante');
    $xml = XmlSigner::loadSafe($signed); $xp = new DOMXPath($xml); $xp->registerNamespace('n', XmlSigner::NFSE_NS); $xp->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
    assertion($xp->evaluate('string(/n:DPS/n:infDPS/n:prest/n:CNPJ)') === '11222333000181', 'DPS continua identificando o prestador real');
    $signer = $xp->evaluate('string(/n:DPS/ds:Signature/ds:KeyInfo/ds:X509Data/ds:X509Certificate)');
    $meta = openssl_x509_parse("-----BEGIN CERTIFICATE-----\n" . chunk_split($signer, 64) . "-----END CERTIFICATE-----\n");
    assertion(str_ends_with($meta['subject']['CN'], ':11144477735'), 'XML efetivamente assinado pelo procurador');
    $note = new NfseDocument(ApiClient::decodeXml(authorizedResponse($signed)));
    $bound = (new CertificateResolver($m))->resolve();
    $event = EventRequest::build($note, '11222333000181', '101101', '1', 'Cancelamento solicitado em teste offline.', $bound, null, $layout);
    assertion(EventRequest::inspect($event, $bound)['author_tax_id'] === '11222333000181', 'evento mantém autor representado e assinatura do procurador');
    $m->config['certificate_role'] = 'issuer';
    expectFailure(fn() => (new CertificateResolver($m))->resolve(), 'voltar ao modo próprio restaura verificação estrita');
}
$deniedModel = new ServiceMemoryModel($base, $repPfx, 'representative-offline');
$deniedModel->config['certificate_role'] = 'representative';
$deniedCalls = [];
$deniedService = new Service($deniedModel, function ($env, $certificate, $layout) use (&$deniedCalls) {
    return new ApiClient($env, $certificate, function ($method) use ($env, &$deniedCalls) {
        $deniedCalls[] = $method;
        return $method === 'POST'
            ? ['status' => 400, 'body' => json_encode(['tipoAmbiente' => (int) $env, 'erros' => [['codigo' => 'E0718', 'descricao' => 'Representação não autorizada']]])]
            : ['status' => 404, 'body' => json_encode(['tipoAmbiente' => (int) $env, 'erro' => ['codigo' => 'E2404', 'descricao' => 'Não foi gerada uma NFS-e com o identificador de DPS informado']])];
    }, null, $layout);
});
expectFailure(fn() => $deniedService->transmit(1), 'SEFIN continua decidindo sobre a procuração',
    fn($e) => $e instanceof \NfseNacional\ApiException && !$e->isUncertain() && ($e->errors()[0]['code'] ?? '') === 'E0718');
assertion($deniedCalls === ['POST', 'GET'] && $deniedModel->doc['status'] === 'rejected'
    && $deniedModel->reservations === 1 && !empty($deniedModel->doc['request_enc']) && empty($deniedModel->doc['access_key']),
    'E0718 conserva DPS assinada e rejeição, sem autorizar nem retransmitir automaticamente');
assertion(str_contains(implode(' ', \NfseNacional\ApiErrorCatalog::suggestions([['code' => 'E0718']])), 'Representante ou procurador'),
    'diagnóstico de assinatura orienta conferir a representação sem alterar a DPS');
echo "OK: emissão representada, mTLS, assinatura, autor de evento e XSD em quatro combinações de ambiente/leiaute.\n";
