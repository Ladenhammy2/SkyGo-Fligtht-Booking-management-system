<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id', 'kind', 'fingerprint', 'severity', 'detail',
    'status', 'acked_by', 'acked_at',
])]
class Alert extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<User, $this> */
    public function acker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acked_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'detail' => 'array',
            'acked_at' => 'datetime',
        ];
    }
}
