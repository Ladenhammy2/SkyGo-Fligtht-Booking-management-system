<?php

namespace Database\Seeders;

use App\Models\Airline;
use App\Models\Country;
use App\Models\Currency;
use App\Models\ExchangeRate;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string}> code => [name, phone] */
    private const COUNTRIES = [
        'SS' => ['South Sudan', '+211'], 'ET' => ['Ethiopia', '+251'], 'KE' => ['Kenya', '+254'],
        'UG' => ['Uganda', '+256'], 'SD' => ['Sudan', '+249'], 'EG' => ['Egypt', '+20'],
        'AE' => ['United Arab Emirates', '+971'], 'QA' => ['Qatar', '+974'], 'SA' => ['Saudi Arabia', '+966'],
        'JO' => ['Jordan', '+962'], 'TR' => ['Turkiye', '+90'], 'GB' => ['United Kingdom', '+44'],
        'FR' => ['France', '+33'], 'DE' => ['Germany', '+49'], 'NL' => ['Netherlands', '+31'],
        'TZ' => ['Tanzania', '+255'], 'RW' => ['Rwanda', '+250'], 'BI' => ['Burundi', '+257'],
        'DJ' => ['Djibouti', '+253'], 'SO' => ['Somalia', '+252'], 'ER' => ['Eritrea', '+291'],
        'MG' => ['Madagascar', '+261'], 'MU' => ['Mauritius', '+230'], 'ZA' => ['South Africa', '+27'],
        'NG' => ['Nigeria', '+234'], 'GH' => ['Ghana', '+233'], 'CI' => ['Ivory Coast', '+225'],
        'SN' => ['Senegal', '+221'], 'TN' => ['Tunisia', '+216'], 'DZ' => ['Algeria', '+213'],
        'MA' => ['Morocco', '+212'], 'KW' => ['Kuwait', '+965'], 'BH' => ['Bahrain', '+973'],
        'OM' => ['Oman', '+968'], 'IQ' => ['Iraq', '+964'], 'LB' => ['Lebanon', '+961'],
        'IE' => ['Ireland', '+353'], 'ES' => ['Spain', '+34'], 'IT' => ['Italy', '+39'],
        'CH' => ['Switzerland', '+41'], 'AT' => ['Austria', '+43'], 'US' => ['United States', '+1'],
        'BR' => ['Brazil', '+55'], 'CA' => ['Canada', '+1'], 'SG' => ['Singapore', '+65'],
        'MY' => ['Malaysia', '+60'], 'TH' => ['Thailand', '+66'], 'IN' => ['India', '+91'],
        'LK' => ['Sri Lanka', '+94'], 'KR' => ['South Korea', '+82'], 'JP' => ['Japan', '+81'],
        'CN' => ['China', '+86'],
    ];

    /** @var array<string, array{0: string, 1: string|null, 2: int}> code => [name, symbol, precision] */
    private const CURRENCIES = [
        'SSP' => ['South Sudanese Pound', 'SSP', 2], 'USD' => ['US Dollar', '$', 2],
        'KES' => ['Kenyan Shilling', 'KSh', 2], 'ETB' => ['Ethiopian Birr', 'Br', 2],
        'UGX' => ['Ugandan Shilling', 'USh', 0], 'SDG' => ['Sudanese Pound', 'SDG', 2],
        'EGP' => ['Egyptian Pound', 'E£', 2], 'AED' => ['UAE Dirham', 'د.إ', 2],
        'QAR' => ['Qatari Riyal', 'QR', 2], 'SAR' => ['Saudi Riyal', 'SR', 2],
        'EUR' => ['Euro', '€', 2], 'GBP' => ['Pound Sterling', '£', 2],
        'JOD' => ['Jordanian Dinar', 'JD', 3], 'TRY' => ['Turkish Lira', '₺', 2],
        'TZS' => ['Tanzanian Shilling', 'TSh', 0], 'RWF' => ['Rwandan Franc', 'RF', 0],
        'BHD' => ['Bahraini Dinar', 'BD', 3], 'KWD' => ['Kuwaiti Dinar', 'KD', 3],
        'OMR' => ['Omani Rial', 'OMR', 3], 'INR' => ['Indian Rupee', '₹', 2],
    ];

    /** @var array<string, float> USD-quoted indicative seed rates */
    private const USD_RATES = [
        'SSP' => 4500.0, 'KES' => 129.0, 'ETB' => 118.0, 'UGX' => 3720.0, 'SDG' => 601.0,
        'EGP' => 48.5, 'AED' => 3.6725, 'QAR' => 3.64, 'SAR' => 3.75, 'EUR' => 0.92,
        'GBP' => 0.79, 'JOD' => 0.709, 'TRY' => 34.5, 'TZS' => 2510.0, 'RWF' => 1370.0,
        'BHD' => 0.376, 'KWD' => 0.308, 'OMR' => 0.385, 'INR' => 84.0,
    ];

    /** @var array<int, array{0: string, 1: string, 2: string}> [iata, icao, name] */
    private const AIRLINES = [
        ['SG', 'SKY', 'SkyGo Airways'],
        ['ET', 'ETH', 'Ethiopian Airlines'], ['KQ', 'KQA', 'Kenya Airways'],
        ['MS', 'MSR', 'EgyptAir'], ['EK', 'UAE', 'Emirates'],
        ['QR', 'QTR', 'Qatar Airways'], ['TK', 'THY', 'Turkish Airlines'],
        ['FZ', 'FDB', 'flydubai'], ['SV', 'SVA', 'Saudia'],
        ['UR', 'UGD', 'Uganda Airlines'], ['WB', 'RWD', 'RwandAir'],
        ['SD', 'SUD', 'Sudan Airways'], ['E5', 'BSK', 'Air Arabia Egypt'],
        ['XY', 'KNY', 'Flynas'], ['H9', 'HIM', 'Himalaya Airlines'],
    ];

    public function run(): void
    {
        foreach (self::COUNTRIES as $iso2 => [$name, $phone]) {
            Country::updateOrCreate(
                ['iso2' => $iso2],
                ['iso3' => $this->iso3($iso2), 'name' => $name, 'phone_code' => $phone, 'status' => 'active']
            );
        }

        foreach (self::CURRENCIES as $code => [$name, $symbol, $precision]) {
            Currency::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'symbol' => $symbol, 'precision' => $precision, 'status' => 'active']
            );
        }

        foreach (self::USD_RATES as $code => $rate) {
            ExchangeRate::updateOrCreate(
                ['base_code' => 'USD', 'quote_code' => $code, 'effective_from' => '2026-01-01 00:00:00'],
                ['rate' => $rate]
            );
        }

        foreach (self::AIRLINES as [$iata, $icao, $name]) {
            Airline::updateOrCreate(
                ['iata_code' => $iata],
                ['icao_code' => $icao, 'name' => $name, 'status' => 'active']
            );
        }
    }

    private function iso3(string $iso2): string
    {
        static $map = [
            'SS' => 'SSD', 'ET' => 'ETH', 'KE' => 'KEN', 'UG' => 'UGA', 'SD' => 'SDN', 'EG' => 'EGY',
            'AE' => 'ARE', 'QA' => 'QAT', 'SA' => 'SAU', 'JO' => 'JOR', 'TR' => 'TUR', 'GB' => 'GBR',
            'FR' => 'FRA', 'DE' => 'DEU', 'NL' => 'NLD', 'TZ' => 'TZA', 'RW' => 'RWA', 'BI' => 'BDI',
            'DJ' => 'DJI', 'SO' => 'SOM', 'ER' => 'ERI', 'MG' => 'MDG', 'MU' => 'MUS', 'ZA' => 'ZAF',
            'NG' => 'NGA', 'GH' => 'GHA', 'CI' => 'CIV', 'SN' => 'SEN', 'TN' => 'TUN', 'DZ' => 'DZA',
            'MA' => 'MAR', 'KW' => 'KWT', 'BH' => 'BHR', 'OM' => 'OMN', 'IQ' => 'IRQ', 'LB' => 'LBN',
            'IE' => 'IRL', 'ES' => 'ESP', 'IT' => 'ITA', 'CH' => 'CHE', 'AT' => 'AUT', 'US' => 'USA',
            'BR' => 'BRA', 'CA' => 'CAN', 'SG' => 'SGP', 'MY' => 'MYS', 'TH' => 'THA', 'IN' => 'IND',
            'LK' => 'LKA', 'KR' => 'KOR', 'JP' => 'JPN', 'CN' => 'CHN',
        ];

        return $map[$iso2] ?? strtoupper($iso2.'X');
    }
}
