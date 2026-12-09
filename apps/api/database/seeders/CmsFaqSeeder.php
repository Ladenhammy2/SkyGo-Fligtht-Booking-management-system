<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cms\Services\CmsService;
use App\Models\CmsContent;
use App\Models\Company;
use Illuminate\Database\Seeder;

/**
 * Real homepage FAQs (CMS `faq` type) — title is the question,
 * payload.body the answer. Idempotent by slug; publishes via CmsService
 * so the public /cms/faq cache busts on reseed. Run:
 *   php artisan db:seed --class=CmsFaqSeeder
 */
class CmsFaqSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string}> [slug, question, answer] */
    private const FAQS = [
        ['faq-baggage-allowance',
            'What baggage is included in my fare?',
            'It depends on the family you choose. Saver includes one 23kg checked bag plus a 7kg cabin bag. Flex includes two 23kg checked bags plus a 7kg cabin bag. Business includes two 32kg checked bags, a 10kg cabin bag and priority baggage handling. Extra 23kg bags can be added at checkout or later in Manage booking.'],
        ['faq-change-cancel',
            'Can I change or cancel my flight?',
            'Yes — Flex and Business fares change for free and are refundable (any fare difference applies). Saver fares change for a fee from $75 and are non-refundable. Manage changes yourself in Manage booking, or contact the Juba team any time.'],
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
            'Every fare earns miles on the distance flown: Saver earns 50%, Flex earns 100% and Business earns 150%. Your miles total appears on your booking confirmation.'],
        ['faq-seat-selection',
            'Is seat selection included?',
            'Seat selection is free on Flex and Business fares and paid on Saver. Choose your seat during booking or any time afterwards in Manage booking, subject to availability.'],
    ];

    public function run(): void
    {
        $company = Company::query()->where('code', 'SKYGO')->firstOrFail();
        $cms = app(CmsService::class);

        foreach (self::FAQS as $i => [$slug, $question, $answer]) {
            $row = CmsContent::query()->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('type', 'faq')
                ->where('slug', $slug)
                ->first()
                ?? new CmsContent(['company_id' => $company->id, 'type' => 'faq', 'status' => 'draft']);
            $row->fill([
                'slug' => $slug,
                'title' => $question,
                'payload' => ['body' => $answer],
                'sort_order' => $i + 1,
            ]);
            $cms->save($row, null);
            if ($row->status !== 'published') {
                $row->publish_at = null;
                $row->unpublish_at = null;
                $cms->publish($row, null);
            }
        }
    }
}
