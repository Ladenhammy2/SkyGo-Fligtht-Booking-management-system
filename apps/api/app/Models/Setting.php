<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value config with global (company_id NULL) + per-company rows.
 * Deliberately NOT BelongsToCompany — reads merge global + company scope.
 */
#[Fillable(['company_id', 'key', 'value'])]
class Setting extends Model
{
    use Auditable;

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForScope(Builder $query, ?int $companyId): Builder
    {
        return $query->where(function (Builder $q) use ($companyId): void {
            $q->whereNull('company_id');
            if ($companyId !== null) {
                $q->orWhere('company_id', $companyId);
            }
        });
    }

    /** Company value wins over the global default. */
    public static function get(string $key, mixed $default = null, ?int $companyId = null): mixed
    {
        // Plain scalar map — the cache store runs with
        // `serializable_classes=false` (no objects may be unserialized).
        /** @var array<string, mixed> $rows */
        $rows = Cache::remember(
            "settings.{$companyId}.{$key}",
            60,
            fn () => static::query()
                ->forScope($companyId)
                ->where('key', $key)
                ->pluck('value', 'company_id')
                ->all()
        );

        // pluck indexes NULL company_id under the '' key
        return $rows[$companyId ?? ''] ?? $rows[''] ?? $default;
    }

    public static function put(string $key, mixed $value, ?int $companyId = null): static
    {
        Cache::forget("settings.{$companyId}.{$key}");

        /** @var static */
        return static::query()->updateOrCreate(
            ['company_id' => $companyId, 'key' => $key],
            ['value' => $value]
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }
}
