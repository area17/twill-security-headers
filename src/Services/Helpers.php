<?php

namespace A17\TwillSecurityHeaders\Services;

use A17\TwillSecurityHeaders\Services\Sri\AssetResolver;
use A17\TwillSecurityHeaders\Services\TwillSecurityHeaders;
use A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders as TwillSecurityHeadersFacade;
use Illuminate\Support\Str;

class Helpers
{
    public static function load(): void
    {
        require __DIR__ . '/../Support/helpers.php';
    }

    public static function instance(): TwillSecurityHeaders
    {
        if (!app()->bound('security-headers')) {
            app()->singleton('security-headers', fn() => new TwillSecurityHeaders());
        }

        $instance = app('security-headers');

        if (!$instance instanceof TwillSecurityHeaders) {
            throw new \RuntimeException('security-headers binding did not resolve to TwillSecurityHeaders');
        }

        return $instance;
    }

    public static function nonce(): string
    {
        return TwillSecurityHeadersFacade::nonce();
    }

    public static function isSriEnabled(): bool
    {
        return app(AssetResolver::class)->isSriEnabled();
    }
}
