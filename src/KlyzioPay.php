<?php

declare(strict_types=1);

namespace KlyzioPay;

use KlyzioPay\Exception\InvalidArgumentException;
use KlyzioPay\HttpClient\CurlClient;
use KlyzioPay\HttpClient\HttpClientInterface;
use KlyzioPay\Service\EventService;
use KlyzioPay\Service\PaymentService;
use KlyzioPay\Service\RefundService;
use KlyzioPay\Service\WebhookDeliveryService;
use KlyzioPay\Service\WebhookEndpointService;
use KlyzioPay\Service\WebhookService;

/**
 * The KlyzioPay API client.
 *
 * ```php
 * $klyziopay = new \KlyzioPay\KlyzioPay(getenv('KLYZIOPAY_SECRET_KEY'), [
 *     'base_url' => 'https://api.your-klyziopay-host.example',
 * ]);
 * $payment = $klyziopay->payments->create([...]);
 * ```
 *
 * Options:
 * - `base_url` (string, required): the API origin, e.g. `http://localhost:4000`. The SDK adds `/v1`.
 * - `timeout` (int|float, seconds, default 30): total time for one HTTP attempt.
 * - `max_retries` (int, default 2): extra attempts after a connection error, timeout, 429, 502, 503 or 504.
 * - `http_client` (HttpClientInterface): replaces the default curl client.
 * - `sleeper` (callable(float $seconds): void): replaces the wait between retries (for tests).
 */
final class KlyzioPay
{
    public const VERSION = '0.1.0';

    public const DEFAULT_TIMEOUT = 30;
    public const DEFAULT_MAX_RETRIES = 2;

    private const API_KEY_PATTERN = '/^kp_(test|live)_sk_[A-Za-z0-9]+$/';
    private const OPTIONS = ['base_url', 'timeout', 'max_retries', 'http_client', 'sleeper'];

    public readonly PaymentService $payments;
    public readonly RefundService $refunds;
    public readonly WebhookEndpointService $webhookEndpoints;
    public readonly WebhookDeliveryService $webhookDeliveries;
    public readonly EventService $events;
    public readonly WebhookService $webhooks;

    private string $mode;
    private ApiRequestor $requestor;

    /**
     * @param string $apiKey secret API key, `kp_test_sk_…` or `kp_live_sk_…`
     * @param array<string, mixed> $options see the class description
     *
     * @throws InvalidArgumentException
     */
    public function __construct(string $apiKey, array $options = [])
    {
        if (preg_match(self::API_KEY_PATTERN, $apiKey, $match) !== 1) {
            throw new InvalidArgumentException(
                'Invalid API key. Use a secret key that starts with "kp_test_sk_" or "kp_live_sk_" '
                . '(Dashboard > Developers > API keys). Keep it on your server only.'
            );
        }
        $this->mode = $match[1];

        foreach (array_keys($options) as $name) {
            if (!in_array($name, self::OPTIONS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown option "%s". Supported options: %s.',
                    (string) $name,
                    implode(', ', self::OPTIONS)
                ));
            }
        }

        $timeout = $options['timeout'] ?? self::DEFAULT_TIMEOUT;
        if ((!is_int($timeout) && !is_float($timeout)) || $timeout <= 0) {
            throw new InvalidArgumentException('The "timeout" option must be a number of seconds greater than 0.');
        }

        $maxRetries = $options['max_retries'] ?? self::DEFAULT_MAX_RETRIES;
        if (!is_int($maxRetries) || $maxRetries < 0) {
            throw new InvalidArgumentException('The "max_retries" option must be an integer of 0 or more.');
        }

        $httpClient = $options['http_client'] ?? null;
        if ($httpClient !== null && !$httpClient instanceof HttpClientInterface) {
            throw new InvalidArgumentException('The "http_client" option must implement ' . HttpClientInterface::class . '.');
        }

        $sleeper = $options['sleeper'] ?? null;
        if ($sleeper !== null && !is_callable($sleeper)) {
            throw new InvalidArgumentException('The "sleeper" option must be callable: function (float $seconds): void.');
        }

        $this->requestor = new ApiRequestor(
            $apiKey,
            self::normaliseBaseUrl($options['base_url'] ?? null) . '/v1',
            (float) $timeout,
            $maxRetries,
            $httpClient ?? new CurlClient(),
            $sleeper ?? static function (float $seconds): void {
                if ($seconds > 0) {
                    usleep((int) round($seconds * 1_000_000));
                }
            }
        );

        $this->payments = new PaymentService($this->requestor);
        $this->refunds = new RefundService($this->requestor);
        $this->webhookEndpoints = new WebhookEndpointService($this->requestor);
        $this->webhookDeliveries = new WebhookDeliveryService($this->requestor);
        $this->events = new EventService($this->requestor);
        $this->webhooks = new WebhookService();
    }

    /** `test` or `live`, from the API key. */
    public function getMode(): string
    {
        return $this->mode;
    }

    /** `request_id` of the last answer received (success or error), for support. Null before any request. */
    public function getLastRequestId(): ?string
    {
        return $this->requestor->getLastRequestId();
    }

    public static function userAgent(): string
    {
        return 'klyziopay-php/' . self::VERSION . ' php/' . PHP_VERSION;
    }

    private static function normaliseBaseUrl(mixed $baseUrl): string
    {
        if ($baseUrl === null || $baseUrl === '') {
            throw new InvalidArgumentException(
                'The "base_url" option is required: the KlyzioPay API origin, e.g. '
                . 'new \KlyzioPay\KlyzioPay($apiKey, [\'base_url\' => \'http://localhost:4000\']). The SDK adds /v1 itself.'
            );
        }
        if (!is_string($baseUrl)) {
            throw new InvalidArgumentException('The "base_url" option must be a string.');
        }

        $parts = parse_url($baseUrl);
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['query'])
            || isset($parts['fragment'])
            || isset($parts['user'])
        ) {
            throw new InvalidArgumentException(sprintf(
                'The "base_url" option must be an http(s) origin without query, fragment or credentials, e.g. https://api.example.com (got "%s").',
                $baseUrl
            ));
        }

        $normalised = rtrim($baseUrl, '/');
        if (preg_match('#/v1$#i', $normalised) === 1) {
            throw new InvalidArgumentException(
                'The "base_url" option must not end with /v1: give the origin only, the SDK adds /v1 itself.'
            );
        }

        return $normalised;
    }
}
