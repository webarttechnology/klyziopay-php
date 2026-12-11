<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

use KlyzioPay\Collection;

/**
 * Webhook endpoints: `/v1/webhook_endpoints`.
 */
final class WebhookEndpointService extends AbstractService
{
    /**
     * Registers an endpoint. The response holds `secret` (`whsec_…`) once only: store it safely.
     *
     * @param array<string, mixed> $params `url`, `enabled_events` (list of event types or ['*']), optional `description`
     * @param array<string, mixed> $opts `idempotency_key`
     *
     * @return array<string, mixed> the endpoint, with `secret`
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->requestData('POST', '/webhook_endpoints', [], $params, $opts);
    }

    /**
     * @return array<string, mixed> the endpoint (without `secret`)
     */
    public function retrieve(string $id): array
    {
        return $this->requestData('GET', '/webhook_endpoints/' . self::id($id, 'webhook endpoint'));
    }

    /**
     * All endpoints of the key's mode (at most 16), newest first.
     *
     * @param array<string, mixed> $params `limit`, `cursor`
     */
    public function all(array $params = []): Collection
    {
        return $this->requestCollection('/webhook_endpoints', $params);
    }

    /**
     * Changes `url`, `enabled_events`, `description` (null clears it) or `status` (`enabled` / `disabled`).
     *
     * @param array<string, mixed> $params only the fields to change; must not be empty
     * @param array<string, mixed> $opts `idempotency_key`
     *
     * @return array<string, mixed> the endpoint
     */
    public function update(string $id, array $params, array $opts = []): array
    {
        return $this->requestData('PATCH', '/webhook_endpoints/' . self::id($id, 'webhook endpoint'), [], $params, $opts);
    }

    /**
     * Deletes an endpoint. Its pending deliveries are dropped.
     *
     * @return array<string, mixed> `['id' => 'we_…', 'deleted' => true]`
     */
    public function delete(string $id): array
    {
        return $this->requestData('DELETE', '/webhook_endpoints/' . self::id($id, 'webhook endpoint'));
    }

    /**
     * Issues a new signing secret. The old one keeps signing too for `expire_previous_in_hours` (0–72, default 24).
     *
     * @param array<string, mixed> $params optional `expire_previous_in_hours`
     * @param array<string, mixed> $opts `idempotency_key`
     *
     * @return array<string, mixed> the endpoint, with its new `secret`
     */
    public function rotateSecret(string $id, array $params = [], array $opts = []): array
    {
        return $this->requestData('POST', '/webhook_endpoints/' . self::id($id, 'webhook endpoint') . '/rotate_secret', [], $params, $opts);
    }

    /**
     * Queues a `webhook_endpoint.test` event to this endpoint only.
     *
     * @param array<string, mixed> $opts `idempotency_key`
     *
     * @return array<string, mixed> the delivery (status `pending`)
     */
    public function sendTest(string $id, array $opts = []): array
    {
        return $this->requestData('POST', '/webhook_endpoints/' . self::id($id, 'webhook endpoint') . '/test', [], null, $opts);
    }

    /**
     * The endpoint's deliveries, newest first (kept for 30 days).
     *
     * @param array<string, mixed> $params `status` (`pending`, `succeeded`, `failed`), `limit` (1–100), `cursor`
     */
    public function allDeliveries(string $id, array $params = []): Collection
    {
        return $this->requestCollection('/webhook_endpoints/' . self::id($id, 'webhook endpoint') . '/deliveries', $params);
    }
}
