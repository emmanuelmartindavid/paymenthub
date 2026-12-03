<?php

namespace App\Application\Payments;

use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\ProviderOutcome;
use App\Domain\Payments\ProviderRequest;
use App\Domain\Payments\ProviderScenario;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;

final readonly class PaymentOutbox
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(private PaymentService $payments, private ProviderRegistry $providers) {}

    public function enqueue(CreatePayment $command, string $provider, ProviderScenario $scenario): Payment
    {
        $this->providers->resolve($provider);

        return $this->transaction(function () use ($command, $provider, $scenario) {
            $payment = $this->payments->create($command);
            $existing = DB::table('payment_outbox')->where('payment_id', $payment->id)->first();
            if ($existing !== null) {
                if ($existing->provider !== $provider || $existing->scenario !== $scenario->value) {
                    throw new PaymentConflict('Payment already assigned a different provider or scenario.');
                }

                return $payment;
            }
            $payment = $this->payments->transition($payment->merchant, $payment->id, $payment->version, PaymentStatus::Processing);
            DB::table('payment_outbox')->insert([
                'payment_id' => $payment->id,
                'provider' => $provider,
                'scenario' => $scenario->value,
                'status' => 'queued',
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $payment;
        });
    }

    public function runOne(): bool
    {
        $job = $this->transaction(function () {
            $job = DB::table('payment_outbox')->whereIn('status', ['queued', 'leased'])
                ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('payment_id')
                ->lock(DB::connection()->getDriverName() === 'mysql' ? 'for update skip locked' : true)->first();
            if ($job === null) {
                return null;
            }

            $token = (string) Str::uuid();
            $updated = DB::table('payment_outbox')->where('payment_id', $job->payment_id)
                ->where('attempts', $job->attempts)->whereIn('status', ['queued', 'leased'])
                ->where('available_at', '<=', now())->update([
                    'status' => 'leased',
                    'lease_token' => $token,
                    'attempts' => $job->attempts + 1,
                    'available_at' => now()->addSeconds(60),
                    'updated_at' => now(),
                ]);
            if ($updated !== 1) {
                return null;
            }

            return DB::table('payment_outbox')->where('payment_id', $job->payment_id)->first();
        });
        if ($job === null) {
            return false;
        }

        $outcome = null;
        // Only deterministic sandbox adapters may execute here. No database lock spans provider work.
        if ($job->attempts <= self::MAX_ATTEMPTS) {
            try {
                $payment = Payment::query()->findOrFail($job->payment_id);
                $outcome = $this->providers->resolve($job->provider)->submit(new ProviderRequest(
                    $payment->id,
                    new Money($payment->amount_minor, $payment->currency),
                    ProviderScenario::from($job->scenario),
                ));
                if (! preg_match('/\A'.preg_quote($job->provider, '/').'_[0-9a-f]{64}\z/', $outcome->providerReference)
                    || ! in_array($outcome->status, [PaymentStatus::Succeeded, PaymentStatus::Failed, PaymentStatus::RequiresReview], true)) {
                    throw new RuntimeException('Invalid provider outcome.');
                }
            } catch (RuntimeException) {
                $outcome = null;
            }
        }

        $this->finish($job->payment_id, $job->lease_token, $outcome);

        return true;
    }

    /** Retry only database contention at transaction boundaries, never provider calls. */
    private function transaction(callable $callback): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (PDOException $exception) {
                $cause = $exception->getPrevious();
                $info = $exception->errorInfo ?? ($cause instanceof PDOException ? $cause->errorInfo : null);
                $sqlState = (string) ($info[0] ?? $exception->getCode());
                $driverCode = (int) ($info[1] ?? 0);
                if ($attempt >= 5 || ($sqlState !== '40001' && ! in_array($driverCode, [1205, 1213], true))) {
                    throw $exception;
                }
                usleep(random_int(10000, 30000) * $attempt);
            }
        }
    }

    private function finish(string $id, string $token, ?ProviderOutcome $outcome): void
    {
        $this->transaction(function () use ($id, $token, $outcome) {
            $job = DB::table('payment_outbox')->where('payment_id', $id)->lockForUpdate()->first();
            if ($job === null || $job->status !== 'leased' || $job->lease_token !== $token) {
                return; // A recovered worker owns the lease; stale results are discarded.
            }
            if ($outcome === null && $job->attempts < self::MAX_ATTEMPTS) {
                DB::table('payment_outbox')->where('payment_id', $id)->update([
                    'status' => 'queued',
                    'lease_token' => null,
                    'available_at' => now()->addSeconds(5 * (2 ** ($job->attempts - 1))),
                    'updated_at' => now(),
                ]);

                return;
            }

            $payment = Payment::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $next = $outcome?->status ?? PaymentStatus::RequiresReview;
            $this->payments->transition($payment->merchant, $id, $payment->version, $next);
            DB::table('payment_outbox')->where('payment_id', $id)->update([
                'status' => $next === PaymentStatus::RequiresReview ? 'review' : 'done',
                'provider_reference' => $outcome?->providerReference,
                'lease_token' => null,
                'updated_at' => now(),
            ]);
        });
    }
}
