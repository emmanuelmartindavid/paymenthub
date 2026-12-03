<?php

namespace App\Infrastructure\Payments;

use App\Domain\Payments\PaymentProvider;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\ProviderOutcome;
use App\Domain\Payments\ProviderRequest;

final readonly class AtlasProvider implements PaymentProvider
{
    public function __construct(private SimulatedAtlasClient $client) {}

    public function name(): string
    {
        return 'atlas';
    }

    public function submit(ProviderRequest $request): ProviderOutcome
    {
        $response = $this->client->charge($request);

        return new ProviderOutcome(
            $response['transaction_id'],
            match ($response['result_code']) {
                '00' => PaymentStatus::Succeeded,
                '05' => PaymentStatus::Failed,
                default => PaymentStatus::RequiresReview,
            },
        );
    }
}
