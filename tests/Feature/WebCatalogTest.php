<?php

namespace PlanParts\VinOemCatalog\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PlanParts\VinOemCatalog\Tests\TestCase;

class WebCatalogTest extends TestCase
{
    private function opened(): static
    {
        return $this->withSession(['vin-oem-parts-catalog.sessions' => [self::SID => 'JTDKB20U883408205']]);
    }

    public function test_index_shows_the_vin_form_and_the_example(): void
    {
        $this->get('/oem-catalog')->assertOk()
            ->assertSee('Original parts by VIN')
            ->assertSee('JTDKB20U883408205');
    }

    public function test_vin_lookup_opens_the_session_page(): void
    {
        Http::fake(['*' => $this->reply('create', 202)]);

        $this->post('/oem-catalog/vin', ['vin' => 'JTDKB20U883408205'])
            ->assertRedirect('/oem-catalog/s/' . self::SID)
            ->assertSessionHas('vin-oem-parts-catalog.sessions', [self::SID => 'JTDKB20U883408205']);
    }

    public function test_a_bad_vin_goes_back_with_a_message(): void
    {
        Http::fake();
        $this->from('/oem-catalog')->post('/oem-catalog/vin', ['vin' => 'ABC'])
            ->assertRedirect('/oem-catalog')->assertSessionHasErrors('vin');
        Http::assertNothingSent();
    }

    public function test_out_of_tokens_is_shown_on_the_form(): void
    {
        Http::fake(['*' => $this->reply('bad_vin', 402)]);
        $this->from('/oem-catalog')->post('/oem-catalog/vin', ['vin' => 'JTDKB20U883408205'])
            ->assertRedirect('/oem-catalog')->assertSessionHasErrors(['vin' => 'Insufficient tokens. Balance: 0, required: 200']);
    }

    public function test_modifications_are_listed_by_display_name(): void
    {
        Http::fake(['*' => $this->reply('state')]);

        $this->opened()->get('/oem-catalog/s/' . self::SID)->assertOk()
            ->assertSee('Choose the modification')
            ->assertSee('PRIUS NHW20R-AHEEBQ · RIGHT-HAND DRIVE VEHICLES · AUSTRALIA')
            ->assertSee('(1NZFXE) 1500CC 16-VALVE DOHC EFI');
    }

    public function test_while_the_vin_is_looked_up_the_page_waits(): void
    {
        $s = $this->fixture('state');
        $s['data']['state'] = 'fetching_mods';
        Http::fake(['*' => Http::response($s)]);

        $this->opened()->get('/oem-catalog/s/' . self::SID)->assertOk()
            ->assertSee('Looking up the VIN')
            ->assertSee('http-equiv="refresh"', false);
    }

    public function test_choosing_a_modification_opens_its_tree(): void
    {
        Http::fake([
            '*/modification*' => $this->reply('modification', 202),
            '*/tree*'         => $this->reply('tree_top'),
        ]);

        $this->opened()->post('/oem-catalog/s/' . self::SID . '/modification', ['index' => 0])
            ->assertRedirect('/oem-catalog/s/' . self::SID . '/tree');
        Http::assertSent(fn (Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/modification') && $r->data() === ['index' => 0]);

        $this->opened()->get('/oem-catalog/s/' . self::SID . '/tree')->assertOk()
            ->assertSee('Interior trim')->assertSee('Final drive')
            ->assertSee('/oem-catalog/s/' . self::SID . '/tree?node=10441', false);
    }

    public function test_a_branch_lists_its_end_nodes_with_links_to_them(): void
    {
        Http::fake(['*' => $this->reply('tree_node')]);

        $this->opened()->get('/oem-catalog/s/' . self::SID . '/tree?node=10441')->assertOk()
            ->assertSee('Glove box')
            ->assertSee('/oem-catalog/s/' . self::SID . '/node/12796', false);
    }

    public function test_a_node_not_loaded_offers_to_load_it(): void
    {
        $level = $this->fixture('tree_node');
        $level['data']['node'] = $level['data']['nodes'][1] + [];
        $level['data']['path'][] = ['id' => '12796', 'name' => 'Glove box'];
        Http::fake(['*' => Http::response($level)]);

        $this->opened()->get('/oem-catalog/s/' . self::SID . '/node/12796')->assertOk()
            ->assertSee('Load diagram');
    }

    public function test_loading_a_node_then_showing_its_diagram_and_parts(): void
    {
        $level = $this->fixture('tree_node');
        $level['data']['node'] = ['loaded' => true] + $level['data']['nodes'][1];
        Http::fake([
            '*/nodes'    => $this->reply('nodes', 202, 20),
            '*/tree*'    => Http::response($level),
            '*/results*' => $this->reply('results'),
        ]);

        $this->opened()->post('/oem-catalog/s/' . self::SID . '/node/12796')
            ->assertRedirect('/oem-catalog/s/' . self::SID . '/node/12796?loading=1');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->data() === ['node_ids' => ['12796']]);

        $this->opened()->get('/oem-catalog/s/' . self::SID . '/node/12796')->assertOk()
            ->assertSee('INSTRUMENT PANEL &amp; GLOVE COMPARTMENT', false)
            ->assertSee('5505412010')->assertSee('Glove box retainer (subassembly)')
            ->assertSee('data-box="1167,718,1223,740"', false)
            ->assertSee('https://cdn.plan.parts/api/v1/oem/media/', false);
    }

    public function test_a_load_that_delivered_nothing_says_so(): void
    {
        $level = $this->fixture('tree_node');
        $level['data']['node'] = $level['data']['nodes'][1];
        Http::fake(['*/tree*' => Http::response($level), '*' => $this->reply('state')]);   // state: not loading, nothing loaded

        $this->opened()->get('/oem-catalog/s/' . self::SID . '/node/12796?loading=1')->assertOk()
            ->assertSee('could not be loaded')->assertSee('no tokens were charged');
    }

    public function test_someone_elses_session_is_not_shown(): void
    {
        Http::fake();
        $this->get('/oem-catalog/s/' . self::SID)->assertNotFound();
        $this->post('/oem-catalog/s/' . self::SID . '/node/12796')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_an_expired_session_goes_back_to_the_vin_form(): void
    {
        Http::fake(['*' => $this->reply('not_found', 404)]);

        $this->opened()->get('/oem-catalog/s/' . self::SID . '/tree')
            ->assertRedirect('/oem-catalog')
            ->assertSessionHasErrors('vin')
            ->assertSessionHas('vin-oem-parts-catalog.sessions', []);
    }

    public function test_vin_not_found_has_its_page(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => ['state' => 'error', 'error_code' => 'vin_not_found', 'error_message' => 'VIN not found in the catalog']])]);

        $this->opened()->get('/oem-catalog/s/' . self::SID)->assertOk()->assertSee('VIN not found in the catalog');
    }
}
