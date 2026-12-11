<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

use KlyzioPay\Exception\SignatureVerificationException;
use KlyzioPay\Webhook;

/**
 * Webhook verification helpers on the client: `$klyziopay->webhooks`. Makes no API calls.
 * Without an API key, use `new \KlyzioPay\Webhook($secret)` instead.
 */
final class WebhookService
{
    /**
     * Verifies a webhook and returns its event.
     *
     * @param string $payload the raw request body, exactly as received
     * @param array<string, string|list<string>> $headers request headers (any case; array values allowed)
     * @param string $secret the endpoint's `whsec_…` secret
     *
     * @return array<string, mixed> the event
     *
     * @throws SignatureVerificationException
     */
    public function constructEvent(string $payload, array $headers, string $secret, int $tolerance = Webhook::DEFAULT_TOLERANCE): array
    {
        return (new Webhook($secret))->verify($payload, $headers, $tolerance);
    }

    /**
     * True when the headers carry a valid, fresh signature for this payload.
     *
     * @param array<string, string|list<string>> $headers
     */
    public function verifySignature(string $payload, array $headers, string $secret, int $tolerance = Webhook::DEFAULT_TOLERANCE): bool
    {
        return (new Webhook($secret))->verifySignature($payload, $headers, $tolerance);
    }

    /**
     * Correctly signed headers for $payload, to test your webhook handler.
     *
     * @return array{webhook-id: string, webhook-timestamp: string, webhook-signature: string}
     */
    public function generateTestHeaders(string $payload, string $secret, ?string $msgId = null, ?int $timestamp = null): array
    {
        return (new Webhook($secret))->generateTestHeaders($payload, $msgId, $timestamp);
    }
}
