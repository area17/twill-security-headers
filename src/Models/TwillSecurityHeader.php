<?php

namespace A17\TwillSecurityHeaders\Models;

use A17\Twill\Models\Model;
use A17\Twill\Models\Behaviors\HasRevisions;
use A17\TwillSecurityHeaders\Services\Sri\Manifest;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property bool $published
 * @property string $csp_block
 * @property string $csp_report_only
 * @property string $unwanted_headers
 * @property bool $csp_generate_nonce
 * @property bool $sri_enabled
 */
class TwillSecurityHeader extends Model
{
    use HasRevisions;

    protected $table = 'twill_sec_head';

    protected $fillable = [
        'published',
        'csp_enabled',
        'csp_block',
        'csp_report_only',
        'expect_ct',
        'expect_ct_enabled',
        'hsts',
        'hsts_enabled',
        'permissions_policy',
        'permissions_policy_enabled',
        'referrer_policy',
        'referrer_policy_enabled',
        'x_content_type_policy',
        'x_content_type_policy_enabled',
        'x_frame_policy',
        'x_frame_policy_enabled',
        'xss_protection_policy',
        'xss_protection_policy_enabled',
        'unwanted_headers',
        'csp_generate_nonce',
        'sri_enabled',
    ];

    protected static function booted(): void
    {
        // Mirror the SriAsset model's pattern — any save to the global Security Headers
        // row (specifically, sri_enabled toggling) regenerates the SRI manifest so the
        // render path stays current without a DB query.
        static::saved(function (): void {
            if (!app()->bound(Manifest::class)) {
                return;
            }

            try {
                app(Manifest::class)->rebuild();
            } catch (\Throwable) {
                // Manifest write failures shouldn't break the originating save.
            }
        });
    }

    /**
     * @return HasMany<TwillSecurityHeaderRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(TwillSecurityHeaderRevision::class, 'twill_sec_head_id')->orderBy('created_at', 'desc');
    }
}
