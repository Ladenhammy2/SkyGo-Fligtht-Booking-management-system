<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToBranch;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\StaffInviteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['company_id', 'branch_id', 'email', 'name', 'role', 'token', 'invited_by', 'accepted_at', 'expires_at'])]
class StaffInvite extends Model
{
    /** @use HasFactory<StaffInviteFactory> */
    use Auditable, BelongsToBranch, BelongsToCompany, HasFactory;

    /** @return list<string> */
    public function auditExcludedAttributes(): array
    {
        return ['token'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{plain: string, invite: static}
     */
    public static function issue(array $attributes): array
    {
        $plain = Str::random(48);
        $attributes['token'] = hash('sha256', $plain);
        $attributes['expires_at'] ??= now()->addDays(7);

        /** @var static $invite */
        $invite = static::query()->create($attributes);

        return ['plain' => $plain, 'invite' => $invite];
    }

    public static function findByToken(string $plain): ?static
    {
        /** @var static|null */
        return static::query()
            ->withoutGlobalScope('company')
            ->where('token', hash('sha256', $plain))
            ->first();
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
