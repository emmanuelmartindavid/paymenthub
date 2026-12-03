<?php

namespace App\Domain\Payments;

interface PaymentProvider
{
    public function name(): string;

    public function submit(ProviderRequest $request): ProviderOutcome;
}
