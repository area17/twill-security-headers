<?php

namespace A17\TwillSecurityHeaders\Jobs;

use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetMirror;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FetchSriAsset implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var int */
    public $tries = 3;

    /** @var int Seconds before the job is considered stuck. */
    public $timeout = 90;

    public function __construct(public int $assetId)
    {
    }

    public function handle(AssetMirror $mirror): void
    {
        $asset = SriAsset::query()->find($this->assetId);

        if ($asset === null) {
            // Row was deleted between dispatch and run — nothing to fetch.
            return;
        }

        $mirror->initialFetch($asset);
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        // Exponential-ish backoff for upstream blips. Final failure flips the row's
        // status to `error` via AssetMirror::recordFailure; the next scheduled poll
        // picks it up again.
        return [30, 120, 300];
    }
}
