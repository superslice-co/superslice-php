<?php

declare(strict_types=1);

namespace Superslice;

/**
 * Base class for every error the library throws.
 *
 * `getCode()` returns the HTTP status (0 for transport errors); the API's
 * stable string code is in `$errorCode`.
 */
class SupersliceError extends \RuntimeException
{
    /**
     * @param list<array{path: string, message: string}>|null $errors Field errors of an invalid_request
     * @param mixed $body Decoded problem+json body, or the raw body when it was not JSON
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly ?string $title = null,
        public readonly ?array $errors = null,
        public readonly ?int $retryAfter = null,
        public readonly mixed $body = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }
}
