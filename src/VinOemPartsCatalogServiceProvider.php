<?php

namespace PlanParts\VinOemCatalog;

use Illuminate\Support\ServiceProvider;

class VinOemPartsCatalogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/vin-oem-parts-catalog.php', 'vin-oem-parts-catalog');

        $this->app->singleton(OemCatalogClient::class, fn () => new OemCatalogClient(
            token:   (string) config('vin-oem-parts-catalog.token'),
            baseUrl: (string) config('vin-oem-parts-catalog.base_url'),
            timeout: (int) config('vin-oem-parts-catalog.timeout'),
            lang:    (string) config('vin-oem-parts-catalog.lang'),
        ));
        $this->app->alias(OemCatalogClient::class, 'vin-oem-parts-catalog');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'vin-oem-parts-catalog');
        if (config('vin-oem-parts-catalog.routes', true)) {
            $this->loadRoutesFrom(__DIR__ . '/routes.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/vin-oem-parts-catalog.php' => config_path('vin-oem-parts-catalog.php'),
            ], 'vin-oem-parts-catalog-config');
            $this->publishes([
                __DIR__ . '/../resources/views/' => resource_path('views/vendor/vin-oem-parts-catalog'),
            ], 'vin-oem-parts-catalog-views');
        }
    }
}
