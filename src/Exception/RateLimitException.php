<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 429: too many requests (`RATE_LIMITED`). Retry later with the same idempotency key.
 */
class RateLimitException extends ApiErrorException
{
}
