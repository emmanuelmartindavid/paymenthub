<?php

namespace Tests\Feature;

use App\Application\Payments\PaymentService;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\PaymentStatus;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private function command(string $merchant = 'demo', int $amount = 100): CreatePayment
    {
        return new CreatePayment($merchant, 'request-1', new Money($amount, 'ARS'), 'order-1');
    }

    public function test_identical_replays_return_one_payment_and_one_creation_audit(): void
    {
        $service = app(PaymentService::class);
        $first = $service->create($this->command());
        $second = $service->create($this->command());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(PaymentStatus::Pending, $second->status);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_transitions', 1);
    }

    public function test_changed_payload_conflicts_without_overwriting(): void
    {
        $service = app(PaymentService::class);
        $payment = $service->create($this->command());
        try {
            $service->create($this->command(amount: 101));
            $this->fail('Expected conflict');
        } catch (PaymentConflict) {
            $this->assertSame(100, $payment->fresh()->amount_minor);
            $this->assertDatabaseCount('payment_transitions', 1);
        }
    }

    public function test_idempotency_is_merchant_scoped(): void
    {
        $service = app(PaymentService::class);
        $this->assertNotSame($service->create($this->command())->id, $service->create($this->command('other'))->id);
    }

    public function test_valid_transitions_produce_versioned_audit_and_stale_commands_fail(): void
    {
        $service = app(PaymentService::class);
        $payment = $service->create($this->command());
        $processing = $service->transition('demo', $payment->id, 0, PaymentStatus::Processing);
        $this->assertSame(1, $processing->version);
        $succeeded = $service->transition('demo', $payment->id, 1, PaymentStatus::Succeeded);
        $this->assertSame(2, $succeeded->version);
        try {
            $service->transition('demo', $payment->id, 1, PaymentStatus::Failed);
            $this->fail('Expected stale version conflict');
        } catch (PaymentConflict) {
            $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
            $this->assertDatabaseCount('payment_transitions', 3);
        }
    }

    public function test_cross_merchant_transition_is_not_found(): void
    {
        $service = app(PaymentService::class);
        $payment = $service->create($this->command());

        $this->expectException(ModelNotFoundException::class);
        $service->transition('other', $payment->id, 0, PaymentStatus::Processing);
    }
}
