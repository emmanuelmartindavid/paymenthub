<?php

namespace App\Domain\Payments;

final readonly class ProviderOutcome
{
    public function __construct(
        public string $providerReference,
        public PaymentStatus $status,
    ) {}
}
