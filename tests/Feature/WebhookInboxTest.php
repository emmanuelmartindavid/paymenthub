<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class WebhookInboxTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'synthetic-test-secret-not-for-production';

    protected function setUp(): void
    {
        parent::setUp();
        config(['paymenthub.webhook_secrets.atlas' => self::SECRET]);
    }

    private function body(string $outcome = 'succeeded', string $provider = 'atlas'): string
    {
        return json_encode([
            'event_id' => 'evt-1',
            'provider_reference' => $provider.'_'.str_repeat('a', 64),
            'outcome' => $outcome,
        ], JSON_THROW_ON_ERROR);
    }

    private function sendEvent(string $body, ?int $timestamp = null, ?string $signature = null): TestResponse
    {
        $timestamp ??= now()->timestamp;
        $signature ??= hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET);

        return $this->call('POST', '/api/webhooks/atlas', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PAYMENTHUB_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_PAYMENTHUB_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_valid_event_is_durably_accepted_and_duplicate_reuses_receipt(): void
    {
        $first = $this->sendEvent($this->body())->assertStatus(202)->assertJsonPath('duplicate', false);
        $this->sendEvent($this->body())->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('id', $first->json('id'));
        $this->assertDatabaseCount('webhook_inbox', 1);
        $this->assertDatabaseHas('webhook_inbox', ['status' => 'received', 'outcome' => 'succeeded']);
    }

    public function test_conflicting_replay_cannot_overwrite_event(): void
    {
        $this->sendEvent($this->body())->assertStatus(202);
        $this->sendEvent($this->body('failed'))->assertStatus(409);
        $this->assertDatabaseHas('webhook_inbox', ['outcome' => 'succeeded']);
        $this->assertDatabaseCount('webhook_inbox', 1);
    }

    public function test_bad_signature_and_expired_or_future_timestamp_are_rejected(): void
    {
        $this->sendEvent($this->body(), signature: str_repeat('0', 64))->assertUnauthorized();
        $this->sendEvent($this->body(), now()->timestamp - 301)->assertUnauthorized();
        $this->sendEvent($this->body(), now()->timestamp + 301)->assertUnauthorized();
        $this->assertDatabaseCount('webhook_inbox', 0);
    }

    public function test_unconfigured_secret_fails_closed(): void
    {
        config(['paymenthub.webhook_secrets.atlas' => null]);
        $this->sendEvent($this->body())->assertUnauthorized();
        $this->assertDatabaseCount('webhook_inbox', 0);
    }

    public function test_provider_mismatch_and_invalid_payloads_are_rejected(): void
    {
        $this->sendEvent($this->body(provider: 'nova'))->assertUnprocessable();
        $this->sendEvent($this->body('pending'))->assertUnprocessable();
        $this->sendEvent('{invalid')->assertUnprocessable();
        $this->sendEvent(str_repeat('a', 8193))->assertStatus(413);
        $this->assertDatabaseCount('webhook_inbox', 0);
    }

    public function test_signature_binds_exact_raw_bytes(): void
    {
        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$this->body(), self::SECRET);
        $this->sendEvent($this->body().' ', $timestamp, $signature)->assertUnauthorized();
        $this->assertDatabaseCount('webhook_inbox', 0);
    }
}
