<?php

declare(strict_types=1);

use KlyzioPay\Exception\InvalidArgumentException;
use KlyzioPay\KlyzioPay;
use KlyzioPay\Service\PaymentService;
use KlyzioPay\Service\WebhookService;
use KlyzioPay\Tests\Support\Assert;
use KlyzioPay\Tests\Support\Factory;
use KlyzioPay\Tests\Support\FakeHttpClient;

$key = Factory::TEST_KEY;
$live = 'kp_live_sk_ABCDEFGHIJKLMNOPQRSTUVWXYZ012345';

return [
    'base_url is required' => function (Assert $t) use ($key): void {
        $e = $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key), '"base_url" option is required');
        $t->true($e instanceof \InvalidArgumentException, 'extends PHP InvalidArgumentException');
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => '']), 'base_url');
    },
    'base_url must be an http(s) origin' => function (Assert $t) use ($key): void {
        foreach (['localhost:4000', 'ftp://x.example', 'https://x.example?a=1', 'https://u:p@x.example', 'https://x.example#f'] as $bad) {
            $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => $bad]), 'base_url');
        }
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => 'https://x.example/v1/']), 'must not end with /v1');
    },
    'trailing slash on base_url is removed' => function (Assert $t): void {
        $f = new Factory(['base_url' => 'http://localhost:4000/']);
        $f->http->queueSuccess(['id' => 'pay_1']);
        $f->client->payments->retrieve('pay_1');
        $t->same('http://localhost:4000/v1/payments/pay_1', $f->request(0)['url']);
    },
    'base_url may carry a path prefix' => function (Assert $t): void {
        $f = new Factory(['base_url' => 'https://gw.example/klyziopay']);
        $f->http->queueSuccess(['id' => 'pay_1']);
        $f->client->payments->retrieve('pay_1');
        $t->same('https://gw.example/klyziopay/v1/payments/pay_1', $f->request(0)['url']);
    },
    'API key format is validated' => function (Assert $t): void {
        foreach (['', 'sk_test_123', 'kp_test_pk_abc', 'kp_prod_sk_abc', 'kp_test_sk_', 'kp_test_sk_abc def'] as $bad) {
            $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($bad, ['base_url' => Factory::BASE]), 'Invalid API key');
        }
    },
    'getMode follows the key' => function (Assert $t) use ($key, $live): void {
        $http = new FakeHttpClient();
        $t->same('test', (new KlyzioPay($key, ['base_url' => Factory::BASE, 'http_client' => $http]))->getMode());
        $t->same('live', (new KlyzioPay($live, ['base_url' => Factory::BASE, 'http_client' => $http]))->getMode());
    },
    'unknown and invalid options are refused' => function (Assert $t) use ($key): void {
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => Factory::BASE, 'retries' => 1]), 'Unknown option "retries"');
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => Factory::BASE, 'timeout' => 0]), 'timeout');
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => Factory::BASE, 'timeout' => '30']), 'timeout');
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => Factory::BASE, 'max_retries' => -1]), 'max_retries');
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => Factory::BASE, 'http_client' => new \stdClass()]), 'http_client');
        $t->throws(InvalidArgumentException::class, fn () => new KlyzioPay($key, ['base_url' => Factory::BASE, 'sleeper' => 'not a function']), 'sleeper');
    },
    'timeout is passed to the HTTP client' => function (Assert $t): void {
        $f = new Factory(['timeout' => 12.5]);
        $f->http->queueSuccess(['id' => 'pay_1']);
        $f->client->payments->retrieve('pay_1');
        $t->same(12.5, $f->request(0)['timeout']);
        $g = new Factory();
        $g->http->queueSuccess(['id' => 'pay_1']);
        $g->client->payments->retrieve('pay_1');
        $t->same(30.0, $g->request(0)['timeout']);
    },
    'resources are exposed as readonly properties' => function (Assert $t): void {
        $f = new Factory();
        $t->true($f->client->payments instanceof PaymentService);
        $t->true($f->client->webhooks instanceof WebhookService);
        $t->throws(\Error::class, function () use ($f): void {
            $f->client->payments = $f->client->payments; // @phpstan-ignore-line
        });
    },
    'version and user agent' => function (Assert $t): void {
        $t->same('0.1.0', KlyzioPay::VERSION);
        $t->same('klyziopay-php/0.1.0 php/' . PHP_VERSION, KlyzioPay::userAgent());
    },
];
