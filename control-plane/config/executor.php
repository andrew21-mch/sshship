<?php

return [
    'url' => rtrim(env('EXECUTOR_URL', 'http://127.0.0.1:9090'), '/'),
    // Used by the browser-based terminal. In production we typically proxy /ws/* through nginx,
    // so this should be the public origin: wss://your-domain.com
    'ws_url' => rtrim(env('EXECUTOR_WS_URL', 'ws://127.0.0.1:9090'), '/'),
    'shared_secret' => env('EXECUTOR_SHARED_SECRET'),
    /*
    | When false, Laravel never calls POST /exec (metrics, file browser, ad-hoc scripts).
    | Must match EXECUTOR_EXEC_ENABLED on the Go process; deploys use POST /deploy only.
    | Semantics match the executor: unset/empty = enabled; false/0/no/off/n = disabled.
    */
    'exec_enabled' => (function (): bool {
        $v = strtolower(trim((string) env('EXECUTOR_EXEC_ENABLED', '')));

        return $v === '' || ! in_array($v, ['0', 'false', 'no', 'off', 'n'], true);
    })(),
    'timeout_seconds' => (int) env('EXECUTOR_TIMEOUT', 3600),
    'upload_max_kb' => (int) env('UPLOAD_MAX_KB', 51200),

    /*
    | Optional mTLS (or TLS with custom CA) from Laravel → Go executor.
    | Set EXECUTOR_TLS_CERT + EXECUTOR_TLS_KEY on the executor; point EXECUTOR_URL to https://...
    | For mutual TLS, set EXECUTOR_TLS_CLIENT_CA on the executor and the client paths below.
    */
    'tls_client_cert_path' => env('EXECUTOR_TLS_CLIENT_CERT_PATH'),
    'tls_client_key_path' => env('EXECUTOR_TLS_CLIENT_KEY_PATH'),
    'tls_client_key_passphrase' => env('EXECUTOR_TLS_CLIENT_KEY_PASSPHRASE'),
    'tls_ca_path' => env('EXECUTOR_TLS_CA_PATH'),
    'tls_verify' => filter_var(env('EXECUTOR_TLS_VERIFY', true), FILTER_VALIDATE_BOOL),
];
