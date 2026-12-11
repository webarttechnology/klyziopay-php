<?php

declare(strict_types=1);

namespace KlyzioPay\Tests\Support;

use KlyzioPay\Exception\ApiConnectionException;
use KlyzioPay\HttpClient\HttpClientInterface;
use KlyzioPay\HttpClient\Response;

/**
 * Returns queued responses (or throws queued exceptions) and records every request.
 */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<Response|\Throwable> */
    private array $queue = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: float}> */
    public array $requests = [];

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    public function queueJson(int $status, array $body, array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));

        return $this;
    }

    /** @param array<string, string> $headers */
    public function queueRaw(int $status, string $body, array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, $body);

        return $this;
    }

    public function queueConnectionError(bool $timeout = false): self
    {
        $this->queue[] = new ApiConnectionException($timeout ? 'timed out' : 'connection refused', $timeout);

        return $this;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function queueSuccess(array $data, int $status = 200, ?array $pagination = null): self
    {
        $meta = ['request_id' => 'req_' . (count($this->queue) + 1)];
        if ($pagination !== null) {
            $meta['pagination'] = $pagination;
        }

        return $this->queueJson($status, ['success' => true, 'data' => $data, 'meta' => $meta]);
    }

    /**
     * @param list<array{field: string, issue: string}> $fields
     * @param array<string, string> $headers
     */
    public function queueError(int $status, string $code, string $message, ?string $detail = null, array $fields = [], array $headers = []): self
    {
        return $this->queueJson($status, [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'detail' => $detail,
                'fields' => $fields,
                'request_id' => 'req_err',
            ],
        ], $headers);
    }

    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('FakeHttpClient: no response queued for ' . $method . ' ' . $url);
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    public function remaining(): int
    {
        return count($this->queue);
    }
}
