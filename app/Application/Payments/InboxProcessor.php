<?php

namespace App\Application\Payments;

use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

final readonly class InboxProcessor
{
    public function __construct(private PaymentService $payments) {}

    public function runOne(): bool
    {
        return DB::transaction(function () {
            $event = DB::table('webhook_inbox')->where('status', 'received')
                ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
                ->orderBy('received_at')->orderBy('id')->lockForUpdate()->first();
            if ($event === null) {
                return false;
            }

            $job = DB::table('payment_outbox')->where('provider', $event->provider)
                ->where('provider_reference', $event->provider_reference)->lockForUpdate()->first();
            if ($job === null) {
                // Early or unmatched events are not lost and do not starve later events.
                DB::table('webhook_inbox')->where('id', $event->id)->update([
                    'next_attempt_at' => now()->addSeconds(30),
                ]);

                return true;
            }

            $payment = Payment::query()->whereKey($job->payment_id)->lockForUpdate()->firstOrFail();
            $next = PaymentStatus::from($event->outcome);
            $status = 'ignored';
            if ($payment->status === $next) {
                $status = 'ignored';
            } elseif ($payment->status->canTransitionTo($next)) {
                $this->payments->transition($payment->merchant, $payment->id, $payment->version, $next);
                DB::table('payment_outbox')->where('payment_id', $payment->id)->update([
                    'status' => $next === PaymentStatus::RequiresReview ? 'review' : 'done',
                    'updated_at' => now(),
                ]);
                $status = 'applied';
            } elseif ($next !== PaymentStatus::RequiresReview) {
                $status = 'conflict';
            }

            DB::table('webhook_inbox')->where('id', $event->id)->update([
                'status' => $status,
                'processed_at' => now(),
            ]);

            return true;
        }, 3);
    }
}
