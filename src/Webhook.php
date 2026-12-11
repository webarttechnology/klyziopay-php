<?php

declare(strict_types=1);

namespace KlyzioPay;

use KlyzioPay\Exception\InvalidArgumentException;
use KlyzioPay\Exception\SignatureVerificationException;

/**
 * Verifies KlyzioPay webhooks (Standard Webhooks, `v1` HMAC-SHA256). Works without an API key.
 *
 * ```php
 * $webhook = new \KlyzioPay\Webhook(getenv('KLYZIOPAY_WEBHOOK_SECRET'));
 * $event = $webhook->verify(file_get_contents('php://input'), getallheaders());
 * ```
 *
 * Scheme: signed content `{webhook-id}.{webhook-timestamp}.{raw body}`; key = base64-decoded part of the
 * secret after `whsec_`; signature = base64(HMAC-SHA256(key, content)); header `webhook-signature` holds
 * one or more space-separated `v1,<base64>` values (two while a secret is being rotated).
 *
 * Sources (checked 2026-12-08): docs/manual/api/webhooks.md (KlyzioPay contract) and the Standard Webhooks
 * spec, https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 */
final class Webhook
{
    /** Largest accepted difference between `webhook-timestamp` and this server's clock, in seconds. */
    public const DEFAULT_TOLERANCE = 300;

    public const SECRET_PREFIX = 'whsec_';

    private string $key;
    /** @var callable(): int */
    private $clock;

    /**
     * @param string $secret the endpoint's signing secret, `whsec_<base64>`
     * @param callable(): int|null $clock returns the current Unix time; for tests only
     *
     * @throws InvalidArgumentException when the secret is not a `whsec_` secret
     */
    public function __construct(string $secret, ?callable $clock = null)
    {
        $secret = trim($secret);
        if (!str_starts_with($secret, self::SECRET_PREFIX)) {
            throw new InvalidArgumentException(
                'Invalid webhook secret: it must start with "whsec_". Use the secret shown when the webhook endpoint was created or rotated.'
            );
        }
        $key = base64_decode(substr($secret, strlen(self::SECRET_PREFIX)), true);
        if ($key === false || $key === '') {
            throw new InvalidArgumentException('Invalid webhook secret: the part after "whsec_" is not valid base64.');
        }
        $this->key = $key;
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Verifies the webhook and returns the event as an associative array.
     *
     * @param string $payload the raw request body, exactly as received (e.g. file_get_contents('php://input'))
     * @param array<string, string|list<string>> $headers request headers; names are case-insensitive, values
     *        may be arrays (PSR-7 / Laravel / Symfony style), and `$_SERVER` keys like `HTTP_WEBHOOK_ID` work too
     * @param int $tolerance largest allowed clock difference in seconds (default 300)
     *
     * @return array<string, mixed> the event: `id`, `type`, `mode`, `created_at`, `data`
     *
     * @throws SignatureVerificationException
     */
    public function verify(string $payload, array $headers, int $tolerance = self::DEFAULT_TOLERANCE): array
    {
        $this->assertSigned($payload, $headers, $tolerance);

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new SignatureVerificationException('The webhook body is not valid JSON.', 0, $e);
        }
        if (!is_array($event) || ($event !== [] && array_is_list($event))) {
            throw new SignatureVerificationException('The webhook body is not a JSON object.');
        }

        return $event;
    }

    /**
     * Checks the headers, timestamp and signature only. Returns true/false instead of throwing.
     *
     * @param array<string, string|list<string>> $headers same rules as verify()
     */
    public function verifySignature(string $payload, array $headers, int $tolerance = self::DEFAULT_TOLERANCE): bool
    {
        try {
            $this->assertSigned($payload, $headers, $tolerance);
        } catch (SignatureVerificationException $e) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, string|list<string>> $headers
     *
     * @throws SignatureVerificationException
     */
    private function assertSigned(string $payload, array $headers, int $tolerance): void
    {
        if ($tolerance < 0) {
            throw new InvalidArgumentException('The tolerance must be 0 or more seconds.');
        }
        $normalised = self::normaliseHeaders($headers);
        $msgId = $normalised['webhook-id'] ?? '';
        $timestamp = $normalised['webhook-timestamp'] ?? '';
        $signatures = $normalised['webhook-signature'] ?? '';

        if ($msgId === '' || $timestamp === '' || $signatures === '') {
            throw new SignatureVerificationException(
                'Missing webhook headers: webhook-id, webhook-timestamp and webhook-signature are all required.'
            );
        }
        if (preg_match('/^\d{1,15}$/', $timestamp) !== 1) {
            throw new SignatureVerificationException('Invalid webhook-timestamp header: expected Unix seconds.');
        }

        $now = ($this->clock)();
        $ts = (int) $timestamp;
        if ($ts < $now - $tolerance) {
            throw new SignatureVerificationException('The webhook timestamp is too old: it is outside the allowed tolerance.');
        }
        if ($ts > $now + $tolerance) {
            throw new SignatureVerificationException('The webhook timestamp is too far in the future: it is outside the allowed tolerance.');
        }

        $expected = $this->computeSignature($msgId, $ts, $payload);
        foreach (preg_split('/\s+/', trim($signatures)) ?: [] as $entry) {
            $parts = explode(',', $entry, 2);
            if (count($parts) !== 2 || $parts[0] !== 'v1') {
                continue; // other versions (e.g. v1a, v2a) are not used by KlyzioPay
            }
            if (hash_equals($expected, $parts[1])) { // constant-time comparison
                return;
            }
        }

        throw new SignatureVerificationException('No valid webhook signature found: check the secret and use the raw request body.');
    }

    /** `v1,<base64>` for the given id, Unix timestamp and raw body. */
    public function sign(string $msgId, int $timestamp, string $payload): string
    {
        return 'v1,' . $this->computeSignature($msgId, $timestamp, $payload);
    }

    /**
     * Headers for a correctly signed webhook, to test your own webhook handler.
     *
     * @return array{webhook-id: string, webhook-timestamp: string, webhook-signature: string}
     */
    public function generateTestHeaders(string $payload, ?string $msgId = null, ?int $timestamp = null): array
    {
        $msgId ??= 'evt_test_' . bin2hex(random_bytes(8));
        $timestamp ??= ($this->clock)();

        return [
            'webhook-id' => $msgId,
            'webhook-timestamp' => (string) $timestamp,
            'webhook-signature' => $this->sign($msgId, $timestamp, $payload),
        ];
    }

    private function computeSignature(string $msgId, int $timestamp, string $payload): string
    {
        return base64_encode(hash_hmac('sha256', $msgId . '.' . $timestamp . '.' . $payload, $this->key, true));
    }

    /**
     * Lower-case names; `HTTP_WEBHOOK_ID` style ($_SERVER) becomes `webhook-id`; array values are joined
     * with a space (so several `webhook-signature` lines become one list).
     *
     * @param array<array-key, mixed> $headers
     *
     * @return array<string, string>
     */
    private static function normaliseHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $name = strtolower(trim((string) $name));
            if (str_starts_with($name, 'http_')) {
                $name = str_replace('_', '-', substr($name, 5));
            }
            if (is_array($value)) {
                $value = implode(' ', array_map(static fn ($v): string => trim((string) $v), array_filter($value, 'is_scalar')));
            } elseif (is_scalar($value)) {
                $value = trim((string) $value);
            } else {
                continue;
            }
            $out[$name] = isset($out[$name]) && $out[$name] !== '' ? $out[$name] . ' ' . $value : $value;
        }

        return $out;
    }
}
