<?php

declare(strict_types=1);

namespace KlyzioPay;

use KlyzioPay\Exception\ApiConnectionException;
use KlyzioPay\Exception\ApiErrorException;
use KlyzioPay\Exception\ApiException;
use KlyzioPay\Exception\AuthenticationException;
use KlyzioPay\Exception\ConflictException;
use KlyzioPay\Exception\InvalidArgumentException;
use KlyzioPay\Exception\InvalidRequestException;
use KlyzioPay\Exception\NotFoundException;
use KlyzioPay\Exception\PermissionException;
use KlyzioPay\Exception\RateLimitException;
use KlyzioPay\HttpClient\HttpClientInterface;
use KlyzioPay\HttpClient\Response;

/**
 * Builds, sends and retries requests, and turns the response envelope into data or an exception.
 *
 * @internal Use the resource services on KlyzioPay instead.
 */
final class ApiRequestor
{
    /** First retry waits about this long (seconds), doubling each time. */
    public const INITIAL_RETRY_DELAY = 0.5;
    /** Longest computed backoff between two attempts (seconds). */
    public const MAX_RETRY_DELAY = 8.0;
    /** A `Retry-After` longer than this (seconds) is not waited for: the error is thrown instead. */
    public const MAX_RETRY_AFTER = 60.0;

    private const RETRYABLE_STATUSES = [429, 502, 503, 504];

    private string $apiKey;
    private string $apiBase;
    private float $timeout;
    private int $maxRetries;
    private HttpClientInterface $httpClient;
    /** @var callable(float): void */
    private $sleeper;
    /** @var callable(): float returns a float in [0, 1) */
    private $random;
    private ?string $lastRequestId = null;

    /**
     * @param callable(float): void $sleeper
     * @param callable(): float|null $random
     */
    public function __construct(
        string $apiKey,
        string $apiBase,
        float $timeout,
        int $maxRetries,
        HttpClientInterface $httpClient,
        callable $sleeper,
        ?callable $random = null
    ) {
        $this->apiKey = $apiKey;
        $this->apiBase = $apiBase;
        $this->timeout = $timeout;
        $this->maxRetries = $maxRetries;
        $this->httpClient = $httpClient;
        $this->sleeper = $sleeper;
        $this->random = $random ?? static fn (): float => mt_rand() / (mt_getrandmax() + 1);
    }

    public function getLastRequestId(): ?string
    {
        return $this->lastRequestId;
    }

    /**
     * Sends a request and returns the decoded envelope (`success`, `data`, `meta`).
     *
     * @param array<string, mixed> $query query parameters; null values are left out
     * @param array<string, mixed>|null $body JSON body; null or [] sends no body
     * @param array<string, mixed> $opts `idempotency_key` (POST/PATCH only)
     *
     * @return array<string, mixed>
     *
     * @throws ApiErrorException
     * @throws ApiConnectionException
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, array $opts = []): array
    {
        $method = strtoupper($method);
        self::assertKnownOptions($opts);

        $url = $this->apiBase . $path;
        $queryString = self::buildQuery($query);
        if ($queryString !== '') {
            $url .= '?' . $queryString;
        }

        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => KlyzioPay::userAgent(),
        ];

        $encodedBody = null;
        if ($body !== null && $body !== []) {
            try {
                $encodedBody = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } catch (\JsonException $e) {
                throw new InvalidArgumentException('The request parameters could not be encoded as JSON: ' . $e->getMessage(), 0, $e);
            }
            $headers['Content-Type'] = 'application/json';
        }

        if ($method === 'POST' || $method === 'PATCH') {
            // One key for the whole call, reused on every retry below, so a retry never creates a duplicate.
            $headers['Idempotency-Key'] = self::idempotencyKey($opts);
        }

        $attempt = 0;
        while (true) {
            try {
                $response = $this->httpClient->request($method, $url, $headers, $encodedBody, $this->timeout);
            } catch (ApiConnectionException $e) {
                if ($attempt < $this->maxRetries) {
                    ($this->sleeper)($this->backoff($attempt, null));
                    ++$attempt;
                    continue;
                }
                throw $e;
            }

            $envelope = self::decode($response);
            $this->lastRequestId = self::requestIdOf($envelope, $response);

            if ($response->status >= 200 && $response->status < 300 && $envelope !== null && ($envelope['success'] ?? null) === true) {
                return $envelope;
            }

            $error = self::toException($response, $envelope);
            if ($attempt < $this->maxRetries && self::shouldRetry($method, $response, $error)) {
                $retryAfter = self::parseRetryAfter($response->header('retry-after'));
                if ($retryAfter === null || $retryAfter <= self::MAX_RETRY_AFTER) {
                    ($this->sleeper)($this->backoff($attempt, $retryAfter));
                    ++$attempt;
                    continue;
                }
            }
            throw $error;
        }
    }

    /**
     * Delay before retry number $attempt + 1: exponential backoff with jitter (50–100 % of the step),
     * or the server's Retry-After when it asks for longer.
     */
    public function backoff(int $attempt, ?float $retryAfter): float
    {
        $step = min(self::MAX_RETRY_DELAY, self::INITIAL_RETRY_DELAY * (2 ** $attempt));
        $delay = $step * (0.5 + 0.5 * ($this->random)());
        if ($retryAfter !== null) {
            $delay = max($delay, $retryAfter);
        }

        return $delay;
    }

    /**
     * Retry 429, 502, 503 and 504. Never other 4xx. A 502 `PROVIDER_ERROR` on a POST/PATCH is not
     * retried: the API has already stored that outcome under the idempotency key, so the same key
     * would only replay it.
     */
    private static function shouldRetry(string $method, Response $response, ApiErrorException $error): bool
    {
        if (!in_array($response->status, self::RETRYABLE_STATUSES, true)) {
            return false;
        }
        if ($method !== 'GET' && $error->getErrorCode() === 'PROVIDER_ERROR') {
            return false;
        }

        return true;
    }

    /** Seconds from a Retry-After header (delta-seconds or HTTP-date), or null. */
    public static function parseRetryAfter(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d+(\.\d+)?$/', $value) === 1) {
            return (float) $value;
        }
        $time = strtotime($value);
        if ($time === false) {
            return null;
        }

        return (float) max(0, $time - time());
    }

    /**
     * @param array<string, mixed> $opts
     */
    private static function idempotencyKey(array $opts): string
    {
        $key = $opts['idempotency_key'] ?? null;
        if ($key === null) {
            return 'sdk_' . self::uuid4();
        }
        if (!is_string($key) || $key === '') {
            throw new InvalidArgumentException('The "idempotency_key" option must be a non-empty string.');
        }

        return $key;
    }

    /** A random (version 4) UUID from random_bytes(). */
    public static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    /**
     * @param array<string, mixed> $opts
     */
    private static function assertKnownOptions(array $opts): void
    {
        foreach (array_keys($opts) as $name) {
            if ($name !== 'idempotency_key') {
                throw new InvalidArgumentException(sprintf('Unknown request option "%s". Supported: idempotency_key.', (string) $name));
            }
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    public static function buildQuery(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            if (!is_scalar($value)) {
                throw new InvalidArgumentException(sprintf('Query parameter "%s" must be a string, number or boolean.', (string) $name));
            }
            $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode((string) $value);
        }

        return implode('&', $pairs);
    }

    /**
     * @return array<string, mixed>|null the decoded JSON object, or null if the body is not one
     */
    private static function decode(Response $response): ?array
    {
        if ($response->body === '') {
            return null;
        }
        try {
            $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            return null;
        }

        return is_array($decoded) && !array_is_list($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed>|null $envelope
     */
    private static function requestIdOf(?array $envelope, Response $response): ?string
    {
        $candidates = [
            $envelope['meta']['request_id'] ?? null,
            $envelope['error']['request_id'] ?? null,
            $response->header('x-request-id'),
        ];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $envelope
     */
    private static function toException(Response $response, ?array $envelope): ApiErrorException
    {
        $requestId = self::requestIdOf($envelope, $response);
        $error = $envelope['error'] ?? null;

        if (is_array($error) && is_string($error['code'] ?? null)) {
            $code = $error['code'];
            $message = is_string($error['message'] ?? null) ? $error['message'] : 'Something went wrong. Please try again.';
            $detail = is_string($error['detail'] ?? null) ? $error['detail'] : null;
            $fields = [];
            foreach (is_array($error['fields'] ?? null) ? $error['fields'] : [] as $field) {
                if (is_array($field)) {
                    $fields[] = [
                        'field' => (string) ($field['field'] ?? ''),
                        'issue' => (string) ($field['issue'] ?? ''),
                    ];
                }
            }
        } else {
            $code = ApiErrorException::UNEXPECTED_RESPONSE;
            $message = 'Something went wrong. Please try again.';
            $detail = sprintf('The API answered HTTP %d without a KlyzioPay response envelope.', $response->status);
            $fields = [];
        }

        $class = match (true) {
            $response->status === 400 => InvalidRequestException::class,
            $response->status === 401 => AuthenticationException::class,
            $response->status === 403 => PermissionException::class,
            $response->status === 404 => NotFoundException::class,
            $response->status === 409 => ConflictException::class,
            $response->status === 429 => RateLimitException::class,
            $response->status >= 400 && $response->status < 500 => InvalidRequestException::class,
            default => ApiException::class, // 5xx, or a 1xx/2xx/3xx that is not a success envelope
        };

        return new $class($message, $code, $detail, $fields, $requestId, $response->status, $response->headers);
    }
}
