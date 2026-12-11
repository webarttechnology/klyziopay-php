# Changelog

All notable changes to the KlyzioPay PHP SDK (`klyziopay/klyziopay-php`). The SDK follows [Semantic Versioning](https://semver.org/). Before 1.0.0, a minor version may still change the public API.

## Unreleased

### Added
- Webhook endpoint and delivery arrays may carry the new fields `kind`, `last_seen_at`, `last_response_body` and
  `last_response_ms` (KlyzioPay development#88). No code change: responses are returned as arrays.
- README: testing webhooks on your machine with the KlyzioPay CLI (`npx @klyziopay/node listen`).

## 0.1.0 (2026-12-08)

First release.

### Added
- `KlyzioPay\KlyzioPay` client: secret key validation (`kp_test_sk_…` / `kp_live_sk_…`), `getMode()`, required `base_url` option, `timeout`, `max_retries`, injectable `http_client` and `sleeper`, `getLastRequestId()`.
- Payments: `payments->create`, `retrieve`, `all`, `refund`.
- Refunds: `refunds->retrieve`, `all`.
- Webhook endpoints: `webhookEndpoints->create`, `retrieve`, `all`, `update`, `delete`, `rotateSecret`, `sendTest`, `allDeliveries`.
- Webhook deliveries: `webhookDeliveries->retry`.
- Events: `events->retrieve`, `all`.
- Webhook verification (Standard Webhooks, `v1` HMAC-SHA256, 5-minute tolerance, several signatures during secret rotation): `webhooks->constructEvent`, `verifySignature`, `generateTestHeaders`, and the standalone `KlyzioPay\Webhook` class.
- `KlyzioPay\Collection` for lists, with `autoPagingIterator()` and `nextPage()`.
- Automatic `Idempotency-Key` (`sdk_` + UUID v4) on every POST and PATCH, reused across the SDK's own retries.
- Retries with exponential backoff and jitter on connection errors, timeouts, 429, 502, 503 and 504, honouring `Retry-After`.
- Exceptions: `ApiErrorException` and its subclasses `InvalidRequestException`, `AuthenticationException`, `PermissionException`, `NotFoundException`, `ConflictException`, `RateLimitException`, `ApiException`; plus `ApiConnectionException`, `SignatureVerificationException`, `InvalidArgumentException`, all implementing `ExceptionInterface`.
- `autoload.php` for use without Composer, and a dependency-free test runner (`php tests/run.php`).
