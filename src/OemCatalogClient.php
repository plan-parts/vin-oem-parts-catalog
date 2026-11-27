<?php

namespace PlanParts\VinOemCatalog;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PlanParts\VinOemCatalog\Exceptions\ApiException;
use PlanParts\VinOemCatalog\Exceptions\InsufficientTokensException;
use PlanParts\VinOemCatalog\Exceptions\SessionFailedException;
use PlanParts\VinOemCatalog\Exceptions\SessionNotFoundException;
use PlanParts\VinOemCatalog\Exceptions\UnauthenticatedException;

/**
 * Client of the plan.parts OEM catalog by VIN (/v1/oem/sessions).
 *
 *   1. startSession($vin)                 — VIN lookup, 200 tokens (the same VIN again while
 *                                           its session lives: same session, free)
 *   2. session($sid)                      — state, modifications, whole tree; free
 *   3. chooseModification($sid, $index)   — opens a modification; free
 *   4. tree($sid, $nodeId)                — children of a node; free
 *   5. loadNodes($sid, $nodeIds)          — end nodes (has_children = false), ≤ 20 per call;
 *                                           20 tokens per node delivered, a failed one is refunded
 *   6. results($sid, $nodeIds)            — diagrams and parts of loaded nodes; free
 *
 * Work runs in the background: calls answer at once, waitForState() polls the session
 * (long-poll, `wait` seconds per request) until it reaches the state you need.
 * Every method returns the `data` object of the answer as an array.
 */
class OemCatalogClient
{
    /** fetching_mods → mods_ready → fetching_tree → tree_ready → loading_nodes → ready, or error */
    public const STATE_FETCHING_MODS = 'fetching_mods';
    public const STATE_MODS_READY    = 'mods_ready';
    public const STATE_FETCHING_TREE = 'fetching_tree';
    public const STATE_TREE_READY    = 'tree_ready';
    public const STATE_LOADING_NODES = 'loading_nodes';
    public const STATE_READY         = 'ready';
    public const STATE_ERROR         = 'error';

    /** the tree is at hand in these states */
    public const TREE_STATES = [self::STATE_TREE_READY, self::STATE_LOADING_NODES, self::STATE_READY];

    public const MAX_NODES_PER_LOAD = 20;
    public const MAX_WAIT_S         = 20;

    /** example VIN: Toyota Prius, 5 modifications, every diagram loaded — all of it free */
    public const EXAMPLE_VIN = 'JTDKB20U883408205';

    private ?int $lastTokensUsed = null;
    private ?string $lastRequestId = null;

    public function __construct(
        private readonly string $token,
        private readonly string $baseUrl = 'https://cdn.plan.parts/api',
        private readonly int $timeout = 30,
        private readonly string $lang = 'en',
    ) {}

    // ── 1–6 ──────────────────────────────────────────────────────────────

    /** 1. VIN lookup. State fetching_mods (or mods_ready at once); `reused` = an open session of this VIN. */
    public function startSession(string $vin): array
    {
        $vin = strtoupper(preg_replace('/[\s\-]+/', '', $vin));
        if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            throw new InvalidArgumentException('A VIN has 17 characters: digits and Latin letters except I, O, Q.');
        }

        return $this->send('post', '/v1/oem/sessions', ['vin' => $vin]);
    }

    /** 2. Session state; $wait (1–20 s) waits for the next state change. */
    public function session(string $sessionId, int $wait = 0, ?string $lang = null): array
    {
        $query = ['lang' => $lang ?? $this->lang];
        if ($wait > 0) {
            $query['wait'] = min($wait, self::MAX_WAIT_S);
        }

        return $this->send('get', $this->path($sessionId), $query, $wait);
    }

    /**
     * 3. Open modification $index (modifications[].index). When its tree is at hand the
     * answer carries the top level (`nodes`), otherwise wait for tree_ready.
     */
    public function chooseModification(string $sessionId, int $index, ?string $lang = null): array
    {
        return $this->send('post', $this->path($sessionId, '/modification') . '?' . http_build_query(['lang' => $lang ?? $this->lang]), ['index' => $index]);
    }

    /** 4. Children of a node (top level without $nodeId): node, path, nodes[]. */
    public function tree(string $sessionId, ?string $nodeId = null, ?string $lang = null): array
    {
        return $this->send('get', $this->path($sessionId, '/tree'), array_filter([
            'node_id' => $nodeId,
            'lang'    => $lang ?? $this->lang,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** 5. Start loading end nodes (≤ 20). Nodes loaded before in this session are free. */
    public function loadNodes(string $sessionId, array $nodeIds): array
    {
        $nodeIds = array_values(array_unique(array_map('strval', $nodeIds)));
        if (! $nodeIds || count($nodeIds) > self::MAX_NODES_PER_LOAD) {
            throw new InvalidArgumentException('Load 1 to ' . self::MAX_NODES_PER_LOAD . ' nodes per call.');
        }

        return $this->send('post', $this->path($sessionId, '/nodes'), ['node_ids' => $nodeIds]);
    }

    /** 6. Loaded nodes → groups (diagram image_url) → parts (pos, article, name, note, qty, areas). */
    public function results(string $sessionId, array $nodeIds = [], ?string $lang = null): array
    {
        return $this->send('get', $this->path($sessionId, '/results'), array_filter([
            'node_ids' => implode(',', array_map('strval', $nodeIds)),
            'lang'     => $lang ?? $this->lang,
        ], fn ($v) => $v !== ''));
    }

    // ── helpers ──────────────────────────────────────────────────────────

    /**
     * Poll the session until its state is one of $states (long-poll, no busy loop).
     * @throws SessionFailedException when the session ends in `error`
     * @throws ApiException           on timeout (code TIMEOUT) — the work goes on, ask again later
     */
    public function waitForState(string $sessionId, array|string $states, int $timeout = 120, ?string $lang = null): array
    {
        $states   = (array) $states;
        $deadline = microtime(true) + $timeout;
        do {
            $left = (int) ceil($deadline - microtime(true));
            $data = $this->session($sessionId, max(1, min(self::MAX_WAIT_S, $left)), $lang);
            $state = $data['state'] ?? null;
            if (in_array($state, $states, true)) {
                return $data;
            }
            if ($state === self::STATE_ERROR) {
                throw SessionFailedException::fromState($data);
            }
        } while (microtime(true) < $deadline);

        throw new ApiException("The session did not reach '" . implode("', '", $states) . "' in {$timeout} s (state '{$state}'). The work goes on: ask again later.", 0, 'TIMEOUT');
    }

    /** Modification $index opened and its tree at hand; returns the top level of the tree. */
    public function openModification(string $sessionId, int $index, int $timeout = 120, ?string $lang = null): array
    {
        $this->chooseModification($sessionId, $index, $lang);
        $this->waitForState($sessionId, self::TREE_STATES, $timeout, $lang);

        return $this->tree($sessionId, null, $lang);
    }

    /** Load end nodes, wait until done, return their results (only the delivered ones are charged). */
    public function loadAndWait(string $sessionId, array $nodeIds, int $timeout = 180, ?string $lang = null): array
    {
        $this->loadNodes($sessionId, $nodeIds);
        $this->waitForState($sessionId, [self::STATE_READY, self::STATE_TREE_READY], $timeout, $lang);

        return $this->results($sessionId, $nodeIds, $lang);
    }

    /** Tokens charged by the last call (X-Tokens-Used). */
    public function lastTokensUsed(): ?int
    {
        return $this->lastTokensUsed;
    }

    /** X-Request-Id of the last call — quote it to support. */
    public function lastRequestId(): ?string
    {
        return $this->lastRequestId;
    }

    // ── transport ────────────────────────────────────────────────────────

    private function path(string $sessionId, string $tail = ''): string
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $sessionId)) {
            throw new InvalidArgumentException('Session ID must be a UUID (session_id from startSession()).');
        }

        return '/v1/oem/sessions/' . $sessionId . $tail;
    }

    private function send(string $method, string $path, array $data = [], int $wait = 0): array
    {
        if ($this->token === '') {
            throw new UnauthenticatedException('API token is not set: add PLAN_PARTS_TOKEN to .env (get one at https://plan.parts/register).', 401, 'UNAUTHENTICATED');
        }

        try {
            $response = Http::withToken($this->token)
                ->acceptJson()
                ->timeout($this->timeout + $wait)
                ->{$method}(rtrim($this->baseUrl, '/') . $path, $data);
        } catch (ConnectionException $e) {
            throw new ApiException('plan.parts API is not reachable: ' . $e->getMessage(), 0, 'CONNECTION_ERROR', $e);
        }

        $this->lastTokensUsed = $response->header('X-Tokens-Used') !== '' ? (int) $response->header('X-Tokens-Used') : null;
        $this->lastRequestId  = $response->header('X-Request-Id') ?: null;

        if ($response->failed() || $response->json('success') === false) {
            throw $this->error($response);
        }

        return (array) $response->json('data', []);
    }

    private function error(Response $response): ApiException
    {
        $code    = (string) ($response->json('error.code') ?? 'HTTP_' . $response->status());
        $message = (string) ($response->json('error.message') ?? $response->json('message') ?? ('HTTP ' . $response->status()));
        $class   = match (true) {
            $response->status() === 401                                   => UnauthenticatedException::class,
            $response->status() === 402 || $code === 'INSUFFICIENT_TOKENS' => InsufficientTokensException::class,
            $code === 'SESSION_NOT_FOUND'                                  => SessionNotFoundException::class,
            default                                                        => ApiException::class,
        };

        return new $class($message, $response->status(), $code, null, (array) $response->json('error.fields', []), $this->lastRequestId);
    }
}
