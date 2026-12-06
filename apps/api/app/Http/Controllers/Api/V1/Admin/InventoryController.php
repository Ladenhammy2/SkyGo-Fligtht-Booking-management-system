<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Inventory\Actions\ExpireHolds;
use App\Domain\Inventory\Events\SeatAvailabilityChanged;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Network\Enums\FlightSeatStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustInventoryRequest;
use App\Http\Requests\CreateHoldRequest;
use App\Http\Resources\FlightInventoryResource;
use App\Http\Resources\FlightSeatResource;
use App\Http\Resources\HoldResource;
use App\Http\Resources\InventoryAdjustmentResource;
use App\Http\Resources\PaymentExceptionResource;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Hold;
use App\Models\PaymentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function availability(Flight $flight, InventoryService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->availability($flight)]);
    }

    public function inventory(Flight $flight): JsonResponse
    {
        $rows = FlightInventory::query()
            ->where('flight_id', $flight->id)
            ->with('bookingClass')
            ->orderBy('id')
            ->get();

        return FlightInventoryResource::collection($rows)->response();
    }

    public function storeHold(Flight $flight, CreateHoldRequest $request, InventoryService $svc): JsonResponse
    {
        $data = $request->validated();
        // Every line must belong to this flight.
        $invIds = collect((array) $data['lines'])->pluck('flight_inventory_id');
        $valid = FlightInventory::query()
            ->where('flight_id', $flight->id)
            ->whereIn('id', $invIds)
            ->count();
        if ($valid !== $invIds->count()) {
            return response()->json([
                'error' => ['code' => 'INVENTORY_MISMATCH', 'message' => 'One or more inventory rows do not belong to this flight.'],
            ], 422);
        }

        $hold = $svc->createHold(
            $flight,
            $data['lines'],
            array_values(array_map('intval', (array) ($data['seat_ids'] ?? []))),
            $request->user(),
            $data['reference'] ?? null,
            isset($data['ttl_minutes']) ? (int) $data['ttl_minutes'] : null,
        );
        $hold->load(['items', 'seats']);

        return (new HoldResource($hold))->response()->setStatusCode(201);
    }

    public function holds(Flight $flight, Request $request): JsonResponse
    {
        $rows = Hold::query()
            ->where('flight_id', $flight->id)
            ->with(['items', 'seats', 'user'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 25))
            ->withQueryString();

        return HoldResource::collection($rows)->response();
    }

    public function confirmHold(Hold $hold, InventoryService $svc): JsonResponse
    {
        $svc->confirmHold($hold);
        $hold->load(['items', 'seats']);

        return (new HoldResource($hold->refresh()))->response();
    }

    public function releaseHold(Hold $hold, InventoryService $svc): JsonResponse
    {
        $svc->releaseHold($hold);
        $hold->load(['items', 'seats']);

        return (new HoldResource($hold->refresh()))->response();
    }

    /** §6 late-payment hook — re-acquire or queue payment_received_unfulfilled. */
    public function paymentReceived(Hold $hold, InventoryService $svc): JsonResponse
    {
        $ok = $svc->onPaymentReceived($hold);

        return response()->json([
            'data' => [
                'fulfilled' => $ok,
                'status' => $ok ? 'confirmed' : 'queued',
            ],
        ], $ok ? 200 : 202);
    }

    public function adjust(FlightInventory $flightInventory, AdjustInventoryRequest $request, InventoryService $svc): JsonResponse
    {
        Flight::query()->findOrFail($flightInventory->flight_id);
        $data = $request->validated();
        $row = $svc->adjustAuthorized(
            $flightInventory,
            (int) $data['delta'],
            $data['reason'],
            $request->user(),
            (bool) ($data['overbooking'] ?? false),
        );

        return (new FlightInventoryResource($row->load('bookingClass')))->response();
    }

    public function adjustments(FlightInventory $flightInventory): JsonResponse
    {
        Flight::query()->findOrFail($flightInventory->flight_id);
        $rows = $flightInventory->adjustments()->with('user')->orderByDesc('id')->get();

        return InventoryAdjustmentResource::collection($rows)->response();
    }

    public function toggleSeatBlock(FlightSeat $flightSeat): JsonResponse
    {
        Flight::query()->findOrFail($flightSeat->flight_id);
        $seat = $flightSeat;
        $target = $seat->status === FlightSeatStatus::Blocked
            ? FlightSeatStatus::Available : FlightSeatStatus::Blocked;
        $source = $seat->status === FlightSeatStatus::Blocked
            ? FlightSeatStatus::Blocked : FlightSeatStatus::Available;

        $n = FlightSeat::query()->whereKey($seat->getKey())
            ->where('status', $source->value)
            ->update(['status' => $target->value]);

        abort_unless($n === 1, 422, 'Seat cannot be toggled in its current state.');

        $seatsAvailable = FlightSeat::query()
            ->where('flight_id', $seat->flight_id)
            ->where('kind', 'seat')
            ->where('status', FlightSeatStatus::Available->value)
            ->count();
        SeatAvailabilityChanged::dispatch($seat->flight_id, $seatsAvailable);

        $seat->refresh();

        return (new FlightSeatResource($seat))->response();
    }

    public function expireNow(ExpireHolds $expire, Request $request): JsonResponse
    {
        $result = $expire->run(
            (int) $request->input('batch', 100),
            $request->user()->email ?? 'admin',
        );

        return response()->json(['data' => $result]);
    }

    public function exceptions(Request $request): JsonResponse
    {
        $rows = PaymentException::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 25))
            ->withQueryString();

        return PaymentExceptionResource::collection($rows)->response();
    }

    public function resolveException(PaymentException $paymentException, Request $request): JsonResponse
    {
        $request->validate([
            'resolution' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['resolved', 'dismissed'])],
        ]);
        $paymentException->update([
            'status' => $request->input('status', 'resolved'),
            'resolved_by' => $request->user()?->id,
            'resolved_at' => now('UTC'),
            'resolution' => $request->input('resolution'),
        ]);

        return (new PaymentExceptionResource($paymentException))->response();
    }
}
