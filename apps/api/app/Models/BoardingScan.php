<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Checkin\Enums\ScanResult;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id', 'boarding_pass_id', 'code', 'flight_id', 'gate', 'agent_id',
    'result', 'client_event_id', 'scanned_at',
])]
class BoardingScan extends Model
{
    use BelongsToCompany;
    use Prunable;

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('operations.retention.boarding_scans_days', 365);

        return static::query()->withoutGlobalScopes()
            ->where('created_at', '<', now('UTC')->subDays($days));
    }

    /** @return BelongsTo<BoardingPass, $this> */
    public function pass(): BelongsTo
    {
        return $this->belongsTo(BoardingPass::class, 'boarding_pass_id');
    }

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'result' => ScanResult::class,
            'scanned_at' => 'datetime',
        ];
    }
}
