<?php

declare(strict_types=1);

use KlyzioPay\Exception\ApiErrorException;
use KlyzioPay\Exception\ApiException;
use KlyzioPay\Exception\AuthenticationException;
use KlyzioPay\Exception\ConflictException;
use KlyzioPay\Exception\ExceptionInterface;
use KlyzioPay\Exception\InvalidRequestException;
use KlyzioPay\Exception\NotFoundException;
use KlyzioPay\Exception\PermissionException;
use KlyzioPay\Exception\RateLimitException;
use KlyzioPay\Tests\Support\Assert;
use KlyzioPay\Tests\Support\Factory;

return [
    'HTTP status maps to the exception class' => function (Assert $t): void {
        $cases = [
            [400, 'VALIDATION_ERROR', InvalidRequestException::class],
            [401, 'UNAUTHORIZED', AuthenticationException::class],
            [403, 'ACCOUNT_NOT_APPROVED', PermissionException::class],
            [403, 'PAYMENTS_NOT_ENABLED', PermissionException::class],
            [404, 'NOT_FOUND', NotFoundException::class],
            [409, 'REFUND_NOT_ALLOWED', ConflictException::class],
            [409, 'WEBHOOK_ENDPOINT_LIMIT', ConflictException::class],
            [422, 'VALIDATION_ERROR', InvalidRequestException::class],
            [429, 'RATE_LIMITED', RateLimitException::class],
            [500, 'INTERNAL_ERROR', ApiException::class],
            [503, 'WEBHOOKS_UNAVAILABLE', ApiException::class],
        ];
        foreach ($cases as [$status, $code, $class]) {
            $f = new Factory(['max_retries' => 0]);
            $f->http->queueError($status, $code, 'Friendly text.');
            $e = $t->throws($class, fn () => $f->client->payments->retrieve('pay_1'));
            $t->true($e instanceof ApiErrorException && $e instanceof ExceptionInterface, "$class is an ApiErrorException");
            $t->same($code, $e->getErrorCode());
            $t->same($status, $e->getHttpStatus());
        }
    },
    'error envelope fields are exposed' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(
            400,
            'VALIDATION_ERROR',
            'Some details are missing or incorrect. Please check and try again.',
            'Request failed validation: 1 invalid field.',
            [['field' => 'amount', 'issue' => 'Too small: expected number to be >=100']]
        );
        /** @var InvalidRequestException $e */
        $e = $t->throws(InvalidRequestException::class, fn () => $f->client->payments->create(['amount' => 1]));
        $t->same('Some details are missing or incorrect. Please check and try again.', $e->getMessage(), 'getMessage is the user message');
        $t->same('Request failed validation: 1 invalid field.', $e->getDetail());
        $t->same([['field' => 'amount', 'issue' => 'Too small: expected number to be >=100']], $e->getFields());
        $t->same('req_err', $e->getRequestId());
        $t->same('application/json', $e->getHttpHeaders()['content-type']);
    },
    'null detail and empty fields stay null and []' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueError(404, 'NOT_FOUND', 'We couldn\'t find what you were looking for.');
        $e = $t->throws(NotFoundException::class, fn () => $f->client->refunds->retrieve('rf_1'));
        $t->same(null, $e->getDetail());
        $t->same([], $e->getFields());
    },
    'a non-envelope answer becomes UNEXPECTED_RESPONSE' => function (Assert $t): void {
        $f = new Factory(['max_retries' => 0]);
        $f->http->queueRaw(502, '<html>Bad gateway</html>', ['X-Request-Id' => 'req_proxy']);
        $e = $t->throws(ApiException::class, fn () => $f->client->payments->retrieve('pay_1'));
        $t->same(ApiErrorException::UNEXPECTED_RESPONSE, $e->getErrorCode());
        $t->same(502, $e->getHttpStatus());
        $t->same('req_proxy', $e->getRequestId(), 'falls back to the X-Request-Id header');
        $t->true($e->getDetail() !== null && str_contains($e->getDetail(), 'HTTP 502'));
    },
    'a 2xx that is not a success envelope is an error' => function (Assert $t): void {
        foreach (['not json', '[1,2]', '{"success":false}', ''] as $body) {
            $f = new Factory();
            $f->http->queueRaw(200, $body);
            $e = $t->throws(ApiException::class, fn () => $f->client->payments->retrieve('pay_1'));
            $t->same(ApiErrorException::UNEXPECTED_RESPONSE, $e->getErrorCode(), "body: $body");
        }
    },
    'a 4xx without an envelope maps by status' => function (Assert $t): void {
        $f = new Factory();
        $f->http->queueRaw(404, 'Not Found');
        $e = $t->throws(NotFoundException::class, fn () => $f->client->events->retrieve('evt_1'));
        $t->same(ApiErrorException::UNEXPECTED_RESPONSE, $e->getErrorCode());
    },
];
