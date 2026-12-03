<?php

namespace Tests\Feature;

use App\Application\Payments\InboxProcessor;
use App\Application\Payments\PaymentOutbox;
use App\Application\Payments\WebhookInbox;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\ProviderScenario;
use App\Domain\Payments\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DurableProcessingTest extends TestCase
{
    use RefreshDatabase;

    private function command(): CreatePayment
    {
        return new CreatePayment('demo', 'request-1', new Money(100, 'ARS'), 'order-1');
    }

    public function test_enqueue_replays_and_worker_does_not_duplicate_results(): void
    {
        $outbox = app(PaymentOutbox::class);
        $payment = $outbox->enqueue($this->command(), 'atlas', ProviderScenario::Approved);
        $this->assertSame($payment->id, $outbox->enqueue($this->command(), 'atlas', ProviderScenario::Approved)->id);
        $this->assertDatabaseCount('payment_outbox', 1);
        $this->assertTrue($outbox->runOne());
        $this->assertFalse($outbox->runOne());
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertDatabaseCount('payment_transitions', 3);
        $this->assertDatabaseHas('payment_outbox', ['status' => 'done', 'attempts' => 1]);
    }

    public function test_replay_with_different_provider_conflicts(): void
    {
        $outbox = app(PaymentOutbox::class);
        $outbox->enqueue($this->command(), 'atlas', ProviderScenario::Approved);

        $this->expectException(PaymentConflict::class);
        $outbox->enqueue($this->command(), 'nova', ProviderScenario::Approved);
    }

    public function test_expired_lease_is_recovered(): void
    {
        $outbox = app(PaymentOutbox::class);
        $payment = $outbox->enqueue($this->command(), 'nova', ProviderScenario::Declined);
        DB::table('payment_outbox')->update([
            'status' => 'leased', 'attempts' => 1, 'available_at' => now()->subSecond(),
        ]);
        $this->assertTrue($outbox->runOne());
        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertDatabaseHas('payment_outbox', ['attempts' => 2, 'status' => 'done']);
    }

    public function test_review_resolves_from_webhook_without_terminal_regression(): void
    {
        $outbox = app(PaymentOutbox::class);
        $payment = $outbox->enqueue($this->command(), 'atlas', ProviderScenario::Unknown);
        $outbox->runOne();
        $this->assertSame(PaymentStatus::RequiresReview, $payment->fresh()->status);
        $ref = DB::table('payment_outbox')->value('provider_reference');
        $inbox = app(WebhookInbox::class);
        $processor = app(InboxProcessor::class);
        $inbox->receive('atlas', new WebhookEvent('evt-1', $ref, PaymentStatus::Succeeded));
        $this->assertTrue($processor->runOne());
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $inbox->receive('atlas', new WebhookEvent('evt-2', $ref, PaymentStatus::Failed));
        $processor->runOne();
        $this->assertDatabaseHas('webhook_inbox', ['event_id' => 'evt-2', 'status' => 'conflict']);
        $inbox->receive('atlas', new WebhookEvent('evt-3', $ref, PaymentStatus::RequiresReview));
        $processor->runOne();
        $this->assertDatabaseHas('webhook_inbox', ['event_id' => 'evt-3', 'status' => 'ignored']);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertDatabaseCount('payment_transitions', 4);
    }

    public function test_exhausted_lease_escalates_without_provider_execution(): void
    {
        $outbox = app(PaymentOutbox::class);
        $payment = $outbox->enqueue($this->command(), 'atlas', ProviderScenario::Approved);
        DB::table('payment_outbox')->update([
            'status' => 'leased', 'attempts' => 3, 'available_at' => now()->subSecond(),
        ]);
        $this->assertTrue($outbox->runOne());
        $this->assertSame(PaymentStatus::RequiresReview, $payment->fresh()->status);
        $this->assertDatabaseHas('payment_outbox', ['status' => 'review', 'provider_reference' => null]);
    }

    public function test_unmatched_event_is_deferred_until_reference_exists(): void
    {
        $outbox = app(PaymentOutbox::class);
        $payment = $outbox->enqueue($this->command(), 'atlas', ProviderScenario::Unknown);
        $ref = 'atlas_'.hash('sha256', $payment->id);
        app(WebhookInbox::class)->receive('atlas', new WebhookEvent('evt-1', $ref, PaymentStatus::Succeeded));
        $processor = app(InboxProcessor::class);
        $this->assertTrue($processor->runOne());
        $this->assertFalse($processor->runOne());
        $outbox->runOne();
        $this->travel(31)->seconds();
        $this->assertTrue($processor->runOne());
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }
}
