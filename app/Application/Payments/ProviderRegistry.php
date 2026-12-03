<?php

namespace App\Application\Payments;

use App\Domain\Payments\PaymentProvider;
use InvalidArgumentException;

final class ProviderRegistry
{
    /** @var array<string, PaymentProvider> */
    private array $providers = [];

    public function __construct(PaymentProvider ...$providers)
    {
        foreach ($providers as $provider) {
            if (isset($this->providers[$provider->name()])) {
                throw new InvalidArgumentException('Duplicate provider name.');
            }

            $this->providers[$provider->name()] = $provider;
        }
    }

    public function resolve(string $name): PaymentProvider
    {
        return $this->providers[$name] ?? throw new InvalidArgumentException('Unknown payment provider.');
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->providers);
    }
}
