<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company_id', 'day', 'expected_minor', 'posted_minor', 'diff_minor', 'status', 'detail', 'ran_at'])]
class ReconciliationRun extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['day' => 'date', 'detail' => 'array', 'ran_at' => 'datetime'];
    }
}
