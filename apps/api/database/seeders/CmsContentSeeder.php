<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cms\Services\CmsService;
use App\Models\CmsContent;
use App\Models\Company;
use Illuminate\Database\Seeder;

/**
 * Real homepage CMS content — faq entries, the promo banner and offer
 * cards. Idempotent by (type, slug); publishes via CmsService so the
 * public /cms/* caches bust on reseed. Run:
 *   php artisan db:seed --class=CmsContentSeeder
 */
class CmsContentSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string}> [slug, question, answer] */
    private const FAQS = [
        ['faq-baggage-allowance',
            'What baggage is included in my fare?',
            'It depends on the fare type you choose. Economy Promo includes one 23kg checked bag plus a 7kg cabin bag. Economy Flex includes two 23kg checked bags plus a 7kg cabin bag. Business includes two 32kg checked bags, a 10kg cabin bag and priority baggage handling. Extra 23kg bags can be added at checkout or later in Manage booking.'],
        ['faq-change-cancel',
            'Can I change or cancel my flight?',
            'Yes — Flex and Business fares change for free and are refundable (any fare difference applies). Economy Promo fares change for a fee from $75 and are non-refundable. Manage changes yourself in Manage booking, or contact the Juba team any time.'],
        ['faq-extras',
            'How do I add bags, meals, a hotel or a transfer?',
            'Pick them during checkout, or add them later in Manage booking before departure. SkyGo sells extra bags, hot meals, lounge access, priority boarding, sports equipment, Juba airport transfers, partner hotel nights and rental cars.'],
        ['faq-manage-booking',
            'How do I manage my booking?',
            'Open Manage booking with your PNR (six-letter code from your confirmation) and surname. From there you can pick seats, add extras, change your flight, check refundability and request assistance.'],
        ['faq-airport-time',
            'When should I arrive at the airport?',
            'Arrive at least 3 hours before international departures and 2 hours before domestic and regional flights. Lounges close 3 hours before departure and hot meals must be pre-ordered at least 24 hours ahead.'],
        ['faq-payment',
            'How can I pay for my booking?',
            'Pay online by card, mobile money, or in cash at the Juba airport counter. Your seat is held while payment completes — finish it before the hold timer runs out.'],
        ['faq-miles',
            'Do I earn miles on SkyGo flights?',
            'Every fare earns miles on the distance flown: Economy Promo earns 50%, Economy Flex earns 100% and Business earns 150%. Your miles total appears on your booking confirmation.'],
        ['faq-seat-selection',
            'Is seat selection included?',
            'Seat selection is free on Flex and Business fares and paid on Economy Promo. Choose your seat during booking or any time afterwards in Manage booking, subject to availability.'],
    ];

    /** Homepage promo strip — only banners[0] renders. */
    private const BANNERS = [
        ['home-banner-dubai',
            'Now flying Juba to Dubai',
            ['tag' => 'New route', 'subtitle' => 'Economy Promo, Flex and Business on every flight — business cabin on the 737.',
                'cta_label' => 'Explore Dubai', 'cta_url' => '/destinations/dubai'],
            1],
    ];

    /** /offers page — offers[0] is the hero, the rest render as cards. */
    private const OFFERS = [
        ['offer-regional-fares',
            'Economy Promo fares across the network',
            ['tag' => 'Deal', 'body' => 'Juba to Wau, Entebbe, Nairobi and beyond — search any route and Economy Promo prices apply automatically at checkout.',
                'cta_label' => 'Browse destinations →', 'cta_url' => '/destinations'],
            1],
        ['offer-dubai-business',
            'Business cabin to Dubai',
            ['tag' => 'Premium', 'body' => 'The full cabin on JUB–DXB — two 32kg bags, free changes, refundable fare and priority everything.',
                'cta_label' => 'Compare fares →', 'cta_url' => '/info/fares'],
            2],
    ];

    public function run(): void
    {
        $company = Company::query()->where('code', 'SKYGO')->firstOrFail();
        $cms = app(CmsService::class);

        $this->seed($cms, $company->id, 'faq', array_map(
            fn (int $i, array $f): array => [
                'slug' => $f[0], 'title' => $f[1],
                'payload' => ['body' => $f[2]], 'sort_order' => $i + 1,
            ],
            array_keys(self::FAQS), self::FAQS,
        ));
        $this->seed($cms, $company->id, 'banner', array_map(
            fn (array $b): array => [
                'slug' => $b[0], 'title' => $b[1],
                'payload' => $b[2], 'sort_order' => $b[3],
            ], self::BANNERS,
        ));
        $this->seed($cms, $company->id, 'offer', array_map(
            fn (array $o): array => [
                'slug' => $o[0], 'title' => $o[1],
                'payload' => $o[2], 'sort_order' => $o[3],
            ], self::OFFERS,
        ));
    }

    /** @param list<array{slug: string, title: string, payload: array, sort_order: int}> $rows */
    private function seed(CmsService $cms, int $companyId, string $type, array $rows): void
    {
        foreach ($rows as $data) {
            $row = CmsContent::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('type', $type)
                ->where('slug', $data['slug'])
                ->first()
                ?? new CmsContent(['company_id' => $companyId, 'type' => $type, 'status' => 'draft']);
            $row->fill($data);
            $cms->save($row, null);
            if ($row->status !== 'published') {
                $row->publish_at = null;
                $row->unpublish_at = null;
                $cms->publish($row, null);
            }
        }
    }
}
