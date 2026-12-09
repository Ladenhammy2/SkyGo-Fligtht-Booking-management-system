<?php

namespace Database\Seeders;

use App\Models\Airport;
use App\Models\Destination;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DestinationSeeder extends Seeder
{
    /** @var array<int, array{0: string, 1: string, 2: string, 3: int}> [iata, name, summary, featured_order] */
    private const DESTINATIONS = [
        ['JUB', 'Juba', 'SkyGo\'s home base — gateway to South Sudan, the Nile and the Sudd wetlands.', 1],
        ['ADD', 'Addis Ababa', 'Africa\'s diplomatic capital and the continent\'s biggest connecting hub.', 2],
        ['NBO', 'Nairobi', 'East Africa\'s business capital — safaris, tech and direct onward links.', 3],
        ['DXB', 'Dubai', 'The Gulf\'s megahub: trade, shopping and connections to everywhere.', 4],
        ['CAI', 'Cairo', 'Five thousand years of history on the Nile — pyramids to new downtown.', 5],
        ['EBB', 'Entebbe', 'Uganda\'s lakeside gateway to the Pearl of Africa.', 6],
        ['KRT', 'Khartoum', 'Where the Blue and White Nile meet — Sudan\'s historic capital.', 7],
        ['IST', 'Istanbul', 'Two continents, one city — SkyGo\'s bridge to Europe.', 8],
        ['JED', 'Jeddah', 'Gateway to the Two Holy Mosques for Umrah and Hajj travel.', 9],
        ['WUU', 'Wau', 'SkyGo\'s domestic link to the Bahr el Ghazal region.', 10],
        ['MAK', 'Malakal', 'Upper Nile state capital served by SkyGo domestic flights.', 11],
        ['DOH', 'Doha', 'Qatar\'s gleaming hub on the Arabian Gulf.', 12],
        // Africa expansion — East, South, West and North.
        ['MBA', 'Mombasa', 'Kenya\'s coast — Swahili old town, white sand and the Indian Ocean.', 13],
        ['ZNZ', 'Zanzibar', 'Stone Town alleys and spice-island beaches off the Swahili coast.', 14],
        ['DAR', 'Dar es Salaam', 'Tanzania\'s bustling harbour city and gateway to Zanzibar.', 15],
        ['JRO', 'Kilimanjaro', 'The roof of Africa — gateway to Kili climbs and northern safaris.', 16],
        ['KGL', 'Kigali', 'Rwanda\'s clean, green capital — gateway to gorilla trekking.', 17],
        ['JNB', 'Johannesburg', 'South Africa\'s powerhouse — business, culture and the bush beyond.', 18],
        ['CPT', 'Cape Town', 'Table Mountain, beaches and the Winelands — Africa\'s favourite city.', 19],
        ['LOS', 'Lagos', 'West Africa\'s megacity — music, markets and Nigeria\'s beating heart.', 20],
        ['ACC', 'Accra', 'Ghana\'s coastal capital — castles, kente and West African warmth.', 21],
        ['ABJ', 'Abidjan', 'Côte d\'Ivoire\'s lagoon city — the Paris of West Africa.', 22],
        ['DKR', 'Dakar', 'Senegal\'s Atlantic capital — music, art and the door to West Africa.', 23],
        ['RAK', 'Marrakech', 'The Red City — medinas, souks and the Atlas Mountains at your back.', 24],
        ['SSH', 'Sharm El Sheikh', 'Red Sea reefs, resorts and year-round sun on the Sinai coast.', 25],
        ['HRG', 'Hurghada', 'Egypt\'s original Red Sea resort — diving, islands and desert trips.', 26],
    ];

    public function run(): void
    {
        foreach (self::DESTINATIONS as [$iata, $name, $summary, $order]) {
            $airport = Airport::where('iata_code', $iata)->first();
            if ($airport === null) {
                continue;
            }

            Destination::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'airport_id' => $airport->id,
                    'city_id' => $airport->city_id,
                    'name' => $name,
                    'summary' => $summary,
                    'seo_title' => "Flights to {$name} — SkyGo Airways",
                    'seo_description' => "Book SkyGo flights to {$name} ({$iata}). {$summary}",
                    'published' => true,
                    'featured_order' => $order,
                ]
            );
        }
    }
}
