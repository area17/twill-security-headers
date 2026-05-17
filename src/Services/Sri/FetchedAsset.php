<?php

namespace A17\TwillSecurityHeaders\Services\Sri;

final class FetchedAsset
{
    public function __construct(
        public readonly string $tempPath,
        public readonly int $bytes,
        public readonly ?string $contentType,
        public readonly string $sha384Hex,
    ) {
    }

    public function sriIntegrity(): string
    {
        return 'sha384-' . base64_encode((string) hex2bin($this->sha384Hex));
    }

    public function shortHash(int $chars = 12): string
    {
        return substr($this->sha384Hex, 0, $chars);
    }
}
