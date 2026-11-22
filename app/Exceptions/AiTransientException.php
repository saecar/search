<?php

namespace App\Exceptions;

use RuntimeException;

class AiTransientException extends RuntimeException
{
    public function __construct(
        string $message,
        public int $statusCode = 0,
        public ?int $retryAfterSeconds = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
