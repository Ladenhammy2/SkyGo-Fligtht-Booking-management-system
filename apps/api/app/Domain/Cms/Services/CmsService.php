<?php

declare(strict_types=1);

namespace App\Domain\Cms\Services;

use App\Models\CmsContent;
use App\Models\CmsContentRevision;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * CMS lifecycle — every mutation snapshots the prior row into
 * `cms_content_revisions` (diff + revert), and publishing flushes the
 * public cache namespace so new content serves without a redeploy.
 */
final class CmsService
{
    public const CACHE_KEY = 'cms.public';

    /** Create or update a draft; status stays as-is unless publish() is called. */
    public function save(CmsContent $content, ?User $actor = null): CmsContent
    {
        return DB::transaction(function () use ($content, $actor): CmsContent {
            $content->save();
            $this->snapshot($content, $actor);

            return $content;
        });
    }

    /** Publish (or schedule) — flips status, stamps audit, busts public cache. */
    public function publish(CmsContent $content, ?User $actor): CmsContent
    {
        return DB::transaction(function () use ($content, $actor): CmsContent {
            $content->forceFill([
                'status' => 'published',
                'published_at' => now('UTC'),
                'published_by' => $actor?->id,
            ])->save();
            $this->snapshot($content, $actor);
            $this->bust($content->company_id);

            return $content;
        });
    }

    public function unpublish(CmsContent $content, ?User $actor): CmsContent
    {
        return DB::transaction(function () use ($content, $actor): CmsContent {
            $content->forceFill(['status' => 'archived'])->save();
            $this->snapshot($content, $actor);
            $this->bust($content->company_id);

            return $content;
        });
    }

    /** Restore an earlier revision's title/slug/payload (keeps status draft). */
    public function revert(CmsContent $content, CmsContentRevision $revision, ?User $actor): CmsContent
    {
        abort_if((int) $revision->cms_content_id !== (int) $content->id, 422,
            'Revision does not belong to this content.');

        return DB::transaction(function () use ($content, $revision, $actor): CmsContent {
            $content->forceFill([
                'title' => $revision->title,
                'slug' => $revision->slug,
                'payload' => $revision->payload,
                'status' => 'draft',
            ])->save();
            $this->snapshot($content, $actor);
            $this->bust($content->company_id);

            return $content;
        });
    }

    /** Public-facing payload for one type, cached per company until publish. */
    /** @return list<array<string, mixed>> */
    public function liveContents(int $companyId, string $type): array
    {
        /** @var list<array<string, mixed>> $cached */
        $cached = Cache::remember($this->key($companyId, $type), 300,
            fn () => CmsContent::query()->live()
                ->where('company_id', $companyId)->where('type', $type)
                ->orderBy('sort_order')->orderByDesc('published_at')
                ->get(['id', 'type', 'slug', 'title', 'payload', 'sort_order'])
                ->toArray());

        return $cached;
    }

    /** @return array<string, mixed>|null */
    public function livePage(int $companyId, string $slug): ?array
    {
        /** @var array<string, mixed>|null */
        return Cache::remember($this->key($companyId, "page.{$slug}"), 300,
            fn () => CmsContent::query()->live()
                ->where('company_id', $companyId)->where('type', 'page')->where('slug', $slug)
                ->first(['id', 'type', 'slug', 'title', 'payload', 'sort_order'])
                ?->toArray());
    }

    /** Append-only history row — captures the post-save state. */
    private function snapshot(CmsContent $content, ?User $actor): void
    {
        $next = (int) ($content->revisions()->max('revision') ?? 0) + 1;
        CmsContentRevision::query()->create([
            'company_id' => $content->company_id,
            'cms_content_id' => $content->id,
            'revision' => $next,
            'title' => $content->title,
            'slug' => $content->slug,
            'payload' => $content->payload,
            'status' => $content->status,
            'saved_by' => $actor?->id,
        ]);
    }

    /**
     * Publish-versioned cache keys: bust() bumps the version, orphaning
     * every prior key at once — prefix deletion isn't portable across
     * cache stores, a version counter is.
     */
    private function version(?int $companyId): int
    {
        return (int) Cache::get(self::CACHE_KEY.".ver.{$companyId}", 0);
    }

    private function key(?int $companyId, string $suffix): string
    {
        return self::CACHE_KEY.".{$companyId}.v{$this->version($companyId)}.{$suffix}";
    }

    private function bust(?int $companyId): void
    {
        Cache::put(self::CACHE_KEY.".ver.{$companyId}", $this->version($companyId) + 1, 86400);
    }
}
