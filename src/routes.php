<?php

use Illuminate\Support\Facades\Route;
use PlanParts\VinOemCatalog\Http\Controllers\OemCatalogController;

Route::group([
    'prefix'     => config('vin-oem-parts-catalog.route_prefix', 'oem-catalog'),
    'middleware' => config('vin-oem-parts-catalog.middleware', ['web']),
    'as'         => 'vin-oem-parts-catalog.',
], function () {
    $sid = '[0-9a-fA-F-]{36}';
    Route::get('/', [OemCatalogController::class, 'index'])->name('index');
    Route::post('/vin', [OemCatalogController::class, 'start'])->name('start');
    Route::get('/s/{sid}', [OemCatalogController::class, 'session'])->where('sid', $sid)->name('session');
    Route::post('/s/{sid}/modification', [OemCatalogController::class, 'modification'])->where('sid', $sid)->name('modification');
    Route::get('/s/{sid}/tree', [OemCatalogController::class, 'tree'])->where('sid', $sid)->name('tree');
    Route::get('/s/{sid}/node/{node}', [OemCatalogController::class, 'node'])->where(['sid' => $sid, 'node' => '[A-Za-z0-9_\-]{1,40}'])->name('node');
    Route::post('/s/{sid}/node/{node}', [OemCatalogController::class, 'load'])->where(['sid' => $sid, 'node' => '[A-Za-z0-9_\-]{1,40}'])->name('load');
});
