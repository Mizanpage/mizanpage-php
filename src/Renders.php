<?php

declare(strict_types=1);

namespace Mizanpage;

use Mizanpage\Exception\MizanpageException;

/**
 * Asynchronous rendering (`POST /v1/renders`): the answer comes at once,
 * the PDF a few seconds later, kept one hour.
 */
final class Renders
{
    public function __construct(
        private readonly Client $client,
    ) {
    }

    /**
     * Asks for a PDF without waiting: the render comes back `queued`.
     *
     * @param array<string, mixed> $request the body of `render()`, plus `reference` and `callback_url`
     *
     * @return array<string, mixed>
     */
    public function create(array $request, ?string $idempotencyKey = null): array
    {
        return $this->client->json('POST', '/v1/renders', ['format' => 'pdf'] + $request, $idempotencyKey);
    }

    /**
     * Where the render is: `queued`, `processing`, `succeeded` or `failed`.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->client->json('GET', '/v1/renders/' . rawurlencode($id));
    }

    /**
     * Waits until the render is made, and returns it. Throws when it
     * failed, or when `$timeout` seconds have passed.
     *
     * @return array<string, mixed>
     */
    public function wait(string $id, int $timeout = 120, int $interval = 2): array
    {
        $deadline = time() + $timeout;
        $interval = max(1, $interval);

        while (true) {
            $render = $this->get($id);

            if (($render['status'] ?? null) === 'succeeded') {
                return $render;
            }

            if (($render['status'] ?? null) === 'failed') {
                $error = \is_array($render['error'] ?? null) ? $render['error'] : [];

                throw new MizanpageException(422, \is_string($error['code'] ?? null) ? $error['code'] : 'render_failed', \is_string($error['message'] ?? null) ? $error['message'] : 'The render failed.', ['render_id' => $id]);
            }

            if (time() + $interval > $deadline) {
                throw new MizanpageException(408, 'render_timeout', 'The render ' . $id . ' is not done in time.', ['render_id' => $id]);
            }

            sleep($interval);
        }
    }

    /**
     * The PDF of a render that succeeded, during the hour it is kept.
     */
    public function download(string $id): string
    {
        return $this->client->send('GET', '/v1/renders/' . rawurlencode($id) . '/pdf')->body;
    }

    /**
     * Asks, waits and downloads: the PDF and its render.
     *
     * @param array<string, mixed> $request
     *
     * @return array{render: array<string, mixed>, pdf: string}
     */
    public function createAndWait(array $request, ?string $idempotencyKey = null, int $timeout = 120): array
    {
        $created = $this->create($request, $idempotencyKey);
        $id = \is_string($created['id'] ?? null) ? $created['id'] : throw new MizanpageException(0, 'invalid_answer', 'The answer has no render id.');
        $render = $this->wait($id, $timeout);

        return ['render' => $render, 'pdf' => $this->download($id)];
    }
}
