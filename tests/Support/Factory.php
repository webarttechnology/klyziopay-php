<?php

declare(strict_types=1);

namespace KlyzioPay\Tests\Support;

use KlyzioPay\KlyzioPay;

final class Factory
{
    public const TEST_KEY = 'kp_test_sk_abcdefghijklmnopqrstuvwxyz012345';
    public const BASE = 'http://localhost:4000';

    /** @var list<float> */
    public array $sleeps = [];
    public FakeHttpClient $http;
    public KlyzioPay $client;

    /** @param array<string, mixed> $options */
    public function __construct(array $options = [])
    {
        $this->http = new FakeHttpClient();
        $this->client = new KlyzioPay(self::TEST_KEY, $options + [
            'base_url' => self::BASE,
            'http_client' => $this->http,
            'sleeper' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ]);
    }

    /** @return array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: float} */
    public function request(int $index): array
    {
        return $this->http->requests[$index];
    }
}
