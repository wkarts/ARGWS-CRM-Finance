<?php
declare(strict_types=1);
namespace NfseNacional;

/** Only a bounded fiscal status code is available for diagnostics, never XML. */
final class NoteStatusException extends \InvalidArgumentException
{
    public readonly string $statusCode;
    public function __construct(string $value)
    {
        $this->statusCode = preg_match('/^[0-9]{3}$/D', $value) ? $value : ($value === '' ? 'missing' : 'invalid');
        parent::__construct('O XML não contém uma situação de NFS-e gerada reconhecida pelo leiaute nacional.');
    }
}
