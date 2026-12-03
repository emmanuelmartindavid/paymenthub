<?php

namespace App\Domain\Payments;

use InvalidArgumentException;

final readonly class WebhookEvent
{
    public function __construct(
        public string $eventId,
        public string $providerReference,
        public PaymentStatus $status,
    ) {
        if (! preg_match('/\A[a-z0-9_-]{1,100}\z/', $eventId)
            || ! preg_match('/\A(?:atlas|nova)_[0-9a-f]{64}\z/', $providerReference)
            || ! in_array($status, [PaymentStatus::Succeeded, PaymentStatus::Failed, PaymentStatus::RequiresReview], true)) {
            throw new InvalidArgumentException('Invalid webhook event.');
        }
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->providerReference,
            $this->status->value,
        ], JSON_THROW_ON_ERROR));
    }
}
