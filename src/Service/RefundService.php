<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

use KlyzioPay\Collection;

/**
 * Refunds: `/v1/refunds`. Create a refund with PaymentService::refund().
 */
final class RefundService extends AbstractService
{
    /**
     * @return array<string, mixed> the refund
     */
    public function retrieve(string $id): array
    {
        return $this->requestData('GET', '/refunds/' . self::id($id, 'refund'));
    }

    /**
     * Refunds in the key's mode, newest first.
     *
     * @param array<string, mixed> $params `status`, `payment_id`, `limit` (1–100), `cursor`
     */
    public function all(array $params = []): Collection
    {
        return $this->requestCollection('/refunds', $params);
    }
}
