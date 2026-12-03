<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

final readonly class Money
{
    public function __construct(public int $minor, public string $currency)
    {
        if ($minor < 1 || $minor > 100_000_000_000 || ! in_array($currency, ['ARS', 'USD', 'EUR'], true)) {
            throw new InvalidArgumentException('Invalid sandbox amount or currency.');
        }
    }
}
