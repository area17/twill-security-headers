<?php

use A17\TwillSecurityHeaders\Services\Helpers;
use A17\TwillSecurityHeaders\Services\TwillSecurityHeaders;

if (!function_exists('security_headers')) {
    function security_headers(): TwillSecurityHeaders
    {
        return Helpers::instance();
    }
}

if (!function_exists('csp_nonce')) {
    function csp_nonce(): string
    {
        return Helpers::nonce();
    }
}

if (!function_exists('twill_csp_nonce')) {
    function twill_csp_nonce(): string
    {
        return Helpers::nonce();
    }
}

if (!function_exists('twill_sri_enabled')) {
    /**
     * Whether the global Subresource Integrity gate is on. Use this to control
     * `integrity` attributes outside the package's own `@sriScript` / `@sriStyle`
     * directives — e.g. `Vite::useIntegrityKey(twill_sri_enabled() ? 'integrity' : false)`.
     *
     * Backed by the manifest cache; calling this on every request is cheap.
     */
    function twill_sri_enabled(): bool
    {
        return Helpers::isSriEnabled();
    }
}
