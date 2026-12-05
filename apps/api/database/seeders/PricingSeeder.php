<?php

namespace Database\Seeders;

use App\Models\Ancillary;
use App\Models\AncillaryPrice;
use App\Models\BookingClass;
use App\Models\Company;
use App\Models\Discount;
use App\Models\Fare;
use App\Models\FareFamily;
use App\Models\PromoCode;
use App\Models\Route;
use App\Models\TaxRule;
use Illuminate\Database\Seeder;

/**
 * SkyGo commercial catalog: 3 families (Saver/Flex/Business) across the
 * Phase-4 network with ADT/CHD/INF fares, airport taxes, promo, ancillaries.
 */
class PricingSeeder extends Seeder
{
    public function run(): void
    {
        $skygo = Company::query()->where('code', 'SKYGO')->first();
        if ($skygo === null) {
            return;
        }
        $cid = $skygo->id;
        $bc = fn (string $code) => BookingClass::query()
            ->where('company_id', $cid)->where('code', $code)->firstOrFail();

        $saver = FareFamily::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'SAVER'],
            [
                'name' => 'Economy Saver', 'cabin' => 'economy',
                'booking_class_id' => $bc('K')->id,
                'rules' => [
                    'refundable' => false, 'change_fee_minor' => 7500,
                    'baggage_pieces' => 1, 'baggage_weight_kg' => 23,
                    'seat_selection' => 'paid', 'mileage_pct' => 50,
                    'priority_boarding' => false,
                ],
                'sort_order' => 10, 'status' => 'active',
            ]);
        $flex = FareFamily::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'FLEX'],
            [
                'name' => 'Economy Flex', 'cabin' => 'economy',
                'booking_class_id' => $bc('Y')->id,
                'rules' => [
                    'refundable' => true, 'change_fee_minor' => 0,
                    'baggage_pieces' => 2, 'baggage_weight_kg' => 23,
                    'seat_selection' => 'free', 'mileage_pct' => 100,
                    'priority_boarding' => true,
                ],
                'sort_order' => 20, 'status' => 'active',
            ]);
        $biz = FareFamily::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'BIZ'],
            [
                'name' => 'Business', 'cabin' => 'business',
                'booking_class_id' => $bc('J')->id,
                'rules' => [
                    'refundable' => true, 'change_fee_minor' => 0,
                    'baggage_pieces' => 2, 'baggage_weight_kg' => 32,
                    'seat_selection' => 'free', 'mileage_pct' => 150,
                    'priority_boarding' => true,
                ],
                'sort_order' => 30, 'status' => 'active',
            ]);

        // fares: (route code, family → ADT minor) — CHD = 75% ADT, INF = flat 10%
        $grid = [
            'JUB-ADD' => ['SAVER' => 28900, 'FLEX' => 41500, 'BIZ' => 89900],
            'JUB-NBO' => ['SAVER' => 25900, 'FLEX' => 37900, 'BIZ' => 79900],
            'JUB-WUU' => ['SAVER' => 18900, 'FLEX' => 26900, 'BIZ' => 0],
            'JUB-EBB' => ['SAVER' => 21900, 'FLEX' => 31900, 'BIZ' => 64900],
            'JUB-DXB' => ['SAVER' => 42900, 'FLEX' => 59900, 'BIZ' => 129900],
        ];
        $families = ['SAVER' => $saver, 'FLEX' => $flex, 'BIZ' => $biz];
        $mapBc = ['SAVER' => 'K', 'FLEX' => 'Y', 'BIZ' => 'J'];

        foreach ($grid as $pair => $prices) {
            [$o, $d] = explode('-', $pair);
            $route = Route::query()
                ->whereHas('origin', fn ($q) => $q->where('iata_code', $o))
                ->whereHas('destination', fn ($q) => $q->where('iata_code', $d))
                ->first();
            if ($route === null) {
                continue;
            }
            foreach ($prices as $fam => $adtMinor) {
                if ($adtMinor === 0) {
                    continue;
                }
                $family = $families[$fam];
                foreach ([
                    ['ADT', 1.0],
                    ['CHD', 0.75],
                    ['INF', 0.10],
                ] as [$pt, $factor]) {
                    Fare::query()->firstOrCreate(
                        [
                            'route_id' => $route->id,
                            'fare_family_id' => $family->id,
                            'pax_type' => $pt,
                            'trip_type' => 'one_way',
                            'travel_from' => '2026-01-01',
                        ],
                        [
                            'company_id' => $cid,
                            'booking_class_id' => $bc($mapBc[$fam])->id,
                            'currency_code' => 'USD',
                            'amount_minor' => (int) round($adtMinor * $factor),
                            'travel_to' => '2027-12-31',
                            'status' => 'active',
                        ]);
                }
            }
        }

        // taxes
        TaxRule::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'DP'],
            ['name' => 'Departure tax', 'scope' => 'per_pax', 'type' => 'fixed',
                'amount_minor' => 2500, 'rate_bp' => null, 'currency_code' => 'USD',
                'sort_order' => 10, 'status' => 'active']);
        TaxRule::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'SV'],
            ['name' => 'Service fee', 'scope' => 'per_booking', 'type' => 'fixed',
                'amount_minor' => 1500, 'rate_bp' => null, 'currency_code' => 'USD',
                'sort_order' => 20, 'status' => 'active']);
        TaxRule::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'VAT'],
            ['name' => 'Value added tax', 'scope' => 'per_booking', 'type' => 'percent',
                'amount_minor' => null, 'rate_bp' => 1500, 'currency_code' => null,
                'sort_order' => 30, 'status' => 'active']);

        // promo → 10% off base, 500 uses
        $disc = Discount::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'WELCOME'],
            ['name' => 'Welcome 10%', 'type' => 'percent', 'rate_bp' => 1000,
                'amount_minor' => null, 'applies_to' => 'base', 'status' => 'active']);
        PromoCode::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'WELCOME10'],
            ['discount_id' => $disc->id, 'valid_from' => '2026-01-01',
                'valid_to' => '2027-12-31', 'max_uses' => 500, 'status' => 'active']);

        // ancillaries
        $bag = Ancillary::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'XBAG'],
            ['name' => 'Extra bag 23kg', 'category' => 'baggage', 'status' => 'active']);
        AncillaryPrice::query()->firstOrCreate(
            ['ancillary_id' => $bag->id, 'route_id' => null, 'seat_type' => null],
            ['currency_code' => 'USD', 'amount_minor' => 4500, 'status' => 'active']);

        $seat = Ancillary::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'SEAT'],
            ['name' => 'Paid seat selection', 'category' => 'seat_fee', 'status' => 'active']);
        foreach ([['preferred', 1500], ['extra_legroom', 3500]] as [$type, $amt]) {
            AncillaryPrice::query()->firstOrCreate(
                ['ancillary_id' => $seat->id, 'route_id' => null, 'seat_type' => $type],
                ['currency_code' => 'USD', 'amount_minor' => $amt, 'status' => 'active']);
        }

        $meal = Ancillary::query()->firstOrCreate(
            ['company_id' => $cid, 'code' => 'MEAL'],
            ['name' => 'Hot meal', 'category' => 'meal', 'status' => 'active']);
        AncillaryPrice::query()->firstOrCreate(
            ['ancillary_id' => $meal->id, 'route_id' => null, 'seat_type' => null],
            ['currency_code' => 'USD', 'amount_minor' => 1200, 'status' => 'active']);
    }
}
