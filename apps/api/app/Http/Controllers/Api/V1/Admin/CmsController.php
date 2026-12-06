<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Cms\Services\CmsService;
use App\Http\Controllers\Controller;
use App\Models\CmsContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Validator;

class CmsController extends Controller
{
    public function __construct(private readonly CmsService $cms) {}

    public function index(Request $request): JsonResponse
    {
        $items = CmsContent::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('search'), fn ($q) => $q->where('title', 'like', '%'.$request->query('search').'%'))
            ->withCount('revisions')
            ->orderBy('type')->orderBy('sort_order')->orderByDesc('updated_at')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return JsonResource::collection($items)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateContent($request);
        $content = new CmsContent($data);
        $content->status = 'draft';
        $this->cms->save($content, $request->user());

        return response()->json(['data' => $content], 201);
    }

    public function show(CmsContent $cmsContent): JsonResponse
    {
        $cmsContent->load(['revisions' => fn ($q) => $q->orderByDesc('revision')->limit(30), 'publisher']);

        return response()->json(['data' => $cmsContent]);
    }

    public function update(Request $request, CmsContent $cmsContent): JsonResponse
    {
        $data = $this->validateContent($request, $cmsContent);
        $cmsContent->fill($data);
        $this->cms->save($cmsContent, $request->user());

        return response()->json(['data' => $cmsContent->refresh()]);
    }

    public function publish(Request $request, CmsContent $cmsContent): JsonResponse
    {
        $data = Validator::validate($request->all(), [
            'publish_at' => ['nullable', 'date'],
            'unpublish_at' => ['nullable', 'date', 'after:publish_at'],
        ]);
        if (array_key_exists('publish_at', $data)) {
            $cmsContent->publish_at = $data['publish_at'];
        }
        if (array_key_exists('unpublish_at', $data)) {
            $cmsContent->unpublish_at = $data['unpublish_at'];
        }

        return response()->json(['data' => $this->cms->publish($cmsContent, $request->user())]);
    }

    public function unpublish(Request $request, CmsContent $cmsContent): JsonResponse
    {
        return response()->json(['data' => $this->cms->unpublish($cmsContent, $request->user())]);
    }

    public function revert(Request $request, CmsContent $cmsContent, int $revision): JsonResponse
    {
        $rev = $cmsContent->revisions()->where('revision', $revision)->firstOrFail();

        return response()->json(['data' => $this->cms->revert($cmsContent, $rev, $request->user())]);
    }

    public function destroy(CmsContent $cmsContent): JsonResponse
    {
        $cmsContent->delete();

        return response()->json(['data' => null]);
    }

    /** @return array<string, mixed> */
    private function validateContent(Request $request, ?CmsContent $existing = null): array
    {
        return Validator::validate($request->all(), [
            'type' => [$existing === null ? 'required' : 'sometimes', 'in:'.implode(',', CmsContent::TYPES)],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/'],
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'payload' => ['nullable', 'array'],
            'publish_at' => ['nullable', 'date'],
            'unpublish_at' => ['nullable', 'date', 'after:publish_at'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'locale' => ['nullable', 'string', 'max:10'],
        ]);
    }
}
