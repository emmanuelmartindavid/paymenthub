<?php

namespace App\Http\Controllers;

use App\Application\Payments\WebhookInbox;
use App\Application\Payments\WebhookVerifier;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use JsonException;

final class WebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, WebhookVerifier $verifier, WebhookInbox $inbox): JsonResponse
    {
        $body = $request->getContent();
        if (strlen($body) > 8192) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }

        if (! $verifier->valid($provider, (string) $request->header('X-PaymentHub-Timestamp'), (string) $request->header('X-PaymentHub-Signature'), $body)) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        if (! $request->isJson()) {
            return response()->json(['error' => 'unsupported_media_type'], 415);
        }

        try {
            $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($data) || count($data) !== 3
                || ! is_string($data['event_id'] ?? null)
                || ! is_string($data['provider_reference'] ?? null)
                || ! is_string($data['outcome'] ?? null)) {
                throw new InvalidArgumentException('Invalid event fields.');
            }

            $status = PaymentStatus::tryFrom($data['outcome']);
            if ($status === null) {
                throw new InvalidArgumentException('Invalid status.');
            }

            $event = new WebhookEvent($data['event_id'], $data['provider_reference'], $status);
            $receipt = $inbox->receive($provider, $event);

            return response()->json($receipt, $receipt['duplicate'] ? 200 : 202);
        } catch (InvalidArgumentException|JsonException) {
            return response()->json(['error' => 'invalid_event'], 422);
        } catch (PaymentConflict) {
            return response()->json(['error' => 'event_conflict'], 409);
        }
    }
}
