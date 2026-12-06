<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Cms\Services\CmsService;
use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public CMS reads — live (published + in-window) content only, cached by
 * the service's version-bumped keys so publishes land without a redeploy.
 */
class PublicCmsController extends Controller
{
    public function __construct(private readonly CmsService $cms) {}

    public function index(Request $request, string $type, CompanyContext $context): JsonResponse
    {
        abort_unless(in_array($type, CmsContent::TYPES, true), 404);

        return response()->json([
            'data' => $this->cms->liveContents($this->companyId($context), $type),
        ]);
    }

    public function show(string $slug, CompanyContext $context): JsonResponse
    {
        $page = $this->cms->livePage($this->companyId($context), $slug);
        abort_if($page === null, 404);

        return response()->json(['data' => $page]);
    }

    private function companyId(CompanyContext $context): int
    {
        $id = $context->companyId();
        abort_if($id === null, 400, 'No company context.');

        return $id;
    }
}
