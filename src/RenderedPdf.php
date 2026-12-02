<?php

declare(strict_types=1);

namespace Mizanpage;

/**
 * A PDF made by `Client::render()`, and what the answer said of it.
 */
final class RenderedPdf
{
    public function __construct(
        public readonly string $pdf,
        /** The usage line (null for a test key). */
        public readonly ?string $generationId,
        public readonly ?string $templateId,
        public readonly ?int $templateVersion,
        /** The document kept in « Mes documents », when the workspace keeps it. */
        public readonly ?string $documentId,
        /** A test key PDF, watermarked and not counted. */
        public readonly bool $test,
    ) {
    }

    public function save(string $path): void
    {
        if (file_put_contents($path, $this->pdf) === false) {
            throw new \RuntimeException('Could not write ' . $path);
        }
    }
}
