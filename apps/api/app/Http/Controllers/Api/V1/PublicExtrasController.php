<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Ancillary;
use Illuminate\Http\JsonResponse;

/**
 * Public extras showcase for the marketing site — product names,
 * categories and "from" prices only. No booking data involved; the
 * model's company global scope applies like every public master-data read.
 * Seat fees are excluded — they sell through the seat map, not as extras.
 */
class PublicExtrasController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $items = Ancillary::query()
            ->where('status', 'active')
            ->where('category', '!=', 'seat_fee')
            ->with(['prices' => fn ($q) => $q->where('status', 'active')->whereNull('seat_type')])
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(function (Ancillary $a): ?array {
                // "from" = cheapest standalone price. Class-scoped rows only
                // count when nothing else exists — they mean "included with fare".
                $from = $a->prices->whereNull('booking_class_id')->sortBy('amount_minor')->first()
                    ?? $a->prices->sortBy('amount_minor')->first();
                if ($a->priced && $from === null) {
                    return null; // unpriced product — nothing honest to advertise
                }

                return [
                    'code' => $a->code,
                    'name' => $a->name,
                    'category' => $a->category->value,
                    'per' => $a->per->value,
                    'description' => $a->description,
                    'refundable' => (bool) $a->refundable,
                    'from_minor' => $a->priced ? (int) $from->amount_minor : null,
                    'currency_code' => $from?->currency_code ?? 'USD',
                ];
            })
            ->filter()
            ->values();

        return response()->json(['data' => $items]);
    }
}
