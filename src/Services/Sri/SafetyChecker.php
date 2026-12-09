<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Host-pluggable safety check that runs whenever an SRI asset's upstream content
 * changes (current_hash → new hash). The closure receives the old + new file
 * contents and returns whether the change is safe to promote, plus a human-readable
 * message that's stored on the row and shown in the admin index.
 *
 * Register from your AppServiceProvider::boot():
 *
 *     SafetyChecker::using(function (string $old, string $new, SriAsset $asset) {
 *         // your logic — typically diff and call an AI agent
 *         return SafetyCheckResult::safe('Diff looks fine.');
 *     });
 */
class SafetyChecker
{
    /** @var Closure|null */
    protected static ?Closure $checker = null;

    /**
     * Register the host's safety-check closure. Last call wins (so a misconfigured
     * closure can be replaced at runtime without restarting the app).
     */
    public static function using(Closure $checker): void
    {
        self::$checker = $checker;
    }

    /**
     * Drop the registered closure. Mostly useful in tests.
     */
    public static function reset(): void
    {
        self::$checker = null;
    }

    /**
     * Invoke the registered closure. If none is registered, returns the
     * `noChecker` sentinel — the package treats it as "safe to promote" but the
     * admin UI can distinguish "auto-promoted (no checker)" from "checker said safe".
     *
     * Exceptions from the closure are caught and treated as `unsafe` (fail-closed):
     * a broken checker shouldn't silently ship an unverified file change.
     */
    public function check(string $oldContent, string $newContent, SriAsset $asset): SafetyCheckResult
    {
        if (self::$checker === null) {
            return SafetyCheckResult::noChecker();
        }

        try {
            $result = (self::$checker)($oldContent, $newContent, $asset);
        } catch (Throwable $e) {
            Log::warning('[twill-security-headers/sri] Safety checker threw an exception; treating as unsafe.', [
                'alias' => $asset->alias,
                'exception' => $e->getMessage(),
            ]);

            return SafetyCheckResult::unsafe('Checker threw: ' . $e->getMessage());
        }

        return $this->normalize($result, $asset);
    }

    /**
     * Lightweight unified diff helper for the AI-prompting use case. Not used
     * inside the package — exposed for hosts to call from their closure so the
     * README example stays compact.
     */
    public static function unifiedDiff(string $old, string $new, int $context = 3): string
    {
        $oldLines = preg_split("/\r\n|\n|\r/", $old) ?: [];
        $newLines = preg_split("/\r\n|\n|\r/", $new) ?: [];

        $out = [];
        $oldCount = count($oldLines);
        $newCount = count($newLines);
        $max = max($oldCount, $newCount);

        for ($i = 0; $i < $max; $i++) {
            $a = $oldLines[$i] ?? null;
            $b = $newLines[$i] ?? null;

            if ($a === $b) {
                continue;
            }

            if ($a !== null) {
                $out[] = '- ' . $a;
            }
            if ($b !== null) {
                $out[] = '+ ' . $b;
            }
        }

        return implode("\n", $out);
    }

    /**
     * Coerce the closure's return value into a SafetyCheckResult.
     *
     *  - SafetyCheckResult → returned as-is.
     *  - bool             → safe/unsafe with a default message.
     *  - array            → expects 'safe' (bool) + 'message' (string).
     *  - anything else    → fail-closed unsafe.
     */
    protected function normalize(mixed $result, SriAsset $asset): SafetyCheckResult
    {
        if ($result instanceof SafetyCheckResult) {
            return $result;
        }

        if (is_bool($result)) {
            return $result ? SafetyCheckResult::safe('OK') : SafetyCheckResult::unsafe('Checker returned false.');
        }

        if (is_array($result)) {
            $safe = (bool) ($result['safe'] ?? false);
            $message = is_string($result['message'] ?? null) ? $result['message'] : '';

            return new SafetyCheckResult($safe, $message);
        }

        Log::warning(
            '[twill-security-headers/sri] Safety checker returned an unrecognized shape; treating as unsafe.',
            [
                'alias' => $asset->alias,
                'returned' => get_debug_type($result),
            ],
        );

        return SafetyCheckResult::unsafe('Checker returned an unrecognized value.');
    }
}
