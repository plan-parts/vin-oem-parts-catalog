<?php

namespace PlanParts\VinOemCatalog\Facades;

use Illuminate\Support\Facades\Facade;
use PlanParts\VinOemCatalog\OemCatalogClient;

/**
 * @method static array startSession(string $vin)
 * @method static array session(string $sessionId, int $wait = 0, ?string $lang = null)
 * @method static array chooseModification(string $sessionId, int $index, ?string $lang = null)
 * @method static array tree(string $sessionId, ?string $nodeId = null, ?string $lang = null)
 * @method static array loadNodes(string $sessionId, array $nodeIds)
 * @method static array results(string $sessionId, array $nodeIds = [], ?string $lang = null)
 * @method static array waitForState(string $sessionId, array|string $states, int $timeout = 120, ?string $lang = null)
 * @method static array openModification(string $sessionId, int $index, int $timeout = 120, ?string $lang = null)
 * @method static array loadAndWait(string $sessionId, array $nodeIds, int $timeout = 180, ?string $lang = null)
 * @method static int|null lastTokensUsed()
 * @method static string|null lastRequestId()
 *
 * @see \PlanParts\VinOemCatalog\OemCatalogClient
 */
class OemCatalog extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return OemCatalogClient::class;
    }
}
