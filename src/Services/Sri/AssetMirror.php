<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AssetMirror
{
    public function __construct(
        protected AssetFetcher $fetcher,
        protected Manifest $manifest,
        protected SafetyChecker $safetyChecker,
    ) {
    }

    /**
     * Fetch the upstream and promote the result as the active mirror — unless the
     * host's registered safety checker flags the change as unsafe, in which case
     * the new content lands as a `pending_review` row instead of replacing the
     * currently-served file.
     */
    public function initialFetch(SriAsset $asset): FetchOutcome
    {
        try {
            $fetched = $this->fetcher->fetch($asset);
        } catch (Throwable $e) {
            $this->recordFailure($asset, $e->getMessage());

            return new FetchOutcome(
                asset: $asset->refresh(),
                hashChanged: false,
                promoted: false,
                safety: null,
                error: $e->getMessage(),
            );
        }

        $newIntegrity = $fetched->sriIntegrity();
        $hadBaseline = filled($asset->current_hash);
        $hashChanged = $hadBaseline && $asset->current_hash !== $newIntegrity;

        // Only invoke the safety checker when there's an existing baseline to
        // compare against AND the hash actually changed. First-time fetches and
        // unchanged content skip the check entirely (nothing to inspect).
        $safety = null;

        if ($hashChanged) {
            $oldContent = $this->readCurrent($asset);
            $newContent = $this->readTemp($fetched->tempPath);

            $safety = $this->safetyChecker->check($oldContent, $newContent, $asset);

            // No checker registered: hold for review unless the host opted in to
            // promoting unchecked changes.
            $heldUnchecked =
                !$safety->checkerRan && !Config::boolean('twill-security-headers.sri.promote_without_checker', false);

            if ($heldUnchecked || ($safety->checkerRan && !$safety->safe)) {
                $this->parkPending($asset, $fetched, $safety);
                $this->cleanupTemp($fetched->tempPath);

                return new FetchOutcome(
                    asset: $asset->refresh(),
                    hashChanged: true,
                    promoted: false,
                    safety: $safety,
                    error: null,
                );
            }
        }

        try {
            $storedPath = $this->store($asset, $fetched);
        } catch (Throwable $e) {
            $this->cleanupTemp($fetched->tempPath);
            $this->recordFailure($asset, 'Storage failed: ' . $e->getMessage());

            return new FetchOutcome(
                asset: $asset->refresh(),
                hashChanged: $hashChanged,
                promoted: false,
                safety: $safety,
                error: $e->getMessage(),
            );
        }

        $this->cleanupTemp($fetched->tempPath);

        $now = now();
        $previousHash = $asset->current_hash;

        $asset
            ->forceFill([
                'current_hash' => $newIntegrity,
                'current_path' => $storedPath,
                'current_bytes' => $fetched->bytes,
                'current_content_type' => $fetched->contentType,
                'status' => SriAsset::STATUS_ACTIVE,
                'last_fetched_at' => $now,
                'last_changed_at' => $hashChanged ? $now : $asset->last_changed_at,
                'last_error' => null,
                'consecutive_failures' => 0,
                'pending_hash' => null,
                'pending_path' => null,
                'pending_diff_summary' => null,
                'last_check_safe' => $safety?->checkerRan ? $safety->safe : null,
                'last_check_message' => $safety?->checkerRan ? $safety->message : null,
                'last_checked_at' => $safety?->checkerRan ? $now : $asset->last_checked_at,
            ])
            ->save();

        // Belt-and-suspenders alongside the SriAsset `saved` model event — explicit so the
        // manifest still updates if a caller suppresses Eloquent events.
        $this->manifest->rebuild();

        if ($hashChanged) {
            event(new \A17\TwillSecurityHeaders\Events\SriAssetUpdated($asset->refresh(), $previousHash));
        }

        return new FetchOutcome(
            asset: $asset->refresh(),
            hashChanged: $hashChanged,
            promoted: true,
            safety: $safety,
            error: null,
        );
    }

    /**
     * Write the new content to its content-addressed path on the same disk but
     * DO NOT promote — record it as pending so an admin can inspect it. Existing
     * current_* fields are left untouched, so live pages keep serving the
     * known-safe file.
     */
    protected function parkPending(SriAsset $asset, FetchedAsset $fetched, SafetyCheckResult $safety): void
    {
        try {
            $pendingPath = $this->store($asset, $fetched);
        } catch (Throwable $e) {
            Log::warning('[twill-security-headers/sri] Failed to write pending file; recording verdict only.', [
                'alias' => $asset->alias,
                'message' => $e->getMessage(),
            ]);
            $pendingPath = null;
        }

        $asset
            ->forceFill([
                'status' => SriAsset::STATUS_PENDING_REVIEW,
                'pending_hash' => $fetched->sriIntegrity(),
                'pending_path' => $pendingPath,
                'pending_diff_summary' => [
                    'message' => $safety->message,
                    'new_bytes' => $fetched->bytes,
                    'new_content_type' => $fetched->contentType,
                ],
                'last_fetched_at' => now(),
                'last_check_safe' => $safety->checkerRan ? false : null,
                'last_check_message' => $safety->message,
                'last_checked_at' => $safety->checkerRan ? now() : $asset->last_checked_at,
            ])
            ->save();

        // Manifest still serves the previous (safe) current_path — but rebuild to
        // capture the status flip in case anything downstream observes it.
        $this->manifest->rebuild();
    }

    protected function store(SriAsset $asset, FetchedAsset $fetched): string
    {
        $disk = $this->disk();
        $path = $this->targetPath($asset, $fetched);

        $stream = @fopen($fetched->tempPath, 'r');

        if ($stream === false) {
            throw new \RuntimeException("Cannot open temp file at {$fetched->tempPath}");
        }

        try {
            $ok = $disk->put($path, $stream);
        } finally {
            if (is_resource($stream)) {
                @fclose($stream);
            }
        }

        if ($ok === false) {
            throw new \RuntimeException("Disk write failed for {$path}");
        }

        return $path;
    }

    protected function readCurrent(SriAsset $asset): string
    {
        if (blank($asset->current_path)) {
            return '';
        }

        try {
            $contents = $this->disk()->get($asset->current_path);
        } catch (Throwable) {
            return '';
        }

        return is_string($contents) ? $contents : '';
    }

    protected function readTemp(string $path): string
    {
        if (!is_file($path)) {
            return '';
        }

        $contents = @file_get_contents($path);

        return is_string($contents) ? $contents : '';
    }

    protected function targetPath(SriAsset $asset, FetchedAsset $fetched): string
    {
        $prefix = trim(Config::string('twill-security-headers.sri.path_prefix', 'sri'), '/');
        $ext = $this->extensionFor($asset);

        return $prefix . '/' . $asset->alias . '/' . $fetched->shortHash() . '.' . $ext;
    }

    protected function extensionFor(SriAsset $asset): string
    {
        return $asset->kind === SriAsset::KIND_STYLE ? 'css' : 'js';
    }

    protected function disk(): Filesystem
    {
        return Storage::disk(Config::string('twill-security-headers.sri.disk', 'public'));
    }

    protected function recordFailure(SriAsset $asset, string $message): void
    {
        Log::warning('[twill-security-headers/sri] Initial fetch failed', [
            'alias' => $asset->alias,
            'upstream_url' => $asset->upstream_url,
            'message' => $message,
        ]);

        $asset
            ->forceFill([
                'status' => SriAsset::STATUS_ERROR,
                'last_fetched_at' => now(),
                'last_error' => substr($message, 0, 1000),
                'consecutive_failures' => $asset->consecutive_failures + 1,
            ])
            ->save();

        // The asset dropped out of 'active', so it should leave the manifest.
        $this->manifest->rebuild();
    }

    protected function cleanupTemp(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
