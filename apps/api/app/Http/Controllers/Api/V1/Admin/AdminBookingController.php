<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ancillaries\Services\AncillaryService;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Services\BookingService;
use App\Domain\Documents\DocumentService;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Servicing\Services\RefundService;
use App\Domain\Servicing\Services\ServicingService;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingCreateRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\RefundRequest;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Staff side: booking search (PNR/name/email/phone/flight) + detail with
 * the 3-status timeline + per-state actions + create-on-behalf
 * (branch-attributed) + Phase 10 servicing tools (timeline/notes/name
 * corrections/void/refunds/resend).
 */
class AdminBookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly ServicingService $servicing,
        private readonly RefundService $refunds,
        private readonly NotificationService $notifications,
        private readonly DocumentService $documents,
    ) {}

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
        return new BookingResource($this->loadDetail(Booking::query()->findOrFail($id)));
    }

    /** Full timeline: status events + staff/system notes + refunds. */
    public function timeline(int $id): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);
        $booking->loadMissing('statusEvents.actor');

        return response()->json([
            'data' => [
                'events' => $booking->statusEvents->map(fn ($e) => [
                    'from' => $e->from_status, 'to' => $e->to_status,
                    'actor' => $e->actor?->name, 'reason' => $e->reason,
                    'at' => $e->created_at?->toISOString(),
                ])->all(),
                'notes' => BookingNote::query()->where('booking_id', $booking->id)
                    ->with('author')->latest('id')->get()->map(fn ($n) => [
                        'id' => $n->id, 'kind' => $n->kind, 'body' => $n->body,
                        'user' => $n->author?->name, 'at' => $n->created_at?->toISOString(),
                    ])->all(),
                'refunds' => RefundRequest::query()->where('booking_id', $booking->id)
                    ->latest('id')->get()->map(fn ($r) => [
                        'id' => $r->id, 'reference' => $r->reference,
                        'status' => $r->status->value, 'kind' => $r->kind,
                        'method' => $r->method, 'amount_minor' => $r->amount_minor,
                        'fee_minor' => $r->fee_minor, 'voucher' => $r->voucher?->code,
                        'processed_at' => $r->processed_at?->toISOString(),
                    ])->all(),
            ],
        ]);
    }

    /** create-on-behalf — staff's branch attributed automatically */
    public function store(BookingCreateRequest $request, CompanyContext $context): BookingResource
    {
        $v = $request->validated();
        $booking = $this->bookings->createDraft(
            array_values(array_map('intval', $v['flights'])),
            array_values(array_map('intval', $v['classes'])),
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

    /** Cancel any cancellable state — confirmed goes through the refund engine. */
    public function cancel(int $id, Request $request): BookingResource|JsonResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:190']]);
        $booking = Booking::query()->findOrFail($id);

        if ($booking->status === BookingStatus::Confirmed) {
            [$fresh, $refund] = $this->servicing->cancelBooking(
                $booking, $request->user(), $request->string('reason')->toString() ?: null);

            return response()->json([
                'data' => new BookingResource($fresh),
                'refund' => $refund !== null ? [
                    'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
                    'status' => $refund->status->value,
                    'staged' => $refund->approval_request_id !== null,
                ] : null,
            ]);
        }

        return new BookingResource($this->bookings->cancel(
            $booking, $request->user(), $request->string('reason')->toString() ?: null,
        ));
    }

    /** Staff note on the timeline. */
    public function note(int $id, Request $request): JsonResponse
    {
        $v = $request->validate(['body' => ['required', 'string', 'max:480']]);
        $booking = Booking::query()->findOrFail($id);
        $note = BookingNote::query()->create([
            'company_id' => $booking->company_id,
            'booking_id' => $booking->id,
            'user_id' => $request->user()?->id,
            'kind' => 'note',
            'body' => $v['body'],
        ]);

        return response()->json(['data' => ['id' => $note->id]], 201);
    }

    /** Name correction — audited, staff-only. */
    public function renamePassenger(int $id, int $passenger, Request $request): JsonResponse
    {
        $v = $request->validate([
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'title' => ['nullable', 'string', 'max:10'],
        ]);
        $pax = $this->servicing->renamePassenger(
            Booking::query()->findOrFail($id), $passenger, $v, $request->user());

        return response()->json(['data' => [
            'id' => $pax->id, 'first_name' => $pax->first_name, 'last_name' => $pax->last_name,
        ]]);
    }

    /** 24h void — full refund, no fee, provider rail. */
    public function void(int $id, Request $request): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);
        $cap = $this->refunds->refundability($booking);
        abort_unless($cap['within_24h'], 422, 'Void window is 24h from purchase.');
        abort_if($cap['refundable_minor'] <= 0, 422, 'Nothing settled to void.');

        [$fresh, $refund] = $this->servicing->cancelBooking(
            $booking, $request->user(), '24h void');

        return response()->json([
            'data' => new BookingResource($fresh),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    /** Open a refund request (partial or full, any method). */
    public function refund(int $id, Request $request): JsonResponse
    {
        $v = $request->validate([
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:190'],
            'method' => ['nullable', 'in:provider,manual,voucher'],
        ]);

        $r = $this->refunds->request(
            Booking::query()->findOrFail($id), $request->user(),
            (int) ($v['amount_minor'] ?? 0), $v['reason'] ?? 'staff refund', 'full',
            $v['method'] ?? 'provider',
        );
        abort_if($r === null, 422, 'Nothing refundable under the fare rules.');

        return response()->json(['data' => [
            'reference' => $r->reference, 'amount_minor' => $r->amount_minor,
            'status' => $r->status->value,
            'staged' => $r->approval_request_id !== null,
        ]], 201);
    }

    /** Re-send itinerary/e-ticket/receipt + confirmation emails. */
    public function resend(int $id): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);
        $this->notifications->queueBooking($booking, 'booking_confirmed');
        $this->notifications->queueBooking($booking, 'payment_receipt');
        $this->documents->generateAsync($booking); // refresh PDFs too

        return response()->json(['queued' => true]);
    }

    /** Staff void of an issued EMD inside its void window. */
    public function ancillaryVoid(int $id, int $line, Request $request, AncillaryService $ancillaries): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);
        $row = $booking->ancillaries()->whereKey($line)->firstOrFail();
        $v = $request->validate(['method' => ['nullable', 'in:provider,manual,voucher']]);
        $refund = $ancillaries->voidLine($row, $request->user(), $v['method'] ?? 'provider');

        return response()->json([
            'data' => new BookingResource($this->loadDetail($booking->refresh())),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    /** Staff refund of an issued EMD — product must be refundable. */
    public function ancillaryRefund(int $id, int $line, Request $request, AncillaryService $ancillaries): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);
        $row = $booking->ancillaries()->whereKey($line)->firstOrFail();
        $v = $request->validate(['method' => ['nullable', 'in:provider,manual,voucher']]);
        $refund = $ancillaries->refundLine($row, $request->user(), $v['method'] ?? 'provider');

        return response()->json([
            'data' => new BookingResource($this->loadDetail($booking->refresh())),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    private function loadDetail(Booking $booking): Booking
    {
        return $booking->loadMissing(['segments.flight.route.origin', 'segments.flight.route.destination', 'segments.bookingClass', 'segments.hold.seats', 'passengers', 'ancillaries.ancillary', 'ancillaries.passenger', 'ancillaries.segment', 'statusEvents.actor']);
    }
}
