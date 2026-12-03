<?php

namespace App\Http\Controllers;

use App\Application\Payments\PaymentOutbox;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\PaymentConflict;
use App\Domain\Payments\ProviderScenario;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use JsonException;

final class PaymentController extends Controller
{
    public function store(Request $request, PaymentOutbox $outbox): JsonResponse
    {
        if (! $request->isJson()) {
            return response()->json(['error' => 'unsupported_media_type'], 415);
        }
        if (strlen($request->getContent()) > 8192) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }
        try {
            $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json(['error' => 'invalid_json'], 422);
        }
        if (! is_array($data) || array_is_list($data)) {
            return response()->json(['error' => 'invalid_json_object'], 422);
        }
        if (array_diff(array_keys($data), ['amount_minor', 'currency', 'reference', 'provider', 'scenario'])) {
            return response()->json(['error' => 'unknown_fields'], 422);
        }
        $validated = Validator::make($data + ['idempotency_key' => $request->header('Idempotency-Key')], [
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'currency' => ['required', Rule::in(['ARS', 'USD', 'EUR'])],
            'reference' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,100}\z/'],
            'provider' => ['required', Rule::in(['atlas', 'nova'])],
            'scenario' => ['required', Rule::enum(ProviderScenario::class)],
            'idempotency_key' => ['required', 'string', 'regex:/\A[a-z0-9_-]{8,128}\z/'],
        ])->validate();
        if (! is_int($data['amount_minor'])) {
            return response()->json(['error' => 'amount_must_be_integer'], 422);
        }

        try {
            $payment = $outbox->enqueue(new CreatePayment(
                $request->attributes->get('merchant'),
                $validated['idempotency_key'],
                new Money($validated['amount_minor'], $validated['currency']),
                $validated['reference'],
            ), $validated['provider'], ProviderScenario::from($validated['scenario']));
        } catch (PaymentConflict) {
            return response()->json(['error' => 'idempotency_conflict'], 409);
        }

        return response()->json(['data' => $this->representation($payment)], 202);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $payment = Payment::query()->where('merchant', $request->attributes->get('merchant'))->whereKey($id)->first();
        if ($payment === null) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response()->json(['data' => $this->representation($payment)]);
    }

    /** @return array<string, mixed> */
    private function representation(Payment $payment): array
    {
        $job = DB::table('payment_outbox')->where('payment_id', $payment->id)->first();

        return [
            'id' => $payment->id,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'status' => $payment->status->value,
            'version' => $payment->version,
            'provider' => $job?->provider,
            'provider_reference' => $job?->provider_reference,
        ];
    }
}
