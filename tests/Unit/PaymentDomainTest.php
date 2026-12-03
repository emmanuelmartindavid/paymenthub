<?php

namespace Tests\Unit;

use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentStatus;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PaymentDomainTest extends TestCase
{
    public function test_money_rejects_nonpositive_amounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money(0, 'ARS');
    }

    public function test_money_rejects_unsupported_currency(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money(100, 'XXX');
    }

    public function test_command_rejects_invalid_keys(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CreatePayment('demo', 'short', new Money(100, 'ARS'), 'order-1');
    }

    public function test_fingerprint_is_deterministic_and_sensitive_to_money(): void
    {
        $first = new CreatePayment('demo', 'request-1', new Money(100, 'ARS'), 'order-1');
        $same = new CreatePayment('demo', 'request-1', new Money(100, 'ARS'), 'order-1');
        $different = new CreatePayment('demo', 'request-1', new Money(101, 'ARS'), 'order-1');

        $this->assertSame($first->fingerprint(), $same->fingerprint());
        $this->assertNotSame($first->fingerprint(), $different->fingerprint());
    }

    public function test_state_machine_enforces_terminal_states_and_uncertain_resolution(): void
    {
        $this->assertTrue(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Processing));
        $this->assertFalse(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Succeeded));
        $this->assertTrue(PaymentStatus::Processing->canTransitionTo(PaymentStatus::RequiresReview));
        $this->assertTrue(PaymentStatus::RequiresReview->canTransitionTo(PaymentStatus::Succeeded));
        foreach ([PaymentStatus::Succeeded, PaymentStatus::Failed] as $terminal) {
            foreach (PaymentStatus::cases() as $next) {
                $this->assertFalse($terminal->canTransitionTo($next));
            }
        }
    }
}
