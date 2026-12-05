<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingClassRequest;
use App\Http\Requests\UpdateBookingClassRequest;
use App\Http\Resources\BookingClassResource;
use App\Models\BookingClass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingClassController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = BookingClass::query()
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q2) use ($request): void {
                $q2->where('code', 'like', '%'.$request->query('search').'%')
                    ->orWhere('name', 'like', '%'.$request->query('search').'%');
            }))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('cabin'), fn ($q) => $q->where('cabin', $request->query('cabin')))
            ->orderBy('cabin')->orderBy('sort_order')
            ->paginate((int) $request->input('per_page', 50))
            ->withQueryString();

        return BookingClassResource::collection($rows)->response();
    }

    public function store(StoreBookingClassRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['code'] = strtoupper($data['code']);
        $row = BookingClass::query()->create($data);
        $row->refresh();

        return (new BookingClassResource($row))->response()->setStatusCode(201);
    }

    public function show(BookingClass $bookingClass): JsonResponse
    {
        return (new BookingClassResource($bookingClass))->response();
    }

    public function update(UpdateBookingClassRequest $request, BookingClass $bookingClass): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
        }
        $bookingClass->update($data);

        return (new BookingClassResource($bookingClass->refresh()))->response();
    }

    public function destroy(BookingClass $bookingClass): JsonResponse
    {
        if ($bookingClass->inventory()->exists()) {
            return response()->json([
                'error' => ['code' => 'CLASS_IN_USE', 'message' => 'Class has flight allocations — deactivate it instead.'],
            ], 422);
        }
        $bookingClass->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
