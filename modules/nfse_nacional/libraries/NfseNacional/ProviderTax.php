<?php
declare(strict_types=1);
namespace NfseNacional;

/** Explicit revision of issuer tax fields only. Identity and original fiscal XML are never inputs. */
final class ProviderTax
{
    public const SIMPLE = ['1'=>'Não optante', '2'=>'Optante — MEI', '3'=>'Optante — ME / EPP'];
    public const APPORTIONMENT = [
        ''=>'Não informar',
        '1'=>'Tributos federais e ISSQN pelo Simples',
        '2'=>'Tributos federais pelo Simples e ISSQN fora do Simples',
        '3'=>'Tributos federais e ISSQN fora do Simples',
    ];
    public const SPECIAL = ['0'=>'Nenhum', '1'=>'Ato cooperado', '2'=>'Estimativa', '3'=>'Microempresa municipal',
        '4'=>'Notário ou registrador', '5'=>'Profissional autônomo', '6'=>'Sociedade de profissionais', '9'=>'Outros'];

    public static function revise(array $provider, $input): array
    {
        $allowed = ['simple_status'=>self::SIMPLE, 'simple_apportionment'=>self::APPORTIONMENT, 'special_regime'=>self::SPECIAL];
        if (!is_array($input) || array_diff(array_keys($input), array_keys($allowed))) {
            throw new \InvalidArgumentException('Revisão do enquadramento do emitente inválida.');
        }
        foreach ($input as $key => $value) {
            if (!is_string($value) || !array_key_exists($value, $allowed[$key])) {
                throw new \InvalidArgumentException('Selecione uma opção válida para o enquadramento do emitente.');
            }
            $provider[$key] = $value;
        }
        return $provider;
    }

    public static function differs(array $provider, array $settings): bool
    {
        foreach (['simple_status'=>'1', 'simple_apportionment'=>'', 'special_regime'=>'0'] as $key => $default) {
            if ((string) ($provider[$key] ?? $default) !== (string) ($settings[$key] ?? $default)) { return true; }
        }
        return false;
    }
}
