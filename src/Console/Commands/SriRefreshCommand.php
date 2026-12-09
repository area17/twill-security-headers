<?php

namespace A17\TwillSecurityHeaders\Console\Commands;

use A17\TwillSecurityHeaders\Jobs\FetchSriAsset;
use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use Illuminate\Console\Command;

class SriRefreshCommand extends Command
{
    /** @var string */
    protected $signature = 'twill-security-headers:sri-refresh
                            {alias? : Refresh a single asset by alias; refresh all published assets if omitted}
                            {--sync : Run fetches inline instead of dispatching them as queued jobs}';

    /** @var string */
    protected $description = 'Refresh one or all SRI mirrored assets on demand.';

    public function handle(): int
    {
        $aliasArg = $this->argument('alias');
        $alias = is_string($aliasArg) ? $aliasArg : null;

        if ($alias !== null) {
            $asset = SriAsset::query()
                ->where('alias', $alias)
                ->first();

            if ($asset === null) {
                $this->error("No SRI asset with alias '{$alias}' found.");

                return self::FAILURE;
            }

            $assets = collect([$asset]);
        } else {
            $assets = SriAsset::query()
                ->where('published', true)
                ->whereNotNull('upstream_url')
                ->get();

            if ($assets->isEmpty()) {
                $this->info('No published SRI assets to refresh.');

                return self::SUCCESS;
            }
        }

        $sync = (bool) $this->option('sync');

        foreach ($assets as $asset) {
            if ($sync) {
                $outcome = app(AssetMirror::class)->initialFetch($asset);
                $this->line($outcome->describe());
            } else {
                FetchSriAsset::dispatch($asset->id);
                $this->line("Dispatched: {$asset->alias}");
            }
        }

        $this->info(
            sprintf(
                '%s %d SRI asset%s.',
                $sync ? 'Refreshed' : 'Dispatched',
                $assets->count(),
                $assets->count() === 1 ? '' : 's',
            ),
        );

        return self::SUCCESS;
    }
}
