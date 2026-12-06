<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * System settings — global defaults (company_id NULL) plus per-company
 * overrides. Editors manage the locale/display keys the front ends read
 * via /settings/display; unknown keys pass through as opaque JSON.
 */
class SettingsController extends Controller
{
    public function index(CompanyContext $context): JsonResponse
    {
        $rows = Setting::query()->forScope($context->companyId())
            ->orderByRaw('company_id IS NULL DESC') // globals first
            ->orderBy('key')->get();

        return response()->json(['data' => $rows]);
    }

    public function update(Request $request, CompanyContext $context): JsonResponse
    {
        $data = Validator::validate($request->all(), [
            'key' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_.-]+$/'],
            'value' => ['present'],
            'global' => ['nullable', 'boolean'],
        ]);

        $companyId = ($data['global'] ?? false) ? null : $context->companyId();
        abort_if($companyId === null && ! ($data['global'] ?? false), 400, 'No company context.');

        $row = Setting::put((string) $data['key'], $data['value'], $companyId);

        return response()->json(['data' => $row]);
    }
}
