<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated list of proxy IPs/CIDRs that are allowed to supply
    | X-Forwarded-* headers. Keep this empty unless the app is really behind
    | a reverse proxy / load balancer. Use "*" only if every request reaches
    | Laravel through a trusted proxy hop.
    |
    */
    'proxies' => env('TRUSTED_PROXIES'),

    /*
    |--------------------------------------------------------------------------
    | Trusted proxy headers
    |--------------------------------------------------------------------------
    */
    'headers' => env('TRUSTED_PROXY_HEADERS'),
];
