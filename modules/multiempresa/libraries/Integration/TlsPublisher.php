<?php
declare(strict_types=1);
namespace Multiempresa\Integration;

use Multiempresa\Domain\Failure;

final class TlsPublisher
{
    public function __construct(private $transport = null) {}

    public function request(string $domain, string $operation, array $certificate = []): array
    {
        $request = ['domain'=>$domain,'operation'=>$operation] + $certificate;
        if ($this->transport !== null) {
            $response = ($this->transport)($request);
        } elseif (DockerTlsPublisher::online((string)getenv('ARGWS_COMPANY_TLS_DIRECTORY'))) {
            $response = DockerTlsPublisher::request(getenv('ARGWS_COMPANY_TLS_DIRECTORY'),$domain,$operation,$certificate);
        } else {
            $socket = @stream_socket_client('unix:///run/multiempresa-tls.sock', $error, $message, 2);
            if (!$socket) {
                throw new Failure('acme_publisher_unavailable', 'O publicador TLS está indisponível. Confira o serviço HTTPS da stack ou o publicador do CloudPanel.');
            }
            try {
                stream_set_timeout($socket, 24);
                $body = json_encode($request, JSON_THROW_ON_ERROR)."\n";
                while ($body !== '') {
                    $sent = @fwrite($socket, $body);
                    if (!$sent) {
                        throw new Failure('acme_publisher_unavailable', 'Não foi possível enviar o certificado ao publicador TLS.');
                    }
                    $body = substr($body, $sent);
                }
                $response = json_decode((string)fgets($socket, 4096),true);
            } finally {
                fclose($socket);
            }
        }
        if (($response['ok'] ?? false) !== true || ($response['domain'] ?? null) !== $domain) {
            $message = match ($response['error'] ?? '') {
                'scope' => 'O publicador TLS foi configurado para outro domínio base.',
                'reload' => 'O Nginx recusou a publicação. Verifique o vhost e o log do publicador.',
                'certificate' => 'O publicador recusou o certificado, a cadeia ou a chave.',
                default => 'O publicador TLS não confirmou a operação.',
            };
            throw new Failure('acme_publisher', $message);
        }
        return $response;
    }
}
