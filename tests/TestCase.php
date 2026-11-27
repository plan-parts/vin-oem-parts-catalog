<?php

namespace PlanParts\VinOemCatalog\Tests;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use PlanParts\VinOemCatalog\VinOemPartsCatalogServiceProvider;

abstract class TestCase extends Orchestra
{
    public const API = 'https://api.test/api';
    public const SID = '3f2a9c1e-5b7d-4e8a-9c0f-1a2b3c4d5e6f';

    protected function getPackageProviders($app): array
    {
        return [VinOemPartsCatalogServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['OemCatalog' => \PlanParts\VinOemCatalog\Facades\OemCatalog::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('vin-oem-parts-catalog.token', 'test-token');
        $app['config']->set('vin-oem-parts-catalog.base_url', self::API);
        $app['config']->set('vin-oem-parts-catalog.page_wait', 0);
    }

    /** A real answer of the API (tests/fixtures, captured from plan.parts). */
    protected function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__ . '/fixtures/' . $name . '.json'), true);
    }

    protected function reply(string $fixture, int $status = 200, int $tokens = 0)
    {
        return Http::response($this->fixture($fixture), $status, ['X-Tokens-Used' => (string) $tokens, 'X-Request-Id' => 'req-' . $fixture]);
    }
}
