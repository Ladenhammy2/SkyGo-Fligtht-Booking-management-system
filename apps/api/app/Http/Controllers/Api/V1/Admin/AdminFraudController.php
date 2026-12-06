<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\FraudReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminFraudController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = FraudReview::query()->with('payment:id,reference,booking_id,amount_minor,provider,status')
            ->latest('id');
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        } else {
            $q->where('status', 'open');
        }

        return JsonResource::collection(
            $q->paginate((int) $request->query('per_page', 25))
        )->response();
    }

    /** clear = false positive; confirm = real fraud, stays flagged. */
    public function resolve(FraudReview $fraudReview, Request $request): JsonResponse
    {
        $v = $request->validate(['decision' => ['required', 'in:cleared,confirmed']]);

        $flipped = FraudReview::query()
            ->where('id', $fraudReview->id)
            ->where('status', 'open')
            ->update([
                'status' => $v['decision'],
                'resolved_by' => $request->user()?->id,
                'resolved_at' => now('UTC'),
            ]);
        abort_if($flipped === 0, 422, 'Already resolved.');

        return response()->json(['data' => $fraudReview->refresh()]);
    }
}
