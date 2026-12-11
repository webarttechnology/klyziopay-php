<?php

declare(strict_types=1);

namespace KlyzioPay\HttpClient;

/**
 * A raw HTTP answer, as returned by an HttpClientInterface.
 */
final class Response
{
    public readonly int $status;
    /** @var array<string, string> lower-case header names; repeated headers joined with ", " */
    public readonly array $headers;
    public readonly string $body;

    /**
     * @param array<string, string|list<string>> $headers any case; list values are joined with ", "
     */
    public function __construct(int $status, array $headers, string $body)
    {
        $normalised = [];
        foreach ($headers as $name => $value) {
            $key = strtolower(trim((string) $name));
            $value = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
            $normalised[$key] = isset($normalised[$key]) ? $normalised[$key] . ', ' . $value : $value;
        }
        $this->status = $status;
        $this->headers = $normalised;
        $this->body = $body;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
