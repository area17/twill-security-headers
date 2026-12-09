<?php

namespace A17\TwillSecurityHeaders\Repositories;

use A17\Twill\Repositories\ModuleRepository;
use A17\Twill\Models\Contracts\TwillModelContract;
use A17\Twill\Repositories\Behaviors\HandleRevisions;
use A17\TwillSecurityHeaders\Models\TwillSecurityHeader;
use A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders;
use Illuminate\Support\Facades\Config;

/**
 * @method \Illuminate\Database\Eloquent\Builder published()
 */
class TwillSecurityHeaderRepository extends ModuleRepository
{
    use HandleRevisions;

    public function __construct(TwillSecurityHeader $model)
    {
        $this->model = $model;
    }

    public function theOnlyOne(): TwillSecurityHeader
    {
        $record = TwillSecurityHeader::query()
            ->orderBy('id')
            ->first();

        return $record ?? $this->generate();
    }

    private function generate(): TwillSecurityHeader
    {
        /** @var TwillSecurityHeader $model */
        $model = app(self::class)->create([
            'hsts' => Config::string('twill-security-headers.headers.hsts.default.value', ''),
            'csp_block' => Config::string('twill-security-headers.headers.csp.default.block', ''),
            'csp_report_only' => Config::string('twill-security-headers.headers.csp.default.report-only', ''),
            'x_frame_policy' => Config::string('twill-security-headers.headers.x-frame-policy.default.value', ''),
            'x_content_type_policy' => Config::string(
                'twill-security-headers.headers.x-content-type-policy.default.value',
                '',
            ),
            'referrer_policy' => Config::string('twill-security-headers.headers.referrer-policy.default.value', ''),
            'permissions_policy' => Config::string(
                'twill-security-headers.headers.permissions-policy.default.value',
                '',
            ),
            // Off by default for new rows (D19).
            'csp_generate_nonce' => false,
            'cross_origin_opener_policy_enabled' => true,
            'cross_origin_opener_policy' => Config::string(
                'twill-security-headers.headers.cross-origin-opener-policy.default.value',
                '',
            ),
            'cross_origin_resource_policy' => Config::string(
                'twill-security-headers.headers.cross-origin-resource-policy.default.value',
                '',
            ),
            'cross_origin_embedder_policy' => Config::string(
                'twill-security-headers.headers.cross-origin-embedder-policy.default.value',
                '',
            ),
            'x_permitted_cross_domain_policies' => Config::string(
                'twill-security-headers.headers.x-permitted-cross-domain-policies.default.value',
                '',
            ),
            'unwanted_headers' => implode(
                ',',
                array_filter(Config::array('twill-security-headers.unwanted-headers', []), 'is_string'),
            ),
        ]);

        return $model;
    }

    public function getFormFields(TwillModelContract $object): array
    {
        $fields = parent::getFormFields($object);

        $fields['headers'] = TwillSecurityHeaders::getAvailableHeaders();

        return $fields;
    }
}
