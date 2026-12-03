<?php

defined('BASEPATH') or exit('No direct script access allowed');

final class CustomerRegistrationLookup
{
    public static function lookup(string $type, string $value, ?callable $fetch = null): array
    {
        $isCnpj = $type === 'cnpj';
        $pattern = $isCnpj ? '~^(?:[0-9]{14}|[0-9]{2}\.[0-9]{3}\.[0-9]{3}/[0-9]{4}-[0-9]{2})$~D' : '/^[0-9]{5}-?[0-9]{3}$/D';
        if (!in_array($type, ['cnpj', 'cep'], true) || !preg_match($pattern, trim($value))) {
            throw new InvalidArgumentException('Confira o CNPJ numérico ou o CEP informado.');
        }
        $id = preg_replace('/\D/', '', $value);
        if ($isCnpj) {
            foreach ([12, 13] as $length) {
                $sum = 0;
                for ($i = 0; $i < $length; $i++) {
                    $sum += (int) $id[$i] * (2 + ($length - 1 - $i) % 8);
                }
                $remainder = $sum % 11;
                if (count(array_unique(str_split($id))) === 1 || (int) $id[$length] !== ($remainder < 2 ? 0 : 11 - $remainder)) {
                    throw new InvalidArgumentException('Confira os dígitos do CNPJ.');
                }
            }
        }
        $url = $isCnpj ? 'https://www.receitaws.com.br/v1/cnpj/' . $id : 'https://viacep.com.br/ws/' . $id . '/json/';
        $data = $fetch ? $fetch($url) : self::fetch($url);
        if (!is_array($data) || !is_string($data[$type] ?? null) || !empty($data['erro'])
            || ($data['status'] ?? '') === 'ERROR' || preg_replace('/\D/', '', $data[$type]) !== $id) {
            throw new RuntimeException('Cadastro indisponível.');
        }
        $map = ['logradouro' => 'address', 'bairro' => 'address_district', 'complemento' => 'address_complement',
            'uf' => 'state', 'cep' => 'zip'];
        $map += $isCnpj ? ['municipio' => 'city', 'nome' => 'company', 'fantasia' => 'trade_name',
            'numero' => 'address_number', 'telefone' => 'phonenumber'] : ['localidade' => 'city'];
        $fields = [];
        foreach ($map as $source => $target) {
            if (is_string($data[$source] ?? null) && trim($data[$source]) !== '') {
                $fields[$target] = trim($data[$source]);
            }
        }
        return $fields;
    }

    private static function fetch(string $url): ?array
    {
        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'CRM Finance', CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 131072) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            }]);
        if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
            throw new RuntimeException('Consulta indisponível.');
        }
        return json_decode($body, true);
    }
}
