<?php

return [
    'enabled' => env('MONITORIO_ENABLED', env('CRONITOR_ENABLED', true)),
    'api_key' => env('MONITORIO_API_KEY', env('CRONITOR_API_KEY')),
    'api_version' => env('MONITORIO_API_VERSION', env('CRONITOR_API_VERSION')),
    'environment' => env('MONITORIO_ENVIRONMENT', env('CRONITOR_ENVIRONMENT')),
    'ingest_key' => env('MONITORIO_INGEST_KEY', env('CRONITOR_INGEST_KEY')),
    'ingest_url' => env('MONITORIO_INGEST_URL', env('CRONITOR_INGEST_URL')),
    'release' => env('MONITORIO_RELEASE', env('CRONITOR_RELEASE')),
    'capture_exceptions' => env('MONITORIO_CAPTURE_EXCEPTIONS', env('CRONITOR_CAPTURE_EXCEPTIONS', true)),

    // Queue and scheduler monitoring pings and monitor sync. Set true to opt in or false to opt out.
    'monitoring' => null,

    // Include PII fields (cookies, parsed request body, client IPs, user email) on captured error events.
    'send_default_pii' => env('MONITORIO_SEND_DEFAULT_PII', env('CRONITOR_SEND_DEFAULT_PII', false)),

    // Include reflected call arguments on stack frames when PHP records them. Only the name of a
    // parameter is checked for secrets: a value such as an e-mail address is sent as it is.
    'capture_frame_vars' => env('MONITORIO_CAPTURE_FRAME_VARS', env('CRONITOR_CAPTURE_FRAME_VARS', false)),

    // Maximum number of breadcrumbs retained per scope.
    'max_breadcrumbs' => (int) env('MONITORIO_MAX_BREADCRUMBS', env('CRONITOR_MAX_BREADCRUMBS', 100)),

    // Optional callable(array $event): ?array invoked before an error event is sent. Return null to drop.
    'before_send' => null,

    // Automatic breadcrumb collection toggles.
    'breadcrumbs' => [
        'sql' => true,
        'cache' => true,
        'logs' => true,
        'queue' => true,
        'commands' => true,
    ],

    // Applied to monitors created by `monitorio:sync`.
    'monitor_defaults' => [],

    // Ignore queue telemetry for matching raw names or resolved keys.
    'ignored_jobs' => [],

    // Ignore schedule sync + telemetry for matching task summaries or keys.
    'ignored_tasks' => [],
];
