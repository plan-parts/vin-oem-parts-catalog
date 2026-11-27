# VIN OEM Parts Catalog for Laravel

A Laravel package for the [plan.parts](https://plan.parts) **OEM parts catalog**: identify a vehicle by VIN, browse its assemblies and **exploded diagrams** with clickable hotspots, and find the **original (OEM) part numbers**.

The package has two parts:

- **An API client** (`OemCatalogClient`, also available as the `OemCatalog` facade). Use it to build your own catalog, or to look up OEM numbers in your own code.
- **A ready web catalog** at `/oem-catalog`, built from Blade views that you can publish and restyle.

> The OEM catalog by VIN is in **beta**. Ask support at [plan.parts](https://plan.parts) to open it for your account.

---

## How it works

```
/oem-catalog                        → enter a VIN (or try the example)
/oem-catalog/s/{session}            → choose the modification (when the VIN has several)
/oem-catalog/s/{session}/tree       → assemblies: Engine, Body, Brake system, …
/oem-catalog/s/{session}/tree?node= → a branch, down to the end assemblies
/oem-catalog/s/{session}/node/{id}  → load the assembly → diagram + OEM part numbers
```

The API works with **sessions**. A VIN lookup opens one, and the catalog does its work in the background: it reads the modifications, builds the tree of assemblies and loads diagrams. While it works, your calls return at once. You then wait for the state you need with `waitForState()`, which uses long-polling, so no single request hangs for long:

```
fetching_mods → mods_ready → fetching_tree → tree_ready → loading_nodes → ready
                                                                    (or error)
```

A session lives for 3 hours after the last request, and 24 hours at most.

---

## Requirements

| Laravel | PHP  |
|---------|------|
| 11.x    | 8.2+ |
| 12.x    | 8.2+ |
| 13.x    | 8.3+ |

You also need a plan.parts API key with access to the OEM catalog. [Register here](https://plan.parts/register).

---

## Installation

```bash
composer require plan-parts/vin-oem-parts-catalog
php artisan vendor:publish --tag=vin-oem-parts-catalog-config
```

Add your API key to `.env`:

```dotenv
PLAN_PARTS_TOKEN=your_api_key
```

Open `/oem-catalog` and click the example VIN. The catalog is ready.

> **Mind your balance.** Every VIN a visitor looks up and every assembly they load is paid for from **your** balance (see [Prices](#prices)). Put the web catalog behind authentication, or turn its routes off and use only the client:
>
> ```php
> // config/vin-oem-parts-catalog.php
> 'middleware' => ['web', 'auth'],
> // or: 'routes' => false,
> ```
>
> Each visitor can only open the catalog sessions they started in their own browser session, so a shared link does not spend your tokens.

---

## Configuration

```php
// config/vin-oem-parts-catalog.php
return [
    'token'        => env('PLAN_PARTS_TOKEN', ''),
    'base_url'     => env('PLAN_PARTS_BASE_URL', 'https://cdn.plan.parts/api'),
    'timeout'      => env('PLAN_PARTS_TIMEOUT', 30),
    'lang'         => env('PLAN_PARTS_LANG', 'en'),   // en, ru, es, fr, pt

    'routes'       => env('PLAN_PARTS_OEM_ROUTES', true),
    'route_prefix' => env('PLAN_PARTS_OEM_PREFIX', 'oem-catalog'),
    'middleware'   => ['web'],
    'page_wait'    => 8,  // seconds a page waits for the catalog before it shows "loading…"
];
```

Assembly and part names are machine-translated from the catalog into the language you set in `lang`.

---

## Prices

| Step | Method | Tokens |
|------|--------|--------|
| 1. VIN lookup | `startSession($vin)` | **200**. The same VIN again while its session lives is free. A VIN that is not found is refunded. |
| 2. Session state | `session($sid)` | free |
| 3. Choose modification | `chooseModification($sid, $index)` | free, including switching back and forth |
| 4. Tree of nodes | `tree($sid, $nodeId)` | free |
| 5. Load nodes | `loadNodes($sid, $nodeIds)` | **20 per node delivered**. A node that fails to load is refunded, and a node already loaded in the session is free. |
| 6. Results | `results($sid, $nodeIds)` | free |

The example VIN **`JTDKB20U883408205`** (Toyota Prius, 5 modifications, every diagram ready) is **free at every step**. Use it to develop and test.

---

## Programmatic usage

### The whole path in a few lines

```php
use PlanParts\VinOemCatalog\Facades\OemCatalog;
use PlanParts\VinOemCatalog\OemCatalogClient as Api;

// 1. VIN lookup (200 tokens; the example VIN is free)
$sid = OemCatalog::startSession('JTDKB20U883408205')['session_id'];

// 2. wait for the modifications
$state = OemCatalog::waitForState($sid, [Api::STATE_MODS_READY, ...Api::TREE_STATES]);
foreach ($state['modifications'] as $m) {
    echo $m['index'], ': ', $m['display_name'], PHP_EOL;
    // 0: PRIUS NHW20L-AHEEBW · LEFT-HAND DRIVE VEHICLES · EUROPE
    // 1: PRIUS NHW20R-AHEEBQ · RIGHT-HAND DRIVE VEHICLES · AUSTRALIA …
}

// 3. open a modification and get the top level of its tree
$top = OemCatalog::openModification($sid, 0);          // nodes: Interior trim, Final drive, Engine, …

// 4. walk down the tree (free)
$trim  = collect($top['nodes'])->firstWhere('name', 'Interior trim');
$level = OemCatalog::tree($sid, $trim['id']);          // Glove box, Floor mats, Seats, …
$glove = collect($level['nodes'])->firstWhere('name', 'Glove box');

// 5 + 6. load the end node and get its diagram and parts (20 tokens when delivered)
$result = OemCatalog::loadAndWait($sid, [$glove['id']]);

foreach ($result['nodes'][0]['groups'] as $group) {
    echo $group['code'], ' ', $group['name'], PHP_EOL;  // 5501 INSTRUMENT PANEL & GLOVE COMPARTMENT
    echo $group['image_url'], PHP_EOL;                  // diagram image (no key needed, use in <img>)
    foreach ($group['parts'] as $part) {
        // pos 55054 · 5505412010 · Glove box retainer (subassembly) · NHW20
        echo "{$part['pos']} · {$part['article']} · {$part['name']} · {$part['note']}", PHP_EOL;
        // $part['areas'] — hotspot boxes [x1, y1, x2, y2] in pixels of the full-size image
    }
}
```

### Step by step

Use these calls to drive the flow yourself, for example from a queue job:

```php
use PlanParts\VinOemCatalog\OemCatalogClient;

class LookupController
{
    public function __construct(private OemCatalogClient $catalog) {}

    public function show(string $sid, string $nodeId)
    {
        $level = $this->catalog->tree($sid, $nodeId);   // node, path (breadcrumbs), nodes[]
        // nodes[]: id, name, has_children, children_count, has_diagram, loaded

        if (! $level['node']['loaded']) {
            $this->catalog->loadNodes($sid, [$nodeId]); // returns at once; state loading_nodes
            // …come back later, or: $this->catalog->waitForState($sid, 'ready');
        }

        return $this->catalog->results($sid, [$nodeId]);
    }
}
```

Rules worth knowing:

- Only **end nodes** (`has_children = false`) can be loaded, and at most **20 per call**. To reach the end nodes of a branch, open it with `tree($sid, $branchId)`.
- `session($sid)` returns the **whole tree** at once, plus `loaded_nodes`. Use it if you would rather render the full tree yourself.
- `lastTokensUsed()` returns the tokens charged by the last call. `lastRequestId()` returns the ID to quote to support.
- Every method takes an optional `$lang` that overrides the configured language.

### Errors

```php
use PlanParts\VinOemCatalog\Exceptions\{ApiException, InsufficientTokensException,
    SessionFailedException, SessionNotFoundException, UnauthenticatedException};

try {
    $state = OemCatalog::waitForState($sid, 'mods_ready');
} catch (SessionFailedException $e) {        // the session ended in `error`
    if ($e->vinNotFound()) { /* the VIN is not in the catalog; the 200 tokens are refunded */ }
} catch (SessionNotFoundException $e) {      // expired (3 h idle / 24 h): start a new session
} catch (InsufficientTokensException $e) {   // top up at https://plan.parts/portal
} catch (UnauthenticatedException $e) {      // missing or invalid PLAN_PARTS_TOKEN
} catch (ApiException $e) {                  // anything else
    $e->errorCode();  // INVALID_PARAMETERS, UPSTREAM_ERROR, TIMEOUT, CONNECTION_ERROR, …
    $e->status();     // HTTP status
    $e->fields();     // field → messages for INVALID_PARAMETERS
    $e->requestId();  // quote it to support
}
```

A malformed VIN, an empty or oversized node list, or a session ID that is not a UUID throws `InvalidArgumentException` before any request is sent.

---

## Customizing the web catalog

```bash
php artisan vendor:publish --tag=vin-oem-parts-catalog-views
```

The views are published to `resources/views/vendor/vin-oem-parts-catalog/`. Every page extends `layouts/catalog.blade.php`, which you can replace with your own layout. The diagram page draws the hotspots from `parts[].areas` and highlights the table row when a hotspot is clicked, and the other way round.

---

## Testing

```bash
composer test                                  # client and pages against real API answers (fixtures)
PLAN_PARTS_TOKEN=your_key composer test-live   # the whole path against the API, example VIN: free
```

---

## Support

- Register and get your API key: [plan.parts/register](https://plan.parts/register)
- Try it in the browser: [API Playground → OEM Catalog (VIN)](https://plan.parts/portal/playground/oem_catalog_vin)
- Support tickets: [plan.parts](https://plan.parts)

---

## License

MIT
