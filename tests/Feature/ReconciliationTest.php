<?php

namespace Tests\Feature;

use App\Application\Payments\PaymentOutbox;
use App\Application\Payments\ReconciliationService;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\ProviderScenario;
use App\Domain\Payments\SettlementLine;
use App\Domain\Payments\SettlementStatement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function payment(string $key, ProviderScenario $scenario = ProviderScenario::Approved, string $merchant = 'demo'): string
    {
        $outbox = app(PaymentOutbox::class);
        $payment = $outbox->enqueue(new CreatePayment($merchant, 'request-'.$key, new Money(100, 'ARS'), 'order-'.$key), 'atlas', $scenario);
        $outbox->runOne();

        return 'atlas_'.hash('sha256', $payment->id);
    }

    public function test_classifies_all_discrepancies_and_preserves_payment_state(): void
    {
        $matched = $this->payment('match');
        $amount = $this->payment('amount');
        $currency = $this->payment('currency');
        $failed = $this->payment('failed', ProviderScenario::Declined);
        $missing = $this->payment('missing');
        $foreign = $this->payment('foreign', merchant: 'other');
        $lines = [
            new SettlementLine($matched, new Money(100, 'ARS')),
            new SettlementLine($amount, new Money(101, 'ARS')),
            new SettlementLine($currency, new Money(100, 'USD')),
            new SettlementLine($failed, new Money(100, 'ARS')),
            new SettlementLine($foreign, new Money(100, 'ARS')),
        ];
        $service = app(ReconciliationService::class);
        $first = $service->reconcile(new SettlementStatement('demo', 'atlas', 'batch-1', $lines));
        $this->assertSame([
            'amount_mismatch' => 1,
            'currency_mismatch' => 1,
            'matched' => 1,
            'missing_external' => 1,
            'missing_internal' => 1,
            'status_mismatch' => 1,
        ], $first['counts']);
        $this->assertDatabaseHas('reconciliation_findings', ['provider_reference' => $missing, 'classification' => 'missing_external']);
        $this->assertDatabaseHas('reconciliation_findings', ['provider_reference' => $foreign, 'payment_id' => null]);
        $this->assertDatabaseCount('payment_transitions', 18);
        $second = $service->reconcile(new SettlementStatement('demo', 'atlas', 'batch-1', array_reverse($lines)));
        $this->assertSame($first['id'], $second['id']);
        $this->assertTrue($second['duplicate']);
        $this->assertDatabaseCount('reconciliation_runs', 1);
        $this->assertDatabaseCount('reconciliation_findings', 6);
    }

    public function test_batch_conflict_preserves_original_evidence(): void
    {
        $ref = $this->payment('first');
        $service = app(ReconciliationService::class);
        $service->reconcile(new SettlementStatement('demo', 'atlas', 'batch-1', [new SettlementLine($ref, new Money(100, 'ARS'))]));
        try {
            $service->reconcile(new SettlementStatement('demo', 'atlas', 'batch-1', [new SettlementLine($ref, new Money(101, 'ARS'))]));
            $this->fail('Expected conflict');
        } catch (PaymentConflict) {
            $this->assertDatabaseCount('reconciliation_runs', 1);
            $this->assertDatabaseHas('reconciliation_findings', ['classification' => 'matched', 'external_minor' => 100]);
        }
    }

    public function test_duplicate_statement_line_is_rejected(): void
    {
        $line = new SettlementLine('atlas_'.str_repeat('a', 64), new Money(100, 'ARS'));
        $this->expectException(InvalidArgumentException::class);

        new SettlementStatement('demo', 'atlas', 'batch-1', [$line, $line]);
    }

    public function test_empty_statement_only_flags_successful_payments_and_replay_is_historical(): void
    {
        $this->payment('first', ProviderScenario::Declined);
        $this->payment('second');
        $service = app(ReconciliationService::class);
        $statement = new SettlementStatement('demo', 'atlas', 'batch-1', []);
        $result = $service->reconcile($statement);
        $this->assertSame(['missing_external' => 1], $result['counts']);
        $this->payment('third');
        $this->assertSame($result['counts'], $service->reconcile($statement)['counts']);
        $this->assertSame(['missing_external' => 2], $service->reconcile(new SettlementStatement('demo', 'atlas', 'batch-2', []))['counts']);
        $this->assertSame(3, DB::table('reconciliation_findings')->count());
    }
}
