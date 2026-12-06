<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerAccount;
use App\Models\LedgerJournal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminLedgerController extends Controller
{
    public function accounts(): JsonResponse
    {
        return response()->json(['data' => LedgerAccount::query()->orderBy('code')->get()]);
    }

    public function journals(Request $request): JsonResponse
    {
        $q = LedgerJournal::query()->with('entries.account')->latest('id');
        foreach (['source', 'booking_id', 'payment_id'] as $f) {
            if ($v = $request->query($f)) {
                $q->where($f, $v);
            }
        }
        if ($d = $request->query('day')) {
            $q->whereDate('booked_at', $d);
        }

        return JsonResource::collection(
            $q->paginate((int) $request->query('per_page', 25))
        )->response();
    }
}
