<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

use KlyzioPay\ApiRequestor;
use KlyzioPay\Collection;
use KlyzioPay\Exception\InvalidArgumentException;

/**
 * @internal Shared helpers for the resource services.
 */
abstract class AbstractService
{
    protected ApiRequestor $requestor;

    public function __construct(ApiRequestor $requestor)
    {
        $this->requestor = $requestor;
    }

    /**
     * Sends a request and returns the envelope's `data`.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    protected function requestData(string $method, string $path, array $query = [], ?array $body = null, array $opts = []): array
    {
        $envelope = $this->requestor->request($method, $path, $query, $body, $opts);
        $data = $envelope['data'] ?? null;

        return is_array($data) ? $data : [];
    }

    /**
     * Sends a GET for one page of a list.
     *
     * @param array<string, mixed> $params query parameters, including `limit` and `cursor`
     */
    protected function requestCollection(string $path, array $params): Collection
    {
        $fetch = function (array $next) use ($path): Collection {
            return $this->requestCollection($path, $next);
        };

        return Collection::fromEnvelope($this->requestor->request('GET', $path, $params), $params, $fetch);
    }

    /** Validates and URL-encodes an id for a path segment. */
    protected static function id(string $id, string $what): string
    {
        if (trim($id) === '') {
            throw new InvalidArgumentException(sprintf('The %s id must be a non-empty string.', $what));
        }

        return rawurlencode($id);
    }
}
