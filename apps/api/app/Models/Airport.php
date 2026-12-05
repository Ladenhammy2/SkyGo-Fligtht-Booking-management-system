<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\AirportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'city_id', 'municipality', 'iata_code', 'icao_code', 'name', 'timezone',
    'latitude', 'longitude', 'elevation_ft', 'terminals', 'gates', 'status', 'company_id',
])]
class Airport extends Model
{
    /** @use HasFactory<AirportFactory> */
    use Auditable, HasFactory, TracksCompany;

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return HasMany<Destination, $this> */
    public function destinations(): HasMany
    {
        return $this->hasMany(Destination::class);
    }

    /**
     * §6 autocomplete ranking — exact IATA hit first, then IATA/ICAO prefix,
     * then name/municipality prefix, then FULLTEXT relevance.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAutocomplete(Builder $query, string $term, int $limit): Builder
    {
        $t = trim($term);
        $like = $t.'%';
        $contains = '%'.$t.'%';
        $boolTerm = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t);
        $boolTerm = trim(implode('* ', explode(' ', (string) $boolTerm))).'*';

        return $query
            ->where('status', 'active')
            ->where(function ($q) use ($t, $like, $contains, $boolTerm): void {
                $q->where('iata_code', $t)
                    ->orWhere('iata_code', 'like', $like)
                    ->orWhere('icao_code', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('municipality', 'like', $like)
                    ->orWhere('name', 'like', $contains)
                    ->orWhere('municipality', 'like', $contains)
                    ->orWhereRaw(
                        'MATCH(name, municipality, iata_code, icao_code) AGAINST (? IN BOOLEAN MODE)',
                        [$boolTerm]
                    );
            })
            ->select('airports.*')
            ->selectRaw(
                'CASE
                    WHEN iata_code = ? THEN 0
                    WHEN iata_code LIKE ? THEN 1
                    WHEN icao_code LIKE ? THEN 2
                    WHEN municipality LIKE ? THEN 3
                    WHEN name LIKE ? THEN 4
                    WHEN municipality LIKE ? OR name LIKE ? THEN 5
                    ELSE 6
                END AS match_rank', [$t, $like, $like, $like, $like, $contains, $contains])
            ->selectRaw(
                'MATCH(name, municipality, iata_code, icao_code) AGAINST (? IN BOOLEAN MODE) AS relevance',
                [$boolTerm]
            )
            ->orderBy('match_rank')
            ->orderByDesc('relevance')
            ->orderBy('name')
            ->limit($limit);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'elevation_ft' => 'integer',
            'terminals' => 'integer',
            'gates' => 'array',
        ];
    }
}
