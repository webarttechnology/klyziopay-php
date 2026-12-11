<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 409: `CONFLICT`, `IDEMPOTENCY_CONFLICT`, `REFUND_NOT_ALLOWED`, `WEBHOOK_ENDPOINT_LIMIT` and other state conflicts.
 */
class ConflictException extends ApiErrorException
{
}
