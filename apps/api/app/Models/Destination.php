<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\DestinationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'airport_id', 'city_id', 'slug', 'name', 'summary', 'description', 'sections', 'hero_media_id',
    'seo_title', 'seo_description', 'published', 'featured_order', 'company_id',
    'visible_from', 'visible_until',
])]
class Destination extends Model
{
    /** @use HasFactory<DestinationFactory> */
    use Auditable, HasFactory, TracksCompany;

    /** @return BelongsTo<Airport, $this> */
    public function airport(): BelongsTo
    {
        return $this->belongsTo(Airport::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return BelongsTo<MediaFile, $this> */
    public function hero(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'hero_media_id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published', true);
    }

    /**
     * Published AND inside the scheduling window (open-ended bounds ok).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeLive(Builder $query): Builder
    {
        $now = now('UTC');

        return $query->where('published', true)
            ->where(fn ($q) => $q->whereNull('visible_from')->orWhere('visible_from', '<=', $now))
            ->where(fn ($q) => $q->whereNull('visible_until')->orWhere('visible_until', '>', $now));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published' => 'boolean',
            'sections' => 'array',
            'featured_order' => 'integer',
            'visible_from' => 'immutable_datetime',
            'visible_until' => 'immutable_datetime',
        ];
    }
}
