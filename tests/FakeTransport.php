<?php

declare(strict_types=1);

namespace Mizanpage\Tests;

use Mizanpage\Http\Response;
use Mizanpage\Http\Transport;

/**
 * Answers from a list and keeps what it was asked.
 */
final class FakeTransport implements Transport
{
    /**
     * @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}>
     */
    public array $sent = [];

    /**
     * @param list<Response> $answers
     */
    public function __construct(
        private array $answers,
    ) {
    }

    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response
    {
        $this->sent[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        return array_shift($this->answers) ?? throw new \LogicException('Unexpected call to ' . $url);
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function json(int $status, array $body): Response
    {
        return new Response($status, ['content-type' => 'application/json'], (string) json_encode($body));
    }
}
