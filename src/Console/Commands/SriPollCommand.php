<?php

namespace A17\TwillSecurityHeaders\Console\Commands;

use A17\TwillSecurityHeaders\Jobs\FetchSriAsset;
use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

class SriPollCommand extends Command
{
    /** @var string */
    protected $signature = 'twill-security-headers:sri-poll
                            {--sync : Run fetches inline instead of dispatching them as queued jobs}';

    /** @var string */
    protected $description = 'Pick due SRI assets and (re)fetch their upstream content.';

    public function handle(): int
    {
        $lock = Cache::lock('twill-security-headers:sri-poll', 300);

        if (!$lock->get()) {
            $this->info('SRI poll already running on another worker — exiting.');

            return self::SUCCESS;
        }

        try {
            $due = $this->dueAssets();

            if ($due->isEmpty()) {
                $this->info('No SRI assets are due for refresh.');

                return self::SUCCESS;
            }

            $sync = (bool) $this->option('sync');

            foreach ($due as $asset) {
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
                    $due->count(),
                    $due->count() === 1 ? '' : 's',
                ),
            );

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, SriAsset>
     */
    protected function dueAssets(): \Illuminate\Support\Collection
    {
        $now = now();
        $defaultInterval = Config::integer('twill-security-headers.sri.default_poll_interval_minutes', 15);
        $batchSize = Config::integer('twill-security-headers.sri.batch_size', 25);

        // Filter in PHP rather than SQL so the per-asset poll_interval_minutes override
        // works across MySQL / Postgres / SQLite without dialect-specific INTERVAL syntax.
        $candidates = SriAsset::query()
            ->where('published', true)
            ->whereIn('status', [SriAsset::STATUS_NEW, SriAsset::STATUS_ACTIVE, SriAsset::STATUS_ERROR])
            ->whereNotNull('upstream_url')
            ->get();

        return $candidates
            ->sort(function (SriAsset $a, SriAsset $b): int {
                // Never-fetched rows first, then oldest last_fetched_at.
                if ($a->last_fetched_at === null && $b->last_fetched_at === null) {
                    return 0;
                }
                if ($a->last_fetched_at === null) {
                    return -1;
                }
                if ($b->last_fetched_at === null) {
                    return 1;
                }

                return $a->last_fetched_at <=> $b->last_fetched_at;
            })
            ->filter(function (SriAsset $asset) use ($now, $defaultInterval): bool {
                if ($asset->last_fetched_at === null) {
                    return true;
                }

                $interval = $asset->poll_interval_minutes ?? $defaultInterval;

                return $asset->last_fetched_at->lessThan($now->copy()->subMinutes($interval));
            })
            ->take($batchSize)
            ->values();
    }
}
