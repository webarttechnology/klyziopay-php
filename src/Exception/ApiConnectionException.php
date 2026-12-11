<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * The API could not be reached, or did not answer in time (after the SDK's own retries).
 * The request may or may not have been processed: retry with the same idempotency key.
 */
class ApiConnectionException extends \RuntimeException implements ExceptionInterface
{
    private bool $timeout;

    public function __construct(string $message, bool $timeout = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->timeout = $timeout;
    }

    /** True when the request timed out (as opposed to a refused or broken connection). */
    public function isTimeout(): bool
    {
        return $this->timeout;
    }
}
