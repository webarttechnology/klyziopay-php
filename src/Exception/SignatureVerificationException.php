<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * A webhook failed verification: missing headers, bad or stale timestamp, no matching signature,
 * or a body that is not a JSON object. Answer the webhook with HTTP 400 and do not trust its body.
 */
class SignatureVerificationException extends \RuntimeException implements ExceptionInterface
{
}
