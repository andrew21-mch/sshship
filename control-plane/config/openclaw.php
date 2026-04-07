<?php

return [
    'enabled' => (bool) env('OPENCLAW_ENABLED', false),

    // Where StackPilot sends outbound events (StackPilot → OpenClaw).
    'base_url' => (string) env('OPENCLAW_BASE_URL', ''),

    // Used to sign StackPilot → OpenClaw requests (bearer token style for v1).
    'shared_secret' => (string) env('OPENCLAW_SHARED_SECRET', ''),

    'timeout_seconds' => (int) env('OPENCLAW_TIMEOUT_SECONDS', 10),
];

