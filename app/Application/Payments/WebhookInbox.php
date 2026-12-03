<?php

namespace App\Application\Payments;

use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class WebhookInbox
{
    /** @return array{id: string, duplicate: bool} */
    public function receive(string $provider, WebhookEvent $event): array
    {
        if (! in_array($provider, ['atlas', 'nova'], true) || ! str_starts_with($event->providerReference, $provider.'_')) {
            throw new InvalidArgumentException('Provider reference mismatch.');
        }

        return DB::transaction(function () use ($provider, $event) {
            $id = (string) Str::uuid();
            DB::table('webhook_inbox')->upsert([[
                'id' => $id,
                'provider' => $provider,
                'event_id' => $event->eventId,
                'provider_reference' => $event->providerReference,
                'outcome' => $event->status->value,
                'fingerprint' => $event->fingerprint(),
                'status' => 'received',
                'received_at' => now(),
            ]], ['provider', 'event_id'], ['provider']);

            $record = DB::table('webhook_inbox')
                ->where('provider', $provider)
                ->where('event_id', $event->eventId)
                ->lockForUpdate()
                ->first();

            if (! hash_equals($record->fingerprint, $event->fingerprint())) {
                throw new PaymentConflict('Webhook event identity conflicts with existing event.');
            }

            return ['id' => $record->id, 'duplicate' => $record->id !== $id];
        }, 3);
    }
}
