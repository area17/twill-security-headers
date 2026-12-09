<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

class AssetFetcher
{
    public function __construct(protected UrlGuard $guard)
    {
    }

    public function fetch(SriAsset $asset): FetchedAsset
    {
        $url = $asset->upstream_url;
        $maxBytes = $this->resolveMaxBytes($asset);
        $tempPath = $this->makeTempPath($asset);

        try {
            [$host, $ip] = $this->guard->resolve($url);
        } catch (AssetFetchException $e) {
            $this->cleanup($tempPath);
            throw $e;
        }

        $pinned = str_contains($ip, ':') ? "[{$ip}]" : $ip;

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'proxy' => '',
                'curl' => [
                    CURLOPT_RESOLVE => ["{$host}:443:{$pinned}"],
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                ],
            ])
                ->timeout(Config::integer('twill-security-headers.sri.http_timeout', 15))
                ->retry(
                    Config::integer('twill-security-headers.sri.http_retries', 2),
                    Config::integer('twill-security-headers.sri.http_retry_delay_ms', 500),
                    throw: false,
                )
                ->withHeaders(['Accept' => '*/*'])
                ->sink($tempPath)
                ->get($url);
        } catch (\Throwable $e) {
            $this->cleanup($tempPath);
            throw new AssetFetchException("HTTP request failed for {$url}: {$e->getMessage()}", 0, $e);
        }

        $this->guardResponse($response, $tempPath, $url);
        $this->guardSize($response, $tempPath, $maxBytes, $url);

        $bytes = (int) (@filesize($tempPath) ?: 0);
        $hex = hash_file('sha384', $tempPath);

        if ($hex === false) {
            $this->cleanup($tempPath);
            throw new AssetFetchException("Failed to hash fetched body for {$url}");
        }

        return new FetchedAsset(
            tempPath: $tempPath,
            bytes: $bytes,
            contentType: $this->normalizeContentType($response->header('Content-Type')),
            sha384Hex: $hex,
        );
    }

    protected function guardResponse(Response $response, string $tempPath, string $url): void
    {
        if (!$response->successful()) {
            $this->cleanup($tempPath);
            throw new AssetFetchException("Upstream returned HTTP {$response->status()} for {$url}");
        }
    }

    protected function guardSize(Response $response, string $tempPath, int $maxBytes, string $url): void
    {
        $declared = (int) ($response->header('Content-Length') ?: 0);

        if ($declared > 0 && $declared > $maxBytes) {
            $this->cleanup($tempPath);
            throw new AssetFetchException("Upstream declared {$declared} bytes for {$url}, exceeds cap {$maxBytes}");
        }

        $actual = (int) (@filesize($tempPath) ?: 0);

        if ($actual > $maxBytes) {
            $this->cleanup($tempPath);
            throw new AssetFetchException("Fetched {$actual} bytes for {$url}, exceeds cap {$maxBytes}");
        }

        if ($actual === 0) {
            $this->cleanup($tempPath);
            throw new AssetFetchException("Empty body for {$url}");
        }
    }

    protected function resolveMaxBytes(SriAsset $asset): int
    {
        if (filled($asset->max_bytes) && $asset->max_bytes > 0) {
            return (int) $asset->max_bytes;
        }

        return Config::integer('twill-security-headers.sri.max_bytes', 4 * 1024 * 1024);
    }

    protected function makeTempPath(SriAsset $asset): string
    {
        $tmpDir = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR);
        $name = 'sri-' . $asset->alias . '-' . bin2hex(random_bytes(6));

        return $tmpDir . DIRECTORY_SEPARATOR . $name;
    }

    protected function cleanup(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }

    protected function normalizeContentType(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }

        $value = trim(explode(';', $raw)[0]);

        return $value === '' ? null : substr($value, 0, 120);
    }
}
