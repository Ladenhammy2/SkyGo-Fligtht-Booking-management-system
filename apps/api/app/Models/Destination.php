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
    'airport_id', 'city_id', 'slug', 'name', 'summary', 'hero_media_id',
    'seo_title', 'seo_description', 'published', 'featured_order', 'company_id',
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published' => 'boolean',
            'featured_order' => 'integer',
        ];
    }
}
