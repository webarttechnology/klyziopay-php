<?php

declare(strict_types=1);

namespace KlyzioPay\HttpClient;

use KlyzioPay\Exception\ApiConnectionException;

/**
 * Default HttpClientInterface, built on ext-curl. TLS certificates are always verified, redirects are
 * never followed, and only http/https are allowed.
 */
final class CurlClient implements HttpClientInterface
{
    private const MAX_CONNECT_TIMEOUT = 10.0;

    public function __construct()
    {
        if (!\extension_loaded('curl')) {
            throw new \RuntimeException('The KlyzioPay SDK needs the PHP curl extension (ext-curl).');
        }
    }

    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $handle = curl_init();
        if ($handle === false) {
            throw new ApiConnectionException('Could not initialise a curl handle.');
        }

        $headerLines = ['Expect:']; // no "Expect: 100-continue" round trip
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        /** @var array<string, list<string>> $responseHeaders */
        $responseHeaders = [];
        $timeoutMs = max(1, (int) ceil($timeout * 1000));
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, (int) (self::MAX_CONNECT_TIMEOUT * 1000)),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))][] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = []; // a new status line (e.g. after 100 Continue): keep only the last block
                }

                return strlen($line);
            },
        ];
        if (\defined('CURLOPT_PROTOCOLS_STR')) { // curl 7.85+; CURLOPT_PROTOCOLS is deprecated there
            $options[\constant('CURLOPT_PROTOCOLS_STR')] = 'http,https';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        } elseif ($method === 'POST' || $method === 'PATCH' || $method === 'PUT') {
            $options[CURLOPT_POSTFIELDS] = ''; // sends Content-Length: 0
        }
        curl_setopt_array($handle, $options);

        $result = curl_exec($handle);
        if ($result === false || !is_string($result)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            // CURLE_OPERATION_TIMEDOUT (28)
            $timedOut = $errno === 28;
            throw new ApiConnectionException(
                $timedOut
                    ? sprintf('The request to KlyzioPay timed out after %.1f seconds.', $timeout)
                    : sprintf('Could not connect to KlyzioPay (curl error %d: %s).', $errno, $error),
                $timedOut
            );
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        // No curl_close(): it is a no-op since PHP 8.0 and deprecated since 8.5; the handle is freed here.
        unset($handle);

        return new Response($status, $responseHeaders, $result);
    }
}
