<?php

namespace App\Infrastructure\Payments;

use App\Domain\Payments\PaymentProvider;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\ProviderOutcome;
use App\Domain\Payments\ProviderRequest;

final readonly class NovaProvider implements PaymentProvider
{
    public function __construct(private SimulatedNovaClient $client) {}

    public function name(): string
    {
        return 'nova';
    }

    public function submit(ProviderRequest $request): ProviderOutcome
    {
        $response = $this->client->execute($request)['operation'];

        return new ProviderOutcome(
            $response['id'],
            match ($response['state']) {
                'captured' => PaymentStatus::Succeeded,
                'rejected' => PaymentStatus::Failed,
                default => PaymentStatus::RequiresReview,
            },
        );
    }
}
