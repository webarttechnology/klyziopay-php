<?php

declare(strict_types=1);

namespace KlyzioPay\Service;

use KlyzioPay\Collection;

/**
 * Payments: `/v1/payments`.
 */
final class PaymentService extends AbstractService
{
    /**
     * Creates a payment. Send the customer's browser to `checkout_url`.
     *
     * @param array<string, mixed> $params `amount` (int, minor units), `currency`, `return_url`, and optional
     *        `description`, `reference`, `customer` (array or null, never [])
     * @param array<string, mixed> $opts `idempotency_key` (string). One is generated when left out.
     *
     * @return array<string, mixed> the payment
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->requestData('POST', '/payments', [], $params, $opts);
    }

    /**
     * The payment's current state. Use it to confirm a payment before fulfilling an order.
     *
     * @return array<string, mixed> the payment
     */
    public function retrieve(string $id): array
    {
        return $this->requestData('GET', '/payments/' . self::id($id, 'payment'));
    }

    /**
     * Payments in the key's mode, newest first.
     *
     * @param array<string, mixed> $params `status`, `q`, `limit` (1–100), `cursor`
     */
    public function all(array $params = []): Collection
    {
        return $this->requestCollection('/payments', $params);
    }

    /**
     * Refunds all or part of a succeeded payment.
     *
     * @param array<string, mixed> $params `amount` (int or null = everything left), `reason`. [] refunds everything left.
     * @param array<string, mixed> $opts `idempotency_key` (string). One is generated when left out.
     *
     * @return array<string, mixed> the refund
     */
    public function refund(string $paymentId, array $params = [], array $opts = []): array
    {
        return $this->requestData('POST', '/payments/' . self::id($paymentId, 'payment') . '/refunds', [], $params, $opts);
    }
}
