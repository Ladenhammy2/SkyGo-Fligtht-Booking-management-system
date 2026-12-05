<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationTemplate;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminNotificationTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = NotificationTemplate::query()->orderBy('key')->orderBy('channel');
        if ($k = $request->query('key')) {
            $q->where('key', 'like', "%{$k}%");
        }

        return response()->json($q->paginate((int) $request->query('per_page', 50)));
    }

    public function store(Request $request, CompanyContext $ctx): JsonResponse
    {
        $v = $this->rules($request);
        $tpl = NotificationTemplate::query()->create($v + ['company_id' => $ctx->companyId()]);

        return response()->json(['data' => $tpl], 201);
    }

    public function update(NotificationTemplate $notificationTemplate, Request $request): JsonResponse
    {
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
