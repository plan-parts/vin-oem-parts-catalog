<?php

namespace PlanParts\VinOemCatalog\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use PlanParts\VinOemCatalog\Exceptions\ApiException;
use PlanParts\VinOemCatalog\Exceptions\SessionFailedException;
use PlanParts\VinOemCatalog\Exceptions\SessionNotFoundException;
use PlanParts\VinOemCatalog\OemCatalogClient as Api;

/**
 * Web catalog: VIN → modification → tree of nodes → diagram with parts.
 * A visitor sees only the catalog sessions opened from their own browser session.
 */
class OemCatalogController extends Controller
{
    private const SESSIONS_KEY = 'vin-oem-parts-catalog.sessions';

    public function __construct(private readonly Api $api) {}

    public function index(Request $request)
    {
        return view('vin-oem-parts-catalog::index', ['example' => Api::EXAMPLE_VIN]);
    }

    /** 1. VIN lookup → the session page. */
    public function start(Request $request): RedirectResponse
    {
        $vin = (string) $request->input('vin', '');
        try {
            $data = $this->api->startSession($vin);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['vin' => $e->getMessage()]);
        } catch (ApiException $e) {
            return back()->withInput()->withErrors(['vin' => $e->getMessage()]);
        }
        $sessions = (array) $request->session()->get(self::SESSIONS_KEY, []);
        $sessions[$data['session_id']] = $data['vin'] ?? strtoupper($vin);
        $request->session()->put(self::SESSIONS_KEY, $sessions);

        return redirect()->route('vin-oem-parts-catalog.session', $data['session_id']);
    }

    /** 2–3. Waits for the modifications, lists them; with the tree at hand goes to it. */
    public function session(Request $request, string $sid)
    {
        return $this->guard($request, $sid, function () use ($sid) {
            $state = $this->api->session($sid, (int) config('vin-oem-parts-catalog.page_wait', 8));
            $s     = $state['state'] ?? null;
            if ($s === Api::STATE_ERROR) {
                throw SessionFailedException::fromState($state);
            }
            if (in_array($s, [Api::STATE_FETCHING_MODS, Api::STATE_FETCHING_TREE], true)) {
                return $this->waiting($state, $s === Api::STATE_FETCHING_MODS ? 'Looking up the VIN…' : 'Opening the modification…');
            }
            if (in_array($s, Api::TREE_STATES, true) && ! request()->boolean('pick')) {
                return redirect()->route('vin-oem-parts-catalog.tree', $sid);
            }

            return view('vin-oem-parts-catalog::modifications', ['sid' => $sid, 'state' => $state]);
        });
    }

    /** 3. Open a modification. */
    public function modification(Request $request, string $sid): RedirectResponse
    {
        return $this->guard($request, $sid, function () use ($request, $sid) {
            $this->api->chooseModification($sid, (int) $request->input('index', 0));

            return redirect()->route('vin-oem-parts-catalog.tree', $sid);
        });
    }

    /** 4. A level of the tree (?node= opens a branch). */
    public function tree(Request $request, string $sid)
    {
        return $this->guard($request, $sid, function () use ($request, $sid) {
            $nodeId = $request->query('node');
            $nodeId = is_string($nodeId) && preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $nodeId) ? $nodeId : null;
            $level  = $this->api->tree($sid, $nodeId);
            if (! in_array($level['state'] ?? null, Api::TREE_STATES, true)) {
                return redirect()->route('vin-oem-parts-catalog.session', $sid);
            }

            return view('vin-oem-parts-catalog::tree', ['sid' => $sid, 'level' => $level, 'vin' => $this->vinOf($request, $sid)]);
        });
    }

    /** 5–6. An end node: its diagram and parts once loaded, else the "load" button / progress. */
    public function node(Request $request, string $sid, string $node)
    {
        return $this->guard($request, $sid, function () use ($request, $sid, $node) {
            $level = $this->api->tree($sid, $node);
            $info  = $level['node'] ?? ['id' => $node];
            if (! empty($info['has_children'])) {
                return redirect()->route('vin-oem-parts-catalog.tree', [$sid, 'node' => $node]);
            }
            $view = ['sid' => $sid, 'node' => $info, 'path' => $level['path'] ?? [], 'vin' => $this->vinOf($request, $sid)];

            if (empty($info['loaded'])) {
                $failed = false;
                if ($request->boolean('loading')) {          // just asked to load: wait for it
                    $state = $this->api->session($sid, (int) config('vin-oem-parts-catalog.page_wait', 8));
                    if (($state['state'] ?? null) === Api::STATE_LOADING_NODES) {
                        return $this->waiting($state, 'Loading the diagram…');
                    }
                    if (! empty($state['loaded_nodes'][$node]['groups_count'])) {
                        return redirect()->route('vin-oem-parts-catalog.node', [$sid, $node]);
                    }
                    $failed = true;                         // load over, nothing delivered (not charged)
                }

                return view('vin-oem-parts-catalog::node', $view + ['results' => null, 'failed' => $failed]);
            }

            $results = $this->api->results($sid, [$node]);

            return view('vin-oem-parts-catalog::node', $view + ['results' => $results['nodes'][0] ?? null, 'failed' => false]);
        });
    }

    /** 5. Load the node (20 tokens when delivered; free when loaded before in this session). */
    public function load(Request $request, string $sid, string $node): RedirectResponse
    {
        return $this->guard($request, $sid, function () use ($sid, $node) {
            $this->api->loadNodes($sid, [$node]);

            return redirect()->route('vin-oem-parts-catalog.node', [$sid, $node, 'loading' => 1]);
        });
    }

    // ── internals ────────────────────────────────────────────────────────

    private function guard(Request $request, string $sid, \Closure $page)
    {
        if (! array_key_exists($sid, (array) $request->session()->get(self::SESSIONS_KEY, []))) {
            abort(404);
        }
        try {
            return $page();
        } catch (SessionNotFoundException) {
            $vin = $this->vinOf($request, $sid);
            $sessions = (array) $request->session()->get(self::SESSIONS_KEY, []);
            unset($sessions[$sid]);
            $request->session()->put(self::SESSIONS_KEY, $sessions);

            return redirect()->route('vin-oem-parts-catalog.index')->withInput(['vin' => $vin])
                ->withErrors(['vin' => 'The catalog session has expired. Look the VIN up again.']);
        } catch (ApiException $e) {
            return response()->view('vin-oem-parts-catalog::error', ['error' => $e, 'sid' => $sid], $e instanceof SessionFailedException ? 200 : 502);
        }
    }

    private function waiting(array $state, string $message)
    {
        return response()->view('vin-oem-parts-catalog::waiting', ['state' => $state, 'message' => $message]);
    }

    private function vinOf(Request $request, string $sid): ?string
    {
        return ((array) $request->session()->get(self::SESSIONS_KEY, []))[$sid] ?? null;
    }
}
