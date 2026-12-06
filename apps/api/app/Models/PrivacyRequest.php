<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable|null $processed_at */
#[Fillable([
    'company_id', 'user_id', 'type', 'status', 'payload', 'note',
    'processed_at', 'processed_by',
])]
class PrivacyRequest extends Model
{
    use BelongsToCompany;

    public const TYPES = ['export', 'erasure'];

    public const STATUSES = ['pending', 'processing', 'completed', 'rejected'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
