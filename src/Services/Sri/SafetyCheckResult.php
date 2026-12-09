<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

final class SafetyCheckResult
{
    public function __construct(
        public readonly bool $safe,
        public readonly string $message,
        public readonly bool $checkerRan = true,
    ) {
    }

    public static function safe(string $message = ''): self
    {
        return new self(true, $message, true);
    }

    public static function unsafe(string $message): self
    {
        return new self(false, $message, true);
    }

    /**
     * Sentinel for "no checker registered". The package treats this as safe
     * (so existing behaviour for hosts without a registered closure is preserved),
     * but the admin UI can distinguish it from "checker ran and approved" via
     * `$checkerRan = false`.
     */
    public static function noChecker(): self
    {
        return new self(true, 'No safety checker registered.', false);
    }
}
