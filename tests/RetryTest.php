<?php

declare(strict_types=1);

use KlyzioPay\ApiRequestor;
use KlyzioPay\Exception\ApiConnectionException;
use KlyzioPay\Exception\ApiException;
use KlyzioPay\Exception\ConflictException;
use KlyzioPay\Exception\InvalidRequestException;
use KlyzioPay\Exception\RateLimitException;
use KlyzioPay\Tests\Support\Assert;
use KlyzioPay\Tests\Support\Factory;
use KlyzioPay\Tests\Support\FakeHttpClient;

$keysOf = static fn (Factory $f): array => array_map(static fn (array $r): ?string => $r['headers']['Idempotency-Key'] ?? null, $f->http->requests);

return [
    'connection error is retried with the SAME idempotency key' => function (Assert $t) use ($keysOf): void {
        $f = new Factory();
        $f->http->queueConnectionError()->queueConnectionError(true)->queueSuccess(['id' => 'pay_1'], 201);
        $payment = $f->client->payments->create(['amount' => 100]);
        $t->same('pay_1', $payment['id']);
        $keys = $keysOf($f);
        $t->same(3, count($keys));
        $t->true($keys[0] !== null && $keys[0] === $keys[1] && $keys[1] === $keys[2], 'one key across all attempts');
        $t->same($f->request(0)['body'], $f->request(2)['body'], 'same body on retry');
        $t->same(2, count($f->sleeps));
    },
    'caller idempotency key is reused on retries' => function (Assert $t) use ($keysOf): void {
        $f = new Factory();
        $f->http->queueError(503, 'PAYMENTS_UNAVAILABLE', 'Payments aren\'t switched on yet.')->queueSuccess(['id' => 'rf_1'], 201);
        $f->client->payments->refund('pay_1', ['amount' => 100], ['idempotency_key' => 'refund_1042_1']);
        $t->same(['refund_1042_1', 'refund_1042_1'], $keysOf($f));
    },
    '429, 502, 503 and 504 are retried' => function (Assert $t): void {
        foreach ([429, 502, 503, 504] as $status) {
            $f = new Factory();
            $f->http->queueRaw($status, 'busy')->queueSuccess(['id' => 'pay_1']);
            $f->client->payments->retrieve('pay_1');
            $t->same(2, count($f->http->requests), "HTTP $status retried");
        }
    },
    'other errors are never retried' => function (Assert $t): void {
        foreach ([[400, 'VALIDATION_ERROR', InvalidRequestException::class], [409, 'IDEMPOTENCY_CONFLICT', ConflictException::class], [500, 'INTERNAL_ERROR', ApiException::class]] as [$status, $code, $class]) {
            $f = new Factory();
            $f->http->queueError($status, $code, 'x')->queueSuccess(['id' => 'pay_1']);
            $t->throws($class, fn () => $f->client->payments->create(['amount' => 1]));
            $t->same(1, count($f->http->requests), "HTTP $status not retried");
            $t->same([], $f->sleeps);
        }
    },
    'gives up after max_retries and throws the last error' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(429, 'RATE_LIMITED', 'Too many attempts.')->queueError(429, 'RATE_LIMITED', 'Too many attempts.')->queueError(429, 'RATE_LIMITED', 'Too many attempts.');
        $t->throws(RateLimitException::class, fn () => $f->client->payments->all());
        $t->same(3, count($f->http->requests), '1 + max_retries (2)');
        $t->same(2, count($f->sleeps));
        $t->same(0, $f->http->remaining());
    },
    'connection errors exhaust into ApiConnectionException' => function (Assert $t): void {
        $f = new Factory(['max_retries' => 1]);
        $f->http->queueConnectionError()->queueConnectionError(true);
        $e = $t->throws(ApiConnectionException::class, fn () => $f->client->payments->retrieve('pay_1'));
        $t->true($e->isTimeout(), 'the last error is reported');
        $t->same(2, count($f->http->requests));
    },
    'max_retries 0 disables retries' => function (Assert $t): void {
        $f = new Factory(['max_retries' => 0]);
        $f->http->queueConnectionError();
        $t->throws(ApiConnectionException::class, fn () => $f->client->payments->retrieve('pay_1'));
        $t->same(1, count($f->http->requests));
        $t->same([], $f->sleeps);
    },
    'Retry-After is honoured' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(429, 'RATE_LIMITED', 'x', null, [], ['Retry-After' => '7'])->queueSuccess(['id' => 'pay_1']);
        $f->client->payments->retrieve('pay_1');
        $t->same(1, count($f->sleeps));
        $t->true($f->sleeps[0] >= 7.0 && $f->sleeps[0] < 7.5, 'waited at least Retry-After, got ' . $f->sleeps[0]);
    },
    'a Retry-After over the limit is not waited for' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(503, 'PAYMENTS_UNAVAILABLE', 'x', null, [], ['Retry-After' => '3600'])->queueSuccess(['id' => 'pay_1']);
        $t->throws(ApiException::class, fn () => $f->client->payments->retrieve('pay_1'));
        $t->same(1, count($f->http->requests));
        $t->same([], $f->sleeps);
    },
    'a 502 PROVIDER_ERROR on a POST is not retried (the outcome is stored under the key)' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(502, 'PROVIDER_ERROR', 'We couldn\'t process your payment right now.')->queueSuccess(['id' => 'pay_1'], 201);
        $e = $t->throws(ApiException::class, fn () => $f->client->payments->create(['amount' => 100]));
        $t->same('PROVIDER_ERROR', $e->getErrorCode());
        $t->same(1, count($f->http->requests));
    },
    'a 502 PROVIDER_ERROR on a GET, or a 502 from a proxy on a POST, is retried' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(502, 'PROVIDER_ERROR', 'x')->queueSuccess(['id' => 'pay_1']);
        $f->client->payments->retrieve('pay_1');
        $t->same(2, count($f->http->requests));

        $g = new Factory();
        $g->http->queueRaw(502, '<html>Bad gateway</html>', ['Content-Type' => 'text/html'])->queueSuccess(['id' => 'pay_1'], 201);
        $g->client->payments->create(['amount' => 100]);
        $t->same(2, count($g->http->requests));
    },
    'backoff grows exponentially with jitter and is capped' => function (Assert $t): void {
        $low = new ApiRequestor('k', 'b', 1.0, 2, new FakeHttpClient(), static function (float $s): void {}, static fn (): float => 0.0);
        $high = new ApiRequestor('k', 'b', 1.0, 2, new FakeHttpClient(), static function (float $s): void {}, static fn (): float => 0.999999);
        $t->same(0.25, $low->backoff(0, null));
        $t->same(0.5, $low->backoff(1, null));
        $t->same(1.0, $low->backoff(2, null));
        $t->true($high->backoff(0, null) < 0.5 && $high->backoff(0, null) > 0.49);
        $t->same(4.0, $low->backoff(20, null), 'capped at MAX_RETRY_DELAY / 2 with no jitter');
        $t->true($high->backoff(20, null) <= ApiRequestor::MAX_RETRY_DELAY);
        $t->same(5.0, $low->backoff(0, 5.0), 'Retry-After wins when longer');
        $t->same(1.0, $low->backoff(2, 0.1), 'backoff wins when longer');
    },
    'parseRetryAfter reads seconds and HTTP dates' => function (Assert $t): void {
        $t->same(5.0, ApiRequestor::parseRetryAfter('5'));
        $t->same(1.5, ApiRequestor::parseRetryAfter(' 1.5 '));
        $t->same(null, ApiRequestor::parseRetryAfter(null));
        $t->same(null, ApiRequestor::parseRetryAfter(''));
        $t->same(null, ApiRequestor::parseRetryAfter('soon'));
        $t->same(0.0, ApiRequestor::parseRetryAfter('Wed, 21 Oct 2015 07:28:00 GMT'), 'a past date means now');
        $future = gmdate('D, d M Y H:i:s', time() + 30) . ' GMT';
        $seconds = ApiRequestor::parseRetryAfter($future);
        $t->true($seconds !== null && $seconds >= 28.0 && $seconds <= 30.0, 'future HTTP date');
    },
];
