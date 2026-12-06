<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Staff payment console: search, detail, offline capture, refund. */
class AdminPaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request, CompanyContext $ctx): JsonResponse
    {
        $q = Payment::query()->with('booking:id,pnr,contact_email,total_minor,currency_code')
            ->latest('id');

        if ($s = $request->query('q')) {
            $q->where(function ($w) use ($s): void {
                $w->where('reference', 'like', "%{$s}%")
                    ->orWhere('provider_ref', 'like', "%{$s}%")
                    ->orWhereHas('booking', fn ($b) => $b->where('pnr', 'like', strtoupper("%{$s}%")));
            });
        }
        foreach (['status', 'provider'] as $f) {
            if ($v = $request->query($f)) {
                $q->where($f, $v);
            }
        }

        return JsonResource::collection(
            $q->paginate((int) $request->query('per_page', 25))
        )->response();
    }

    public function show(Payment $payment): JsonResponse
    {
        $payment->load(['booking.passengers', 'booking.segments', 'fraudReviews']);

        return response()->json(['data' => $payment]);
    }

    /**
     * Staff receipt capture — under threshold settles immediately;
     * over threshold stages a maker-checker approval (202).
     */
    public function captureOffline(Booking $booking, Request $request, CompanyContext $ctx): JsonResponse
    {
        $v = $request->validate([
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        [$payment, $staged] = $this->payments->recordOffline(
            $booking, $request->user() ?? abort(401), $v['note'] ?? null, $ctx->branchId(),
        );

        return response()->json([
            'data' => $payment,
            'meta' => ['staged_for_approval' => $staged],
        ], $staged ? 202 : 201);
    }

    public function refund(Payment $payment, Request $request): JsonResponse
    {
        $v = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => $this->payments->refund(
            $payment, $request->user() ?? abort(401), $v['reason'] ?? null,
        )]);
    }
}
