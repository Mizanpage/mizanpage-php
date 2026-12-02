<?php

declare(strict_types=1);

namespace Mizanpage;

/**
 * The PDF tools that need no template: HTML to PDF, merge and split.
 */
final class PdfTools
{
    public function __construct(
        private readonly Client $client,
    ) {
    }

    /**
     * A complete HTML page to PDF (`POST /v1/pdf/html`). Counted as a
     * generated PDF. CSS, images and fonts must be inside the page (`data:`).
     *
     * @param array{paper?: string|array{width: float|int, height: float|int}, landscape?: bool, margins?: float|int|array<string, float|int>, css_page_size?: bool, print_background?: bool} $options
     */
    public function fromHtml(string $html, array $options = [], ?string $idempotencyKey = null): RenderedPdf
    {
        $response = $this->client->send('POST', '/v1/pdf/html', $options + ['html' => $html], $idempotencyKey);

        return new RenderedPdf(
            $response->body,
            $response->header('x-mizanpage-generation'),
            null,
            null,
            null,
            $response->header('x-mizanpage-test') === '1',
        );
    }

    /**
     * Joins 2 to 20 PDFs into one, in order (`POST /v1/pdf/merge`). Free.
     *
     * @param list<string> $pdfs the PDF bytes
     */
    public function merge(array $pdfs): string
    {
        return $this->client->send('POST', '/v1/pdf/merge', ['pdfs' => array_map('base64_encode', $pdfs)])->body;
    }

    /**
     * Extracts pages (`POST /v1/pdf/split`). Free. One option only: `pages`
     * (`'1-3,5'`) gives a PDF; `ranges` (`['1-2', '3-']`) or `every` (an
     * integer) give a ZIP of PDFs named `part-01.pdf`, `part-02.pdf`…
     *
     * @param array{pages?: string, ranges?: list<string>, every?: int} $options
     */
    public function split(string $pdf, array $options): string
    {
        return $this->client->send('POST', '/v1/pdf/split', $options + ['pdf' => base64_encode($pdf)])->body;
    }
}
