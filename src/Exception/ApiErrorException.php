<?php

declare(strict_types=1);

namespace KlyzioPay\Exception;

/**
 * The API answered with an error envelope (`success: false`).
 *
 * - getMessage(): the user-friendly `message`, safe to show to end users.
 * - getDetail(): the technical `detail` for developers and logs (never show it to end users), or null.
 * - getErrorCode(): the stable `code`, e.g. `VALIDATION_ERROR`. Branch on this, never on text.
 *   `UNEXPECTED_RESPONSE` is an SDK-only code for an answer that was not a KlyzioPay envelope
 *   (for example an HTML error page from a proxy).
 */
class ApiErrorException extends \RuntimeException implements ExceptionInterface
{
    public const UNEXPECTED_RESPONSE = 'UNEXPECTED_RESPONSE';

    private string $errorCode;
    private ?string $detail;
    /** @var list<array{field: string, issue: string}> */
    private array $fields;
    private ?string $requestId;
    private int $httpStatus;
    /** @var array<string, string> */
    private array $headers;

    /**
     * @param list<array{field: string, issue: string}> $fields
     * @param array<string, string> $headers response headers, lower-case names
     */
    public function __construct(
        string $message,
        string $errorCode,
        ?string $detail,
        array $fields,
        ?string $requestId,
        int $httpStatus,
        array $headers = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->detail = $detail;
        $this->fields = $fields;
        $this->requestId = $requestId;
        $this->httpStatus = $httpStatus;
        $this->headers = $headers;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getDetail(): ?string
    {
        return $this->detail;
    }

    /** @return list<array{field: string, issue: string}> `[]` when there are no field errors. */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /** @return array<string, string> response headers, lower-case names */
    public function getHttpHeaders(): array
    {
        return $this->headers;
    }
}
