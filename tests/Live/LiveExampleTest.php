<?php

namespace PlanParts\VinOemCatalog\Tests\Live;

use PlanParts\VinOemCatalog\OemCatalogClient;
use PlanParts\VinOemCatalog\Tests\TestCase;

/**
 * Against the real API with the free example VIN (no tokens are charged):
 *   PLAN_PARTS_TOKEN=your-key composer test-live
 */
class LiveExampleTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('vin-oem-parts-catalog.token', (string) getenv('PLAN_PARTS_TOKEN'));
        $app['config']->set('vin-oem-parts-catalog.base_url', getenv('PLAN_PARTS_BASE_URL') ?: 'https://cdn.plan.parts/api');
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (! getenv('PLAN_PARTS_TOKEN')) {
            $this->markTestSkipped('Set PLAN_PARTS_TOKEN to run against the real API.');
        }
    }

    public function test_the_example_vin_from_lookup_to_parts(): void
    {
        $api = $this->app->make(OemCatalogClient::class);

        $s = $api->startSession(OemCatalogClient::EXAMPLE_VIN);
        $this->assertSame(0, $api->lastTokensUsed());
        $sid = $s['session_id'];

        $state = $api->waitForState($sid, [OemCatalogClient::STATE_MODS_READY, ...OemCatalogClient::TREE_STATES]);
        $this->assertCount(5, $state['modifications']);
        $mod = collect($state['modifications'])->first(fn ($m) => str_contains($m['display_name'], 'NHW20L-AHEEBW'));
        $this->assertNotNull($mod);

        $top = $api->openModification($sid, $mod['index']);
        $trim = collect($top['nodes'])->firstWhere('name', 'Interior trim');
        $this->assertTrue($trim['has_children']);

        $level = $api->tree($sid, $trim['id']);
        $glove = collect($level['nodes'])->firstWhere('name', 'Glove box');
        $this->assertFalse($glove['has_children']);

        $res = $api->loadAndWait($sid, [$glove['id']]);
        $node = $res['nodes'][0];
        $this->assertSame(30, $node['parts_count']);
        $group = $node['groups'][0];
        $this->assertSame('5501', $group['code']);
        $this->assertSame('5505412010', $group['parts'][0]['article']);
        $this->assertNotEmpty($group['parts'][0]['areas']);

        $img = \Illuminate\Support\Facades\Http::get($group['image_url']);
        $this->assertSame(200, $img->status());
        $this->assertStringStartsWith('image/', (string) $img->header('Content-Type'));

        $this->assertSame('Двигатель', collect($api->tree($sid, null, 'ru')['nodes'])->firstWhere('id', '10102')['name'] ?? null);
    }
}
