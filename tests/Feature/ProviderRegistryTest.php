<?php

namespace Tests\Feature;

use App\Application\Payments\ProviderRegistry;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\ProviderRequest;
use App\Domain\Payments\ProviderScenario;
use InvalidArgumentException;
use Tests\TestCase;

final class ProviderRegistryTest extends TestCase
{
    public function test_container_resolves_explicitly_registered_strategies(): void
    {
        $registry = app(ProviderRegistry::class);

        $this->assertSame(['atlas', 'nova'], $registry->names());
        $this->assertSame('atlas', $registry->resolve('atlas')->name());
        $this->assertSame('nova', $registry->resolve('nova')->name());
    }

    public function test_providers_normalize_all_simulated_outcomes(): void
    {
        $registry = app(ProviderRegistry::class);

        foreach ($registry->names() as $name) {
            foreach ([
                [ProviderScenario::Approved, PaymentStatus::Succeeded],
                [ProviderScenario::Declined, PaymentStatus::Failed],
                [ProviderScenario::Unknown, PaymentStatus::RequiresReview],
            ] as [$scenario, $status]) {
                $request = new ProviderRequest('12345678-1234-1234-1234-123456789abc', new Money(1500, 'ARS'), $scenario);
                $provider = $registry->resolve($name);
                $outcome = $provider->submit($request);
                $this->assertSame($status, $outcome->status);
                $this->assertSame($outcome->providerReference, $provider->submit($request)->providerReference);
                $this->assertStringStartsWith($name.'_', $outcome->providerReference);
            }
        }
    }

    public function test_unknown_provider_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ProviderRegistry::class)->resolve('not-registered');
    }

    public function test_duplicate_registration_is_rejected(): void
    {
        $provider = app(ProviderRegistry::class)->resolve('atlas');
        $this->expectException(InvalidArgumentException::class);

        new ProviderRegistry($provider, $provider);
    }
}
