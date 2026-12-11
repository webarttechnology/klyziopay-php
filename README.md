# KlyzioPay PHP SDK

The official server-side PHP library for the KlyzioPay API: payments, refunds, webhook endpoints, events and webhook signature verification.

- Version **0.1.0** (pre-1.0: minor versions may still change the public API, see [CHANGELOG.md](CHANGELOG.md))
- **No Composer dependencies.** Needs only PHP's `curl` and `json` extensions.
- Returns plain associative arrays (decoded JSON), exactly as documented in the API reference.

## Requirements

- PHP **8.2 or newer** (8.3+ recommended: PHP 8.2 reaches end of life on 31 Dec 2026, see [php.net/supported-versions](https://www.php.net/supported-versions.php), checked 2026-12-08)
- `ext-curl`, `ext-json`

## Install

With Composer:

```bash
composer require klyziopay/klyziopay-php
```

```php
require 'vendor/autoload.php';
```

Without Composer, download the library and load its autoloader:

```php
require '/path/to/klyziopay-php/autoload.php';
```

## Configure

```php
$klyziopay = new \KlyzioPay\KlyzioPay(getenv('KLYZIOPAY_SECRET_KEY'), [
    'base_url' => getenv('KLYZIOPAY_BASE_URL'), // YOUR_API_BASE_URL, the API address KlyzioPay gave you (required)
    'timeout' => 30,       // seconds per attempt (default 30)
    'max_retries' => 2,    // extra attempts on network errors, 429, 502, 503, 504 (default 2)
]);

$klyziopay->getMode(); // "test" or "live", from the key
```

| Option | Type | Default | Notes |
|---|---|---|---|
| `base_url` | string | **required** | The API origin, without `/v1` (the SDK adds it). An `InvalidArgumentException` is thrown if it is missing |
| `timeout` | int\|float | `30` | Seconds for one HTTP attempt |
| `max_retries` | int | `2` | `0` turns retries off |
| `http_client` | `KlyzioPay\HttpClient\HttpClientInterface` | curl | Bring your own HTTP stack |
| `sleeper` | `callable(float $seconds): void` | `usleep` | The wait between retries (handy in tests) |

**API keys.** Use a secret key: `kp_test_sk_…` (test mode, no real money) or `kp_live_sk_…` (live mode). Create one in the dashboard under **Developers › API keys**. Keep it on your server: never send it to a browser or mobile app, and never commit it. A key with any other format is refused with `KlyzioPay\Exception\InvalidArgumentException`.

## Payments

Amounts are **integers in minor units**: `49900` = ₹499.00. Never use floats.

```php
// Create a payment, then send the customer's browser to checkout_url
$payment = $klyziopay->payments->create([
    'amount' => 49900,
    'currency' => 'INR',                      // INR, USD, EUR or GBP
    'return_url' => 'https://your-site.example/thanks',
    'reference' => 'order_1042',              // optional: your order id
    'description' => null,                    // optional
    'customer' => [                           // optional: an array or null, never []
        'name' => 'Ananya Iyer',
        'email' => 'ananya@example.com',
        'phone' => null,
    ],
], ['idempotency_key' => 'order_1042_1']);

header('Location: ' . $payment['checkout_url']);

// Confirm the result from your server before shipping (the return URL alone is not proof)
$payment = $klyziopay->payments->retrieve('pay_7Hn3vBc9WdKq2xLm4RtA');
if ($payment['status'] === 'succeeded') {
    // fulfil the order
}

// List (newest first): status, refund (any, in_progress, partial, full), q, limit (1–100), cursor
$page = $klyziopay->payments->all(['status' => 'succeeded', 'limit' => 25]);
$pending = $klyziopay->payments->all(['refund' => 'in_progress']); // refunds not complete yet
```

Payment `status`: `created`, `pending`, `succeeded`, `failed`, `cancelled`.

## Refunds

```php
// Partial refund
$refund = $klyziopay->payments->refund('pay_7Hn3vBc9WdKq2xLm4RtA', [
    'amount' => 20000,
    'reason' => 'One item returned',
], ['idempotency_key' => 'refund_order_1042_1']);

// Full refund of everything still refundable: no params
$refund = $klyziopay->payments->refund('pay_7Hn3vBc9WdKq2xLm4RtA');

$refund = $klyziopay->refunds->retrieve('rf_Qm4xT2bLp9WcNs7KdE1a');
$page = $klyziopay->refunds->all(['payment_id' => 'pay_7Hn3vBc9WdKq2xLm4RtA']); // also: status, limit, cursor
```

A refund can come back `succeeded`, `pending` or `failed`: always check `status`.

## Webhook endpoints, deliveries and events

```php
// Register an endpoint. Store the secret: it is shown only here (and on rotation).
$endpoint = $klyziopay->webhookEndpoints->create([
    'url' => 'https://your-site.example/webhooks/klyziopay',
    'enabled_events' => ['payment.succeeded', 'payment.failed', 'refund.succeeded'], // or ['*']
    'description' => 'Order service',
]);
$secret = $endpoint['secret']; // whsec_…

$klyziopay->webhookEndpoints->retrieve('we_7Hn2Kp4Lq9Rs1Tv3Wx5Y');
$klyziopay->webhookEndpoints->all();
$klyziopay->webhookEndpoints->update('we_7Hn2Kp4Lq9Rs1Tv3Wx5Y', ['status' => 'disabled']); // url, enabled_events, description, status
$klyziopay->webhookEndpoints->delete('we_7Hn2Kp4Lq9Rs1Tv3Wx5Y');               // ['id' => 'we_…', 'deleted' => true]

// New secret; the old one keeps signing for 0–72 h (default 24)
$endpoint = $klyziopay->webhookEndpoints->rotateSecret('we_7Hn2Kp4Lq9Rs1Tv3Wx5Y', ['expire_previous_in_hours' => 24]);

// Send a webhook_endpoint.test event to this endpoint only
$delivery = $klyziopay->webhookEndpoints->sendTest('we_7Hn2Kp4Lq9Rs1Tv3Wx5Y');

// Deliveries of one endpoint (status: pending, succeeded, failed), and a manual retry
$page = $klyziopay->webhookEndpoints->allDeliveries('we_7Hn2Kp4Lq9Rs1Tv3Wx5Y', ['status' => 'failed']);
$klyziopay->webhookDeliveries->retry('whd_…');

// Events (kept 30 days): catch up after downtime
$event = $klyziopay->events->retrieve('evt_8sKq2LmN4pR7tV1xZ3bC5dF6');
$page = $klyziopay->events->all(['type' => 'payment.*', 'created_after' => '2026-12-01T00:00:00Z']);
```

## Receiving webhooks

KlyzioPay signs every webhook following the [Standard Webhooks](https://www.standardwebhooks.com/) specification. Always verify the signature on the **raw** request body before trusting it: decoding and re-encoding the JSON changes the bytes and breaks the signature.

```php
<?php
require 'vendor/autoload.php';

$klyziopay = new \KlyzioPay\KlyzioPay(getenv('KLYZIOPAY_SECRET_KEY'), ['base_url' => getenv('KLYZIOPAY_BASE_URL')]);
$payload = file_get_contents('php://input'); // the raw body

try {
    $event = $klyziopay->webhooks->constructEvent($payload, getallheaders(), getenv('KLYZIOPAY_WEBHOOK_SECRET'));
} catch (\KlyzioPay\Exception\SignatureVerificationException $e) {
    http_response_code(400);
    exit('invalid signature');
}

// Events can arrive more than once: skip ids you have already handled.
if (already_processed($event['id'])) {
    http_response_code(200);
    exit;
}

if ($event['type'] === 'payment.succeeded') {
    // fulfil the order for $event['data']['object']['reference']
}
http_response_code(200); // answer 2xx within 15 seconds; do slow work afterwards
```

You don't need an API key to verify webhooks:

```php
$webhook = new \KlyzioPay\Webhook(getenv('KLYZIOPAY_WEBHOOK_SECRET'));
$event = $webhook->verify($payload, getallheaders());          // throws SignatureVerificationException
$ok = $webhook->verifySignature($payload, getallheaders());    // true / false
```

- `constructEvent($payload, $headers, $secret, $tolerance = 300)` returns the event array (`id`, `type`, `mode`, `created_at`, `data.object`).
- `verifySignature($payload, $headers, $secret, $tolerance = 300)` returns `true` or `false`.
- `generateTestHeaders($payload, $secret, $id = null, $timestamp = null)` returns correctly signed headers, to test your own handler.
- Header names are case-insensitive. Values may be strings or arrays (PSR-7, Laravel, Symfony), and `$_SERVER` keys (`HTTP_WEBHOOK_ID`, …) work too.
- Timestamps more than **5 minutes** from your clock are refused (replay protection). Keep your server clock in sync (NTP).
- During a secret rotation, webhooks carry two signatures. Either secret verifies.
- Event order is not guaranteed. Use `$event['data']['object']['status']`, or retrieve the payment.

### Laravel

Exclude the webhook route from CSRF protection, and pass the raw body and the header bag:

```php
// routes/api.php (no CSRF middleware), or add the URI to the CSRF exceptions
Route::post('/webhooks/klyziopay', function (\Illuminate\Http\Request $request) {
    try {
        $event = (new \KlyzioPay\Webhook(config('services.klyziopay.webhook_secret')))
            ->verify($request->getContent(), $request->headers->all());
    } catch (\KlyzioPay\Exception\SignatureVerificationException $e) {
        return response('invalid signature', 400);
    }
    // dispatch a queued job with $event, then answer quickly
    return response('', 200);
});
```

`$request->getContent()` is the raw body. Don't use `$request->all()` or `$request->json()` for verification.

## Pagination

List methods return a `KlyzioPay\Collection`:

```php
$page = $klyziopay->payments->all(['limit' => 100]);
$page->data;        // this page's items ([] when none)
$page->hasMore;     // bool
$page->nextCursor;  // string|null: pass as 'cursor' for the next page
$page->nextPage();  // the next Collection, or null

foreach ($page as $payment) { /* this page only */ }

foreach ($page->autoPagingIterator() as $payment) {
    // every payment, fetching further pages as needed (with the same filters)
}
```

## Errors

Every API error throws a subclass of `KlyzioPay\Exception\ApiErrorException`:

| Exception | HTTP | Typical `code` |
|---|---|---|
| `InvalidRequestException` | 400 (and other 4xx) | `VALIDATION_ERROR` |
| `AuthenticationException` | 401 | `UNAUTHORIZED` |
| `PermissionException` | 403 | `ACCOUNT_NOT_APPROVED`, `PAYMENTS_NOT_ENABLED`, `FORBIDDEN` |
| `NotFoundException` | 404 | `NOT_FOUND` |
| `ConflictException` | 409 | `IDEMPOTENCY_CONFLICT`, `REFUND_NOT_ALLOWED`, `CONFLICT`, `WEBHOOK_ENDPOINT_LIMIT` |
| `RateLimitException` | 429 | `RATE_LIMITED` |
| `ApiException` | 5xx | `INTERNAL_ERROR`, `PROVIDER_ERROR`, `PAYMENTS_UNAVAILABLE`, `WEBHOOKS_UNAVAILABLE` |

Other exceptions: `ApiConnectionException` (network error or timeout after retries; `isTimeout()`), `SignatureVerificationException` (webhooks), `InvalidArgumentException` (bad SDK arguments, thrown before any request). All of them implement `KlyzioPay\Exception\ExceptionInterface`.

```php
use KlyzioPay\Exception;

try {
    $payment = $klyziopay->payments->create($params, ['idempotency_key' => 'order_1042_1']);
} catch (Exception\InvalidRequestException $e) {
    $e->getMessage();     // user-friendly text, safe to show to your customer
    $e->getFields();      // [['field' => 'amount', 'issue' => '…']], or []
} catch (Exception\ApiErrorException $e) {
    $e->getErrorCode();   // e.g. "PAYMENTS_NOT_ENABLED": branch on this, never on text
    $e->getDetail();      // technical reason for your logs (never show it to end users), or null
    $e->getRequestId();   // quote this when contacting support
    $e->getHttpStatus();  // e.g. 403
} catch (Exception\ApiConnectionException $e) {
    // unknown outcome: retry later with the SAME idempotency key
}
```

`UNEXPECTED_RESPONSE` is an SDK-only code, used when the server's answer was not a KlyzioPay response (for example an HTML error page from a proxy).

`$klyziopay->getLastRequestId()` returns the `request_id` of the last answer, success or error.

## Idempotency

Every `POST` and `PATCH` sends an `Idempotency-Key` header. Repeating a request with the same key and body returns the first result instead of doing the work twice.

- Pass your own key with `['idempotency_key' => 'order_1042_1']` (8–100 letters, digits, `-` or `_`). Use one that is stable for the business action, e.g. your order id plus an attempt number, so a retry from your own code after a crash is also safe.
- Without one, the SDK generates `sdk_<random UUID v4>` per call.
- The SDK reuses the **same** key on its own retries, so a retried request never creates a second payment or refund.
- The same key with a different body throws `ConflictException` (`IDEMPOTENCY_CONFLICT`).

## Retries

The SDK retries automatically, up to `max_retries` times (default 2), on:

- connection errors and timeouts
- HTTP `429`, `502`, `503` and `504`

It waits with exponential backoff and jitter (about 0.5 s, 1 s, 2 s, …, at most 8 s). A `Retry-After` header is honoured when it asks for longer; if it asks for more than 60 seconds, the SDK doesn't wait and throws the error instead. Other `4xx` errors are never retried. A `502 PROVIDER_ERROR` answer to a `POST`/`PATCH` is not retried either: the API has already stored that outcome under the idempotency key, so retry later with a **new** key.

## Testing webhooks on your machine

KlyzioPay can't reach `localhost`. The KlyzioPay CLI (it ships with the Node.js SDK and needs Node.js 22+, whatever
language your server uses) fetches your **test-mode** webhooks and forwards them, signed, to your local server. Every
call and your server's answer are printed, and also shown in the dashboard:

```bash
export KLYZIOPAY_SECRET_KEY=kp_test_sk_...
export KLYZIOPAY_API_URL=YOUR_API_BASE_URL
npx @klyziopay/node listen --forward-to localhost:8080/webhooks/klyziopay
# > Your webhook signing secret is whsec_... (^C to quit)
# 2026-12-11 10:00:01   --> payment.succeeded [evt_...]
# 2026-12-11 10:00:01  <--  [200] POST http://localhost:8080/webhooks/klyziopay [evt_...] 84 ms

# In another terminal: make an event happen
npx @klyziopay/node trigger payment.succeeded
```

Use the printed `whsec_…` secret as your webhook secret while testing. `trigger` supports `payment.created`,
`payment.succeeded`, `payment.failed`, `payment.cancelled`, `refund.created`, `refund.succeeded` and `refund.failed`.
Live keys are refused. Deliveries also carry `last_response_body` (first 2 KB of your server's answer) and
`last_response_ms`.

## Testing your integration

Inject a fake HTTP client and a no-op sleeper:

```php
final class MyFakeClient implements \KlyzioPay\HttpClient\HttpClientInterface
{
    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): \KlyzioPay\HttpClient\Response
    {
        return new \KlyzioPay\HttpClient\Response(200, ['content-type' => 'application/json'],
            '{"success":true,"data":{"id":"pay_1","status":"succeeded"},"meta":{"request_id":"req_1"}}');
    }
}

$klyziopay = new \KlyzioPay\KlyzioPay('kp_test_sk_…', [
    'base_url' => 'http://localhost:4000',
    'http_client' => new MyFakeClient(),
    'sleeper' => static function (float $seconds): void {},
]);
```

## Developing this SDK

```bash
php tests/run.php            # all tests (no PHPUnit needed); exit code 1 on failure
php tests/run.php Webhook    # only tests whose name contains "Webhook"
```

Releasing a new version: see [RELEASING.md](RELEASING.md).

## Security

- Keep secret keys and webhook secrets in environment variables or a secret manager.
- TLS certificates are always verified, and redirects are never followed.
- The SDK never logs anything.

## License

MIT. See [LICENSE](LICENSE).
