<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 403: the key is valid but not allowed to do this (`FORBIDDEN`, `ACCOUNT_NOT_APPROVED`, `PAYMENTS_NOT_ENABLED`).
 */
class PermissionException extends ApiErrorException
{
}
