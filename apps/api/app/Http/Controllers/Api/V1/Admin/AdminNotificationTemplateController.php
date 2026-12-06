<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationTemplate;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminNotificationTemplateController extends Controller
{
    public function index(Request $request, CompanyContext $ctx): JsonResponse
    {
        // Templates are global (company_id NULL = fallback for every company)
        // or company-owned: staff see own + global; super-admin unscoped sees all.
        $q = NotificationTemplate::query()
            ->when($ctx->companyId() !== null, fn ($b) => $b->where(fn ($w) => $w
                ->where('company_id', $ctx->companyId())
                ->orWhereNull('company_id')))
            ->orderBy('key')->orderBy('channel');
        if ($k = $request->query('key')) {
            $q->where('key', 'like', "%{$k}%");
        }

        return JsonResource::collection(
            $q->paginate((int) $request->query('per_page', 50))
        )->response();
    }

    public function store(Request $request, CompanyContext $ctx): JsonResponse
    {
        $v = $this->rules($request);
        $tpl = NotificationTemplate::query()->create($v + ['company_id' => $ctx->companyId()]);

        return response()->json(['data' => $tpl], 201);
    }

    public function update(NotificationTemplate $notificationTemplate, Request $request, CompanyContext $ctx): JsonResponse
    {
        // Company staff edit only their company's templates; global templates
        // are editable only with no company selected (super-admin context).
        $owned = $ctx->companyId() === null
            ? $notificationTemplate->company_id === null
            : (int) $notificationTemplate->company_id === $ctx->companyId();
        abort_unless($owned, 404);

        $notificationTemplate->update($this->rules($request, true));

        return response()->json(['data' => $notificationTemplate->refresh()]);
    }

    /** @return array<string, mixed> */
    private function rules(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'key' => [$req, 'string', 'max:60'],
            'channel' => [$req, 'in:email,sms'],
            'locale' => ['sometimes', 'string', 'max:8'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => [$req, 'string'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
