<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class Manifest
{
    public const VERSION = 2;

    /**
     * @return array{version: int, generated_at: string|null, settings: array{sri_enabled: bool}, assets: array<string, mixed>}
     */
    public function read(): array
    {
        $disk = $this->disk();
        $path = $this->path();

        if (!$disk->exists($path)) {
            return $this->emptyManifest();
        }

        try {
            $raw = $disk->get($path);
        } catch (Throwable $e) {
            Log::warning('[twill-security-headers/sri] Could not read manifest', ['message' => $e->getMessage()]);

            return $this->emptyManifest();
        }

        $decoded = json_decode(is_string($raw) ? $raw : '', true);

        if (!is_array($decoded) || !isset($decoded['assets']) || !is_array($decoded['assets'])) {
            return $this->emptyManifest();
        }

        $version = $decoded['version'] ?? self::VERSION;
        $generatedAt = $decoded['generated_at'] ?? null;
        $rawSettings = is_array($decoded['settings'] ?? null) ? $decoded['settings'] : [];

        $assets = [];

        foreach ($decoded['assets'] as $key => $value) {
            if (is_string($key)) {
                $assets[$key] = $value;
            }
        }

        return [
            'version' => is_int($version) ? $version : self::VERSION,
            'generated_at' => is_string($generatedAt) ? $generatedAt : null,
            'settings' => [
                // Default `true` when reading a v1 manifest (missing settings block) so
                // older installs don't silently disable SRI on first upgrade.
                'sri_enabled' => array_key_exists('sri_enabled', $rawSettings)
                    ? (bool) $rawSettings['sri_enabled']
                    : true,
            ],
            'assets' => $assets,
        ];
    }

    /**
     * @return array{kind: string, url: string, integrity: string}|null
     */
    public function entry(string $alias): ?array
    {
        $manifest = $this->read();
        $entry = $manifest['assets'][$alias] ?? null;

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

    public function isSriEnabled(): bool
    {
        return $this->read()['settings']['sri_enabled'];
    }

    public function rebuild(): int
    {
        $assets = [];

        SriAsset::query()
            ->where('published', true)
            ->where('status', SriAsset::STATUS_ACTIVE)
            ->whereNotNull('current_hash')
            ->whereNotNull('current_path')
            ->orderBy('alias')
            ->each(function (SriAsset $row) use (&$assets): void {
                $url = $row->currentPublicUrl();

                if (blank($url) || blank($row->kind)) {
                    return;
                }

                $assets[$row->alias] = [
                    'kind' => $row->kind,
                    'url' => $url,
                    'integrity' => $row->current_hash,
                ];
            });

        $payload = [
            'version' => self::VERSION,
            'generated_at' => now()->toIso8601String(),
            'settings' => [
                'sri_enabled' => $this->resolveSriEnabledFromDatabase(),
            ],
            'assets' => $assets,
        ];

        $this->write($payload);

        return count($assets);
    }

    public function delete(): void
    {
        $disk = $this->disk();
        $path = $this->path();

        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }

    /**
     * Read the global `sri_enabled` flag off the singleton TwillSecurityHeader row.
     * Defaults to `true` if anything goes wrong (column missing, repo binding broken,
     * etc.) — refusing to write SRI off without an explicit signal is the safer default.
     */
    protected function resolveSriEnabledFromDatabase(): bool
    {
        try {
            $row = app(TwillSecurityHeaderRepository::class)->theOnlyOne();

            $value = $row->getAttribute('sri_enabled');

            return $value === null ? true : (bool) $value;
        } catch (Throwable $e) {
            Log::warning('[twill-security-headers/sri] Could not resolve sri_enabled flag, defaulting to true', [
                'message' => $e->getMessage(),
            ]);

            return true;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function write(array $payload): void
    {
        $disk = $this->disk();
        $path = $this->path();
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));

        // Vendor package — use stdlib json_encode, not the host-app json_encoder() helper.
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $ok = $disk->put($tmp, $json);

        if ($ok === false) {
            Log::warning('[twill-security-headers/sri] Failed to write manifest temp file', ['path' => $tmp]);

            return;
        }

        if ($disk->exists($path)) {
            $disk->delete($path);
        }

        if (!$disk->move($tmp, $path)) {
            Log::warning('[twill-security-headers/sri] Failed to move manifest into place', [
                'from' => $tmp,
                'to' => $path,
            ]);

            if ($disk->exists($tmp)) {
                $disk->delete($tmp);
            }
        }
    }

    protected function disk(): Filesystem
    {
        return Storage::disk(Config::string('twill-security-headers.sri.disk', 'public'));
    }

    protected function path(): string
    {
        return ltrim(Config::string('twill-security-headers.sri.manifest_path', 'sri/manifest.json'), '/');
    }

    /**
     * @return array{version: int, generated_at: string|null, settings: array{sri_enabled: bool}, assets: array<string, mixed>}
     */
    protected function emptyManifest(): array
    {
        return [
            'version' => self::VERSION,
            'generated_at' => null,
            'settings' => [
                'sri_enabled' => true,
            ],
            'assets' => [],
        ];
    }
}
