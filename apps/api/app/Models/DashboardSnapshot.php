<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property CarbonImmutable|null $stat_date */
#[Fillable([
    'company_id', 'stat_date', 'bookings', 'revenue_minor', 'pax',
    'seats_sold', 'capacity', 'departures', 'delayed_deps', 'avg_delay_min',
    'payments_pending', 'payments_failed', 'top_routes',
])]
class DashboardSnapshot extends Model
{
    use BelongsToCompany;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'stat_date' => 'immutable_date',
            'top_routes' => 'array',
        ];
    }
}
