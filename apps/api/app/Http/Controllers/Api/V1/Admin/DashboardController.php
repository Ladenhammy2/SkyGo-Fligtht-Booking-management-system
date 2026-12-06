<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Reporting\Services\DashboardService;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboards, CompanyContext $context): JsonResponse
    {
        $company = $context->company();
        abort_if($company === null, 400, 'No company context.');

        return response()->json([
            'data' => $dashboards->kpis($company),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
