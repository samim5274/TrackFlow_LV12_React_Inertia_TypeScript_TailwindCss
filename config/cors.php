<?php

// Only the two public SDK endpoints are callable from other origins. The domain
// allowlist is enforced in the application, per website. Cookies are never sent.
return [
    'paths' => ['api/v1/collect', 'api/v1/sites/*/config'],
    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type'],
    'exposed_headers' => [],
    'max_age' => 86400,
    'supports_credentials' => false,
];
