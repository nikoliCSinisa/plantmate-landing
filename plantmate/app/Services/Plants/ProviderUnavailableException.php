<?php

namespace App\Services\Plants;

use RuntimeException;

class ProviderUnavailableException extends RuntimeException
{
    public function __construct(
        string $message = 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
        private readonly ?int $statusCode = null,
    ) {
        parent::__construct($message);
    }

    public function statusCode(): ?int
    {
        return $this->statusCode;
    }
}
