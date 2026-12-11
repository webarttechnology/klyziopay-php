<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

/**
 * Webhook deliveries: `/v1/webhook_deliveries`. List them with WebhookEndpointService::allDeliveries().
 */
final class WebhookDeliveryService extends AbstractService
{
    /**
     * Sends a `failed` or `pending` delivery again now. The endpoint must be enabled.
     *
     * @param array<string, mixed> $opts `idempotency_key`
     *
     * @return array<string, mixed> the delivery
     */
    public function retry(string $id, array $opts = []): array
    {
        return $this->requestData('POST', '/webhook_deliveries/' . self::id($id, 'webhook delivery') . '/retry', [], null, $opts);
    }
}
