<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Display defaults every authenticated screen needs (currency, precision,
 * timezone, date format, locale). Company-scoped values override globals.
 * Not gated by settings.manage — these are read-by-all display prefs.
 */
class DisplaySettingsController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context): JsonResponse
    {
        $global = Setting::query()->whereNull('company_id')->pluck('value', 'key');
        $company = $context->companyId() !== null
            ? Setting::query()->where('company_id', $context->companyId())->pluck('value', 'key')
            : collect();

        $merged = $global->merge($company);

        return response()->json([
            'data' => [
                'currency' => $merged->get('currency', 'USD'),
                'currency_precision' => (int) $merged->get('currency_precision', 2),
                'timezone' => $merged->get('timezone', 'UTC'),
                'date_format' => $merged->get('date_format', 'd M Y'),
                'locale' => $merged->get('locale', 'en'),
            ],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
