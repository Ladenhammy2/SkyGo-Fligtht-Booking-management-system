<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\Enums\LedgerAccountType;
use App\Support\Tenancy\TracksCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company_id', 'code', 'name', 'type'])]
class LedgerAccount extends Model
{
    use TracksCompany;

    protected function casts(): array
    {
        return ['type' => LedgerAccountType::class];
    }
}
