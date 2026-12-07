<?php

return [
    'enabled' => env('TWILL_SECURITY_HEADERS_ENABLED', true),

    'permissions' => [
        // On: only users allowed by the ability below can use the package's admin screens. Off: Twill's own access rules.
        'gated' => !in_array(env('TWILL_SECURITY_HEADERS_GATED', true), [false, '0', 'off', 'no'], true),

        // Gate ability checked on every action. Default rule: published superadmin. Define it in your app to override.
        'ability' => 'manage-twill-security-headers',
    ],

    'middleware' => [
        'inject' => env('TWILL_SECURITY_MIDDLEWARE_INJECTION_ENABLED', true),

        // Send the headers on the Twill admin pages too (X-Frame-Options, nosniff, HSTS, Referrer-Policy…).
        'enabled_inside_twill' => false,

        // Requests left alone (no headers, no nonce): route names or paths, `*` wildcards allowed.
        'except' => [],

        // Send the Content-Security-Policy on the admin as well. Off by default: Twill's admin runs inline scripts and
        // styles, so a policy written for the public site would break it. Only used when enabled_inside_twill is on.
        'csp_inside_twill' => false,

        // Policy sent on the Twill admin when csp_inside_twill is off (needs enabled_inside_twill on). No nonce, not
        // tied to the row's CSP switch. Empty string or null: no CSP on the admin.
        'admin_csp' => "frame-ancestors 'self'; object-src 'none'; base-uri 'self'",

        // On: a header the app already set on the response is left alone. Off: the package replaces it.
        'keep_existing' => filter_var(env('TWILL_SECURITY_HEADERS_KEEP_EXISTING', false), FILTER_VALIDATE_BOOL),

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
            'form' => [
                'title' => 'Content Security Policy',
                'description' =>
                    'Tells the browser which sources it may load scripts, styles, images and more from. It blocks most injected-script attacks. Try it in Report-Only first to see what would break, then switch to Block.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/CSP',
            ],
            'header' => 'Content-Security-Policy',
            'default' => [
                'block' =>
                    "default-src 'self'; img-src https://*; child-src 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'self';",
                'report-only' => "object-src 'none';",
            ],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CSP::class,
        ],

        'hsts' => [
            'available' => true,
            'type' => 'hsts',
            'form' => [
                'title' => 'Strict Transport Security',
                'description' =>
                    'Tells the browser to use only HTTPS for this site for the given time. includeSubDomains covers every subdomain. Add preload only when everything, the admin included, is HTTPS: it is hard to undo.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Strict-Transport-Security',
            ],
            'header' => 'Strict-Transport-Security',
            'default' => ['value' => 'max-age=31536000; includeSubDomains'],
            'environments' => ['production'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\HSTS::class,
        ],

        'permissions-policy' => [
            'available' => true,
            'type' => 'permissions-policy',
            'form' => [
                'title' => 'Permissions Policy',
                'description' =>
                    'Switches browser features (camera, microphone, location and others) off for the site and for anything embedded in it. feature=() means nobody may use it.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Permissions-Policy',
            ],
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
            'form' => [
                'title' => 'Referrer Policy',
                'description' =>
                    'Controls how much of the page address is sent to other sites when a visitor follows a link or the page loads something from elsewhere. strict-origin-when-cross-origin is a good default.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Referrer-Policy',
            ],
            'header' => 'Referrer-Policy',
            'default' => ['value' => 'strict-origin-when-cross-origin'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\ReferrerPolicy::class,
        ],

        'x-content-type-policy' => [
            'available' => true,
            'type' => 'x-content-type-policy',
            'form' => [
                'title' => 'X-Content-Type-Options',
                'description' =>
                    'nosniff stops the browser from guessing a file\'s type, so a file that is not a script can never be run as one.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Content-Type-Options',
            ],
            'header' => 'X-Content-Type-Options',
            'default' => ['value' => 'nosniff'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XContentType::class,
        ],

        'x-frame-policy' => [
            'available' => true,
            'type' => 'x-frame-policy',
            'form' => [
                'title' => 'X-Frame-Options',
                'description' =>
                    'Controls whether other sites may show this site inside a frame (clickjacking). SAMEORIGIN allows only the site itself. The CSP directive frame-ancestors does the same and wins in modern browsers.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Frame-Options',
            ],
            'header' => 'X-Frame-Options',
            'default' => ['value' => 'SAMEORIGIN'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XFrame::class,
        ],

        'cross-origin-opener-policy' => [
            'available' => true,
            'type' => 'cross-origin-opener-policy',
            'form' => [
                'title' => 'Cross-Origin-Opener-Policy',
                'description' =>
                    'Cuts the page off from windows opened by, or opening, other sites. same-origin is the safest. Use same-origin-allow-popups if you open a pop-up on another site (sign-in, payment) and need it to talk back.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Opener-Policy',
            ],
            'header' => 'Cross-Origin-Opener-Policy',
            'default' => ['value' => 'same-origin'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CrossOriginOpenerPolicy::class,
        ],

        'cross-origin-resource-policy' => [
            'available' => true,
            'type' => 'cross-origin-resource-policy',
            'form' => [
                'title' => 'Cross-Origin-Resource-Policy',
                'description' =>
                    'Says who may load this site\'s files (images, scripts, styles). same-site blocks other sites from embedding them. Off by default: it can break images that are shown on other sites.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Resource-Policy',
            ],
            'header' => 'Cross-Origin-Resource-Policy',
            'default' => ['value' => 'same-site'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CrossOriginResourcePolicy::class,
        ],

        'cross-origin-embedder-policy' => [
            'available' => true,
            'type' => 'cross-origin-embedder-policy',
            'form' => [
                'title' => 'Cross-Origin-Embedder-Policy',
                'description' =>
                    'Requires every file the page loads from other sites to agree to it. Only needed for features such as SharedArrayBuffer. Off by default because it breaks images and scripts from sites that do not send the matching header.',
                'docs' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cross-Origin-Embedder-Policy',
            ],
            'header' => 'Cross-Origin-Embedder-Policy',
            'default' => ['value' => 'require-corp'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\CrossOriginEmbedderPolicy::class,
        ],

        'x-permitted-cross-domain-policies' => [
            'available' => true,
            'type' => 'x-permitted-cross-domain-policies',
            'form' => [
                'title' => 'X-Permitted-Cross-Domain-Policies',
                'description' =>
                    'none stops Flash and PDF readers from reading this site\'s data through policy files. Old, harmless, and still on the OWASP list.',
                'docs' => 'https://owasp.org/www-project-secure-headers/#x-permitted-cross-domain-policies',
            ],
            'header' => 'X-Permitted-Cross-Domain-Policies',
            'default' => ['value' => 'none'],
            'service' => \A17\TwillSecurityHeaders\Services\Headers\XPermittedCrossDomainPolicies::class,
        ],
    ],

    'unwanted-headers' => ['X-Powered-By', 'server', 'Server'],

    'sri' => [
        'enabled' => env('TWILL_SRI_ENABLED', true),

        'disk' => env('TWILL_SRI_DISK', 'public'),

        'path_prefix' => 'sri',

        // When no SafetyChecker is registered, a changed upstream hash is parked as
        // pending_review for an admin. Set to true to promote such changes unchecked.
        'promote_without_checker' => filter_var(env('TWILL_SRI_PROMOTE_WITHOUT_CHECKER', false), FILTER_VALIDATE_BOOL),

        // Manifest is a write-through cache for AssetResolver — avoids one DB query per
        // unique alias per request. Path is relative to the configured disk.
        'manifest_path' => 'sri/manifest.json',

        // When true (default), the package wires the global `sri_enabled` toggle into
        // Laravel's `Vite::useIntegrityKey(...)` so the admin checkbox also controls
        // SRI on Vite-built assets (your bundle). Set to false if you want to manage
        // Vite integrity yourself in your AppServiceProvider.
        'auto_configure_vite' => !in_array(env('TWILL_SRI_AUTO_CONFIGURE_VITE', true), [false, '0', 'off', 'no'], true),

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
