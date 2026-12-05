<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\PromoCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'code', 'discount_id', 'valid_from', 'valid_to', 'max_uses', 'uses', 'status'])]
class PromoCode extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<PromoCodeFactory> */
    use HasFactory;

    /** @return BelongsTo<Discount, $this> */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
            'max_uses' => 'integer',
            'uses' => 'integer',
        ];
    }
}
