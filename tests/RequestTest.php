<?php

declare(strict_types=1);

use KlyzioPay\ApiRequestor;
use KlyzioPay\Exception\InvalidArgumentException;
use KlyzioPay\Tests\Support\Assert;
use KlyzioPay\Tests\Support\Factory;

$uuidKey = '/^sdk_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

$payment = [
    'id' => 'pay_7Hn3vBc9WdKq2xLm4RtA', 'mode' => 'test', 'amount' => 49900, 'currency' => 'INR', 'status' => 'pending',
    'failure_code' => null, 'amount_refunded' => 0, 'description' => null, 'reference' => 'order_1042', 'customer' => null,
    'method' => null, 'checkout_url' => 'https://pay.example/checkout/x', 'return_url' => 'https://your-site.example/thanks',
    'created_at' => '2026-11-17T10:00:00.000Z', 'updated_at' => '2026-11-17T10:00:01.000Z',
];

return [
    'payments->create sends a signed-in JSON POST with an idempotency key' => function (Assert $t) use ($payment, $uuidKey): void {
        $f = new Factory();
        $f->http->queueSuccess($payment, 201);
        $result = $f->client->payments->create([
            'amount' => 49900,
            'currency' => 'INR',
            'reference' => 'order_1042',
            'return_url' => 'https://your-site.example/thanks',
            'customer' => ['name' => 'Ananya Iyer', 'email' => 'ananya@example.com', 'phone' => null],
        ]);
        $t->same($payment, $result, 'returns the envelope data');
        $r = $f->request(0);
        $t->same('POST', $r['method']);
        $t->same('http://localhost:4000/v1/payments', $r['url']);
        $t->same('Bearer ' . Factory::TEST_KEY, $r['headers']['Authorization']);
        $t->same('application/json', $r['headers']['Content-Type']);
        $t->same('application/json', $r['headers']['Accept']);
        $t->matches('#^klyziopay-php/0\.1\.0 php/\S+$#', $r['headers']['User-Agent']);
        $t->matches($uuidKey, $r['headers']['Idempotency-Key']);
        $t->same(
            '{"amount":49900,"currency":"INR","reference":"order_1042","return_url":"https://your-site.example/thanks",'
            . '"customer":{"name":"Ananya Iyer","email":"ananya@example.com","phone":null}}',
            $r['body'],
            'exact JSON: unescaped slashes, null kept'
        );
    },
    'generated idempotency keys differ per call and fit the API rules' => function (Assert $t) use ($payment, $uuidKey): void {
        $f = new Factory();
        $f->http->queueSuccess($payment, 201)->queueSuccess($payment, 201);
        $f->client->payments->create(['amount' => 100]);
        $f->client->payments->create(['amount' => 100]);
        $a = $f->request(0)['headers']['Idempotency-Key'];
        $b = $f->request(1)['headers']['Idempotency-Key'];
        $t->true($a !== $b, 'a new key per call');
        $t->matches('/^[A-Za-z0-9_-]{8,100}$/', $a, 'API accepts 8–100 letters, digits, - or _');
    },
    'a caller idempotency key is sent as given' => function (Assert $t) use ($payment, $uuidKey): void {
        $f = new Factory();
        $f->http->queueSuccess($payment, 201);
        $f->client->payments->create(['amount' => 49900], ['idempotency_key' => 'order_1042_1']);
        $t->same('order_1042_1', $f->request(0)['headers']['Idempotency-Key']);
    },
    'bad request options are refused before sending' => function (Assert $t): void {
        $f = new Factory();
        $t->throws(InvalidArgumentException::class, fn () => $f->client->payments->create(['amount' => 1], ['idempotencyKey' => 'x']), 'Unknown request option');
        $t->throws(InvalidArgumentException::class, fn () => $f->client->payments->create(['amount' => 1], ['idempotency_key' => '']), 'idempotency_key');
        $t->same([], $f->http->requests);
    },
    'payments->retrieve is a GET without body or idempotency key' => function (Assert $t) use ($payment, $uuidKey): void {
        $f = new Factory();
        $f->http->queueSuccess($payment);
        $t->same($payment, $f->client->payments->retrieve('pay_7Hn3vBc9WdKq2xLm4RtA'));
        $r = $f->request(0);
        $t->same('GET', $r['method']);
        $t->same('http://localhost:4000/v1/payments/pay_7Hn3vBc9WdKq2xLm4RtA', $r['url']);
        $t->same(null, $r['body']);
        $t->false(isset($r['headers']['Idempotency-Key']));
        $t->false(isset($r['headers']['Content-Type']));
    },
    'ids are URL-encoded and must not be empty' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess(['id' => 'x']);
        $f->client->payments->retrieve('pay_1/../x?y');
        $t->same('http://localhost:4000/v1/payments/pay_1%2F..%2Fx%3Fy', $f->request(0)['url']);
        $t->throws(InvalidArgumentException::class, fn () => $f->client->payments->retrieve(''), 'payment id');
        $t->throws(InvalidArgumentException::class, fn () => $f->client->refunds->retrieve('  '), 'refund id');
    },
    'payments->all builds the query and skips nulls' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess([], 200, ['has_more' => false, 'next_cursor' => null]);
        $f->client->payments->all(['status' => 'succeeded', 'q' => 'order 10&2', 'limit' => 10, 'cursor' => null]);
        $t->same('http://localhost:4000/v1/payments?status=succeeded&q=order%2010%262&limit=10', $f->request(0)['url']);
    },
    'payments->refund with no params sends no body but an idempotency key' => function (Assert $t) use ($uuidKey): void {
        $f = new Factory();
        $f->http->queueSuccess(['id' => 'rf_1', 'status' => 'succeeded'], 201);
        $refund = $f->client->payments->refund('pay_7Hn3vBc9WdKq2xLm4RtA');
        $t->same('rf_1', $refund['id']);
        $r = $f->request(0);
        $t->same('POST', $r['method']);
        $t->same('http://localhost:4000/v1/payments/pay_7Hn3vBc9WdKq2xLm4RtA/refunds', $r['url']);
        $t->same(null, $r['body'], 'never sends {} or []');
        $t->false(isset($r['headers']['Content-Type']));
        $t->matches($uuidKey, $r['headers']['Idempotency-Key']);
    },
    'payments->refund with params' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess(['id' => 'rf_1'], 201);
        $f->client->payments->refund('pay_1', ['amount' => 20000, 'reason' => 'One item returned'], ['idempotency_key' => 'refund_order_1042_1']);
        $r = $f->request(0);
        $t->same('{"amount":20000,"reason":"One item returned"}', $r['body']);
        $t->same('refund_order_1042_1', $r['headers']['Idempotency-Key']);
    },
    'refunds->retrieve and refunds->all' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess(['id' => 'rf_1'])->queueSuccess([], 200, ['has_more' => false, 'next_cursor' => null]);
        $f->client->refunds->retrieve('rf_1');
        $f->client->refunds->all(['payment_id' => 'pay_1', 'status' => 'pending']);
        $t->same('http://localhost:4000/v1/refunds/rf_1', $f->request(0)['url']);
        $t->same('http://localhost:4000/v1/refunds?payment_id=pay_1&status=pending', $f->request(1)['url']);
    },
    'webhook endpoint, delivery and event routes' => function (Assert $t): void {
        $f = new Factory();
        $list = ['has_more' => false, 'next_cursor' => null];
        $f->http
            ->queueSuccess(['id' => 'we_1', 'secret' => 'whsec_abc'], 201)
            ->queueSuccess(['id' => 'we_1'])
            ->queueSuccess([], 200, $list)
            ->queueSuccess(['id' => 'we_1'])
            ->queueSuccess(['id' => 'we_1', 'deleted' => true])
            ->queueSuccess(['id' => 'we_1', 'secret' => 'whsec_new'])
            ->queueSuccess(['id' => 'we_1', 'secret' => 'whsec_new2'])
            ->queueSuccess(['id' => 'whd_1', 'status' => 'pending'], 201)
            ->queueSuccess([], 200, $list)
            ->queueSuccess(['id' => 'whd_1'])
            ->queueSuccess(['id' => 'evt_1'])
            ->queueSuccess([], 200, $list);

        $c = $f->client;
        $created = $c->webhookEndpoints->create(['url' => 'https://your-site.example/webhooks/klyziopay', 'enabled_events' => ['payment.succeeded']]);
        $t->same('whsec_abc', $created['secret']);
        $c->webhookEndpoints->retrieve('we_1');
        $c->webhookEndpoints->all();
        $c->webhookEndpoints->update('we_1', ['description' => null, 'status' => 'disabled']);
        $t->same(['id' => 'we_1', 'deleted' => true], $c->webhookEndpoints->delete('we_1'));
        $c->webhookEndpoints->rotateSecret('we_1', ['expire_previous_in_hours' => 0]);
        $c->webhookEndpoints->rotateSecret('we_1');
        $c->webhookEndpoints->sendTest('we_1');
        $c->webhookEndpoints->allDeliveries('we_1', ['status' => 'failed', 'limit' => 5]);
        $c->webhookDeliveries->retry('whd_1');
        $c->events->retrieve('evt_1');
        $c->events->all(['type' => 'payment.*', 'created_after' => '2026-12-01T00:00:00Z']);

        $expected = [
            ['POST', '/webhook_endpoints', '{"url":"https://your-site.example/webhooks/klyziopay","enabled_events":["payment.succeeded"]}'],
            ['GET', '/webhook_endpoints/we_1', null],
            ['GET', '/webhook_endpoints', null],
            ['PATCH', '/webhook_endpoints/we_1', '{"description":null,"status":"disabled"}'],
            ['DELETE', '/webhook_endpoints/we_1', null],
            ['POST', '/webhook_endpoints/we_1/rotate_secret', '{"expire_previous_in_hours":0}'],
            ['POST', '/webhook_endpoints/we_1/rotate_secret', null],
            ['POST', '/webhook_endpoints/we_1/test', null],
            ['GET', '/webhook_endpoints/we_1/deliveries?status=failed&limit=5', null],
            ['POST', '/webhook_deliveries/whd_1/retry', null],
            ['GET', '/events/evt_1', null],
            ['GET', '/events?type=payment.%2A&created_after=2026-12-01T00%3A00%3A00Z', null],
        ];
        foreach ($expected as $i => [$method, $path, $body]) {
            $r = $f->request($i);
            $t->same($method, $r['method'], "request $i method");
            $t->same('http://localhost:4000/v1' . $path, $r['url'], "request $i url");
            $t->same($body, $r['body'], "request $i body");
            $mutating = $method === 'POST' || $method === 'PATCH';
            $t->same($mutating, isset($r['headers']['Idempotency-Key']), "request $i idempotency key only on POST/PATCH");
        }
    },
    'getLastRequestId remembers the last answer' => function (Assert $t): void {
        $f = new Factory();
        $t->same(null, $f->client->getLastRequestId());
        $f->http->queueJson(200, ['success' => true, 'data' => ['id' => 'pay_1'], 'meta' => ['request_id' => 'req_abc']]);
        $f->client->payments->retrieve('pay_1');
        $t->same('req_abc', $f->client->getLastRequestId());
    },
    'buildQuery encodes booleans and refuses arrays' => function (Assert $t): void {
        $t->same('a=true&b=false&c=1', ApiRequestor::buildQuery(['a' => true, 'b' => false, 'c' => 1, 'd' => null]));
        $t->throws(InvalidArgumentException::class, fn () => ApiRequestor::buildQuery(['a' => ['x']]), 'Query parameter "a"');
    },
    'uuid4 is a valid version 4 UUID' => function (Assert $t): void {
        for ($i = 0; $i < 50; ++$i) {
            $t->matches('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', ApiRequestor::uuid4());
        }
    },
    'non-encodable params are refused' => function (Assert $t): void {
        $f = new Factory();
        $t->throws(InvalidArgumentException::class, fn () => $f->client->payments->create(['description' => "\xB1\x31"]), 'JSON');
    },
];
