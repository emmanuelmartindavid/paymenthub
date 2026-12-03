<?php

namespace Tests\Feature;

use App\Application\Payments\PaymentOutbox;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\ProviderScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OperationsApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'synthetic-api-token-for-tests-only-1234';

    protected function setUp(): void
    {
        parent::setUp();
        config(['paymenthub.api_token' => self::TOKEN, 'paymenthub.merchant' => 'demo']);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.self::TOKEN, 'Idempotency-Key' => 'request-1'];
    }

    private function payload(): array
    {
        return [
            'amount_minor' => 1234,
            'currency' => 'ARS',
            'reference' => 'order-demo',
            'provider' => 'atlas',
            'scenario' => 'approved',
        ];
    }

    public function test_api_fails_closed_without_configured_credentials(): void
    {
        $this->postJson('/api/v1/payments', $this->payload())->assertUnauthorized();
        config(['paymenthub.api_token' => null]);
        $this->postJson('/api/v1/payments', $this->payload(), $this->headers())->assertUnauthorized();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_submit_replay_processing_and_scoped_read(): void
    {
        $first = $this->postJson('/api/v1/payments', $this->payload(), $this->headers())
            ->assertAccepted()->assertJsonPath('data.status', 'processing');
        $id = $first->json('data.id');
        $this->postJson('/api/v1/payments', $this->payload(), $this->headers())
            ->assertAccepted()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('payments', 1);
        app(PaymentOutbox::class)->runOne();
        $this->getJson('/api/v1/payments/'.$id, $this->headers())
            ->assertOk()->assertJsonPath('data.status', 'succeeded')->assertJsonMissingPath('data.fingerprint');
        config(['paymenthub.merchant' => 'other']);
        $this->getJson('/api/v1/payments/'.$id, $this->headers())->assertNotFound();
    }

    public function test_conflicting_replay_and_invalid_fields_are_rejected(): void
    {
        $this->postJson('/api/v1/payments', $this->payload(), $this->headers())->assertAccepted();
        $this->postJson('/api/v1/payments', array_replace($this->payload(), ['amount_minor' => 999]), $this->headers())->assertConflict();
        $this->postJson('/api/v1/payments', $this->payload() + ['merchant' => 'other'], $this->headers())->assertUnprocessable();
        $this->postJson('/api/v1/payments', array_replace($this->payload(), ['amount_minor' => 12.5]), $this->headers())->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_dashboard_requires_login_and_is_scoped_to_merchant(): void
    {
        $outbox = app(PaymentOutbox::class);
        $outbox->enqueue(new CreatePayment('demo', 'request-1', new Money(100, 'ARS'), 'own-order'), 'atlas', ProviderScenario::Approved);
        $outbox->enqueue(new CreatePayment('other', 'request-2', new Money(100, 'ARS'), 'foreign-order'), 'nova', ProviderScenario::Approved);
        $this->get('/')->assertOk()->assertSee('Operations access')->assertDontSee('own-order');
        $this->post('/login', ['password' => 'incorrect'])->assertRedirect('/');
        $this->post('/login', ['password' => self::TOKEN])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Operations overview')->assertSee('own-order')->assertDontSee('foreign-order');
        $this->post('/logout')->assertRedirect('/');
        $this->get('/')->assertSee('Operations access')->assertDontSee('own-order');
    }

    public function test_sensitive_responses_are_not_cached_or_embedded(): void
    {
        $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $response = $this->postJson('/api/v1/payments', $this->payload(), $this->headers())->assertAccepted();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_malformed_json_is_rejected_without_payment_creation(): void
    {
        $this->call('POST', '/api/v1/payments', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN,
            'HTTP_IDEMPOTENCY_KEY' => 'request-1',
        ], '{invalid')->assertUnprocessable()->assertJsonPath('error', 'invalid_json');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_token_rotation_revokes_existing_dashboard_session(): void
    {
        $this->post('/login', ['password' => self::TOKEN])->assertRedirect('/');
        $this->get('/')->assertSee('Operations overview');
        config(['paymenthub.api_token' => str_repeat('n', 32)]);
        $this->get('/')->assertSee('Operations access')->assertDontSee('Operations overview');
    }
}
