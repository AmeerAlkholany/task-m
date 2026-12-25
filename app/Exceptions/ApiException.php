<?php

namespace App\Exceptions;

use Exception;

/**
 * Business or API error with a stable code and an HTTP status.
 */
class ApiException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $statusCode,
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    public static function validation(string $message, array $errors, string $code = 'VALIDATION_ERROR'): self
    {
        return new self($message, $code, 422, $errors);
    }
}
