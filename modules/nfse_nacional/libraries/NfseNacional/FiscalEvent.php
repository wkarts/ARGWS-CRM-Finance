<?php
declare(strict_types=1);

namespace NfseNacional;

/** A registered event received over the authenticated SEFIN connection.
 * This is structural/correlation validation, not a certificate-chain check.
 * A pedRegEvento request alone never confirms cancellation.
 */
final class FiscalEvent
{
    private const CANCELLATION_TYPES = ['101101', '105102', '105104', '305101'];

    public static function fromXml(string $xml, string $accessKey, string $environment): array
    {
        if ($xml === '' || strlen($xml) > 5242880 || !preg_match('/^[0-9A-Z]{50}$/D', $accessKey)
            || !in_array($environment, ['1', '2'], true)) {
            throw new FiscalEventException('O evento fiscal ou sua identificação está inválido.');
        }
        $document = XmlSigner::loadSafe($xml);
        $root = $document->documentElement;
        if (!$root || $root->localName !== 'evento' || $root->namespaceURI !== XmlSigner::NFSE_NS) {
            throw new FiscalEventException('A resposta não contém um evento fiscal registrado.');
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('n', XmlSigner::NFSE_NS);
        $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
        foreach (['evento', 'infEvento', 'pedRegEvento', 'infPedReg'] as $name) {
            if ($xpath->query('//*[local-name()="' . $name . '"]')->length !== 1) {
                throw new FiscalEventException('O evento contém grupos fiscais ausentes ou duplicados.');
            }
        }
        $info = $xpath->query('/n:evento/n:infEvento');
        $request = $xpath->query('/n:evento/n:infEvento/n:pedRegEvento/n:infPedReg');
        if ($info->length !== 1 || $request->length !== 1
            || $xpath->query('/n:evento/ds:Signature')->length !== 1) {
            throw new FiscalEventException('A resposta não contém a estrutura de um evento registrado.');
        }
        $value = static function (string $path) use ($xpath): string {
            $nodes = $xpath->query('/n:evento/n:infEvento/n:' . str_replace('/', '/n:', $path));
            if ($nodes->length !== 1 || $nodes->item(0)->getElementsByTagName('*')->length > 0) {
                throw new FiscalEventException('Campo obrigatório do evento ausente ou duplicado: ' . $path . '.');
            }
            return trim((string) $nodes->item(0)->textContent);
        };
        $id = $info->item(0)->getAttribute('Id');
        if (!preg_match('/^EVT([0-9A-Z]{50})([0-9]{6})([0-9]{3})$/D', $id, $parts)
            || !hash_equals($accessKey, $parts[1])) {
            throw new FiscalEventException('O identificador do evento não corresponde à NFS-e consultada.');
        }
        $type = $parts[2];
        $sequence = $value('nSeqEvento');
        $prefix = 'pedRegEvento/infPedReg/';
        // The archived 1.00 layout identifies EVT/PRE with nPedRegEvento.
        // It is a request number, distinct from the registered event sequence.
        // Current requests omit this field and identify EVT with nSeqEvento.
        $requestNumbers = $xpath->query('/n:evento/n:infEvento/n:pedRegEvento/n:infPedReg/n:nPedRegEvento');
        $requestNumber = $requestNumbers->length ? $value($prefix . 'nPedRegEvento') : $sequence;
        // Historical substitutions distributed by ADN can have both numeric
        // fields zero despite a registered EVT occurrence 001. Preserve them;
        // this received-document exception is limited to event 105102.
        $legacyZeroRequest = $type === '105102' && $parts[3] === '001'
            && preg_match('/^0{1,3}$/D', $sequence) === 1
            && $requestNumbers->length === 1 && preg_match('/^0{1,3}$/D', $requestNumber) === 1;
        // Historical ADN cancellations can carry nSeqEvento=0 while the
        // explicit request number and EVT identity both identify request 001.
        // Keep the source sequence/XML unchanged. This compatibility is limited
        // to a single cancellation with an independently correlated request.
        $legacyZeroSequence = $legacyZeroRequest || (preg_match('/^0{1,3}$/D', $sequence) === 1
            && $requestNumbers->length === 1 && preg_match('/^0{0,2}1$/D', $requestNumber) === 1
            && $parts[3] === '001' && in_array($type, self::CANCELLATION_TYPES, true));
        if (!preg_match('/^[0-9]{1,3}$/D', $sequence) || ((int) $sequence < 1 && !$legacyZeroSequence)
            || !preg_match('/^[0-9]{1,3}$/D', $requestNumber) || ((int) $requestNumber < 1 && !$legacyZeroRequest)
            || (str_pad($requestNumber, 3, '0', STR_PAD_LEFT) !== $parts[3] && !$legacyZeroRequest)) {
            throw new FiscalEventException('O número do evento ou do pedido não corresponde ao identificador registrado.', [
                'event_sequence' => self::safeNumber($sequence), 'event_id_suffix' => $parts[3],
                'event_request_number' => $requestNumbers->length ? self::safeNumber($requestNumber) : 'missing',
                'event_type' => $type]);
        }
        if (!hash_equals($accessKey, $value($prefix . 'chNFSe')) || $value($prefix . 'tpAmb') !== $environment) {
            throw new FiscalEventException('O evento não corresponde à chave ou ao ambiente consultado.');
        }
        $requestId = $request->item(0)->getAttribute('Id');
        $requestIds = ['PRE' . $accessKey . $type, 'PRE' . $accessKey . $type . $parts[3]];
        if ($legacyZeroRequest) { $requestIds[] = 'PRE' . $accessKey . $type . '000'; }
        $requestIdentity = self::requestIdentity($document, $requestId, $requestIds, $accessKey, $type,
            $sequence, $parts[3], $requestNumbers->length ? $requestNumber : 'missing');
        $payloads = [];
        foreach ($request->item(0)->childNodes as $child) {
            if ($child instanceof \DOMElement && preg_match('/^e[0-9]{6}$/D', $child->localName)) { $payloads[] = $child; }
        }
        if (count($payloads) !== 1 || $payloads[0]->namespaceURI !== XmlSigner::NFSE_NS || $payloads[0]->localName !== 'e' . $type) {
            throw new FiscalEventException('O tipo de evento difere do conteúdo registrado.');
        }
        $processed = $value('dhProc');
        if (!self::validTimestamp($processed) || !self::validTimestamp($value($prefix . 'dhEvento'))) {
            throw new FiscalEventException('A data do evento registrado está inválida.');
        }
        // Historical official TCInfEvento uses nDFe; newer schemas renamed it nDFSe.
        // Require exactly one direct, namespace-qualified field, including across aliases.
        $recordFields = $xpath->query('/n:evento/n:infEvento/n:nDFSe | /n:evento/n:infEvento/n:nDFe');
        if ($recordFields->length !== 1) {
            throw new FiscalEventException('O número do registro do evento está ausente ou duplicado (nDFSe/nDFe).');
        }
        $recordNumber = $value($recordFields->item(0)->localName);
        if (!preg_match('/^[0-9]{1,13}$/D', $recordNumber)
            || !in_array($value('ambGer'), ['1', '2', '3'], true)) {
            throw new FiscalEventException('O registro fiscal do evento está inválido.');
        }
        if ($type === '105104' && $value($prefix . 'e105104/cMotivo') !== '1') {
            throw new FiscalEventException('O evento não confirma o deferimento do cancelamento.');
        }
        if (in_array($type, self::CANCELLATION_TYPES, true) && (int) $sequence !== 1 && !$legacyZeroSequence) {
            throw new FiscalEventException('O sequencial do cancelamento está inválido.');
        }
        return [
            'id' => $id, 'type' => $type, 'sequence' => (int) $sequence, 'request_number' => (int) $requestNumber,
            'legacy_zero_sequence' => $legacyZeroSequence, 'legacy_zero_request' => $legacyZeroRequest,
            'request_identity_recovery' => $requestIdentity,
            'access_key' => $accessKey, 'environment' => $environment,
            'processed_at' => $processed, 'record_number' => $recordNumber,
            'cancellation' => in_array($type, self::CANCELLATION_TYPES, true),
            // nDFSe and EVT are record identifiers, never an invented NF-e protocol.
            'protocol' => '', 'xml' => $xml,
        ];
    }

    /** Match a queried occurrence without rewriting a historical source sequence. */
    public static function matchesSequence(array $event, int $expected): bool
    {
        if ($expected < 1 || $expected > 999) { return false; }
        return ($event['sequence'] ?? null) === $expected
            || ($expected === 1 && ($event['legacy_zero_sequence'] ?? false) === true
                && ($event['sequence'] ?? null) === 0
                && (($event['request_number'] ?? null) === 1
                    || (($event['legacy_zero_request'] ?? false) === true && ($event['request_number'] ?? null) === 0
                        && ($event['type'] ?? '') === '105102'))
                && ($event['cancellation'] ?? false) === true);
    }

    private static function safeNumber(string $value): string
    { return preg_match('/^[0-9]{1,3}$/D', $value) ? $value : 'invalid'; }

    /** Received-document compatibility, shared by distribution, queries and archived event reads. */
    private static function requestIdentity(\DOMDocument $document, string $id, array $expected,
        string $key, string $type, string $sequence, string $suffix, string $number): string
    {
        if (in_array($id, $expected, true)) { return ''; }
        $shape = $id === '' ? 'missing' : 'opaque'; $contradiction = false; $idSuffix = 'invalid';
        if (preg_match('/^PRE([0-9A-Z]{50})([0-9]{6})(.*)$/Ds', $id, $parts)) {
            $shape = 'structured'; $idSuffix = self::safeNumber($parts[3]);
            $contradiction = !hash_equals($key, $parts[1]) || $parts[2] !== $type;
            if (!$contradiction && preg_match('/^[0-9]{1,3}$/D', $parts[3])) {
                $normalized = 'PRE' . $key . $type . str_pad($parts[3], 3, '0', STR_PAD_LEFT);
                if (in_array($normalized, $expected, true)) { return 'numeric_suffix'; }
                // Record the auxiliary mismatch if stronger registered-event validation also fails.
                $contradiction = true;
            }
        }
        // A registered event can retain a generated/legacy request Id that does not
        // reproduce its current naming rule. In this path, the *whole infEvento*
        // must be signed, including the original request and its actual chNFSe.
        // Envelope key, EVT key, chNFSe, environment, payload type and occurrence
        // still have to agree. No field is inferred from or rewritten using Id.
        if (strlen($id) <= 512 && RegisteredEventSignature::verify($document)) { return 'registered_signature'; }
        throw new FiscalEventException('O pedido de registro não corresponde ao evento retornado.', [
            'event_type'=>$type, 'event_sequence'=>self::safeNumber($sequence), 'event_id_suffix'=>$suffix,
            'event_request_number'=>$number === 'missing' ? 'missing' : self::safeNumber($number),
            'event_request_id_shape'=>$shape, 'event_request_id_length'=>min(513, strlen($id)), 'event_request_id_suffix'=>$idSuffix,
            'event_identity_reason'=>$contradiction ? 'conflicting_identity' : 'unverified_registered_signature',
        ]);
    }

    private static function validTimestamp(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:[+-]\d{2}:\d{2}|Z)$/D', $value)) { return false; }
        try {
            $date = new \DateTimeImmutable($value);
            return $date->format('Y-m-d\TH:i:s') === substr($value, 0, 19);
        } catch (\Throwable $error) { return false; }
    }
}
