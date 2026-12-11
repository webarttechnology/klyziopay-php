<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

use KlyzioPay\Collection;

/**
 * Events: `/v1/events`. Kept for 30 days; use them to catch up after downtime.
 */
final class EventService extends AbstractService
{
    /**
     * @return array<string, mixed> the event
     */
    public function retrieve(string $id): array
    {
        return $this->requestData('GET', '/events/' . self::id($id, 'event'));
    }

    /**
     * Events in the key's mode, newest first.
     *
     * @param array<string, mixed> $params `type` (e.g. `payment.succeeded` or `payment.*`), `created_after` (ISO 8601), `limit`, `cursor`
     */
    public function all(array $params = []): Collection
    {
        return $this->requestCollection('/events', $params);
    }
}
