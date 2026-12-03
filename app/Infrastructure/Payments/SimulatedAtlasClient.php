<?php

namespace App\Infrastructure\Payments;

use App\Domain\Payments\ProviderRequest;
use App\Domain\Payments\ProviderScenario;

final class SimulatedAtlasClient
{
    /** @return array{transaction_id: string, result_code: string} */
    public function charge(ProviderRequest $request): array
    {
        return [
            'transaction_id' => 'atlas_'.hash('sha256', $request->paymentId),
            'result_code' => match ($request->scenario) {
                ProviderScenario::Approved => '00',
                ProviderScenario::Declined => '05',
                ProviderScenario::Unknown => '99',
            },
        ];
    }
}
