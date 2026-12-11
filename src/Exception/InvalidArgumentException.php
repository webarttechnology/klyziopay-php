<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * A wrong argument passed to the SDK (missing `base_url`, malformed API key, empty id, bad webhook secret).
 * Thrown before any request is sent. Extends PHP's own \InvalidArgumentException.
 */
class InvalidArgumentException extends \InvalidArgumentException implements ExceptionInterface
{
}
