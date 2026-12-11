<?php

declare(strict_types=1);

namespace KlyzioPay;

/**
 * One page of a list, newest first.
 *
 * ```php
 * $page = $klyziopay->payments->all(['limit' => 25]);
 * foreach ($page as $payment) { ... }                          // this page only
 * foreach ($page->autoPagingIterator() as $payment) { ... }   // every page, fetched as needed
 * ```
 *
 * @implements \IteratorAggregate<int, array<string, mixed>>
 */
final class Collection implements \IteratorAggregate, \Countable
{
    /** @var list<array<string, mixed>> the items on this page; `[]` when there are none */
    public readonly array $data;
    public readonly bool $hasMore;
    /** Pass as `cursor` to get the next page; null on the last page. */
    public readonly ?string $nextCursor;
    /** `request_id` of the answer this page came from. */
    public readonly ?string $requestId;

    /** @var array<string, mixed> */
    private array $params;
    /** @var callable(array<string, mixed>): Collection */
    private $fetch;

    /**
     * @param list<array<string, mixed>> $data
     * @param array<string, mixed> $params the parameters this page was requested with
     * @param callable(array<string, mixed>): Collection $fetch requests another page
     *
     * @internal Created by the resource services.
     */
    public function __construct(array $data, bool $hasMore, ?string $nextCursor, ?string $requestId, array $params, callable $fetch)
    {
        $this->data = $data;
        $this->hasMore = $hasMore;
        $this->nextCursor = $nextCursor;
        $this->requestId = $requestId;
        $this->params = $params;
        $this->fetch = $fetch;
    }

    /**
     * Builds a Collection from a list envelope.
     *
     * @param array<string, mixed> $envelope
     * @param array<string, mixed> $params
     * @param callable(array<string, mixed>): Collection $fetch
     *
     * @internal
     */
    public static function fromEnvelope(array $envelope, array $params, callable $fetch): self
    {
        $data = $envelope['data'] ?? [];
        $data = is_array($data) ? array_values($data) : [];
        $pagination = $envelope['meta']['pagination'] ?? null;
        $hasMore = is_array($pagination) && ($pagination['has_more'] ?? false) === true;
        $nextCursor = is_array($pagination) && is_string($pagination['next_cursor'] ?? null) && $pagination['next_cursor'] !== ''
            ? $pagination['next_cursor']
            : null;
        $requestId = $envelope['meta']['request_id'] ?? null;

        return new self($data, $hasMore, $nextCursor, is_string($requestId) ? $requestId : null, $params, $fetch);
    }

    /** The next page, or null when this is the last one. */
    public function nextPage(): ?self
    {
        if (!$this->hasMore || $this->nextCursor === null) {
            return null;
        }

        return ($this->fetch)(array_merge($this->params, ['cursor' => $this->nextCursor]));
    }

    /**
     * Every item from this page onwards, across all following pages. Pages are fetched lazily,
     * one request at a time, so you can `break` early.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function autoPagingIterator(): \Generator
    {
        $page = $this;
        while ($page !== null) {
            foreach ($page->data as $item) {
                yield $item;
            }
            $page = $page->nextPage();
        }
    }

    /** @return \ArrayIterator<int, array<string, mixed>> the items on this page only */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    /** Number of items on this page. */
    public function count(): int
    {
        return count($this->data);
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }
}
