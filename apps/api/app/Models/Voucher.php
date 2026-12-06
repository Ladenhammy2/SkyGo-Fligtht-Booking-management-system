<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Servicing\Enums\VoucherStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id', 'booking_id', 'code', 'amount_minor', 'remaining_minor',
    'currency_code', 'status', 'expires_at', 'issued_by', 'meta',
])]
class Voucher extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => VoucherStatus::class,
            'amount_minor' => 'integer',
            'remaining_minor' => 'integer',
            'expires_at' => 'date',
            'meta' => 'array',
        ];
    }
}
