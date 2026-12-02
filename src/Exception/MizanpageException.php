<?php

declare(strict_types=1);

namespace Mizanpage\Exception;

/**
 * An error of the API: the HTTP status, a stable code a program can test
 * (`not_published`, `missing_fields`…), a message a person can read and
 * the details. Status 0 for a network error.
 */
class MizanpageException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }
}
