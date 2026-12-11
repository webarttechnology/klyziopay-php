<?php

declare(strict_types=1);

namespace KlyzioPay\HttpClient;

use KlyzioPay\Exception\ApiConnectionException;

/**
 * Sends one HTTP request. Implement it to use your own HTTP stack (or a fake in tests) and pass it as
 * the `http_client` option. It must not retry and must not follow redirects: the SDK handles retries.
 */
interface HttpClientInterface
{
    /**
     * @param string $method GET, POST, PATCH or DELETE
     * @param array<string, string> $headers header name => value
     * @param string|null $body request body, null for none
     * @param float $timeout total timeout in seconds
     *
     * @throws ApiConnectionException when no HTTP answer was received (connection failure or timeout)
     */
    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
