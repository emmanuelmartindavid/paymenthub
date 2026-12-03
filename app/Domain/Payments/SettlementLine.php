<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

final readonly class SettlementLine
{
    public function __construct(public string $reference, public Money $money)
    {
        if (! preg_match('/\A(?:atlas|nova)_[0-9a-f]{64}\z/', $reference)) {
            throw new InvalidArgumentException('Invalid settlement reference.');
        }
    }
}
