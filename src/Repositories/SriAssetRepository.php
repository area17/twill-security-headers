<?php

namespace A17\TwillSecurityHeaders\Repositories;

use A17\Twill\Models\Contracts\TwillModelContract;
use A17\Twill\Repositories\ModuleRepository;
use A17\TwillSecurityHeaders\Jobs\FetchSriAsset;
use A17\TwillSecurityHeaders\Models\SriAsset;

class SriAssetRepository extends ModuleRepository
{
    public function __construct(SriAsset $model)
    {
        $this->model = $model;
    }

    public function afterSave(TwillModelContract $object, array $fields): void
    {
        parent::afterSave($object, $fields);

        if (!$object instanceof SriAsset) {
            return;
        }

        // Skip the fetch when upstream_url is still blank — the typical case is right
        // after Twill's create modal saves an alias-only row, before the user has
        // landed on the full edit form. The fetch will fire on the next save once
        // upstream_url is filled.
        $shouldFetch =
            filled($object->upstream_url) &&
            (blank($object->current_hash) ||
                $this->upstreamChanged($object, $fields) ||
                $object->status === SriAsset::STATUS_ERROR);

        if ($shouldFetch) {
            $id = $object->getKey();

            if (is_int($id)) {
                // Dispatch via the queue so the admin save returns immediately. With the
                // default `sync` queue driver this still runs inline; with a real queue
                // (database/redis) the upstream HTTP call moves out of the request cycle.
                FetchSriAsset::dispatch($id);
            }
        }
    }

    protected function upstreamChanged(SriAsset $object, array $fields): bool
    {
        if (!array_key_exists('upstream_url', $fields)) {
            return false;
        }

        $submittedRaw = $fields['upstream_url'];
        $originalRaw = $object->getOriginal('upstream_url');

        $submitted = is_string($submittedRaw) ? $submittedRaw : '';
        $original = is_string($originalRaw) ? $originalRaw : '';

        return $submitted !== $original;
    }
}
