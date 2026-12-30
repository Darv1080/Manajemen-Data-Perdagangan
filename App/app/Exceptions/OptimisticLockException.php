<?php

namespace App\Exceptions;

use RuntimeException;

class OptimisticLockException extends RuntimeException
{
    public function __construct(
        string $message = 'Konflik pembaruan konkuren: data ini telah diubah oleh operator lain. Silakan muat ulang dan periksa versi terbaru sebelum mengajukan revisi.',
        public readonly int $currentLockVersion = 0,
        public readonly int $expectedLockVersion = 0
    ) {
        parent::__construct($message, 409);
    }
}
