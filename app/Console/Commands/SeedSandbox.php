<?php

namespace App\Console\Commands;

use App\Application\Payments\PaymentOutbox;
use App\Application\Payments\ReconciliationService;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\ProviderScenario;
use App\Domain\Payments\SettlementLine;
use App\Domain\Payments\SettlementStatement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SeedSandbox extends Command
{
    protected $signature = 'paymenthub:demo {--confirm : Explicitly create synthetic fixture data}';

    protected $description = 'Create a reproducible synthetic operations snapshot';

    public function handle(PaymentOutbox $outbox, ReconciliationService $reconciliation): int
    {
        if (! app()->environment(['local', 'testing']) || ! $this->option('confirm') || config('paymenthub.merchant') !== 'demo') {
            $this->error('Requires local/testing environment, demo merchant and --confirm.');

            return self::INVALID;
        }

        if (DB::table('payments')->where('merchant', 'demo')->exists()) {
            $this->error('Demo merchant must be empty. Use a fresh disposable database.');

            return self::FAILURE;
        }

        $lines = [];
        for ($i = 1; $i <= 16; $i++) {
            $provider = $i % 2 === 0 ? 'atlas' : 'nova';
            $scenario = match (true) {
                $i % 7 === 0 => ProviderScenario::Unknown,
                $i % 5 === 0 => ProviderScenario::Declined,
                default => ProviderScenario::Approved,
            };
            $amount = 1500 + $i * 625;
            $payment = $outbox->enqueue(
                new CreatePayment('demo', 'fixture-'.$i, new Money($amount, 'ARS'), sprintf('ORDER-%04d', $i)),
                $provider,
                $scenario,
            );
            if ($provider === 'atlas' && $scenario === ProviderScenario::Approved && $i !== 8) {
                $lines[] = new SettlementLine('atlas_'.hash('sha256', $payment->id), new Money($amount + ($i === 4 ? 100 : 0), 'ARS'));
            }
        }
        for ($i = 0; $i < 14; $i++) {
            if (! $outbox->runOne()) {
                break;
            }
        }

        // The worker orders by timestamps and UUIDs. Construct the snapshot
        // from completed Atlas references only so fixture classifications do not
        // depend on insertion timing or which two records remain queued.
        $completed = DB::table('payment_outbox')->where('provider', 'atlas')->where('status', 'done')->pluck('provider_reference')->all();
        $lines = array_values(array_filter($lines, fn (SettlementLine $line) => in_array($line->reference, $completed, true)));
        $lines[] = new SettlementLine('atlas_'.str_repeat('f', 64), new Money(9000, 'ARS'));
        $reconciliation->reconcile(new SettlementStatement('demo', 'atlas', 'demo-snapshot-001', $lines));
        $this->info('Created 16 synthetic payment records and one reconciliation snapshot.');

        return self::SUCCESS;
    }
}
