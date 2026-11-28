<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Browser push notifications (Web Push / VAPID)
    |--------------------------------------------------------------------------
    |
    | Works out of the box: on first use sshship generates a VAPID key pair and
    | stores it (encrypted) in app_settings. Set these only to pin existing keys,
    | e.g. when moving between hosts. Keys are base64url (as printed by
    | `npx web-push generate-vapid-keys`).
    |
    */

    'enabled' => (bool) env('WEBPUSH_ENABLED', true),

    'public_key' => env('WEBPUSH_VAPID_PUBLIC_KEY'),

    'private_key' => env('WEBPUSH_VAPID_PRIVATE_KEY'),

    // Contact for push services (mailto: or https:). Defaults to MAIL_FROM_ADDRESS, then APP_URL.
    'subject' => env('WEBPUSH_SUBJECT'),

    // Seconds a push service keeps an undelivered alert (phone offline).
    'ttl' => (int) env('WEBPUSH_TTL', 6 * 3600),

];
