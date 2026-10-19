<?php

return [
    'enabled' => (bool) env('OPENCLAW_ENABLED', false),

    // Where sshship sends outbound events (sshship → OpenClaw).
    'base_url' => (string) env('OPENCLAW_BASE_URL', ''),

    // Used to sign sshship → OpenClaw requests (bearer token style for v1).
    'shared_secret' => (string) env('OPENCLAW_SHARED_SECRET', ''),

    'timeout_seconds' => (int) env('OPENCLAW_TIMEOUT_SECONDS', 10),
];

