<?php

namespace App\Application\Payments;

use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\SettlementLine;
use App\Domain\Payments\SettlementStatement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ReconciliationService
{
    /** @return array{id: string, duplicate: bool, counts: array<string, int>} */
    public function reconcile(SettlementStatement $statement): array
    {
        return DB::transaction(function () use ($statement) {
            $id = (string) Str::uuid();
            DB::table('reconciliation_runs')->upsert([[
                'id' => $id,
                'merchant' => $statement->merchant,
                'provider' => $statement->provider,
                'batch' => $statement->batch,
                'fingerprint' => $statement->fingerprint(),
                'created_at' => now(),
            ]], ['merchant', 'provider', 'batch'], ['merchant']);
            $run = DB::table('reconciliation_runs')
                ->where('merchant', $statement->merchant)
                ->where('provider', $statement->provider)
                ->where('batch', $statement->batch)
                ->lockForUpdate()->first();

            if (! hash_equals($run->fingerprint, $statement->fingerprint())) {
                throw new PaymentConflict('Statement batch already exists with different content.');
            }

            if ($run->id === $id) {
                $this->compare($id, $statement);
            }

            $counts = DB::table('reconciliation_findings')->where('run_id', $run->id)
                ->selectRaw('classification, count(*) as total')->groupBy('classification')->pluck('total', 'classification')
                ->map(fn ($count) => (int) $count)->all();
            ksort($counts);

            return ['id' => $run->id, 'duplicate' => $run->id !== $id, 'counts' => $counts];
        }, 3);
    }

    private function compare(string $id, SettlementStatement $statement): void
    {
        // A statement is a complete synthetic snapshot of the merchant/provider scope.
        // One bounded query captures internal evidence; no payment is mutated.
        $internal = DB::table('payments')->join('payment_outbox', 'payments.id', '=', 'payment_outbox.payment_id')
            ->where('payments.merchant', $statement->merchant)
            ->where('payment_outbox.provider', $statement->provider)
            ->whereNotNull('payment_outbox.provider_reference')
            ->select('payments.id', 'payments.status', 'payments.amount_minor', 'payments.currency', 'payment_outbox.provider_reference')
            ->orderBy('payment_outbox.provider_reference')->limit(1001)->get()->keyBy('provider_reference');
        if ($internal->count() > 1000) {
            throw new InvalidArgumentException('Internal scope exceeds the 1000-record snapshot limit.');
        }

        $findings = [];
        foreach ($statement->lines as $line) {
            $row = $internal->pull($line->reference);
            $classification = match (true) {
                $row === null => 'missing_internal',
                $row->status !== PaymentStatus::Succeeded->value => 'status_mismatch',
                $row->currency !== $line->money->currency => 'currency_mismatch',
                (int) $row->amount_minor !== $line->money->minor => 'amount_mismatch',
                default => 'matched',
            };
            $findings[] = $this->finding($id, $line->reference, $classification, $row, $line);
        }

        foreach ($internal as $reference => $row) {
            if ($row->status === PaymentStatus::Succeeded->value) {
                $findings[] = $this->finding($id, $reference, 'missing_external', $row, null);
            }
        }

        foreach (array_chunk($findings, 50) as $chunk) {
            DB::table('reconciliation_findings')->insert($chunk);
        }
    }

    /** @return array<string, mixed> */
    private function finding(string $id, string $reference, string $classification, ?object $row, ?SettlementLine $line): array
    {
        return [
            'run_id' => $id,
            'provider_reference' => $reference,
            'classification' => $classification,
            'payment_id' => $row?->id,
            'internal_status' => $row?->status,
            'internal_minor' => $row?->amount_minor,
            'internal_currency' => $row?->currency,
            'external_minor' => $line?->money->minor,
            'external_currency' => $line?->money->currency,
        ];
    }
}
