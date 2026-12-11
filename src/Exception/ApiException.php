<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 5xx: a server-side error (`INTERNAL_ERROR`, `PROVIDER_ERROR`, `PAYMENTS_UNAVAILABLE`, `WEBHOOKS_UNAVAILABLE`), or an answer that was not a KlyzioPay envelope.
 */
class ApiException extends ApiErrorException
{
}
