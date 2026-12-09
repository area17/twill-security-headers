<?php

namespace A17\TwillSecurityHeaders\Console\Commands;

use A17\TwillSecurityHeaders\Services\Sri\Manifest;
use Illuminate\Console\Command;

class SriRebuildManifestCommand extends Command
{
    /** @var string */
    protected $signature = 'twill-security-headers:sri-rebuild-manifest';

    /** @var string */
    protected $description = 'Rewrite the SRI manifest file from the current database state.';

    public function handle(Manifest $manifest): int
    {
        $count = $manifest->rebuild();

        $this->info(sprintf('SRI manifest rebuilt with %d active asset%s.', $count, $count === 1 ? '' : 's'));

        return self::SUCCESS;
    }
}
