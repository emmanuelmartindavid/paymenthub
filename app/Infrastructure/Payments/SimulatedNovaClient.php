<?php

namespace App\Infrastructure\Payments;

use App\Domain\Payments\ProviderRequest;
use App\Domain\Payments\ProviderScenario;

final class SimulatedNovaClient
{
    /** @return array{operation: array{id: string, state: string}} */
    public function execute(ProviderRequest $request): array
    {
        return [
            'operation' => [
                'id' => 'nova_'.hash('sha256', $request->paymentId),
                'state' => match ($request->scenario) {
                    ProviderScenario::Approved => 'captured',
                    ProviderScenario::Declined => 'rejected',
                    ProviderScenario::Unknown => 'indeterminate',
                },
            ],
        ];
    }
}
