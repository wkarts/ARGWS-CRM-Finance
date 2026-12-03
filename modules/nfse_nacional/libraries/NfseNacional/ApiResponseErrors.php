<?php
declare(strict_types=1);
namespace NfseNacional;

/** Bounded extraction. Compatibility messages are diagnostic, never proof of fiscal absence. */
final class ApiResponseErrors
{
    public static function parse(array $data): array
    {
        $items = []; $complete = true; $present = false; $canonical = true;
        foreach (['erros', 'Erros', 'erro', 'Erro'] as $key) {
            if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === []) { continue; }
            $present = true;
            $raw = $data[$key];
            if (!is_array($raw)) { $items[] = ['message' => $raw]; $complete = false; continue; }
            $list = array_keys($raw) === range(0, count($raw) - 1);
            foreach ($list ? $raw : [$raw] as $item) { $items[] = $item; }
            if ($key !== 'erros' && $key !== 'erro') { $canonical = false; }
            if (($key === 'erros' && !$list) || ($key === 'erro' && $list)) { $canonical = false; }
        }
        $messages = [];
        foreach (array_slice($items, 0, 10) as $item) {
            if (!is_array($item)) { $item = ['message' => $item]; $complete = false; }
            $code = self::text($item['codigo'] ?? $item['Codigo'] ?? $item['code'] ?? $item['Code'] ?? '', 30);
            $description = self::text($item['descricao'] ?? $item['Descricao'] ?? $item['mensagem'] ?? $item['Mensagem'] ?? $item['message'] ?? $item['Message'] ?? '');
            $complement = self::text($item['complemento'] ?? $item['Complemento'] ?? '');
            $codes = [];
            foreach (['codigo', 'Codigo', 'code', 'Code'] as $alias) { if (isset($item[$alias])) { $codes[] = self::text($item[$alias], 30); } }
            if (count(array_unique($codes)) > 1) { $complete = false; $canonical = false; }
            if ($description === '' || ($code !== '' && !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,29}$/D', $code))) { $complete = false; }
            if (isset($item['Codigo']) || isset($item['Code']) || isset($item['code']) || (!isset($item['descricao']) && !isset($item['mensagem']))) { $canonical = false; }
            if ($complement !== '') { $description = trim($description . ' ' . $complement); }
            if ($description !== '' || $code !== '') {
                $messages[] = ['code' => $code, 'message' => ($code !== '' ? $code . ': ' : '') . ($description !== '' ? $description : 'Descrição não informada pelo serviço.')];
            }
        }
        if (count($items) > 10 || count($messages) !== count($items)) { $complete = false; }
        // Framework/model-validation envelopes do not establish a fiscal rejection.
        if (!$present) {
            foreach (['mensagem', 'Mensagem', 'message', 'Message', 'title', 'detail'] as $key) {
                $message = self::text($data[$key] ?? '');
                if ($message !== '') { $messages[] = ['code' => '', 'message' => $message]; }
            }
            if (is_array($data['errors'] ?? null)) {
                foreach (array_slice($data['errors'], 0, 10) as $entries) {
                    foreach (is_array($entries) ? array_slice($entries, 0, 10) : [$entries] as $entry) {
                        $message = self::text($entry);
                        if ($message !== '' && count($messages) < 10) { $messages[] = ['code' => '', 'message' => $message]; }
                    }
                }
            }
        }
        return ['errors' => array_slice($messages, 0, 10), 'complete' => $present && $complete && (bool) $messages,
            'canonical' => $present && $canonical, 'present' => $present || (bool) $messages,
            'format' => $present ? ($canonical ? 'fiscal' : 'compatible') : ($messages ? 'message' : 'unknown')];
    }

    private static function text($value, int $limit = 1500): string
    {
        if (!is_string($value) && !is_numeric($value)) { return ''; }
        $decoded = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/<\??(?:xml|DPS|NFSe|infDPS|infNFSe|Signature|X509Certificate|xNome|CPF|CNPJ|endNac|xLgr|email|fone)\b/i', $decoded)) { return '[Detalhes XML omitidos]'; }
        return mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]/', ' ', strip_tags((string) $value)) ?? ''), 0, $limit);
    }
}
