<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Booking\Enums\PaxType;
use App\Domain\Pricing\Enums\TripType;
use App\Domain\Pricing\Services\PricingService;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteRequest;
use App\Http\Resources\PriceQuoteResource;
use App\Models\Fare;
use App\Models\Flight;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PricingController extends Controller
{
    public function quote(QuoteRequest $request, PricingService $pricing): JsonResponse
    {
        $d = $request->validated();
        $quote = $pricing->quote(
            array_values(array_map('intval', is_array($d['flight_ids']) ? $d['flight_ids'] : [])),
            $d['pax'],
            $d['promo_code'] ?? null,
            isset($d['booking_class_id']) ? (int) $d['booking_class_id'] : null,
        );

        return (new PriceQuoteResource($quote))->response();
    }

    /** Per-day cheapest ADT one-way fare on a route — feeds the fare calendar. */
    public function calendar(Request $request): JsonResponse
    {
        $request->validate([
            'route_id' => ['required', 'integer', 'exists:routes,id'],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $monthParam = $request->query('month');
        $month = Carbon::parse(is_string($monthParam) ? $monthParam : 'now', 'UTC');
        $routeId = (int) $request->query('route_id');

        // days that actually have a scheduled/published flight
        $days = Flight::query()
            ->where('route_id', $routeId)
            ->whereBetween('flight_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->whereIn('status', ['scheduled', 'delayed', 'boarding', 'departed'])
            ->pluck('flight_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->values();

        $fares = Fare::query()
            ->where('route_id', $routeId)
            ->where('status', 'active')
            ->where('pax_type', PaxType::ADT)
            ->orderBy('amount_minor')
            ->get();

        $out = [];
        foreach ($days as $day) {
            $d = Carbon::parse($day);
            $cheapest = $fares
                ->filter(fn (Fare $f): bool => $f->travel_from->lte($d) && $f->travel_to->gte($d))
                ->sortBy(fn (Fare $f): string => $f->trip_type === TripType::OneWay
                    ? '0-'.$f->amount_minor : '1-'.$f->amount_minor)
                ->first();
            if ($cheapest !== null) {
                $out[] = [
                    'date' => $day,
                    'amount_minor' => $cheapest->amount_minor,
                    'currency_code' => $cheapest->currency_code,
                    'booking_class_id' => $cheapest->booking_class_id,
                ];
            }
        }

        return response()->json(['data' => $out]);
    }

    /** ±3-day × booking-class price grid — feeds the Matrix view (shot 2). */
    public function matrix(Request $request): JsonResponse
    {
        $request->validate([
            'route_id' => ['required', 'integer', 'exists:routes,id'],
            'date' => ['required', 'date'],
            'span' => ['sometimes', 'integer', 'min:1', 'max:7'],
        ]);
        $routeId = (int) $request->query('route_id');
        $dateParam = $request->query('date');
        $center = Carbon::parse(is_string($dateParam) ? $dateParam : 'now', 'UTC');
        $span = (int) $request->input('span', 3);

        $dates = collect(range(-$span, $span))
            ->map(fn (int $i): string => $center->copy()->addDays($i)->toDateString());
        $flyingDays = Flight::query()
            ->where('route_id', $routeId)
            ->whereIn('flight_date', $dates->all())
            ->whereIn('status', ['scheduled', 'delayed', 'boarding', 'departed'])
            ->pluck('flight_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->all();

        $fares = Fare::query()
            ->where('route_id', $routeId)
            ->where('status', 'active')
            ->where('pax_type', PaxType::ADT)
            ->where('trip_type', TripType::OneWay)
            ->with('bookingClass:id,code,name')
            ->get()
            ->groupBy('booking_class_id');

        $rows = [];
        foreach ($fares as $classId => $classFares) {
            $cells = [];
            foreach ($dates as $day) {
                if (! in_array($day, $flyingDays, true)) {
                    $cells[] = ['date' => $day, 'amount_minor' => null];

                    continue;
                }
                $d = Carbon::parse($day);
                $min = $classFares
                    ->filter(fn (Fare $f): bool => $f->travel_from->lte($d) && $f->travel_to->gte($d))
                    ->min('amount_minor');
                $cells[] = ['date' => $day, 'amount_minor' => $min];
            }
            $firstFare = $classFares->first();
            $class = $firstFare?->bookingClass;
            if ($firstFare === null || $class === null) {
                continue;
            }
            $rows[] = [
                'booking_class' => [
                    'id' => $classId, 'code' => $class->code, 'name' => $class->name,
                ],
                'currency_code' => $firstFare->currency_code,
                'days' => $cells,
            ];
        }

        return response()->json(['data' => ['route_id' => $routeId, 'classes' => $rows]]);
    }
}
