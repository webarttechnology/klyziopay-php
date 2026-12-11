<?php

declare(strict_types=1);

use KlyzioPay\Exception\InvalidArgumentException;
use KlyzioPay\Exception\SignatureVerificationException;
use KlyzioPay\Tests\Support\Assert;
use KlyzioPay\Tests\Support\Factory;
use KlyzioPay\Webhook;

/*
 * Known-answer vectors. The expected signatures were computed independently with Python 3.12:
 *
 *   python -c "import hmac,hashlib,base64; k=base64.b64decode('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw');
 *              print(base64.b64encode(hmac.new(k, b'<id>.<ts>.<body>', hashlib.sha256).digest()).decode())"
 *
 * Vector 1 is also the published Standard Webhooks reference test vector.
 */
const KP_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
const KP_V1_ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
const KP_V1_TS = 1614265330;
const KP_V1_BODY = '{"test": 2432232314}';
const KP_V1_SIG = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';
const KP_V2_ID = 'evt_8sKq2LmN4pR7tV1xZ3bC5dF6';
const KP_V2_TS = 1765188902;
const KP_V2_BODY = '{"id":"evt_8sKq2LmN4pR7tV1xZ3bC5dF6","type":"payment.succeeded"}';
const KP_V2_SIG = 'v1,uNzVjUMYMef+upB4gW4h60lndvsjH8ATZ/DwLePok6A=';

$at = static fn (int $now): callable => static fn (): int => $now;
$v1Headers = [
    'webhook-id' => KP_V1_ID,
    'webhook-timestamp' => (string) KP_V1_TS,
    'webhook-signature' => KP_V1_SIG,
];

return [
    'known-answer vector 1 (Standard Webhooks reference)' => function (Assert $t) use ($at, $v1Headers): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $t->same(KP_V1_SIG, $webhook->sign(KP_V1_ID, KP_V1_TS, KP_V1_BODY));
        $t->same(['test' => 2432232314], $webhook->verify(KP_V1_BODY, $v1Headers));
        $t->true($webhook->verifySignature(KP_V1_BODY, $v1Headers));
    },
    'known-answer vector 2 (KlyzioPay event)' => function (Assert $t) use ($at): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V2_TS + 10));
        $t->same(KP_V2_SIG, $webhook->sign(KP_V2_ID, KP_V2_TS, KP_V2_BODY));
        $event = $webhook->verify(KP_V2_BODY, [
            'webhook-id' => KP_V2_ID,
            'webhook-timestamp' => (string) KP_V2_TS,
            'webhook-signature' => KP_V2_SIG,
        ]);
        $t->same('payment.succeeded', $event['type']);
    },
    'wrong secret is rejected' => function (Assert $t) use ($at, $v1Headers): void {
        $webhook = new Webhook('whsec_' . base64_encode(str_repeat('x', 32)), $at(KP_V1_TS));
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, $v1Headers), 'No valid webhook signature');
        $t->false($webhook->verifySignature(KP_V1_BODY, $v1Headers));
    },
    'tampered body, id or timestamp is rejected' => function (Assert $t) use ($at, $v1Headers): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify('{"test": 2432232315}', $v1Headers));
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify('{"test":2432232314}', $v1Headers), null);
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, ['webhook-id' => 'msg_other'] + $v1Headers));
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, ['webhook-timestamp' => (string) (KP_V1_TS + 1)] + $v1Headers));
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, ['webhook-signature' => 'v1,' . str_repeat('A', 43) . '='] + $v1Headers));
    },
    'timestamp tolerance (default 5 minutes)' => function (Assert $t) use ($at, $v1Headers): void {
        $t->true((new Webhook(KP_SECRET, $at(KP_V1_TS + 300)))->verifySignature(KP_V1_BODY, $v1Headers), 'exactly 300 s old is accepted');
        $t->true((new Webhook(KP_SECRET, $at(KP_V1_TS - 300)))->verifySignature(KP_V1_BODY, $v1Headers), 'exactly 300 s ahead is accepted');
        $t->throws(SignatureVerificationException::class, fn () => (new Webhook(KP_SECRET, $at(KP_V1_TS + 301)))->verify(KP_V1_BODY, $v1Headers), 'too old');
        $t->throws(SignatureVerificationException::class, fn () => (new Webhook(KP_SECRET, $at(KP_V1_TS - 301)))->verify(KP_V1_BODY, $v1Headers), 'future');
        $t->true((new Webhook(KP_SECRET, $at(KP_V1_TS + 3000)))->verifySignature(KP_V1_BODY, $v1Headers, 3600), 'custom tolerance');
        $t->throws(InvalidArgumentException::class, fn () => (new Webhook(KP_SECRET, $at(KP_V1_TS)))->verify(KP_V1_BODY, $v1Headers, -1));
    },
    'the real clock rejects an old vector' => function (Assert $t) use ($v1Headers): void {
        $t->throws(SignatureVerificationException::class, fn () => (new Webhook(KP_SECRET))->verify(KP_V1_BODY, $v1Headers), 'too old');
    },
    'invalid timestamp header is rejected' => function (Assert $t) use ($at, $v1Headers): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        foreach (['abc', '1614265330.0', '-1614265330', '1e9'] as $ts) {
            $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, ['webhook-timestamp' => $ts] + $v1Headers), 'webhook-timestamp');
        }
    },
    'several signatures: any valid v1 passes (secret rotation)' => function (Assert $t) use ($at): void {
        $old = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $newSecret = 'whsec_' . base64_encode(str_repeat("\x01", 32));
        $new = new Webhook($newSecret, $at(KP_V1_TS));
        $both = $new->sign(KP_V1_ID, KP_V1_TS, KP_V1_BODY) . ' ' . $old->sign(KP_V1_ID, KP_V1_TS, KP_V1_BODY);
        $headers = ['webhook-id' => KP_V1_ID, 'webhook-timestamp' => (string) KP_V1_TS, 'webhook-signature' => $both];
        $t->true($old->verifySignature(KP_V1_BODY, $headers), 'old secret still verifies during the overlap');
        $t->true($new->verifySignature(KP_V1_BODY, $headers), 'new secret verifies');
        $t->true($old->verifySignature(KP_V1_BODY, ['webhook-signature' => 'v1,bogus  ' . KP_V1_SIG . ' '] + $headers), 'extra spaces are fine');
    },
    'non-v1 signatures are ignored' => function (Assert $t) use ($at, $v1Headers): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $sig = substr(KP_V1_SIG, 3);
        $t->false($webhook->verifySignature(KP_V1_BODY, ['webhook-signature' => 'v2a,' . $sig . ' v1a,' . $sig . ' ' . $sig] + $v1Headers));
        $t->true($webhook->verifySignature(KP_V1_BODY, ['webhook-signature' => 'v2a,' . $sig . ' ' . KP_V1_SIG] + $v1Headers));
    },
    'missing headers are rejected' => function (Assert $t) use ($at, $v1Headers): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        foreach (array_keys($v1Headers) as $name) {
            $headers = $v1Headers;
            unset($headers[$name]);
            $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, $headers), 'Missing webhook headers');
            $headers[$name] = '';
            $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, $headers), 'Missing webhook headers');
        }
        $t->throws(SignatureVerificationException::class, fn () => $webhook->verify(KP_V1_BODY, []), 'Missing webhook headers');
    },
    'header names are case-insensitive' => function (Assert $t) use ($at): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $t->same(['test' => 2432232314], $webhook->verify(KP_V1_BODY, [
            'Webhook-Id' => KP_V1_ID,
            'WEBHOOK-TIMESTAMP' => (string) KP_V1_TS,
            'webhook-Signature' => KP_V1_SIG,
            'Content-Type' => 'application/json',
        ]));
    },
    'array header values (PSR-7, Laravel, Symfony)' => function (Assert $t) use ($at): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $t->true($webhook->verifySignature(KP_V1_BODY, [
            'webhook-id' => [KP_V1_ID],
            'webhook-timestamp' => [(string) KP_V1_TS],
            'webhook-signature' => ['v1,bogus', KP_V1_SIG],
        ]));
    },
    '$_SERVER style header names' => function (Assert $t) use ($at): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        $t->true($webhook->verifySignature(KP_V1_BODY, [
            'HTTP_WEBHOOK_ID' => KP_V1_ID,
            'HTTP_WEBHOOK_TIMESTAMP' => (string) KP_V1_TS,
            'HTTP_WEBHOOK_SIGNATURE' => KP_V1_SIG,
            'REQUEST_METHOD' => 'POST',
        ]));
    },
    'a validly signed body that is not a JSON object' => function (Assert $t) use ($at): void {
        $webhook = new Webhook(KP_SECRET, $at(KP_V1_TS));
        foreach (['not json', '[1,2]', '"text"'] as $body) {
            $headers = $webhook->generateTestHeaders($body, 'evt_x', KP_V1_TS);
            $t->true($webhook->verifySignature($body, $headers), 'the signature itself is fine');
            $t->throws(SignatureVerificationException::class, fn () => $webhook->verify($body, $headers), 'JSON');
        }
    },
    'secret must be a whsec_ base64 secret' => function (Assert $t): void {
        $t->throws(InvalidArgumentException::class, fn () => new Webhook('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'), 'whsec_');
        $t->throws(InvalidArgumentException::class, fn () => new Webhook('whsec_'), 'base64');
        $t->throws(InvalidArgumentException::class, fn () => new Webhook('whsec_not*base64!'), 'base64');
    },
    'generateTestHeaders round-trips with the current time' => function (Assert $t): void {
        $webhook = new Webhook(KP_SECRET);
        $headers = $webhook->generateTestHeaders(KP_V2_BODY);
        $t->matches('/^evt_test_[0-9a-f]{16}$/', $headers['webhook-id']);
        $t->true(abs((int) $headers['webhook-timestamp'] - time()) <= 2);
        $t->same('payment.succeeded', $webhook->verify(KP_V2_BODY, $headers)['type']);
    },
    'client helper: $klyziopay->webhooks->constructEvent' => function (Assert $t): void {
        $client = (new Factory())->client;
        $headers = $client->webhooks->generateTestHeaders(KP_V2_BODY, KP_SECRET, KP_V2_ID);
        $t->same(KP_V2_ID, $headers['webhook-id']);
        $event = $client->webhooks->constructEvent(KP_V2_BODY, $headers, KP_SECRET);
        $t->same(KP_V2_ID, $event['id']);
        $t->true($client->webhooks->verifySignature(KP_V2_BODY, $headers, KP_SECRET));
        $t->false($client->webhooks->verifySignature(KP_V2_BODY . ' ', $headers, KP_SECRET));
        $t->throws(SignatureVerificationException::class, fn () => $client->webhooks->constructEvent(KP_V2_BODY, $headers, 'whsec_' . base64_encode('other-secret-other-secret')));
        $t->same(KP_V2_SIG, $client->webhooks->generateTestHeaders(KP_V2_BODY, KP_SECRET, KP_V2_ID, KP_V2_TS)['webhook-signature']);
    },
    'Webhook works without an API key or client' => function (Assert $t): void {
        $webhook = new Webhook(KP_SECRET, static fn (): int => KP_V2_TS);
        $t->same(KP_V2_SIG, $webhook->generateTestHeaders(KP_V2_BODY, KP_V2_ID)['webhook-signature']);
    },
];
