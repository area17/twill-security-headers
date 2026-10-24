<?php

return [
    'enabled' => env('TWILL_SECURITY_HEADERS_ENABLED', true),

    'middleware' => [
        'inject' => env('TWILL_SECURITY_MIDDLEWARE_INJECTION_ENABLED', true),

        'enabled_inside_twill' => false,

        'groups' => [
            [
                'group' => 'web',
                'type' => 'prepend',
                'classes' => [\A17\TwillSecurityHeaders\Http\Middleware\All::class],
            ],

            [
                'group' => 'api',
                'type' => 'prepend',
                'classes' => [\A17\TwillSecurityHeaders\Http\Middleware\All::class],
            ],
        ],
    ],

    'headers' => [
        'csp' => [
            'available' => true,
            'type' => 'csp',
            'form' => ['title' => 'Content Security Policy'],
            'header' => 'Content-Security-Policy',
            'default' => [
                'block' => "default-src 'self'; img-src https://*; child-src 'none';",
                'report-only' => "object-src 'none';",
            ],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CSP::class,
        ],

        'hsts' => [
            'available' => true,
            'type' => 'hsts',
            'form' => ['title' => 'Strict Transport Security'],
            'header' => 'Strict-Transport-Security',
            'default' => ['value' => 'max-age=31536000; includeSubDomains'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\HSTS::class,
        ],

        'permissions-policy' => [
            'available' => true,
            'type' => 'permissions-policy',
            'form' => ['title' => 'Permissions Policy'],
            'header' => 'Permissions-Policy',
            'default' => [
                'value' =>
                    'autoplay=(self), camera=(), encrypted-media=(self), fullscreen=(), geolocation=(self), gyroscope=(self), magnetometer=(), microphone=(), midi=(), payment=(), sync-xhr=(self), usb=()',
            ],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\PermissionsPolicy::class,
        ],

        'referrer-policy' => [
            'available' => true,
            'type' => 'referrer-policy',
            'form' => ['title' => 'Referrer Policy'],
            'header' => 'Referrer-Policy',
            'default' => ['value' => 'no-referrer-when-downgrade'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\ReferrerPolicy::class,
        ],

        'x-content-type-policy' => [
            'available' => true,
            'type' => 'x-content-type-policy',
            'form' => ['title' => 'X-Content-Type-Options'],
            'header' => 'X-Content-Type-Options',
            'default' => ['value' => 'nosniff'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XContentType::class,
        ],

        'x-frame-policy' => [
            'available' => true,
            'type' => 'x-frame-policy',
            'form' => ['title' => 'X-Frame-Options'],
            'header' => 'X-Frame-Options',
            'default' => ['value' => 'SAMEORIGIN'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XFrame::class,
        ],

        'xss-protection-policy' => [
            'available' => true,
            'type' => 'xss-protection-policy',
            'form' => ['title' => 'X-XSS-Protection'],
            'header' => 'X-XSS-Protection',
            'default' => ['value' => '1; mode=block'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XSSProtection::class,
        ],

        'cross-origin-opener-policy' => [
            'available' => true,
            'type' => 'cross-origin-opener-policy',
            'form' => ['title' => 'Cross-Origin-Opener-Policy'],
            'header' => 'Cross-Origin-Opener-Policy',
            'default' => ['value' => 'same-origin'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CrossOriginOpenerPolicy::class,
        ],

        'cross-origin-resource-policy' => [
            'available' => true,
            'type' => 'cross-origin-resource-policy',
            'form' => ['title' => 'Cross-Origin-Resource-Policy'],
            'header' => 'Cross-Origin-Resource-Policy',
            'default' => ['value' => 'same-site'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CrossOriginResourcePolicy::class,
        ],

        'cross-origin-embedder-policy' => [
            'available' => true,
            'type' => 'cross-origin-embedder-policy',
            'form' => ['title' => 'Cross-Origin-Embedder-Policy'],
            'header' => 'Cross-Origin-Embedder-Policy',
            'default' => ['value' => 'require-corp'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CrossOriginEmbedderPolicy::class,
        ],

        'x-permitted-cross-domain-policies' => [
            'available' => true,
            'type' => 'x-permitted-cross-domain-policies',
            'form' => ['title' => 'X-Permitted-Cross-Domain-Policies'],
            'header' => 'X-Permitted-Cross-Domain-Policies',
            'default' => ['value' => 'none'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XPermittedCrossDomainPolicies::class,
        ],

        'expect-ct' => [
            'available' => true,
            'type' => 'expect-ct',
            'form' => ['title' => 'Expect CT'],
            'header' => 'Expect-CT',
            'default' => ['value' => 'enforce, max-age=30'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\ExpectCT::class,
        ],
    ],

    'unwanted-headers' => ['X-Powered-By', 'server', 'Server'],

    'sri' => [
        'enabled' => env('TWILL_SRI_ENABLED', true),

        'disk' => env('TWILL_SRI_DISK', 'public'),

        'path_prefix' => 'sri',

        // Manifest is a write-through cache for AssetResolver — avoids one DB query per
        // unique alias per request. Path is relative to the configured disk.
        'manifest_path' => 'sri/manifest.json',

        // When true (default), the package wires the global `sri_enabled` toggle into
        // Laravel's `Vite::useIntegrityKey(...)` so the admin checkbox also controls
        // SRI on Vite-built assets (your bundle). Set to false if you want to manage
        // Vite integrity yourself in your AppServiceProvider.
        'auto_configure_vite' => env('TWILL_SRI_AUTO_CONFIGURE_VITE', true),

        // Manifest key Laravel's Vite helper reads the integrity hash from. Matches
        // the default in vite-plugin-laravel; only change if your build customizes it.
        'vite_integrity_key' => 'integrity',

        'http_timeout' => 15,

        'http_retries' => 2,

        'http_retry_delay_ms' => 500,

        'max_bytes' => 4 * 1024 * 1024,

        // Phase 2+ keys (declared now so the asset row's overrides have a default to fall back to).
        'default_poll_interval_minutes' => 15,

        'batch_size' => 25,

        'error_threshold' => 3,

        'size_growth_pct' => 200,

        'allowed_hosts' => [],

        'notify_address' => env('TWILL_SRI_NOTIFY'),

        'mail_from' => env('TWILL_SRI_MAIL_FROM'),
    ],
];
