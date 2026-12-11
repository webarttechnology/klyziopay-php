<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * HTTP 404: no such resource for this account in the key's mode (`NOT_FOUND`).
 */
class NotFoundException extends ApiErrorException
{
}
