<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

use A17\TwillSecurityHeaders\Models\SriAsset;

final class FetchOutcome
{
    public function __construct(
        public readonly SriAsset $asset,
        public readonly bool $hashChanged,
        public readonly bool $promoted,
        public readonly ?SafetyCheckResult $safety,
        public readonly ?string $error,
    ) {
    }

    /**
     * One-line summary for the `--sync` branch of poll/refresh commands.
     */
    public function describe(): string
    {
        if ($this->error !== null) {
            return sprintf('%s → FAIL: %s', $this->asset->alias, $this->error);
        }

        $parts = ["status={$this->asset->status}"];

        $parts[] = $this->hashChanged
            ? ($this->promoted
                ? 'hash rotated (promoted)'
                : 'hash rotated (blocked)')
            : 'hash unchanged';

        if ($this->safety !== null && $this->safety->checkerRan) {
            $verdict = $this->safety->safe ? 'safe' : 'unsafe';
            $message = trim($this->safety->message);
            $parts[] = $message === '' ? "safety={$verdict}" : "safety={$verdict}: {$message}";
        }

        return sprintf('%s → %s', $this->asset->alias, implode(', ', $parts));
    }
}
