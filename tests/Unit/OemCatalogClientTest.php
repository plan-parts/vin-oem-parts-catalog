<?php

namespace PlanParts\VinOemCatalog\Tests\Unit;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PlanParts\VinOemCatalog\Exceptions\ApiException;
use PlanParts\VinOemCatalog\Exceptions\InsufficientTokensException;
use PlanParts\VinOemCatalog\Exceptions\SessionFailedException;
use PlanParts\VinOemCatalog\Exceptions\SessionNotFoundException;
use PlanParts\VinOemCatalog\Exceptions\UnauthenticatedException;
use PlanParts\VinOemCatalog\Facades\OemCatalog;
use PlanParts\VinOemCatalog\OemCatalogClient;
use PlanParts\VinOemCatalog\Tests\TestCase;

class OemCatalogClientTest extends TestCase
{
    private function client(): OemCatalogClient
    {
        return $this->app->make(OemCatalogClient::class);
    }

    public function test_start_session_posts_the_normalised_vin_with_the_key(): void
    {
        Http::fake(['*' => $this->reply('create', 202, 200)]);

        $data = $this->client()->startSession(' jtdkb20u-883408205 ');

        $this->assertSame(self::SID, $data['session_id']);
        $this->assertSame('mods_ready', $data['state']);
        $this->assertSame(200, $this->client()->lastTokensUsed());
        $this->assertSame('req-create', $this->client()->lastRequestId());
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === self::API . '/v1/oem/sessions'
            && $r->data() === ['vin' => 'JTDKB20U883408205']
            && $r->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_a_malformed_vin_is_refused_before_any_request(): void
    {
        Http::fake();
        foreach (['ABC', 'JTDKB20U88340820O', 'JTDKB20U8834082051'] as $vin) {
            try {
                $this->client()->startSession($vin);
                $this->fail("$vin accepted");
            } catch (InvalidArgumentException) {
            }
        }
        Http::assertNothingSent();
    }

    public function test_every_step_hits_its_endpoint(): void
    {
        Http::fake([
            '*/modification*' => $this->reply('modification', 202),
            '*/tree*'         => $this->reply('tree_node'),
            '*/nodes'         => $this->reply('nodes', 202, 20),
            '*/results*'      => $this->reply('results'),
            '*'               => $this->reply('state'),
        ]);
        $c = $this->client();

        $this->assertCount(5, $c->session(self::SID)['modifications']);
        $this->assertSame('PRIUS NHW20L-AHEEBW · LEFT-HAND DRIVE VEHICLES · EUROPE', $c->session(self::SID)['modifications'][0]['display_name']);
        $this->assertSame('Interior trim', $c->chooseModification(self::SID, 0)['nodes'][0]['name']);
        $level = $c->tree(self::SID, '10441');
        $this->assertSame('Glove box', $level['nodes'][1]['name']);
        $this->assertFalse($level['nodes'][1]['has_children']);
        $this->assertSame(1, $c->loadNodes(self::SID, ['12796', 12796])['new_nodes']);
        $this->assertSame(20, $c->lastTokensUsed());
        $res = $c->results(self::SID, ['12796'], 'ru');
        $this->assertSame(30, $res['nodes'][0]['parts_count']);
        $this->assertSame('5505412010', $res['nodes'][0]['groups'][0]['parts'][0]['article']);

        $sent = collect(Http::recorded())->map(fn ($p) => $p[0]->method() . ' ' . $p[0]->url() . ' ' . json_encode($p[0]->method() === 'POST' ? $p[0]->data() : []));
        $this->assertSame([
            'GET ' . self::API . '/v1/oem/sessions/' . self::SID . '?lang=en []',
            'GET ' . self::API . '/v1/oem/sessions/' . self::SID . '?lang=en []',
            'POST ' . self::API . '/v1/oem/sessions/' . self::SID . '/modification?lang=en {"index":0}',
            'GET ' . self::API . '/v1/oem/sessions/' . self::SID . '/tree?node_id=10441&lang=en []',
            'POST ' . self::API . '/v1/oem/sessions/' . self::SID . '/nodes {"node_ids":["12796"]}',
            'GET ' . self::API . '/v1/oem/sessions/' . self::SID . '/results?node_ids=12796&lang=ru []',
        ], $sent->all());
    }

    public function test_load_nodes_takes_one_to_twenty(): void
    {
        Http::fake();
        foreach ([[], range(1, 21)] as $ids) {
            try {
                $this->client()->loadNodes(self::SID, $ids);
                $this->fail(count($ids) . ' nodes accepted');
            } catch (InvalidArgumentException) {
            }
        }
        Http::assertNothingSent();
    }

    public function test_api_errors_become_typed_exceptions(): void
    {
        $cases = [
            ['not_found', 404, SessionNotFoundException::class, 'SESSION_NOT_FOUND'],
            ['bad_vin', 402, InsufficientTokensException::class, 'INSUFFICIENT_TOKENS'],
            ['unauthorized', 401, UnauthenticatedException::class, 'UNAUTHENTICATED'],
            ['nodes_branch', 422, ApiException::class, 'INVALID_PARAMETERS'],
        ];
        foreach ($cases as [$fixture, $status, $class, $code]) {
            Http::fake(['*' => $this->reply($fixture, $status)]);
            try {
                $this->client()->session(self::SID);
                $this->fail("$fixture: no exception");
            } catch (ApiException $e) {
                $this->assertInstanceOf($class, $e, $fixture);
                $this->assertSame($code, $e->errorCode());
                $this->assertSame($status, $e->status());
                $this->assertSame('req-' . $fixture, $e->requestId());
                $this->assertSame($this->fixture($fixture)['error']['message'], $e->getMessage());
            }
            $this->app->forgetInstance(OemCatalogClient::class);
            Http::swap(new \Illuminate\Http\Client\Factory);
        }
    }

    public function test_no_token_is_said_plainly(): void
    {
        Http::fake();
        $this->expectException(UnauthenticatedException::class);
        (new OemCatalogClient(''))->session(self::SID);
    }

    public function test_connection_failure_is_an_api_exception(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 7'));
        try {
            $this->client()->session(self::SID);
            $this->fail('no exception');
        } catch (ApiException $e) {
            $this->assertSame('CONNECTION_ERROR', $e->errorCode());
        }
    }

    public function test_wait_for_state_long_polls_until_the_state_comes(): void
    {
        $fetching = $this->fixture('state');
        $fetching['data']['state'] = 'loading_nodes';
        Http::fakeSequence()->push($fetching)->push($fetching)->push($this->fixture('state_ready'));

        $data = $this->client()->waitForState(self::SID, 'ready', 60);

        $this->assertSame('ready', $data['state']);
        $this->assertSame(30, $data['loaded_nodes']['12796']['parts_count']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'wait=20'));
    }

    public function test_a_session_in_error_stops_the_wait(): void
    {
        $err = $this->fixture('state');
        $err['data'] = ['state' => 'error', 'error_code' => 'vin_not_found', 'error_message' => 'VIN not found in the catalog'];
        Http::fake(['*' => Http::response($err)]);

        try {
            $this->client()->waitForState(self::SID, 'mods_ready', 60);
            $this->fail('no exception');
        } catch (SessionFailedException $e) {
            $this->assertTrue($e->vinNotFound());
            $this->assertSame('VIN not found in the catalog', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_load_and_wait_returns_the_results(): void
    {
        Http::fake([
            '*/nodes'    => $this->reply('nodes', 202),
            '*/results*' => $this->reply('results'),
            '*'          => $this->reply('state_ready'),
        ]);

        $res = OemCatalog::loadAndWait(self::SID, ['12796']);

        $this->assertSame('INSTRUMENT PANEL & GLOVE COMPARTMENT', $res['nodes'][0]['groups'][0]['name']);
        $this->assertStringStartsWith('https://cdn.plan.parts/api/v1/oem/media/', $res['nodes'][0]['groups'][0]['image_url']);
    }

    public function test_session_id_must_be_a_uuid(): void
    {
        Http::fake();
        $this->expectException(InvalidArgumentException::class);
        $this->client()->tree('../../admin');
    }
}
