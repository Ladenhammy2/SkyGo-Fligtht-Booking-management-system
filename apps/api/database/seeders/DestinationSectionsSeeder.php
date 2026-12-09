<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Destination;
use Illuminate\Database\Seeder;

/**
 * Curated editorial sections per destination — hotels, culture and nature.
 * Item images are relative paths under public/images/destinations/{slug}/
 * fetched by ops/assets/destinations/fetch-sections.php.
 */
class DestinationSectionsSeeder extends Seeder
{
    /** @var array<string, array{hotels: array, culture: array, nature: array}> */
    private const CONTENT = [
        'juba' => [
            'hotels' => [
                ['Pyramid Continental Hotel', 'Juba\'s landmark riverfront stay — Nile views, pool terrace and the city\'s best-known conference address.'],
                ['Royal Palace Hotel', 'A calm garden hotel near the ministries — reliable pick for business trips into the capital.'],
            ],
            'culture' => [
                ['Mundari cattle camps', 'An hour from town, Mundari herders live among their Ankole-Watusi cattle — ash-grey horns, smoke and song at dusk.'],
                ['Wrestling & drums', 'Dinka and Bari wrestling matches and drum circles fill weekends — ask locally for the next event.'],
            ],
            'nature' => [
                ['Boma National Park', 'One of Africa\'s largest savannahs — white-eared kob and tiang migrate here in the hundreds of thousands.'],
                ['The White Nile at Juba', 'Evening boat trips past the Jebel rapids — hippos, kingfishers and the wide golden river.'],
            ],
        ],
        'addis-ababa' => [
            'hotels' => [
                ['Sheraton Addis', 'The capital\'s grand dame — fountains, gardens and long-standing diplomatic service standards.'],
                ['Hyatt Regency Addis Ababa', 'Modern high-rise on Meskel Square — big rooms, spa and an easy walk to the museum district.'],
            ],
            'culture' => [
                ['Ethiopian coffee ceremony', 'Buna brewed over coals and served in three rounds — the ritual that anchors every Ethiopian home.'],
                ['Meskel & Timket festivals', 'September\'s bonfire festival and January\'s Epiphany processions turn the whole city into ceremony.'],
            ],
            'nature' => [
                ['Entoto hills', 'Eucalyptus forest above the city — cool air, lookouts and the old palace of Menelik II.'],
                ['Menagesha forest', 'Juniper woodland an hour west — colobus monkeys, birding and weekend hiking trails.'],
            ],
        ],
        'nairobi' => [
            'hotels' => [
                ['Sarova Stanley', 'The 1902 Thorn Tree landmark — colonial bones, a famous terrace bar and central location.'],
                ['Tribe Hotel', 'Design-led boutique at the Village Market in Gigiri — art everywhere and a great rooftop pool.'],
            ],
            'culture' => [
                ['Maasai markets', 'Rotating open-air markets of beadwork and baskets — the city\'s best souvenir hunt.'],
                ['Nyama choma', 'The city\'s social ritual: charcoal-roasted meat shared by hand, best done on a Sunday afternoon.'],
            ],
            'nature' => [
                ['Nairobi National Park', 'Lions, rhino and giraffe with a skyline backdrop — the only national park inside a capital.'],
                ['Sheldrick elephant nursery', 'Orphaned elephants at their midday mud-bath feeding — book the public visit ahead.'],
            ],
        ],
        'dubai' => [
            'hotels' => [
                ['Burj Al Arab', 'The sail-shaped icon — duplex suites, butlers and the world\'s most photographed lobby.'],
                ['Atlantis The Palm', 'Resort-city on the crescent — aquarium tunnels, waterpark and celebrity-chef dining.'],
            ],
            'culture' => [
                ['The old souks', 'Gold and spice souks of Deira — haggle over saffron, then cross the creek on a wooden abra.'],
                ['Bedouin heritage', 'Falconry, coffee and desert hospitality — the old ways behind the glass towers.'],
            ],
            'nature' => [
                ['Desert dunes', 'Dune-bashing, camel rides and Bedouin-style dinners under the stars, forty minutes out.'],
                ['Miracle Garden', 'Fifty million flowers sculpted into castles and aircraft — surreal, seasonal, photogenic.'],
            ],
        ],
        'cairo' => [
            'hotels' => [
                ['Marriott Mena House', 'Wake up facing the Great Pyramid — historic gardens literally at Giza\'s gate.'],
                ['Four Seasons Nile Plaza', 'Nile-view rooms in Garden City — the reliable luxury base for downtown Cairo.'],
            ],
            'culture' => [
                ['Khan el-Khalili', 'Six hundred years of bazaar — lanterns, brass and spice alleys behind Al-Azhar mosque.'],
                ['Sufi whirling', 'The Tannoura troupe spins in rainbow skirts at Wekalet el-Ghouri — free show, stunning.'],
            ],
            'nature' => [
                ['Giza plateau', 'The last ancient Wonder — pyramids, the Sphinx and desert light at golden hour.'],
                ['Wadi Degla', 'A dry canyon nature protectorate inside the city — running trails and desert silence.'],
            ],
        ],
        'entebbe' => [
            'hotels' => [
                ['Lake Victoria Serena', 'Resort lawns rolling down to the lake — pool, marina and sunset over the water.'],
                ['Protea Entebbe', 'Clean lakefront business hotel ten minutes from the terminal — easy overnights.'],
            ],
            'culture' => [
                ['Buganda kingdom heritage', 'Uganda\'s ancient kingdom — royal sites, barkcloth craft and ceremonies on the lake shore.'],
                ['Ndere cultural centre', 'The famous troupe performing dances from every region — dinner theatre done brilliantly.'],
            ],
            'nature' => [
                ['Mabamba swamp', 'Canoe through the papyrus channel to find the shoebill stork — Uganda\'s birding icon.'],
                ['Botanical gardens & Ngamba', '1898 gardens on the lake, plus a boat hop to the island chimpanzee sanctuary.'],
            ],
        ],
        'khartoum' => [
            'hotels' => [
                ['Corinthia Khartoum', 'The city\'s landmark tower at the Nile confluence — views over both rivers.'],
                ['The Acropole', 'Historic family-run institution downtown — vintage Khartoum hospitality since 1952.'],
            ],
            'culture' => [
                ['Sufi gatherings', 'Friday whirling and chanting at Omdurman\'s Hamed el-Nil tomb — Sudan\'s spiritual heartbeat.'],
                ['Omdurman souk', 'The old capital\'s market maze — gum arabic, leather, and the famous camel market nearby.'],
            ],
            'nature' => [
                ['Meeting of the Niles', 'Where Blue and White Niles merge — stand at the confluence point and see the colour line.'],
                ['Tuti Island', 'A green island village in the river fork — farms, ferries and sunset views back at the city.'],
            ],
        ],
        'istanbul' => [
            'hotels' => [
                ['Çırağan Palace Kempinski', 'An Ottoman palace on the Bosphorus — infinity pool at the water\'s edge.'],
                ['Sultanahmet boutique stays', 'Restored mansions a short walk from Hagia Sophia and the Blue Mosque.'],
            ],
            'culture' => [
                ['Grand Bazaar', 'Four thousand shops under one ancient roof — carpets, gold and endless tea.'],
                ['Hammam & whirling dervishes', 'The marble-and-steam bath ritual, and the Mevlevi ceremony at Galata\'s old lodge.'],
            ],
            'nature' => [
                ['Bosphorus cruise', 'Between two continents — palaces and fortresses drifting past on the evening ferry.'],
                ['Princes\' Islands', 'Car-free islands of pine and Victorian mansions — a ferry hour and a world away.'],
            ],
        ],
        'jeddah' => [
            'hotels' => [
                ['Ritz-Carlton Jeddah', 'Palatial bayside landmark — grand courtyards and old-school Arabian luxury.'],
                ['Rosewood Jeddah', 'Sleek tower on the Corniche — Red Sea views and the city\'s polished business address.'],
            ],
            'culture' => [
                ['Al-Balad old town', 'Coral-stone houses with carved roshan balconies — the pilgrim-era port, UNESCO listed.'],
                ['Hijazi hospitality', 'Coffee, dates and evening promenades on the Corniche — the Red Sea way of life.'],
            ],
            'nature' => [
                ['Red Sea reefs', 'Untouched coral walls just offshore — some of the Red Sea\'s quietest, best diving.'],
                ['Obhur Creek', 'The northern marina district — beaches, boats and water sports after the heat breaks.'],
            ],
        ],
        'wau' => [
            'hotels' => [
                ['Riverside lodges', 'Simple guesthouses along the Jur River — fan-cooled rooms and home cooking.'],
                ['Wau town hotels', 'A handful of modest hotels around the market — book ahead in the dry season.'],
            ],
            'culture' => [
                ['Jur River life', 'The river runs through everything — evening gatherings, fishing and boat crossings.'],
                ['Cathedral & crafts', 'The landmark brick cathedral of St Mary, and the basket and bead work of Bahr el Ghazal.'],
            ],
            'nature' => [
                ['Jur River wetlands', 'Seasonal floodplain rich with birds — egrets, storks and kingfishers at dawn.'],
                ['Bahr el Ghazal plains', 'Open savannah and acacia around the town — real frontier-country scenery.'],
            ],
        ],
        'malakal' => [
            'hotels' => [
                ['Nile-view guesthouses', 'Modest riverside stays — shaded courtyards a short walk from the port.'],
                ['Town lodges', 'Working hotels serving aid staff and traders — simple, central, honest.'],
            ],
            'culture' => [
                ['Shilluk kingdom', 'Malakal is the seat of the Reth — the Shilluk king whose ceremonies date back centuries.'],
                ['Nile fishing culture', 'Canoes and nets at first light — the river economy on show at the landing sites.'],
            ],
            'nature' => [
                ['The White Nile islands', 'Sandy channels and island villages — hire a boatman for the afternoon.'],
                ['Upper Nile floodplains', 'Vast seasonal marshes — big skies, birds, and true river-country solitude.'],
            ],
        ],
        'doha' => [
            'hotels' => [
                ['Mandarin Oriental Doha', 'Refined hideaway in Msheireb — art-filled rooms steps from the souq.'],
                ['Sheraton Grand Doha', 'The original pyramid-shaped landmark — private beach and Corniche views.'],
            ],
            'culture' => [
                ['Souq Waqif', 'Restored trading quarter — spices, falcons, cafés and oud music into the night.'],
                ['Pearl-diving heritage', 'The city was built on pearls — the story told at Msheireb Museums and Katara.'],
            ],
            'nature' => [
                ['Khor Al Adaid', 'The "Inland Sea" where dunes meet the tide — a UNESCO-listed desert lagoon.'],
                ['Mangrove coast', 'Kayak the Al Thakira mangroves north of the city — flamingos in winter.'],
            ],
        ],
        'mombasa' => [
            'hotels' => [
                ['PrideInn Paradise Beach Resort & Spa', 'The coast\'s big family resort on Shanzu beach — lagoon pools, water slides and a huge tropical garden.'],
                ['Sarova Whitesands Beach Resort & Spa', 'Mombasa\'s classic beach resort — palms, pools and a long stretch of Bamburi beach.'],
                ['Serena Beach Resort & Spa', 'Swahili-style coral-and-wood village rooms on Shanzu beach — timeless coast elegance.'],
                ['Hotel EnglishPoint & Spa', 'Sleek marina-side hotel in Nyali — rooftop views over Tudor Creek and the old harbour.'],
            ],
            'culture' => [
                ['Mijikenda dances', 'Feathered headdresses and kaya drums — the nine Mijikenda nations still dance at ceremonies all along the coast.'],
                ['Giriama traditions', 'The Gonda dance of the Giriama people — drummers lead and the whole village joins the circle.'],
            ],
            'nature' => [
                ['Haller Park', 'A reclaimed quarry turned sanctuary — giraffes, hippos and giant tortoises in the city.'],
                ['Mombasa Marine Park', 'Reef snorkelling right off Nyali beach — turtles and coral gardens by glass-bottom boat.'],
            ],
        ],
        'zanzibar' => [
            'hotels' => [
                ['Park Hyatt Zanzibar', 'Beachfront landmark on Shangani — rooftop pool looking across Stone Town\'s harbour.'],
                ['Emerson on Hurumzi', 'Restored sultan-era mansion — rooftop tea-house and candlelit dinners above the roofs.'],
            ],
            'culture' => [
                ['Stone Town doors', 'Carved Zanzibar doors and coral walls — get deliberately lost in the lanes.'],
                ['Spice island & dhows', 'Clove and vanilla farms by day; sunset on a wooden dhow by night.'],
            ],
            'nature' => [
                ['Jozani forest', 'Home of the red colobus monkey — the island\'s last indigenous forest.'],
                ['Mnemba atoll', 'Offshore reef for snorkelling and diving — dolphins on the crossing most mornings.'],
            ],
        ],
        'dar-es-salaam' => [
            'hotels' => [
                ['Hyatt Regency Kilimanjaro', 'The Kilimanjaro — harbourfront icon with the city\'s best view over the bay.'],
                ['Dar es Salaam Serena', 'Garden oasis in Oyster Bay — quiet lawns near the diplomatic quarter.'],
            ],
            'culture' => [
                ['Kariakoo market', 'The city\'s trading engine — fabric, food and full-on urban energy.'],
                ['Tinga Tinga art', 'The bold, bright painting style born here — studios around Oyster Bay.'],
            ],
            'nature' => [
                ['Bongoyo & Mbudya islands', 'Fifteen minutes by boat — white sand, grilled fish and snorkelling.'],
                ['Pugu hills & Mikumi', 'Forest reserves at the city edge, with Mikumi\'s savannah game a day trip away.'],
            ],
        ],
        'kilimanjaro' => [
            'hotels' => [
                ['Kibo Palace Arusha', 'The trekking gateway\'s dependable base — pool, gardens and mountain-guides desk.'],
                ['Kaliwa Lodge Machame', 'Forest lodge on the mountain\'s own slope — fall asleep under Kilimanjaro\'s shadow.'],
            ],
            'culture' => [
                ['Chagga coffee farms', 'Smallholder arabica on the slopes — roast and brew with the farmers themselves.'],
                ['Maasai beadwork', 'The markets of Arusha and village bomas — red cloth and intricate bead artistry.'],
            ],
            'nature' => [
                ['The mountain itself', 'Africa\'s highest peak — Marangu and Machame routes run hut and camp ascents year-round.'],
                ['Arusha National Park', 'Momela lakes, giraffe and colobus monkeys with Kili\'s little brother Meru above.'],
            ],
        ],
        'kigali' => [
            'hotels' => [
                ['Kigali Serena', 'The capital\'s polished classic — pool, gardens and impeccable service downtown.'],
                ['Marriott Kigali', 'Flagship tower by the Convention Centre — skyline views and a big lobby scene.'],
            ],
            'culture' => [
                ['Intore dance', 'The warrior dance of Rwanda — drums, spears and grass crowns at cultural centres.'],
                ['Inema & street art', 'Contemporary galleries and murals — Kigali\'s confident young creative scene.'],
            ],
            'nature' => [
                ['Volcanoes National Park', 'Mountain gorillas in the bamboo — the great trek, two hours from the city.'],
                ['Nyungwe canopy', 'Rainforest canopy walk and chimp trekking in one of Africa\'s oldest forests.'],
            ],
        ],
        'johannesburg' => [
            'hotels' => [
                ['The Saxon', 'Villa retreat in Sandhurst — where Mandela wrote Long Walk to Freedom.'],
                ['Michelangelo Sandton', 'Renaissance tower on Nelson Mandela Square — Joburg\'s power address.'],
            ],
            'culture' => [
                ['Soweto', 'Vilakazi Street, Mandela\'s house and township energy — history and braai in one trip.'],
                ['Maboneng precinct', 'Warehouses turned galleries and cafés — Joburg\'s creative engine room.'],
            ],
            'nature' => [
                ['Cradle of Humankind', 'Caves where our earliest ancestors were found — UNESCO-listed day trip.'],
                ['Lion & Safari Park', 'Safari drive forty minutes out — lions, wild dogs and cheetah close up.'],
            ],
        ],
        'cape-town' => [
            'hotels' => [
                ['The Table Bay', 'On the V&A Waterfront facing Table Mountain — Cape Town\'s grand dame.'],
                ['Mount Nelson', 'The pink palace — colonial gardens and afternoon tea beneath the mountain.'],
            ],
            'culture' => [
                ['Bo-Kaap', 'Candy-coloured houses and Cape Malay kitchens — cook a curry with a local chef.'],
                ['Cape jazz & First Thursdays', 'Galleries and music spill onto the streets monthly — the city\'s creative pulse.'],
            ],
            'nature' => [
                ['Table Mountain', 'Cable car or hike to the flat top — the city and two oceans laid out below.'],
                ['Boulders penguins & Cape Point', 'African penguins on the beach, then the dramatic meeting of the oceans.'],
            ],
        ],
        'lagos' => [
            'hotels' => [
                ['Eko Hotel & Suites', 'Victoria Island\'s big convention resort — pools, beach access and nightlife on-site.'],
                ['Radisson Blu Anchorage', 'Sleek waterfront tower on the lagoon — views across to the mainland.'],
            ],
            'culture' => [
                ['Afrobeats capital', 'The sound the world dances to starts here — catch a live set in Lekki or Victoria Island.'],
                ['Nike Art Gallery', 'Four floors of Nigerian art — one of Africa\'s biggest galleries, free to browse.'],
            ],
            'nature' => [
                ['Lekki Conservation Centre', 'Africa\'s longest canopy walkway over a mangrove reserve inside the city.'],
                ['Tarkwa Bay', 'Boat-ride beach across the lagoon — surf, sand and calm water away from the traffic.'],
            ],
        ],
        'accra' => [
            'hotels' => [
                ['Labadi Beach Hotel', 'The beachfront classic — pool, restaurants and a private stretch of sand.'],
                ['Kempinski Gold Coast', 'Flagship luxury in the business district — skyline pool and Ghanaian art everywhere.'],
            ],
            'culture' => [
                ['Cape Coast castles', 'The slave-era forts on the coast — sobering, essential history a day trip west.'],
                ['Osu & kente markets', 'Oxford Street\'s nightlife, plus hand-woven kente cloth in the craft villages.'],
            ],
            'nature' => [
                ['Kakum canopy walkway', 'Rope bridges over rainforest — the famous treetop walk a few hours inland.'],
                ['Labadi & Bojo beaches', 'City-side sands — horses, drummers and grilled tilapia on a Sunday.'],
            ],
        ],
        'abidjan' => [
            'hotels' => [
                ['Sofitel Abidjan Hôtel Ivoire', 'The lagoon icon — pool terraces and Ivory Coast\'s best-known address.'],
                ['Pullman Abidjan', 'Modern Plateau tower over the lagoon — business district views.'],
            ],
            'culture' => [
                ['Grand-Bassam', 'Colonial-era UNESCO town an hour east — galleries, craft stalls and calm beaches.'],
                ['Treichville nights', 'The city\'s maquis bars and grill joints — the birthplace of coupé-décalé.'],
            ],
            'nature' => [
                ['Banco National Park', 'Ancient rainforest inside the city limits — hiking trails through giant trees.'],
                ['Ebrié lagoon', 'Boat trips across the lagoon at dusk — the city skyline glowing behind.'],
            ],
        ],
        'dakar' => [
            'hotels' => [
                ['Radisson Blu Sea Plaza', 'Atlantic-facing tower on the Corniche — pool deck over the surf.'],
                ['Terrou-Bi', 'Private-beach resort on the ocean — the city\'s luxurious local institution.'],
            ],
            'culture' => [
                ['Gorée Island', 'The pastel island of the House of Slaves — UNESCO-listed, twenty minutes by ferry.'],
                ['Mbalax & laamb', 'Youssou N\'Dour\'s drum-driven sound, and the national sport — ceremonial wrestling.'],
            ],
            'nature' => [
                ['Lake Retba', 'The Pink Lake — salt harvesters, floating swimmers and rose-tinted water.'],
                ['Bandia reserve', 'Baobabs and rhino on a private reserve — an easy safari south of the city.'],
            ],
        ],
        'marrakech' => [
            'hotels' => [
                ['La Mamounia', 'Churchill\'s beloved palace hotel — the Mediné\'s most storied address.'],
                ['Medina riads', 'Restored courtyard houses around the souks — plunge pools under orange trees.'],
            ],
            'culture' => [
                ['Jemaa el-Fnaa', 'The great square — storytellers, juice carts and drummers from dusk till late.'],
                ['The souks', 'Metalworkers, dyers and carpet dealers — artisan quarters unchanged for centuries.'],
            ],
            'nature' => [
                ['Atlas Mountains', 'Ourika valley and Imlil trails — snowcapped peaks an hour from the medina.'],
                ['Jardin Majorelle', 'Yves Saint Laurent\'s cobalt-blue garden — bamboo, cacti and perfect shade.'],
            ],
        ],
        'sharm-el-sheikh' => [
            'hotels' => [
                ['Four Seasons Sharm', 'Hillside cascades to a private reef — the Red Sea\'s benchmark resort.'],
                ['Naama Bay resorts', 'The buzzing beach strip — walkable restaurants, dive shops and nightlife.'],
            ],
            'culture' => [
                ['Bedouin desert dinners', 'Camel rides into the Sinai at sunset, then starlit dinners in a Bedouin camp.'],
                ['Old Market souk', 'Evening bargaining in the old town — spices, shisha and Sinai crafts.'],
            ],
            'nature' => [
                ['Ras Mohammed', 'Egypt\'s first marine park — shark reefs and coral walls at the Sinai tip.'],
                ['Tiran Island', 'Boat trips to legendary reef sites — turtles, rays and visibility for days.'],
            ],
        ],
        'hurghada' => [
            'hotels' => [
                ['Steigenberger Al Dau', 'Golf, marina and lagoons — the polished resort flagship on the strip.'],
                ['Oberoi Sahl Hasheesh', 'Domed all-suite sanctuary south of town — private beach, house reef.'],
            ],
            'culture' => [
                ['El Dahar old town', 'The original Hurghada — souk alleys and tea houses before the resorts came.'],
                ['Desert safaris', 'Quad bikes and Bedouin tea in the Eastern Desert — sunset over the mountains.'],
            ],
            'nature' => [
                ['Giftun Island', 'Protected island day trips — powder sand and snorkelling over coral gardens.'],
                ['Dolphin house reefs', 'Boat sites where wild dolphins cruise — swim alongside in open water.'],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::CONTENT as $slug => $sections) {
            $destination = Destination::where('slug', $slug)->first();
            if ($destination === null) {
                continue;
            }

            $sections = [];
            $order = 0;
            foreach (['hotels' => 'Where to stay', 'culture' => 'Culture & people', 'nature' => 'Nature & escapes'] as $type => $heading) {
                $items = [];
                foreach (self::CONTENT[$slug][$type] as $i => [$name, $text]) {
                    $items[] = [
                        'name' => $name,
                        'text' => $text,
                        'image' => "{$slug}/{$type}-".($i + 1).'.jpg',
                    ];
                }
                $sections[] = ['type' => $type, 'heading' => $heading, 'items' => $items];
            }

            $destination->sections = $sections;
            $destination->save();
        }
    }
}
