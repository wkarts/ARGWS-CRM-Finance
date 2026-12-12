<?php
declare(strict_types=1);
namespace NfseNacional;

/** Company identification is resolved in the package's current, validated scope. */
final class PackageCompany
{
    public static function fromSettings(array $settings, string $expectedIssuer = ''): array
    {
        $provider = $settings['provider'] ?? [];
        $id = Config::taxId($provider['tax_id'] ?? '');
        if ($expectedIssuer !== '' && !hash_equals($expectedIssuer, $id)) {
            throw new \RuntimeException('A empresa do pacote não corresponde ao cadastro atual.');
        }
        $name = Config::text($provider['name'] ?? '', 200);
        $name = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name) ?? '');
        $formatted = $id;
        if (preg_match('/^([0-9A-Z]{2})([0-9A-Z]{3})([0-9A-Z]{3})([0-9A-Z]{4})([0-9]{2})$/D', $id, $p)) {
            $formatted = "$p[1].$p[2].$p[3]/$p[4]-$p[5]";
        } elseif (preg_match('/^([0-9]{3})([0-9]{3})([0-9]{3})([0-9]{2})$/D', $id, $p)) {
            $formatted = "$p[1].$p[2].$p[3]-$p[4]";
        }
        return ['name'=>$name !== '' ? $name : 'Empresa', 'tax_id'=>$id, 'tax_id_label'=>$formatted];
    }

    public static function subject(array $company): string
    { return $company['name'] . ($company['tax_id_label'] !== '' ? ' — ' . $company['tax_id_label'] : ''); }

    public static function body(array $company, string $environment): string
    {
        return 'Empresa: ' . $company['name'] . "\n"
            . ($company['tax_id_label'] !== '' ? 'CPF/CNPJ: ' . $company['tax_id_label'] . "\n" : '')
            . 'Ambiente: ' . ($environment === '1' ? 'Produção' : 'Homologação — sem validade jurídica') . "\n\n";
    }
}
