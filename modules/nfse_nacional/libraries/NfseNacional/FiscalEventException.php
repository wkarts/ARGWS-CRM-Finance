<?php
declare(strict_types=1);
namespace NfseNacional;

/** Fixed application diagnostics and bounded non-identifying numeric fields only. */
final class FiscalEventException extends \InvalidArgumentException
{
    public function __construct(string $message, private array $details = []) { parent::__construct($message); }
    public function diagnostics(): array { return $this->details; }
}
