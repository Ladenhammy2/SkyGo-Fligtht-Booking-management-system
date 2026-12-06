<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only. Never auditable itself, never updated — `UPDATED_AT = null`.
 */
#[Fillable(['company_id', 'branch_id', 'user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip', 'user_agent'])]
class AuditLog extends Model
{
    use BelongsToCompany;
    use Prunable;

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('operations.retention.audit_logs_days', 730);

        return static::query()->withoutGlobalScopes()
            ->where('created_at', '<', now('UTC')->subDays($days));
    }

    public const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
