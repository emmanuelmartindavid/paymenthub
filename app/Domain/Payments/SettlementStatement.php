<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

final readonly class SettlementStatement
{
    /** @var list<SettlementLine> */
    public array $lines;

    /** @param list<SettlementLine> $lines */
    public function __construct(public string $merchant, public string $provider, public string $batch, array $lines)
    {
        if (! preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $merchant)
            || ! in_array($provider, ['atlas', 'nova'], true)
            || ! preg_match('/\A[a-z0-9_-]{1,100}\z/', $batch)
            || count($lines) > 1000) {
            throw new InvalidArgumentException('Invalid statement scope or size.');
        }

        $indexed = [];
        foreach ($lines as $line) {
            if (! $line instanceof SettlementLine || ! str_starts_with($line->reference, $provider.'_') || isset($indexed[$line->reference])) {
                throw new InvalidArgumentException('Invalid or duplicate statement reference.');
            }
            $indexed[$line->reference] = $line;
        }
        ksort($indexed);
        $this->lines = array_values($indexed);
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode(array_map(
            fn (SettlementLine $line) => [$line->reference, $line->money->minor, $line->money->currency],
            $this->lines,
        ), JSON_THROW_ON_ERROR));
    }
}
