<?php

/**
 * E2E fixture — Phase 14 CMS. Idempotent: upserts one published banner,
 * offer, faq and info page for the SKYGO company. Run:
 *   php e2e_cms_setup.php
 */

use App\Domain\Cms\Services\CmsService;
use App\Models\CmsContent;
use App\Models\Company;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$tag = getenv('E2E_TAG') ?: '';
$company = Company::query()->where('code', 'SKYGO')->firstOrFail();
$cms = app(CmsService::class);

$fixtures = [
    ['type' => 'banner', 'title' => "E2E Banner{$tag}",
        'payload' => ['tag' => 'e2e', 'subtitle' => 'Playwright-visible banner', 'cta_label' => 'Go', 'cta_url' => '/offers'],
        'sort_order' => 1],
    ['type' => 'offer', 'title' => "E2E Offer{$tag}",
        'payload' => ['tag' => 'e2e-deal', 'body' => 'Fixture offer body', 'cta_label' => 'Book', 'cta_url' => '/'],
        'sort_order' => 1],
    ['type' => 'faq', 'title' => "E2E FAQ Question{$tag}",
        'payload' => ['body' => 'Fixture answer text'],
        'sort_order' => 1],
    ['type' => 'page', 'slug' => 'e2e-cms-page'.$tag, 'title' => "E2E Policy Page{$tag}",
        'payload' => ['subtitle' => 'From the CMS', 'body' => "Line one.\n\nLine two."],
        'sort_order' => 1],
];

foreach ($fixtures as $f) {
    $row = CmsContent::query()->withoutGlobalScopes()
        ->where('company_id', $company->id)
        ->where('type', $f['type'])
        ->where('title', $f['title'])
        ->first()
        ?? new CmsContent($f + ['company_id' => $company->id, 'status' => 'draft']);
    $row->fill($f);
    $cms->save($row, null);
    if ($row->status !== 'published') {
        $row->publish_at = null;
        $row->unpublish_at = null;
        $cms->publish($row, null);
    }
    echo "{$f['type']} #{$row->id} {$row->status}\n";
}
