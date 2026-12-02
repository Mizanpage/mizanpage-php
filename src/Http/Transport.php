<?php

declare(strict_types=1);

namespace Mizanpage\Http;

/**
 * What sends a request. CurlTransport by default; another one for tests,
 * a proxy, or your framework's HTTP client.
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response;
}
