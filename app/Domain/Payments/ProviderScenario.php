<?php

namespace App\Domain\Payments;

enum ProviderScenario: string
{
    case Approved = 'approved';
    case Declined = 'declined';
    case Unknown = 'unknown';
}
