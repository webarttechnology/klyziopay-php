<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * Implemented by every exception the SDK throws, so one `catch (ExceptionInterface $e)` catches them all.
 */
interface ExceptionInterface extends \Throwable
{
}
