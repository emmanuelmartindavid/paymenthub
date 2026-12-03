<?php

namespace App\Domain\Payments;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case RequiresReview = 'requires_review';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => $next === self::Processing,
            self::Processing => in_array($next, [self::Succeeded, self::Failed, self::RequiresReview], true),
            self::RequiresReview => in_array($next, [self::Succeeded, self::Failed], true),
            self::Succeeded, self::Failed => false,
        };
    }
}
