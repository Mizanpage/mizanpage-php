<?php

declare(strict_types=1);

namespace Mizanpage;

final class Templates
{
    public function __construct(
        private readonly Client $client,
    ) {
    }

    /**
     * The workspace's templates, of one kind when `$kind` is given.
     *
     * @return list<array<string, mixed>>
     */
    public function list(?string $kind = null): array
    {
        $data = $this->client->json('GET', '/v1/templates', null, null, ['kind' => $kind])['data'] ?? [];

        /** @var list<array<string, mixed>> */
        return \is_array($data) ? array_values($data) : [];
    }

    /**
     * A template, by id or `external_id`.
     *
     * @return array<string, mixed>
     */
    public function get(string $ref): array
    {
        return $this->client->json('GET', '/v1/templates/' . rawurlencode($ref));
    }

    /**
     * The fields to send for a template: those it prints, and those its
     * catalogue requires, grouped like the catalogue (`groups`).
     *
     * @return array<string, mixed>
     */
    public function fields(string $ref): array
    {
        return $this->client->json('GET', '/v1/templates/' . rawurlencode($ref) . '/fields');
    }
}
