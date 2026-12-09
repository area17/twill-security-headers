<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;

class AssetResolver
{
    /** @var array<string, ResolvedAsset|null> */
    protected array $cache = [];

    /** @var array{version: int, generated_at: string|null, settings: array{sri_enabled: bool}, assets: array<string, mixed>}|null */
    protected ?array $manifest = null;

    public function __construct(protected Manifest $manifestStore)
    {
    }

    public function resolve(string $alias): ?ResolvedAsset
    {
        if (array_key_exists($alias, $this->cache)) {
            return $this->cache[$alias];
        }

        $entry = $this->manifestEntry($alias);

        if ($entry !== null) {
            return $this->cache[$alias] = new ResolvedAsset(
                alias: $alias,
                kind: $entry['kind'],
                url: $entry['url'],
                integrity: $entry['integrity'],
            );
        }

        return $this->cache[$alias] = $this->resolveFromDatabase($alias);
    }

    /**
     * Whether the global SRI gate is on. When false, `TagRenderer` keeps the local
     * mirror URL but omits `integrity` + `crossorigin` so the browser doesn't enforce
     * the hash. The manifest carries this flag so the render path stays DB-free.
     */
    public function isSriEnabled(): bool
    {
        return $this->loadManifest()['settings']['sri_enabled'];
    }

    public function forget(string $alias): void
    {
        unset($this->cache[$alias]);
    }

    public function flush(): void
    {
        $this->cache = [];
        $this->manifest = null;
    }

    /**
     * @return array{kind: string, url: string, integrity: string}|null
     */
    protected function manifestEntry(string $alias): ?array
    {
        $assets = $this->loadManifest()['assets'];
        $entry = $assets[$alias] ?? null;

        if (!is_array($entry)) {
            return null;
        }

        $kind = $entry['kind'] ?? null;
        $url = $entry['url'] ?? null;
        $integrity = $entry['integrity'] ?? null;

        if (!is_string($kind) || !is_string($url) || !is_string($integrity)) {
            return null;
        }

        if (blank($kind) || blank($url) || blank($integrity)) {
            return null;
        }

        return [
            'kind' => $kind,
            'url' => $url,
            'integrity' => $integrity,
        ];
    }

    /**
     * @return array{version: int, generated_at: string|null, settings: array{sri_enabled: bool}, assets: array<string, mixed>}
     */
    protected function loadManifest(): array
    {
        if ($this->manifest === null) {
            $this->manifest = $this->manifestStore->read();
        }

        return $this->manifest;
    }

    protected function resolveFromDatabase(string $alias): ?ResolvedAsset
    {
        $asset = SriAsset::query()
            ->where('alias', $alias)
            ->where('published', true)
            ->first();

        if ($asset === null || !$asset->isServable()) {
            // Manifest may be stale (missing or out of sync). Best-effort rebuild so the
            // next request finds the answer in the manifest instead of hitting the DB again.
            $this->backfillManifest();

            return null;
        }

        $url = $asset->currentPublicUrl();

        if (blank($url) || blank($asset->current_hash)) {
            $this->backfillManifest();

            return null;
        }

        $resolved = new ResolvedAsset(
            alias: $asset->alias,
            kind: $asset->kind,
            url: $url,
            integrity: $asset->current_hash,
        );

        $this->backfillManifest();

        return $resolved;
    }

    protected function backfillManifest(): void
    {
        try {
            $this->manifestStore->rebuild();
            $this->manifest = $this->manifestStore->read();
        } catch (\Throwable) {
            // Manifest backfill is opportunistic; never let it bring down a page render.
        }
    }
}
