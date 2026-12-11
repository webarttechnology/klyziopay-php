<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 400 (and any other 4xx without its own class): the request failed validation (`VALIDATION_ERROR`). See getFields().
 */
class InvalidRequestException extends ApiErrorException
{
}
