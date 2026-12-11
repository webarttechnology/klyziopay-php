<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 401: the API key is missing, malformed, unknown or rolled (`UNAUTHORIZED`).
 */
class AuthenticationException extends ApiErrorException
{
}
