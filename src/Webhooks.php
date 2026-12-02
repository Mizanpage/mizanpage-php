<?php

declare(strict_types=1);

namespace Mizanpage;

final class Webhooks
{
    public function __construct(
        private readonly Client $client,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $data = $this->client->json('GET', '/v1/webhooks')['data'] ?? [];

        /** @var list<array<string, mixed>> */
        return \is_array($data) ? array_values($data) : [];
    }

    /**
     * Declares an address. The secret is shown only here: keep it.
     *
     * @param list<string> $events `["*"]` by default
     *
     * @return array<string, mixed>
     */
    public function create(string $url, array $events = ['*'], ?string $description = null): array
    {
        return $this->client->json('POST', '/v1/webhooks', array_filter([
            'url' => $url,
            'events' => $events,
            'description' => $description,
        ], static fn (mixed $value): bool => $value !== null));
    }

    /**
     * @param array<string, mixed> $changes `url`, `events`, `description`, `enabled`
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $changes): array
    {
        return $this->client->json('PATCH', '/v1/webhooks/' . rawurlencode($id), $changes);
    }

    public function delete(string $id): void
    {
        $this->client->send('DELETE', '/v1/webhooks/' . rawurlencode($id));
    }

    /**
     * Sends a `webhook.test` event and says whether it was received.
     *
     * @return array<string, mixed>
     */
    public function test(string $id): array
    {
        return $this->client->json('POST', '/v1/webhooks/' . rawurlencode($id) . '/test');
    }
}
