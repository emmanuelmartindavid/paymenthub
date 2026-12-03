<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

final readonly class ProviderRequest
{
    public function __construct(
        public string $paymentId,
        public Money $money,
        public ProviderScenario $scenario,
    ) {
        if (! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/', $paymentId)) {
            throw new InvalidArgumentException('Invalid payment identity.');
        }
    }
}
