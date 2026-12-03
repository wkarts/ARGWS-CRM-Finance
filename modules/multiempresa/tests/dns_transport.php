<?php
declare(strict_types=1);
namespace Multiempresa\Infrastructure {
    function dns_get_record(string $host, int $types): array
    {
        return $GLOBALS['test_dns'][$host] ?? [];
    }
}
namespace {
    if (PHP_SAPI !== 'cli') { exit(1); }
    require dirname(__DIR__).'/autoload.php';
    use Multiempresa\Domain\Failure;
    use Multiempresa\Infrastructure\HttpClient;

    $GLOBALS['test_dns'] = [
        'company.example.com' => [['host'=>'company.example.com','type'=>'CNAME','target'=>'Edge.Example.com.']],
        'edge.example.com' => [
            ['host'=>'edge.example.com','type'=>'AAAA','ipv6'=>'2606:4700::1111'],
            ['host'=>'edge.example.com','type'=>'A','ip'=>'1.1.1.1'],
        ],
        'private.example.com' => [['host'=>'private.example.com','type'=>'A','ip'=>'192.168.1.4']],
        'mixed.example.com' => [
            ['host'=>'mixed.example.com','type'=>'A','ip'=>'1.1.1.1'],
            ['host'=>'mixed.example.com','type'=>'AAAA','ipv6'=>'::ffff:127.0.0.1'],
        ],
        'cycle.example.com' => [['host'=>'cycle.example.com','type'=>'CNAME','target'=>'cycle.example.com']],
    ];
    $resolve = new ReflectionMethod(HttpClient::class, 'publicAddresses');
    $client = new HttpClient();
    if ($resolve->invoke($client, 'Company.Example.com') !== ['2606:4700::1111','1.1.1.1']) {
        throw new RuntimeException('The CNAME must preserve both public address families.');
    }
    echo "PASS CNAME chain yields IPv6 and IPv4 addresses for TLS fallback\n";
    foreach (['private'=>'http_private','mixed'=>'http_private','cycle'=>'http_dns'] as $host=>$expected) {
        try {
            $resolve->invoke($client,$host.'.example.com');
        } catch (Failure $failure) {
            if ($failure->reason !== $expected) { throw $failure; }
            echo "PASS DNS policy rejects ".$host."\n";
            continue;
        }
        throw new RuntimeException('Expected '.$expected);
    }
    echo "RESULT 4 DNS transport assertions passed\n";
}
