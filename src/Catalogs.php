<?php

declare(strict_types=1);

namespace Mizanpage;

final class Catalogs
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
        $data = $this->client->json('GET', '/v1/catalogs')['data'] ?? [];

        /** @var list<array<string, mixed>> */
        return \is_array($data) ? array_values($data) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $kind): array
    {
        return $this->client->json('GET', '/v1/catalogs/' . rawurlencode($kind));
    }

    /**
     * Creates or replaces the catalogue of a kind of document.
     *
     * @param array<string, mixed> $catalog `label`, `groups`, `sample`…
     *
     * @return array<string, mixed>
     */
    public function put(string $kind, array $catalog): array
    {
        return $this->client->json('PUT', '/v1/catalogs/' . rawurlencode($kind), $catalog);
    }
}
