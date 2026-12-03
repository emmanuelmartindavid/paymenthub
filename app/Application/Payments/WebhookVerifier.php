<?php

namespace App\Application\Payments;

final class WebhookVerifier
{
    public function valid(string $provider, string $timestamp, string $signature, string $body): bool
    {
        if (! in_array($provider, ['atlas', 'nova'], true)
            || ! preg_match('/\A[0-9]{10}\z/', $timestamp)
            || ! preg_match('/\A[0-9a-f]{64}\z/', $signature)) {
            return false;
        }

        $secret = config('paymenthub.webhook_secrets.'.$provider);
        if (! is_string($secret) || strlen($secret) < 32
            || abs(now()->timestamp - (int) $timestamp) > config('paymenthub.webhook_tolerance_seconds')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature);
    }
}
