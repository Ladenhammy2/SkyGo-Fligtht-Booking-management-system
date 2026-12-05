<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Booking\Services\BookingService;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingCreateRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Staff side: booking search (PNR/name/email/phone/flight) + detail with
 * the 3-status timeline + per-state actions + create-on-behalf
 * (branch-attributed).
 */
class AdminBookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $q = Booking::query()
            ->with(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers'])
            ->latest('id');

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], '', $search).'%';
            $q->where(function ($w) use ($like, $search): void {
                $w->where('pnr', 'like', $like)
                    ->orWhere('contact_email', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('passengers', fn ($p) => $p
                        ->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like))
                    ->orWhereHas('segments.flight', fn ($f) => $f
                        ->withoutGlobalScopes()
                        ->where('flight_number', 'like', $like));
                if (ctype_digit($search)) {
                    $w->orWhereHas('segments', fn ($s) => $s->where('flight_id', (int) $search));
                }
            });
        }
        foreach (['status', 'payment_status'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }

        return BookingResource::collection(
            $q->paginate($request->integer('per_page', 20))->appends($request->query())
        );
    }

    public function show(int $id): BookingResource
    {
        return new BookingResource(
            Booking::query()
                ->with(['segments.flight.route.origin', 'segments.flight.route.destination', 'segments.fareFamily', 'segments.hold.seats', 'passengers', 'ancillaries.ancillary', 'statusEvents.actor'])
                ->findOrFail($id)
        );
    }

    /** create-on-behalf — staff's branch attributed automatically */
    public function store(BookingCreateRequest $request, CompanyContext $context): BookingResource
    {
        $v = $request->validated();
        $booking = $this->bookings->createDraft(
            array_values(array_map('intval', $v['flights'])),
            array_values(array_map('intval', $v['families'])),
            [
                'ADT' => (int) ($v['pax']['ADT'] ?? 0),
                'CHD' => (int) ($v['pax']['CHD'] ?? 0),
                'INF' => (int) ($v['pax']['INF'] ?? 0),
            ],
            $v['contact_email'],
            $v['contact_phone'] ?? null,
            $v['reference'] ?? null,
            $request->user(),
            $context->branchId(),
        );

        return new BookingResource($booking);
    }

    public function cancel(int $id, Request $request): BookingResource
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:190']]);

        return new BookingResource($this->bookings->cancel(
            Booking::query()->findOrFail($id),
            $request->user(),
            $request->string('reason')->toString() ?: null,
        ));
    }
}
