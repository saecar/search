<?php

namespace App\Exceptions;

use RuntimeException;

class AiPermanentException extends RuntimeException
{
    public function __construct(
        string $message,
        public int $statusCode = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
