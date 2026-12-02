<?php

declare(strict_types=1);

namespace Mizanpage;

use Mizanpage\Exception\MizanpageException;
use Mizanpage\Http\CurlTransport;
use Mizanpage\Http\Response;
use Mizanpage\Http\Transport;

/**
 * The official client of the Mizanpage API.
 *
 *     $mizanpage = new Client('mzp_live_…');
 *     $mizanpage->render(['template' => 'facture', 'data' => ['values' => [...]]])->save('facture.pdf');
 *
 * - `render()`: the PDF in the same answer (`POST /v1/render`).
 * - `renders()`: asynchronous rendering (`POST /v1/renders`), then waiting,
 *   following and downloading.
 * - `pdf()`: the PDF tools without a template (HTML to PDF, merge, split).
 * - `templates()`, `catalogs()`, `webhooks()`, `me()`: the rest.
 *
 * Server side only: an API key never goes to a browser.
 */
final class Client
{
    public const VERSION = '1.0.0';

    public const DEFAULT_BASE_URL = 'https://api.mizanpage.com';

    private readonly string $baseUrl;

    private readonly Transport $transport;

    /**
     * @param array{base_url?: string, organisation?: string, user_id?: string, user_name?: string, timeout?: int, transport?: Transport} $options
     *                                                                                                                                         `organisation`: for a partner installation, the organisation's reference.
     *                                                                                                                                         `user_id`, `user_name`: the person of your software the call is for.
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly array $options = [],
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('Mizanpage: the API key is required.');
        }

        $this->baseUrl = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        $this->transport = $options['transport'] ?? new CurlTransport();
    }

    /**
     * The PDF in the same answer (`POST /v1/render`).
     *
     * @param array<string, mixed> $request `template` or `kind`, `data`, `strict`, `name`…
     */
    public function render(array $request, ?string $idempotencyKey = null): RenderedPdf
    {
        $response = $this->send('POST', '/v1/render', ['format' => 'pdf'] + $request, $idempotencyKey);
        $template = $response->header('x-mizanpage-template');
        $templateId = null;
        $templateVersion = null;

        if ($template !== null && preg_match('/^([^;]+);version=(\d+)$/', $template, $match) === 1) {
            $templateId = $match[1];
            $templateVersion = (int) $match[2];
        }

        return new RenderedPdf(
            $response->body,
            $response->header('x-mizanpage-generation'),
            $templateId,
            $templateVersion,
            $response->header('x-mizanpage-document'),
            $response->header('x-mizanpage-test') === '1',
        );
    }

    public function renders(): Renders
    {
        return new Renders($this);
    }

    public function pdf(): PdfTools
    {
        return new PdfTools($this);
    }

    public function templates(): Templates
    {
        return new Templates($this);
    }

    public function catalogs(): Catalogs
    {
        return new Catalogs($this);
    }

    public function webhooks(): Webhooks
    {
        return new Webhooks($this);
    }

    /**
     * The workspace, who acts and what the studio offers (`GET /v1/me`).
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->json('GET', '/v1/me');
    }

    /**
     * @internal
     *
     * @param array<string, mixed>|null    $body
     * @param array<string, string|null>   $query
     *
     * @return array<string, mixed>
     */
    public function json(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null, array $query = []): array
    {
        $response = $this->send($method, $path, $body, $idempotencyKey, $query);

        if ($response->status === 204 || $response->body === '') {
            return [];
        }

        $data = json_decode($response->body, true);

        /** @var array<string, mixed> */
        return \is_array($data) ? $data : [];
    }

    /**
     * @internal
     *
     * @param array<string, mixed>|null  $body
     * @param array<string, string|null> $query
     */
    public function send(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null, array $query = []): Response
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json, application/pdf',
            'User-Agent' => 'mizanpage-php/' . self::VERSION,
        ];

        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        if (isset($this->options['organisation'])) {
            $headers['X-Mizanpage-Organisation'] = $this->options['organisation'];
        }

        if (isset($this->options['user_id'])) {
            $headers['X-Mizanpage-User'] = $this->options['user_id'];

            if (isset($this->options['user_name'])) {
                $headers['X-Mizanpage-User-Name'] = $this->options['user_name'];
            }
        }

        $query = array_filter($query, static fn (?string $value): bool => $value !== null);
        $url = $this->baseUrl . $path . ($query === [] ? '' : '?' . http_build_query($query));
        $response = $this->transport->send(
            $method,
            $url,
            $headers,
            $body === null ? null : json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION),
            $this->options['timeout'] ?? 60,
        );

        if ($response->status < 200 || $response->status >= 300) {
            throw self::errorOf($response);
        }

        return $response;
    }

    private static function errorOf(Response $response): MizanpageException
    {
        $data = json_decode($response->body, true);
        $error = \is_array($data) && \is_array($data['error'] ?? null) ? $data['error'] : [];
        $details = \is_array($error['details'] ?? null) ? $error['details'] : [];

        /** @var array<string, mixed> $details */
        return new MizanpageException(
            $response->status,
            \is_string($error['code'] ?? null) ? $error['code'] : 'http_' . $response->status,
            \is_string($error['message'] ?? null) ? $error['message'] : 'HTTP ' . $response->status,
            $details,
        );
    }
}
