<?php

declare(strict_types=1);

use KlyzioPay\Collection;
use KlyzioPay\Tests\Support\Assert;
use KlyzioPay\Tests\Support\Factory;

return [
    'a list returns a Collection' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess([['id' => 'pay_3'], ['id' => 'pay_2']], 200, ['has_more' => true, 'next_cursor' => 'c1']);
        $page = $f->client->payments->all(['status' => 'succeeded', 'limit' => 2]);
        $t->true($page instanceof Collection);
        $t->same([['id' => 'pay_3'], ['id' => 'pay_2']], $page->data);
        $t->true($page->hasMore);
        $t->same('c1', $page->nextCursor);
        $t->same('req_1', $page->requestId);
        $t->same(2, count($page));
        $ids = [];
        foreach ($page as $payment) {
            $ids[] = $payment['id'];
        }
        $t->same(['pay_3', 'pay_2'], $ids, 'foreach walks this page only');
        $t->same(1, count($f->http->requests));
    },
    'autoPagingIterator walks every page with the same filters' => function (Assert $t): void {
        $f = new Factory();
        $f->http
            ->queueSuccess([['id' => 'pay_5'], ['id' => 'pay_4']], 200, ['has_more' => true, 'next_cursor' => 'c1'])
            ->queueSuccess([['id' => 'pay_3'], ['id' => 'pay_2']], 200, ['has_more' => true, 'next_cursor' => 'c2'])
            ->queueSuccess([['id' => 'pay_1']], 200, ['has_more' => false, 'next_cursor' => null]);
        $items = iterator_to_array($f->client->payments->all(['status' => 'succeeded', 'limit' => 2])->autoPagingIterator());
        $t->same([0, 1, 2, 3, 4], array_keys($items), 'keys are sequential across pages');
        $t->same(['pay_5', 'pay_4', 'pay_3', 'pay_2', 'pay_1'], array_column($items, 'id'));
        $t->same('http://localhost:4000/v1/payments?status=succeeded&limit=2', $f->request(0)['url']);
        $t->same('http://localhost:4000/v1/payments?status=succeeded&limit=2&cursor=c1', $f->request(1)['url']);
        $t->same('http://localhost:4000/v1/payments?status=succeeded&limit=2&cursor=c2', $f->request(2)['url']);
    },
    'autoPagingIterator is lazy' => function (Assert $t): void {
        $f = new Factory();
        $f->http
            ->queueSuccess([['id' => 'evt_2']], 200, ['has_more' => true, 'next_cursor' => 'c1'])
            ->queueSuccess([['id' => 'evt_1']], 200, ['has_more' => false, 'next_cursor' => null]);
        foreach ($f->client->events->all()->autoPagingIterator() as $event) {
            $t->same('evt_2', $event['id']);
            break;
        }
        $t->same(1, count($f->http->requests), 'the second page is not fetched');
    },
    'nextPage is null on the last page' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess([], 200, ['has_more' => false, 'next_cursor' => null]);
        $page = $f->client->refunds->all();
        $t->same([], $page->data, 'empty list is []');
        $t->true($page->isEmpty());
        $t->false($page->hasMore);
        $t->same(null, $page->nextCursor);
        $t->same(null, $page->nextPage());
        $t->same([], iterator_to_array($page->autoPagingIterator()));
    },
    'deliveries of an endpoint paginate on their own path' => function (Assert $t): void {
        $f = new Factory();
        $f->http
            ->queueSuccess([['id' => 'whd_2']], 200, ['has_more' => true, 'next_cursor' => 'd1'])
            ->queueSuccess([['id' => 'whd_1']], 200, ['has_more' => false, 'next_cursor' => null]);
        $ids = [];
        foreach ($f->client->webhookEndpoints->allDeliveries('we_1', ['status' => 'failed'])->autoPagingIterator() as $d) {
            $ids[] = $d['id'];
        }
        $t->same(['whd_2', 'whd_1'], $ids);
        $t->same('http://localhost:4000/v1/webhook_endpoints/we_1/deliveries?status=failed&cursor=d1', $f->request(1)['url']);
    },
    'a missing pagination block means a single page' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueSuccess([['id' => 'we_1']]);
        $page = $f->client->webhookEndpoints->all();
        $t->false($page->hasMore);
        $t->same(null, $page->nextCursor);
        $t->same(1, count($page));
    },
];
