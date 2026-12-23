<?php

return [
    // Base URL used in installation snippets. Defaults to the URL the dashboard is opened on.
    'public_url' => env('TRACKFLOW_PUBLIC_URL'),

    // IANA timezone used for day boundaries in analytics.
    'reporting_timezone' => env('TRACKFLOW_REPORTING_TIMEZONE', 'UTC'),

    'max_payload_kb' => (int) env('TRACKING_MAX_PAYLOAD_KB', 64),
    'max_batch' => (int) env('TRACKING_MAX_BATCH', 20),
    'max_event_age_days' => 7,

    'rate_limits' => [
        'browser_per_ip' => (int) env('TRACKING_RATE_BROWSER_PER_IP', 120),
        'browser_per_site' => (int) env('TRACKING_RATE_BROWSER_PER_SITE', 6000),
        'server_per_key' => (int) env('TRACKING_RATE_SERVER_PER_KEY', 1200),
    ],

    // Defaults; each website can override them.
    'retention_days' => (int) env('TRACKING_RETENTION_DAYS', 90),
    'pii_retention_days' => (int) env('TRACKING_PII_RETENTION_DAYS', 30),
    'log_retention_days' => (int) env('TRACKING_LOG_RETENTION_DAYS', 30),
    'audit_retention_days' => (int) env('TRACKING_AUDIT_RETENTION_DAYS', 365),

    // Never stored, in custom_data, context or query strings. A website can add its own.
    'blocked_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'TRACKING_BLOCKED_KEYS',
        'nid,patient,disease,diagnosis,doctor,prescription,medical_record,blood_group',
    ))))),

    // Key for finding one person's events. Defaults to one derived from APP_KEY.
    'identity_index_key' => env('TRACKFLOW_INDEX_KEY'),

    'queues' => [
        'process' => env('TRACKING_QUEUE_PROCESS', 'default'),
        'deliver' => env('TRACKING_QUEUE_DELIVER', 'default'),
    ],

    'delivery' => [
        'max_attempts' => (int) env('TRACKING_MAX_ATTEMPTS', 6),
        'backoff' => [30, 120, 600, 1800, 7200],
        'connect_timeout' => 5,
        'timeout' => 15,
    ],

    'circuit_breaker' => [
        'threshold' => (int) env('TRACKING_BREAKER_THRESHOLD', 10),
        'cooldown' => (int) env('TRACKING_BREAKER_COOLDOWN', 120),
    ],

    'health' => [
        // Enables GET /api/v1/health for uptime monitors.
        'token' => env('TRACKFLOW_HEALTH_TOKEN'),
        'backlog_minutes' => (int) env('TRACKFLOW_BACKLOG_MINUTES', 15),
    ],

    'backup' => [
        // Backups run every night once this is set. Keep it apart from the backups.
        'key' => env('TRACKFLOW_BACKUP_KEY'),
        'path' => env('TRACKFLOW_BACKUP_PATH'),
        // Null means the default database.
        'connection' => null,
        'days' => max(1, (int) env('TRACKFLOW_BACKUP_DAYS', 14)),
        'mysqldump' => env('TRACKFLOW_MYSQLDUMP', 'mysqldump'),
    ],

    'dashboard' => [
        // Set to public, lan or allowlist to override the saved mode (recovery from a lockout).
        'force_mode' => env('TRACKFLOW_DASHBOARD_MODE'),
        // Comma-separated proxy IPs or CIDRs allowed to set X-Forwarded-For.
        'trusted_proxies' => env('TRACKFLOW_TRUSTED_PROXIES'),
    ],

    'webhook' => [
        'allow_http' => (bool) env('TRACKFLOW_WEBHOOK_ALLOW_HTTP', false),
        'allowed_ports' => [80, 443, 8443],
        // Development only: hosts that skip the private-network check.
        'unsafe_allowed_hosts' => array_filter(explode(',', (string) env('TRACKFLOW_WEBHOOK_UNSAFE_HOSTS', ''))),
    ],

    'platforms' => [
        'meta' => [
            'base_url' => env('META_GRAPH_URL', 'https://graph.facebook.com'),
            'api_version' => env('META_GRAPH_VERSION', 'v27.0'),
        ],
        'google_ads' => [
            'base_url' => env('GOOGLE_DATA_MANAGER_URL', 'https://datamanager.googleapis.com'),
            'token_url' => env('GOOGLE_OAUTH_TOKEN_URL', 'https://oauth2.googleapis.com/token'),
            'api_version' => env('GOOGLE_DATA_MANAGER_VERSION', 'v1'),
        ],
        'tiktok' => [
            'base_url' => env('TIKTOK_API_URL', 'https://business-api.tiktok.com'),
            'api_version' => env('TIKTOK_API_VERSION', 'v1.3'),
        ],
        'snapchat' => [
            'base_url' => env('SNAPCHAT_API_URL', 'https://tr.snapchat.com'),
            'api_version' => env('SNAPCHAT_API_VERSION', 'v3'),
        ],
        'webhook' => ['base_url' => null, 'api_version' => null],
    ],

    // Canonical event names offered in the dashboard. Custom names are also accepted.
    'allowed_event_names' => [
        'PageView', 'ViewContent', 'Search', 'AddToCart', 'InitiateCheckout',
        'AddPaymentInfo', 'Purchase', 'Lead', 'CompleteRegistration', 'Contact',
        'Subscribe', 'SubmitApplication',
    ],

    'conversion_events' => [
        'Purchase', 'Lead', 'CompleteRegistration', 'Contact', 'Subscribe', 'SubmitApplication',
    ],

    'bot_pattern' => '/bot\b|crawl|spider|slurp|headless|lighthouse|pagespeed|facebookexternalhit|bingpreview|phantomjs|puppeteer|playwright|python-requests|curl\/|wget\//i',
];
