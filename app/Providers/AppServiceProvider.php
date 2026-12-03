<?php

namespace App\Providers;

use App\Application\Payments\ProviderRegistry;
use App\Infrastructure\Payments\AtlasProvider;
use App\Infrastructure\Payments\NovaProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProviderRegistry::class, fn ($app) => new ProviderRegistry(
            $app->make(AtlasProvider::class),
            $app->make(NovaProvider::class),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
