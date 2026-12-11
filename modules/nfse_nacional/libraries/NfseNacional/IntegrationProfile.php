<?php
declare(strict_types=1);
namespace NfseNacional;

/** Explicit supported contracts; environment (tpAmb) is independent of layout. */
final class IntegrationProfile
{
    public const LATEST = '1.02';

    /** Module emission policy requested for 2027; historical XML remains readable. */
    public static function legacyEmissionAvailable(): bool
    {
        $now = (new \DateTimeImmutable('@' . time()))->setTimezone(new \DateTimeZone('America/Bahia'));
        return $now->format('Y-m-d') < '2027-01-01';
    }

    public static function assertEmissionAllowed(string $environment, string $version): void
    {
        self::version($environment, $version);
        if ($version === '1.01' && !self::legacyEmissionAvailable()) {
            throw new \InvalidArgumentException('A partir de 01/01/2027, o módulo mantém o leiaute 1.01 somente para histórico. Emissões e reenvios exigem 1.02. Selecione 1.02 ou Mais recente suportada em Autenticação API. Documentos existentes conservam o leiaute original; trocar a configuração não converte rascunhos antigos.');
        }
    }

    public static function version(string $environment, ?string $version = null): string
    {
        if (!in_array($environment, ['1', '2'], true)) { throw new \InvalidArgumentException('Ambiente fiscal inválido.'); }
        $version = $version ?? ($environment === '1' ? '1.01' : self::LATEST);
        if (!in_array($version, ['1.01', '1.02'], true)) { throw new \InvalidArgumentException('Leiaute da NFS-e não suportado.'); }
        return $version;
    }

    public static function selected(array $settings, string $environment): string
    {
        $choice = (string) Config::merge($settings)['integration_layout'];
        return self::version($environment, $choice === 'latest' ? self::LATEST : $choice);
    }

    public static function sefin(string $environment, ?string $version = null): string
    {
        $version = self::version($environment, $version);
        return $environment === '1'
            ? 'https://sefin.nfse.gov.br/' . ($version === '1.02' ? 'v2' : 'SefinNacional')
            : 'https://sefin.producaorestrita.nfse.gov.br/API/SefinNacional';
    }

    /** The historical 1.01 test package differs from production 1.01. */
    public static function xmlRules(string $environment, string $version): array
    {
        self::version($environment, $version);
        $legacyProduction = $environment === '1' && $version === '1.01';
        return ['purpose_in_dps' => !$legacyProduction, 'destination_in_dps' => $version === '1.02',
            'nbs_before_description' => !$legacyProduction, 'classification_in_group' => $legacyProduction];
    }

    public static function xmlVersion(string $xml): string
    {
        $doc = XmlSigner::loadSafe($xml);
        $xp = new \DOMXPath($doc); $xp->registerNamespace('n', XmlSigner::NFSE_NS);
        $version = $xp->evaluate('string(/n:DPS/@versao | /n:NFSe/n:infNFSe/n:DPS/@versao | /n:pedRegEvento/@versao)');
        if (!in_array($version, ['1.01', '1.02'], true)) { throw new \RuntimeException('O XML armazenado não identifica um leiaute suportado.'); }
        return $version;
    }

    /** Legacy records resolve from their signed XML, never from today's settings. */
    public static function document(array $doc, callable $decrypt): string
    {
        $draft = json_decode((string) ($doc['draft_json'] ?? '{}'), true) ?: [];
        $pinned = $draft['layout_version'] ?? null;
        $meta = FiscalStatus::metadata($doc);
        $encrypted = !empty($doc['request_enc']) ? $doc['request_enc'] : ($meta['last_submitted_dps_enc'] ?? null);
        if (in_array($doc['status'] ?? '', ['authorized', 'cancelled'], true) && !empty($doc['response_enc'])) {
            $encrypted = $doc['response_enc'];
        }
        if (!$encrypted) { $encrypted = $doc['response_enc'] ?? null; }
        if ($encrypted) {
            $version = self::xmlVersion($decrypt($encrypted));
            if ($pinned !== null && $pinned !== $version) { throw new \RuntimeException('O leiaute do documento difere do XML armazenado. Nenhuma troca automática foi realizada.'); }
            return self::version((string) $doc['environment'], $version);
        }
        return self::version((string) $doc['environment'], $pinned);
    }

    public static function assertSubmission(string $environment, string $connectionVersion, string $xmlVersion): void
    {
        if (self::version($environment, $connectionVersion) !== $xmlVersion) {
            throw new \InvalidArgumentException('O leiaute XML difere da versão da API. Nenhuma transmissão foi realizada.');
        }
    }
}
