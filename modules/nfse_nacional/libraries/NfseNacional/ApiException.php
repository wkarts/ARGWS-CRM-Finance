<?php
declare(strict_types=1);

namespace NfseNacional;

/** A transport failure must never be treated as a fiscal rejection. */
final class ApiException extends \RuntimeException
{
    private int $status;
    private bool $uncertain;
    private array $messages;
    private string $category;
    private array $related;
    private int $retryAfter;

    public function __construct(string $message, int $status = 0, bool $uncertain = false, array $errors = [], ?\Throwable $previous = null, string $category = '', array $related = [], int $retryAfter = 0)
    {
        parent::__construct($message, 0, $previous);
        $this->status = $status;
        $this->uncertain = $uncertain;
        $this->messages = $errors;
        $this->category = $category;
        $this->related = $related;
        $this->retryAfter = max(0, $retryAfter);
    }

    public function httpStatus(): int { return $this->status; }
    public function isUncertain(): bool { return $this->uncertain; }
    public function errors(): array { return $this->messages; }
    public function diagnosticCategory(): string { return $this->category; }
    public function relatedErrors(): array { return $this->related; }
    public function retryAfter(): int { return $this->retryAfter; }
}
