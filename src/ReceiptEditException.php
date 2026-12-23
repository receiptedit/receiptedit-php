<?php

declare(strict_types=1);

namespace ReceiptEdit;

/**
 * Error returned by the API, or a network failure (status 0).
 *
 * getCode() returns the HTTP status. The API error code (for example INVALID_INPUT) is in $errorCode.
 */
class ReceiptEditException extends \RuntimeException
{
    /**
     * @param string $errorCode For example INVALID_INPUT, INVALID_KEY, BRAND_NOT_ALLOWED, EINVOICE_INPUT,
     *     EINVOICE_RULES_FAILED, RATE_LIMITED, MONTHLY_LIMIT, BUSY, STATE_NOT_FOUND, ZIP_NOT_FOUND,
     *     NETWORK_ERROR or TIMEOUT.
     * @param int $status HTTP status, or 0 for network errors and timeouts.
     * @param string|null $field The input field at fault, for example items[0].unit_price.
     * @param list<array<string, mixed>>|null $details For EINVOICE_RULES_FAILED: each official rule that failed.
     * @param float|null $retryAfter Seconds from the Retry-After header.
     * @param mixed $body The decoded error body.
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'ERROR',
        public readonly int $status = 0,
        public readonly ?string $field = null,
        public readonly ?array $details = null,
        public readonly ?float $retryAfter = null,
        public readonly mixed $body = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** The API error code, for example INVALID_INPUT or ZIP_NOT_FOUND. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** HTTP status, or 0 for network errors and timeouts. */
    public function getStatus(): int
    {
        return $this->status;
    }

    public function getField(): ?string
    {
        return $this->field;
    }

    /** @return list<array<string, mixed>>|null */
    public function getDetails(): ?array
    {
        return $this->details;
    }

    public function getRetryAfter(): ?float
    {
        return $this->retryAfter;
    }
}
