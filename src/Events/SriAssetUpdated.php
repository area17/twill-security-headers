<?php

namespace A17\TwillSecurityHeaders\Events;

use A17\TwillSecurityHeaders\Models\SriAsset;

/**
 * An asset's mirrored file changed: a new hash is now served. Pages that were rendered, and cached, with the old
 * `integrity` would be refused by the browser, so the host app should clear its HTML caches (page cache, CDN) here.
 */
class SriAssetUpdated
{
    public function __construct(public readonly SriAsset $asset, public readonly string|null $previousHash)
    {
    }
}
