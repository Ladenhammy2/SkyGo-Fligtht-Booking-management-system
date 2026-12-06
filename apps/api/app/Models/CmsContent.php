<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property CarbonImmutable|null $publish_at
 * @property CarbonImmutable|null $unpublish_at
 * @property CarbonImmutable|null $published_at
 */
#[Fillable([
    'company_id', 'type', 'slug', 'title', 'payload', 'status',
    'publish_at', 'unpublish_at', 'published_at', 'published_by',
    'sort_order', 'locale',
])]
class CmsContent extends Model
{
    use Auditable, BelongsToCompany;

    public const TYPES = ['banner', 'offer', 'faq', 'page'];

    /** @return HasMany<CmsContentRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(CmsContentRevision::class);
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Live = published and inside the scheduling window.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeLive(Builder $query): Builder
    {
        $now = now('UTC');

        return $query->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('unpublish_at')->orWhere('unpublish_at', '>', $now));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'publish_at' => 'immutable_datetime',
            'unpublish_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }
}
