<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

final readonly class CreatePayment
{
    public function __construct(
        public string $merchant,
        public string $idempotencyKey,
        public Money $money,
        public string $reference,
    ) {
        if (! preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $merchant)
            || ! preg_match('/\A[a-z0-9_-]{8,128}\z/', $idempotencyKey)
            || ! preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $reference)) {
            throw new InvalidArgumentException('Invalid merchant, idempotency key or reference.');
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->money->minor,
            $this->money->currency,
            $this->reference,
        ], JSON_THROW_ON_ERROR));
    }
}
