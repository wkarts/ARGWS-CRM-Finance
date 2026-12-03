<?php
declare(strict_types=1);
namespace Multiempresa\Integration;
use Multiempresa\Application\GlobalSettings;
use Multiempresa\Domain\Failure;
use Multiempresa\Infrastructure\Files;

final class DockerTlsPublisher
{
    public static function online(string $dir): bool
    {
        clearstatcache();
        return $dir !== '' && is_file($dir.'/online') && filemtime($dir.'/online') >= time()-20;
    }
    public static function request(string $dir,string $domain,string $operation,array $certificate): array
    {
        $domain = GlobalSettings::dnsDomain($domain);
        if ($operation === 'status') { return ['ok'=>true,'domain'=>$domain]; }
        $chain = $certificate['chain'] ?? '';
        $key = $certificate['key'] ?? '';
        $parsed = is_string($chain) ? openssl_x509_parse($chain) : false;
        if ($operation !== 'publish' || !$parsed || ($parsed['extensions']['subjectAltName'] ?? '') !== 'DNS:*.'.$domain
            || !is_string($key) || !openssl_x509_check_private_key($chain,$key) || $parsed['validTo_time_t'] <= time()+3600) {
            throw new Failure('acme_certificate','Certificado wildcard inválido para este domínio.');
        }
        $pem = trim($chain)."\n".trim($key)."\n";
        $path = $dir.'/bundles/'.$domain.'.pem';
        $digest = hash('sha256',$pem);
        if (!is_file($path) || hash_file('sha256',$path) !== $digest) { Files::write($path,$pem); }
        for ($i=0; $i<24; ++$i) {
            if (trim((string)@file_get_contents($dir.'/'.$domain.'.loaded')) === $digest) {
                return ['ok'=>true,'domain'=>$domain];
            }
            usleep(500000);
        }
        throw new Failure('acme_publisher_unavailable','O servidor HTTPS ainda não confirmou o carregamento do certificado.');
    }
}
