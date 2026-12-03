<?php
declare(strict_types=1);
namespace Multiempresa\Integration;

use Multiempresa\Domain\Failure;

/** The RFC 8555 operations needed for a DNS-01 wildcard order. */
final class Acme
{
    private string $host;
    private array $directory = [];
    private string $nonce = '';

    public function __construct(string $environment, private $transport = null)
    {
        $this->host = match ($environment) {
            'production' => 'acme-v02.api.letsencrypt.org',
            'staging' => 'acme-staging-v02.api.letsencrypt.org',
            default => throw new Failure('acme_environment', 'Ambiente ACME inválido.'),
        };
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function key(): string
    {
        $key = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        if (!$key || !openssl_pkey_export($key, $pem)) {
            throw new Failure('acme_key', 'Não foi possível gerar a chave TLS com OpenSSL.');
        }
        return $pem;
    }

    private static function jwk(string $pem): array
    {
        $key = openssl_pkey_get_private($pem);
        $details = $key ? openssl_pkey_get_details($key) : false;
        if (empty($details['rsa']['e']) || empty($details['rsa']['n'])) {
            throw new Failure('acme_key', 'A chave da conta ACME é inválida.');
        }
        return ['e'=>self::b64($details['rsa']['e']),'kty'=>'RSA','n'=>self::b64($details['rsa']['n'])];
    }

    public static function dnsValue(string $token, string $accountKey): string
    {
        $thumbprint = self::b64(hash('sha256', json_encode(self::jwk($accountKey), JSON_THROW_ON_ERROR), true));
        return self::b64(hash('sha256', $token.'.'.$thumbprint, true));
    }

    public function endpoint(string $name): string
    {
        if (!$this->directory) {
            $result = $this->request('GET', 'https://'.$this->host.'/directory');
            $this->directory = $this->result($result, [200]);
        }
        return $this->url($this->directory[$name] ?? '');
    }

    public function url(mixed $url): string
    {
        $parts = is_string($url) && strlen($url) <= 2048 && !preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            ? parse_url($url) : false;
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== $this->host
            || isset($parts['port']) || isset($parts['user'])
            || isset($parts['pass']) || isset($parts['fragment']) || empty($parts['path'])) {
            throw new Failure('acme_endpoint', 'A autoridade retornou um endereço ACME inesperado.');
        }
        return $url;
    }

    /** Null payload is POST-as-GET. Pass an empty object to acknowledge a challenge. */
    public function post(string $url, string $pem, ?string $kid, array|object|null $payload, string $accept = 'application/json'): array
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($this->nonce === '') {
                $response = $this->request('HEAD', $this->endpoint('newNonce'));
                $this->result($response, [200,204], false);
            }
            if (!preg_match('/\A[A-Za-z0-9_-]{1,256}\z/', $this->nonce)) {
                throw new Failure('acme_nonce', 'A autoridade não retornou um nonce ACME válido.');
            }
            $protected = ['alg'=>'RS256','nonce'=>$this->nonce,'url'=>$this->url($url)];
            if ($kid === null) {
                $protected['jwk'] = self::jwk($pem);
            } else {
                $protected['kid'] = $this->url($kid);
            }
            $header = self::b64(json_encode($protected, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $data = $payload === null ? '' : self::b64(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            if (!openssl_sign($header.'.'.$data, $signature, $pem, OPENSSL_ALGO_SHA256)) {
                throw new Failure('acme_sign', 'Não foi possível assinar a solicitação ACME.');
            }
            $response = $this->request('POST', $url, json_encode([
                'protected'=>$header,'payload'=>$data,'signature'=>self::b64($signature),
            ], JSON_THROW_ON_ERROR), $accept);
            $problem = $response['status'] === 400 ? json_decode($response['body'],true) : null;
            if (($problem['type'] ?? '') !== 'urn:ietf:params:acme:error:badNonce') {
                return $response;
            }
        }
        throw new Failure('acme_nonce', 'A autoridade recusou o nonce ACME.');
    }

    public function result(array $response, array $expected, bool $json = true): array
    {
        if (!in_array($response['status'], $expected, true)) {
            $problem = json_decode($response['body'],true);
            $type = is_string($problem['type'] ?? null) ? $problem['type'] : '';
            $reason = preg_match('/\Aurn:ietf:params:acme:error:([a-zA-Z0-9]+)\z/', $type, $m) ? $m[1] : 'http';
            throw new Failure('acme_'.$reason, 'Let’s Encrypt retornou HTTP '.$response['status'].' ('.$reason.').',503,[
                'retry_after'=>self::retry($response, 0),
            ]);
        }
        if (!$json) {
            return [];
        }
        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new Failure('acme_response', 'A autoridade retornou uma resposta ACME inválida.');
        }
        return $data;
    }

    public static function retry(array $response, int $default = 60): int
    {
        $header = (string)($response['headers']['retry-after'] ?? '');
        if ($header === '') {
            return $default;
        }
        $delay = ctype_digit($header) ? (int)$header : (int)strtotime($header) - time();
        return min(30 * 86400, max($default, $delay));
    }

    private function request(string $method, string $url, ?string $body = null, string $accept = 'application/json'): array
    {
        $url = $this->url($url);
        if ($this->transport !== null) {
            $response = ($this->transport)($method,$url,$body,$accept);
        } else {
            $handle = curl_init($url);
            $headers = [];
            $content = '';
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_NOBODY=>$method === 'HEAD',
                CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>6, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER=>['Accept: '.$accept,'Content-Type: application/jose+json'],
                CURLOPT_HEADERFUNCTION=>static function($handle,string $line) use (&$headers): int {
                    if (str_contains($line, ':')) {
                        [$name,$value] = explode(':',$line,2);
                        if (in_array(strtolower($name), ['replay-nonce','location','retry-after'],true)) {
                            $headers[strtolower($name)] = trim($value);
                        }
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk) use (&$content): int {
                    if (strlen($content) + strlen($chunk) > 65536) {
                        return 0;
                    }
                    $content .= $chunk;
                    return strlen($chunk);
                },
            ]);
            if ($body !== null) {
                curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
            }
            $ok = curl_exec($handle);
            $response = ['status'=>(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE),'headers'=>$headers,'body'=>$content];
            curl_close($handle);
            if ($ok === false) {
                throw new Failure('acme_connection', 'Não foi possível conectar ao Let’s Encrypt.');
            }
        }
        $this->nonce = (string)($response['headers']['replay-nonce'] ?? '');
        return $response;
    }
}
