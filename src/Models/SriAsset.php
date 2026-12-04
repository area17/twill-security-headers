<?php

namespace A17\TwillSecurityHeaders\Models;

use A17\Twill\Models\Behaviors\HasPosition;
use A17\Twill\Models\Behaviors\Sortable;
use A17\Twill\Models\Model;
use A17\TwillSecurityHeaders\Services\Sri\Manifest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

/**
 * @property string $alias
 * @property string $kind
 * @property string $upstream_url
 * @property string $scanner_profile
 * @property int|null $poll_interval_minutes
 * @property int|null $max_bytes
 * @property string|null $current_hash
 * @property string|null $current_path
 * @property int|null $current_bytes
 * @property string|null $current_content_type
 * @property string|null $pending_hash
 * @property string|null $pending_path
 * @property array|null $pending_diff_summary
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $last_fetched_at
 * @property \Illuminate\Support\Carbon|null $last_changed_at
 * @property string|null $last_error
 * @property int $consecutive_failures
 * @property bool|null $last_check_safe
 * @property string|null $last_check_message
 * @property \Illuminate\Support\Carbon|null $last_checked_at
 * @property bool $published
 */
class SriAsset extends Model implements Sortable
{
    use HasFactory;
    use HasPosition;

    public const KIND_SCRIPT = 'script';
    public const KIND_STYLE = 'style';

    public const PROFILE_STRICT = 'strict';
    public const PROFILE_PERMISSIVE = 'permissive';
    public const PROFILE_NOTIFY_ONLY = 'notify_only';

    public const STATUS_NEW = 'new';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_ERROR = 'error';

    /** @var list<string> */
    public const SERVABLE_STATUSES = [self::STATUS_ACTIVE, self::STATUS_PENDING_REVIEW];

    protected $table = 'sri_assets';

    protected $fillable = [
        'published',
        'alias',
        'kind',
        'upstream_url',
        'poll_interval_minutes',
        'max_bytes',
        'position',
    ];

    protected $casts = [
        'published' => 'boolean',
        'poll_interval_minutes' => 'integer',
        'max_bytes' => 'integer',
        'current_bytes' => 'integer',
        'pending_diff_summary' => 'array',
        'last_fetched_at' => 'datetime',
        'last_changed_at' => 'datetime',
        'consecutive_failures' => 'integer',
        'last_check_safe' => 'boolean',
        'last_checked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        $rebuild = static function (): void {
            // Manifest rebuild fires on every persistence event so the on-disk cache
            // stays in sync with publish toggles, manual status edits, and deletes.
            try {
                app(Manifest::class)->rebuild();
            } catch (\Throwable) {
                // Don't let a manifest write failure break the originating save/delete.
            }
        };

        static::saved($rebuild);
        static::deleted($rebuild);
    }

    public function currentPublicUrl(): ?string
    {
        if (blank($this->current_path)) {
            return null;
        }

        return Storage::disk(Config::string('twill-security-headers.sri.disk', 'public'))->url($this->current_path);
    }

    /**
     * Single definition of "serves its current_* file": active, or parked
     * (pending_review keeps serving the old known-safe file). Error and blocked do not.
     *
     * @param Builder<SriAsset> $query
     * @return Builder<SriAsset>
     */
    public function scopeServable(Builder $query): Builder
    {
        return $query
            ->where('published', true)
            ->whereIn('status', self::SERVABLE_STATUSES)
            ->whereNotNull('current_hash')
            ->whereNotNull('current_path');
    }

    public function isServable(): bool
    {
        return (bool) $this->published &&
            in_array($this->status, self::SERVABLE_STATUSES, true) &&
            filled($this->current_hash) &&
            filled($this->current_path);
    }
}
