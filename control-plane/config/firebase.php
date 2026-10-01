<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging (optional)
    |--------------------------------------------------------------------------
    |
    | Leave unset to disable push entirely — critical alerts still deliver via
    | email / Slack / Discord / PagerDuty / Opsgenie / webhook / SMS.
    |
    | Server send path needs project_id + a service account (file path or JSON).
    | Web client registration needs the public web config + VAPID key.
    |
    */

    'project_id' => env('FIREBASE_PROJECT_ID'),

    'credentials' => env('FIREBASE_CREDENTIALS'),

    'credentials_json' => env('FIREBASE_CREDENTIALS_JSON'),

    'web' => [
        'api_key' => env('FIREBASE_WEB_API_KEY'),
        'auth_domain' => env('FIREBASE_WEB_AUTH_DOMAIN'),
        'project_id' => env('FIREBASE_WEB_PROJECT_ID', env('FIREBASE_PROJECT_ID')),
        'messaging_sender_id' => env('FIREBASE_WEB_MESSAGING_SENDER_ID'),
        'app_id' => env('FIREBASE_WEB_APP_ID'),
        'vapid_key' => env('FIREBASE_WEB_VAPID_KEY'),
    ],

];
