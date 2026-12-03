<?php
declare(strict_types=1);
namespace NfseNacional;

/** Only an official XML with the same DPS identity and different business data proves occupation. */
final class NumberingConflict
{
    public static function confirmed(array $document, string $signed, array $response): bool
    {
        if (!XmlSigner::verify($signed)) { throw new \RuntimeException('A DPS original não passou na verificação da assinatura.'); }
        $official = ApiClient::decodeXml($response);
        $expected = self::xpath($signed); $actual = self::xpath($official);
        $e = '/n:DPS/n:infDPS'; $a = '/n:NFSe/n:infNFSe/n:DPS/n:infDPS';
        $provider = ['tax_id' => $expected->evaluate('string(' . $e . '/n:prest/n:CNPJ)') ?: $expected->evaluate('string(' . $e . '/n:prest/n:CPF)'),
            'municipality_code' => $expected->evaluate('string(' . $e . '/n:cLocEmi)')];
        if (DpsBuilder::identifier($provider, $expected->evaluate('string(' . $e . '/n:serie)'), $expected->evaluate('string(' . $e . '/n:nDPS)')) !== $document['dps_id']
            || (isset($response['idDps']) && $response['idDps'] !== $document['dps_id'])) {
            throw new ApiException('Identificação da DPS inconsistente. A numeração não foi alterada.', 200, true);
        }
        foreach (['/@Id', '/tpAmb', '/serie', '/nDPS', '/prest/CNPJ', '/prest/CPF'] as $part) {
            $path = str_replace('/', '/n:', $part); $path = str_replace('/n:@', '/@', $path);
            if ($expected->evaluate('string(' . $e . $path . ')') !== $actual->evaluate('string(' . $a . $path . ')')) {
                throw new ApiException('A consulta retornou identidade fiscal divergente. A numeração não foi alterada.', 200, true);
            }
        }
        if ($actual->query($a)->length !== 1 || $actual->query('//*[local-name()="infDPS"]')->length !== 1
            || $actual->evaluate('string(' . $a . '/@Id)') !== $document['dps_id']
            || $actual->evaluate('string(' . $a . '/n:tpAmb)') !== $document['environment']
            || (string) ($response['tipoAmbiente'] ?? '') !== $document['environment']) {
            throw new ApiException('O XML não confirma a ocupação desta DPS no ambiente consultado. A numeração foi preservada.', 200, true);
        }
        foreach (['/n:toma', '/n:dCompet', '/n:valores/n:vServPrest/n:vServ'] as $part) {
            if ($expected->query($e . $part)->length !== 1 || $actual->query($a . $part)->length !== 1) {
                throw new ApiException('O XML consultado possui dados ausentes ou ambíguos. A numeração foi preservada.', 200, true);
            }
        }
        if ($actual->query($a . '/n:toma/*[local-name()="CPF" or local-name()="CNPJ"]')->length !== 1) {
            throw new ApiException('A identificação do tomador no XML consultado é ambígua. A numeração foi preservada.', 200, true);
        }
        try { DpsCorrelation::assertMatches($signed, $official); return false; }
        catch (\UnexpectedValueException $mismatch) {
            foreach (['/n:toma/n:CNPJ', '/n:toma/n:CPF', '/n:dCompet', '/n:valores/n:vServPrest/n:vServ'] as $part) {
                $left = $expected->evaluate('string(' . $e . $part . ')'); $right = $actual->evaluate('string(' . $a . $part . ')');
                if ($part === '/n:valores/n:vServPrest/n:vServ') { $left = Decimal::normalize($left); $right = Decimal::normalize($right); }
                if ($left !== $right && ($left !== '' || $right !== '')) { return true; }
            }
            throw new ApiException('A DPS localizada diverge em outros detalhes, mas não há evidência suficiente para avançar a numeração automaticamente. Confira o XML e a operação.', 200, true, [], $mismatch, 'numbering_review');
        }
    }

    private static function xpath(string $xml): \DOMXPath
    {
        $xp = new \DOMXPath(XmlSigner::loadSafe($xml)); $xp->registerNamespace('n', XmlSigner::NFSE_NS); return $xp;
    }
}
