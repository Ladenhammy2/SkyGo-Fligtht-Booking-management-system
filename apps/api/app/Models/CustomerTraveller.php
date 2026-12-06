<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable|null $dob
 * @property CarbonImmutable|null $document_expiry
 */
#[Fillable([
    'company_id', 'user_id', 'type', 'title', 'first_name', 'last_name',
    'dob', 'gender', 'document_no', 'document_expiry',
])]
class CustomerTraveller extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dob' => 'immutable_date',
            'document_expiry' => 'immutable_date',
            'document_no' => 'encrypted',
        ];
    }
}
