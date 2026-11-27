<?php

return [

    /*
    | Your API key from https://plan.parts/portal (register at https://plan.parts/register).
    | The OEM catalog by VIN is in beta: ask support to open it for your account.
    */
    'token' => env('PLAN_PARTS_TOKEN', ''),

    'base_url' => env('PLAN_PARTS_BASE_URL', 'https://cdn.plan.parts/api'),

    // seconds per HTTP request (long-poll requests add their wait time on top)
    'timeout' => env('PLAN_PARTS_TIMEOUT', 30),

    // language of node and part names: en, ru, es, fr, pt
    'lang' => env('PLAN_PARTS_LANG', 'en'),

    /*
    | Web catalog at /{route_prefix}. Every VIN looked up costs 200 tokens and every node
    | loaded 20 tokens of YOUR balance: put it behind auth (e.g. ['web', 'auth']) or turn the
    | routes off and use the client only.
    */
    'routes'       => env('PLAN_PARTS_OEM_ROUTES', true),
    'route_prefix' => env('PLAN_PARTS_OEM_PREFIX', 'oem-catalog'),
    'middleware'   => ['web'],

    // seconds the web pages wait for the catalog per request before showing "loading…"
    'page_wait' => 8,

];
