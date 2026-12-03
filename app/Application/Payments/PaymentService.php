<?php

namespace App\Application\Payments;

use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PaymentService
{
    public function create(CreatePayment $command): Payment
    {
        return DB::transaction(function () use ($command) {
            $id = (string) Str::uuid();
            $now = now();
            // A unique database constraint arbitrates concurrent requests.
            // The conflict path leaves the original payment untouched.
            DB::table('payments')->upsert([[
                'id' => $id,
                'merchant' => $command->merchant,
                'idempotency_key' => $command->idempotencyKey,
                'fingerprint' => $command->fingerprint(),
                'amount_minor' => $command->money->minor,
                'currency' => $command->money->currency,
                'reference' => $command->reference,
                'status' => PaymentStatus::Pending->value,
                'version' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['merchant', 'idempotency_key'], ['merchant']);

            $payment = Payment::query()
                ->where('merchant', $command->merchant)
                ->where('idempotency_key', $command->idempotencyKey)
                ->lockForUpdate()
                ->firstOrFail();

            if (! hash_equals($payment->fingerprint, $command->fingerprint())) {
                throw new PaymentConflict('Idempotency key already used for a different request.');
            }

            if ($payment->id === $id) {
                $this->audit($payment, null);
            }

            return $payment;
        }, 3);
    }

    public function transition(string $merchant, string $id, int $expectedVersion, PaymentStatus $next): Payment
    {
        return DB::transaction(function () use ($merchant, $id, $expectedVersion, $next) {
            $payment = Payment::query()->where('merchant', $merchant)->whereKey($id)->lockForUpdate()->firstOrFail();
            $previous = $payment->status;
            if ($payment->version !== $expectedVersion || ! $previous->canTransitionTo($next)) {
                throw new PaymentConflict('Stale version or invalid payment transition.');
            }

            // Compare-and-swap also protects against stale writes on engines
            // without row-level SELECT FOR UPDATE, such as SQLite.
            $updated = Payment::query()->whereKey($id)->where('version', $expectedVersion)->update([
                'status' => $next->value,
                'version' => $expectedVersion + 1,
            ]);
            if ($updated !== 1) {
                throw new PaymentConflict('Concurrent payment transition.');
            }

            $payment->refresh();
            $this->audit($payment, $previous);

            return $payment;
        }, 3);
    }

    private function audit(Payment $payment, ?PaymentStatus $previous): void
    {
        DB::table('payment_transitions')->insert([
            'payment_id' => $payment->id,
            'version' => $payment->version,
            'from_status' => $previous?->value,
            'to_status' => $payment->status->value,
            'created_at' => now(),
        ]);
    }
}
