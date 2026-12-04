<?php

namespace A17\TwillSecurityHeaders\Http\Requests;

use A17\Twill\Http\Requests\Admin\Request;
use A17\TwillSecurityHeaders\Models\SriAsset;
use A17\TwillSecurityHeaders\Services\Sri\AssetFetchException;
use A17\TwillSecurityHeaders\Services\Sri\UrlGuard;
use Illuminate\Validation\Rule;
use A17\TwillSecurityHeaders\Support\Permissions;
use Illuminate\Support\Facades\Gate;

class SriAssetRequest extends Request
{
    public function authorize(): bool
    {
        return !Permissions::gated() || Gate::allows(Permissions::ability());
    }

    public function rulesForCreate(): array
    {
        // Twill's create modal only collects the title field (alias here). All other
        // fields are filled on the edit form post-create and validated by rulesForUpdate.
        return [
            'alias' => [
                'required',
                'string',
                'min:2',
                'max:120',
                'regex:/^[a-z0-9][a-z0-9-]*$/',
                Rule::unique('sri_assets', 'alias')->whereNull('deleted_at'),
            ],
        ];
    }

    public function rulesForUpdate(): array
    {
        return [
            // alias is disabled in the form after creation; no validation on update
            'kind' => $this->kindRules(),
            'upstream_url' => $this->urlRules(),
            'poll_interval_minutes' => $this->pollIntervalRules(),
            'max_bytes' => $this->maxBytesRules(),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function kindRules(): array
    {
        return ['required', Rule::in([SriAsset::KIND_SCRIPT, SriAsset::KIND_STYLE])];
    }

    /**
     * @return array<int, string|\Closure>
     */
    protected function urlRules(): array
    {
        return [
            'required',
            'url',
            'starts_with:https://',
            'max:2048',
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (!is_string($value)) {
                    $fail('The upstream URL must be a string.');

                    return;
                }

                try {
                    UrlGuard::check($value);
                } catch (AssetFetchException $e) {
                    $fail($e->getMessage());
                }
            },
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function pollIntervalRules(): array
    {
        return ['nullable', 'integer', 'min:1', 'max:10080'];
    }

    /**
     * @return array<int, string>
     */
    protected function maxBytesRules(): array
    {
        return ['nullable', 'integer', 'min:1024'];
    }
}
