<?php

namespace App\Models;

use App\Domain\Identity\Enums\BranchType;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'code', 'name', 'type', 'status'])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => BranchType::class,
        ];
    }
}
