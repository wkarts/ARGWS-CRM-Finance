<?php
declare(strict_types=1);
namespace NfseNacional;

/** Integrity of the registered infEvento, not trust/revocation of the embedded certificate.
 * Used only for received events from the authenticated national API (or their stored originals).
 * No remote references, XPath transforms, document rewriting or request signing.
 */
final class RegisteredEventSignature
{
    private const DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    private const EXCLUSIVE = 'http://www.w3.org/2001/10/xml-exc-c14n#';

    public static function verify(\DOMDocument $document): bool
    {
        try {
            $xp = new \DOMXPath($document); $xp->registerNamespace('n', XmlSigner::NFSE_NS); $xp->registerNamespace('ds', self::DS);
            $one = static function (string $path) use ($xp): \DOMElement {
                $nodes = $xp->query($path);
                if ($nodes->length !== 1 || !$nodes->item(0) instanceof \DOMElement) { throw new \RuntimeException('Signature structure'); }
                return $nodes->item(0);
            };
            $text = static function (string $path) use ($one): string {
                $node = $one($path);
                if ($node->getElementsByTagName('*')->length) { throw new \RuntimeException('Signature value'); }
                return trim($node->textContent);
            };
            $info = $one('/n:evento/n:infEvento'); $signature = $one('/n:evento/ds:Signature');
            if ($xp->query('//*[local-name()="infEvento"]')->length !== 1) { return false; }
            $id = $info->getAttribute('Id');
            if (!preg_match('/^EVT[0-9A-Z]{50}[0-9]{9}$/D', $id)) { return false; }
            $ids = [];
            foreach ($xp->query('//@*') as $attribute) {
                if (!in_array(strtolower($attribute->localName), ['id'], true) || $attribute->value === '') { continue; }
                if (isset($ids[$attribute->value])) { return false; }
                $ids[$attribute->value] = true;
            }
            $base = '/n:evento/ds:Signature'; $signed = $one($base . '/ds:SignedInfo'); $ref = $one($base . '/ds:SignedInfo/ds:Reference');
            if ($ref->getAttribute('URI') !== '#' . $id || $xp->query($base . '//ds:Reference')->length !== 1
                || $xp->query($base . '/ds:Object | ' . $base . '/ds:KeyInfo/ds:RetrievalMethod')->length) { return false; }
            $cm = $one($base . '/ds:SignedInfo/ds:CanonicalizationMethod');
            $sm = $one($base . '/ds:SignedInfo/ds:SignatureMethod');
            $dm = $one($base . '/ds:SignedInfo/ds:Reference/ds:DigestMethod');
            foreach ([$cm, $sm, $dm] as $algorithm) { if ($algorithm->getElementsByTagName('*')->length) { return false; } }
            $digestAlgorithms = [self::DS . 'sha1'=>'sha1', 'http://www.w3.org/2001/04/xmlenc#sha256'=>'sha256', 'http://www.w3.org/2001/04/xmlenc#sha512'=>'sha512'];
            $signatureAlgorithms = [self::DS . 'rsa-sha1'=>OPENSSL_ALGO_SHA1, 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256'=>OPENSSL_ALGO_SHA256,
                'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512'=>OPENSSL_ALGO_SHA512];
            $digestAlgorithm = $digestAlgorithms[$dm->getAttribute('Algorithm')] ?? null;
            $signatureAlgorithm = $signatureAlgorithms[$sm->getAttribute('Algorithm')] ?? null;
            if ($digestAlgorithm === null || $signatureAlgorithm === null) { return false; }
            $transforms = $xp->query($base . '/ds:SignedInfo/ds:Reference/ds:Transforms/ds:Transform');
            $algorithms = [];
            foreach ($transforms as $transform) { if ($transform->getElementsByTagName('*')->length) { return false; } $algorithms[] = $transform->getAttribute('Algorithm'); }
            // The outer Signature is a sibling of infEvento. Enveloped removal is therefore a no-op;
            // nested signatures inside the registered request remain part of the signed payload.
            if ($algorithms && $algorithms[0] === self::DS . 'enveloped-signature') { array_shift($algorithms); }
            if (count($algorithms) > 1) { return false; }
            $referenceC14n = $algorithms[0] ?? self::C14N;
            $digest = self::decode($text($base . '/ds:SignedInfo/ds:Reference/ds:DigestValue'), 128);
            if (!hash_equals(hash($digestAlgorithm, self::canonical($info, $referenceC14n), true), $digest)) { return false; }
            $value = self::decode($text($base . '/ds:SignatureValue'), 8192);
            $cert = self::decode($text($base . '/ds:KeyInfo/ds:X509Data/ds:X509Certificate'), 65536);
            $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($cert), 64, "\n") . "-----END CERTIFICATE-----\n";
            $key = @openssl_pkey_get_public($pem); if ($key === false) { return false; }
            $details = openssl_pkey_get_details($key);
            if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 1024) { return false; }
            return @openssl_verify(self::canonical($signed, $cm->getAttribute('Algorithm')), $value, $key, $signatureAlgorithm) === 1;
        } catch (\Throwable $error) { return false; }
    }

    private static function canonical(\DOMElement $element, string $algorithm): string
    {
        if (!in_array($algorithm, [self::C14N, self::EXCLUSIVE], true)) { throw new \RuntimeException('Unsupported canonicalization'); }
        $result = $element->C14N($algorithm === self::EXCLUSIVE, false);
        if (!is_string($result)) { throw new \RuntimeException('Canonicalization failed'); }
        return $result;
    }
    private static function decode(string $value, int $limit): string
    {
        if (strlen($value) > $limit * 2) { throw new \RuntimeException('Signature size'); }
        $decoded = base64_decode(preg_replace('/\s+/', '', $value), true);
        if (!is_string($decoded) || $decoded === '' || strlen($decoded) > $limit) { throw new \RuntimeException('Signature encoding'); }
        return $decoded;
    }
}
