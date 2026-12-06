<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ledger\Services\ReconciliationService;
use App\Http\Controllers\Controller;
use App\Models\ReconciliationRun;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminReconciliationController extends Controller
{
    public function __construct(private readonly ReconciliationService $recon) {}

    public function index(Request $request): JsonResponse
    {
        $q = ReconciliationRun::query()->latest('day');
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return JsonResource::collection(
            $q->paginate((int) $request->query('per_page', 31))
        )->response();
    }

    /** Run reconciliation for a day on demand. */
    public function run(Request $request): JsonResponse
    {
        $v = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = isset($v['day']) ? CarbonImmutable::parse($v['day']) : null;

        return response()->json(['data' => $this->recon->run($day)], 201);
    }
}
