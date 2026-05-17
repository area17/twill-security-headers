<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

final class ResolvedAsset
{
    public function __construct(
        public readonly string $alias,
        public readonly string $kind,
        public readonly string $url,
        public readonly string $integrity,
    ) {
    }
}
