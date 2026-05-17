<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;
use Illuminate\Support\Facades\Log;

class TagRenderer
{
    /**
     * @param  array<string, bool|string|null>  $attributes
     */
    public static function script(string $alias, array $attributes = []): string
    {
        return self::render($alias, SriAsset::KIND_SCRIPT, $attributes);
    }

    /**
     * @param  array<string, bool|string|null>  $attributes
     */
    public static function style(string $alias, array $attributes = []): string
    {
        return self::render($alias, SriAsset::KIND_STYLE, $attributes);
    }

    /**
     * @param  array<string, bool|string|null>  $attributes
     */
    protected static function render(string $alias, string $expectedKind, array $attributes): string
    {
        $resolved = app(AssetResolver::class)->resolve($alias);

        if ($resolved === null) {
            return self::fallback("Unknown or unservable SRI alias: {$alias}");
        }

        if ($resolved->kind !== $expectedKind) {
            return self::fallback("SRI alias '{$alias}' has kind '{$resolved->kind}', expected '{$expectedKind}'");
        }

        $attributePairs = self::buildAttributes($resolved, $attributes);

        return $expectedKind === SriAsset::KIND_STYLE
            ? '<link ' . $attributePairs . '>'
            : '<script ' . $attributePairs . '></script>';
    }

    /**
     * @param  array<string, string|bool|null>  $extras
     */
    protected static function buildAttributes(ResolvedAsset $resolved, array $extras): string
    {
        $base =
            $resolved->kind === SriAsset::KIND_STYLE
                ? ['rel' => 'stylesheet', 'href' => $resolved->url]
                : ['src' => $resolved->url];

        // Global toggle (sri_enabled on the Security Headers singleton row): when off,
        // emit only the source URL — local mirroring still works, but the browser-side
        // integrity check is bypassed. Re-enabling is instant since the manifest stays warm.
        if (app(AssetResolver::class)->isSriEnabled()) {
            $base['integrity'] = $resolved->integrity;
            $base['crossorigin'] = 'anonymous';
        }

        $merged = array_merge($base, $extras);

        $parts = [];

        foreach ($merged as $name => $value) {
            if ($value === false || $value === null) {
                continue;
            }

            if ($value === true) {
                $parts[] = e((string) $name);

                continue;
            }

            $parts[] = e((string) $name) . '="' . e((string) $value) . '"';
        }

        return implode(' ', $parts);
    }

    protected static function fallback(string $reason): string
    {
        Log::warning('[twill-security-headers/sri] ' . $reason);

        if (config('app.debug')) {
            return '<!-- twill-security-headers/sri: ' . e($reason) . ' -->';
        }

        return '';
    }
}
