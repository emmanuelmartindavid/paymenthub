<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_boots(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_database_is_available_and_migrations_are_applied(): void
    {
        $this->assertSame(env('PAYMENTHUB_TEST_DB', config('database.default')), DB::connection()->getDriverName());
        $this->assertTrue(DB::table('migrations')->count() > 0);
    }

    public function test_redis_cache_round_trip_when_enabled(): void
    {
        if (! filter_var(env('PAYMENTHUB_TEST_REDIS', false), FILTER_VALIDATE_BOOL)) {
            $this->markTestSkipped('Redis integration requires an explicit test environment.');
        }

        $key = 'paymenthub:foundation:'.bin2hex(random_bytes(12));
        $cache = Cache::store('redis');

        try {
            $this->assertTrue($cache->put($key, 'ready', 30));
            $this->assertSame('ready', $cache->get($key));
        } finally {
            $cache->forget($key);
        }
    }
}
