<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id', 'pax_checkin_id', 'pass_no', 'bcbp', 'issued_at', 'voided_at',
])]
class BoardingPass extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<PaxCheckin, $this> */
    public function paxCheckin(): BelongsTo
    {
        return $this->belongsTo(PaxCheckin::class);
    }

    /** @return HasMany<BoardingScan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(BoardingScan::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }
}
