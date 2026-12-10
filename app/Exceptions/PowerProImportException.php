<?php

namespace App\Exceptions;

use RuntimeException;

class PowerProImportException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'invalid_file',
        /** @var array<string, mixed> */
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
