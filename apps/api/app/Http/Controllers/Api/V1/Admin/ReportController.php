<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Reporting\Services\ReportService;
use App\Domain\Reporting\Support\XlsxWriter;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /** GET /admin/reports — list available kinds. */
    public function index(): JsonResponse
    {
        return response()->json(['data' => ReportService::KINDS]);
    }

    /** GET /admin/reports/{kind} — run + render JSON/CSV/XLSX. */
    public function show(Request $request, string $kind, CompanyContext $context): JsonResponse|Response
    {
        $data = Validator::validate($request->all(), [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer'],
            'format' => ['nullable', 'in:json,csv,xlsx'],
        ]);

        $company = $context->company();
        abort_if($company === null, 400, 'No company context.');

        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : CarbonImmutable::now('UTC')->subDays(30);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::now('UTC');
        $branch = isset($data['branch_id']) ? (int) $data['branch_id'] : null;

        $report = $this->reports->run($kind, $company, $from, $to, $branch);
        $format = $data['format'] ?? 'json';
        abort_if($format !== 'json' && $request->user()?->can('reports.export') !== true,
            403, 'reports.export required for downloads.');

        if ($format === 'csv') {
            return response($this->reports->csv($report), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$kind}.csv\"",
            ]);
        }
        if ($format === 'xlsx') {
            return response((new XlsxWriter)->write($report, ucfirst($kind)), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$kind}.xlsx\"",
            ]);
        }

        return response()->json([
            'data' => $report,
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
