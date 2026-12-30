<?php

namespace App\Exceptions;

use RuntimeException;

class DuplicateTradeRecordException extends RuntimeException
{
    public function __construct(
        string $message = 'Data identik sudah ada di database (duplikasi diblokir).',
        public readonly ?int $existingRecordId = null,
        public readonly ?int $existingVersionId = null
    ) {
        parent::__construct($message, 422);
    }
}
