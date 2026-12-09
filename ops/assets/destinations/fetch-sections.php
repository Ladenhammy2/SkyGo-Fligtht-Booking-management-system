<?php

declare(strict_types=1);

/**
 * Fetch section images for destination detail pages:
 * public/images/destinations/{slug}/{hotels|culture|nature}-{1,2}.jpg
 *
 * Strategy: per image slot, Commons API list=search with an ordered list
 * of queries; first hit >= 1100px wide wins; downloaded at 1600px.
 *
 * Run:  php ops/assets/destinations/fetch-sections.php [only-slug]
 */

$UA = 'SkyGoAssets/1.0 (asset fetch; contact local dev)';
$outRoot = dirname(__DIR__, 3) . '/apps/web/public/images/destinations';

// slug => [ [file, [query, fallback query, ...]], ... ]
$JOBS = [
    'juba' => [
        ['hotels-1', ['Pyramid Continental Juba', 'Juba hotel']], // curated: real Pyramid Continental photo
        ['hotels-2', ['Radisson Blu Juba', 'Juba hotel']], // curated: real Radisson Blu photo
        ['culture-1', ['Mundari cattle camp Terekeka', 'Mundari cattle']], // curated: misty Ankole bull
        ['culture-2', ['Lucha Mundari Terekeka', 'South Sudan wrestling']], // curated: clan wrestling
        ['nature-1', ['Pibor South Sudan', 'Boma South Sudan']], // curated: Boma floodplain aerial
        ['nature-2', ['White Nile Juba', 'White Nile']],
    ],
    'addis-ababa' => [
        ['hotels-1', ['Sheraton Addis', 'Addis Ababa hotel']],
        ['hotels-2', ['Addis Ababa city', 'Addis Ababa']],
        ['culture-1', ['Ethiopian coffee ceremony', 'coffee ceremony']],
        ['culture-2', ['Meskel Demera', 'Timket Ethiopia']],
        ['nature-1', ['Entoto', 'Mount Entoto']],
        ['nature-2', ['Ethiopia landscape', 'Ethiopia highlands']],
    ],
    'nairobi' => [
        ['hotels-1', ['Sarova Stanley', 'Nairobi hotel']],
        ['hotels-2', ['Nairobi skyline', 'Nairobi city']],
        ['culture-1', ['Maasai market', 'Maasai beadwork']],
        ['culture-2', ['Nyama choma', 'Kenyan cuisine']],
        ['nature-1', ['Nairobi National Park', 'Nairobi National Park giraffe']],
        ['nature-2', ['Sheldrick elephant', 'David Sheldrick']],
    ],
    'dubai' => [
        ['hotels-1', ['Burj Al Arab', 'Burj Al Arab hotel']],
        ['hotels-2', ['Atlantis The Palm', 'Palm Jumeirah']],
        ['culture-1', ['Dubai Gold Souk', 'Deira souk']],
        ['culture-2', ['falconry', 'Bedouin heritage']],
        ['nature-1', ['Dubai desert', 'desert dunes Dubai']],
        ['nature-2', ['Dubai Miracle Garden', 'Dubai garden']],
    ],
    'cairo' => [
        ['hotels-1', ['Mena House', 'Giza hotel']],
        ['hotels-2', ['Nile Cairo', 'Cairo hotel']],
        ['culture-1', ['Khan el-Khalili', 'Khan el Khalili bazaar']],
        ['culture-2', ['Tannoura Egypt', 'whirling dervish Egypt']],
        ['nature-1', ['Giza pyramids', 'Great Pyramid Giza']],
        ['nature-2', ['Great Sphinx', 'Sphinx Giza']],
    ],
    'entebbe' => [
        ['hotels-1', ['Lake Victoria hotel', 'Entebbe']],
        ['hotels-2', ['Entebbe beach', 'Lake Victoria Uganda']],
        ['culture-1', ['Uganda market', 'Kampala market']],
        ['culture-2', ['Buganda', 'Uganda culture']],
        ['nature-1', ['shoebill', 'Mabamba swamp']],
        ['nature-2', ['Entebbe botanical', 'Ngamba Island']],
    ],
    'khartoum' => [
        ['hotels-1', ['Corinthia Khartoum', 'Khartoum hotel']],
        ['hotels-2', ['Khartoum skyline', 'Khartoum city']],
        ['culture-1', ['Omdurman souk', 'Omdurman market']],
        ['culture-2', ['Sufi Sudan', 'whirling Sudan']],
        ['nature-1', ['confluence Khartoum', 'Blue White Nile Khartoum']],
        ['nature-2', ['Nile Sudan', 'Tuti Island']],
    ],
    'istanbul' => [
        ['hotels-1', ['Çırağan Palace', 'Ciragan Palace']],
        ['hotels-2', ['Istanbul hotel', 'Sultanahmet']],
        ['culture-1', ['Grand Bazaar Istanbul', 'Grand Bazaar']],
        ['culture-2', ['whirling dervish', 'Mevlevi']],
        ['nature-1', ['Bosphorus', 'Bosphorus bridge']],
        ['nature-2', ['Princes Islands', 'Buyukada']],
    ],
    'jeddah' => [
        ['hotels-1', ['Jeddah Corniche', 'Jeddah hotel']],
        ['hotels-2', ['Jeddah waterfront', 'Jeddah city']],
        ['culture-1', ['Al-Balad Jeddah', 'Jeddah old town']],
        ['culture-2', ['Jeddah souk', 'Jeddah market']],
        ['nature-1', ['Red Sea coral', 'Red Sea reef']],
        ['nature-2', ['Red Sea coast Saudi', 'Obhur']],
    ],
    'wau' => [
        ['hotels-1', ['Wau South Sudan', 'South Sudan']],
        ['hotels-2', ['Jur River', 'Wau town']],
        ['culture-1', ['Dinka people', 'Dinka']],
        ['culture-2', ['South Sudan market', 'South Sudan people']],
        ['nature-1', ['South Sudan river', 'South Sudan landscape']],
        ['nature-2', ['South Sudan birds', 'South Sudan savanna']],
    ],
    'malakal' => [
        ['hotels-1', ['Malakal', 'Malakal South Sudan']],
        ['hotels-2', ['Upper Nile South Sudan', 'Malakal town']],
        ['culture-1', ['Shilluk', 'Shilluk people']],
        ['culture-2', ['Nile fishing', 'South Sudan fishing']],
        ['nature-1', ['White Nile', 'White Nile river']],
        ['nature-2', ['South Sudan cattle', 'South Sudan floodplain']],
    ],
    'doha' => [
        ['hotels-1', ['Doha hotel', 'Doha skyline']],
        ['hotels-2', ['Sheraton Doha', 'Doha Corniche']],
        ['culture-1', ['Souq Waqif', 'Souq Waqif Doha']],
        ['culture-2', ['falcon Qatar', 'falconry']],
        ['nature-1', ['Khor Al Adaid', 'Inland Sea Qatar']],
        ['nature-2', ['Qatar mangrove', 'Qatar desert']],
    ],
    'mombasa' => [
        ['hotels-1', ['Shanzu Mombasa', 'Shanzu beach']], // PrideInn Paradise (Shanzu beach)
        ['hotels-2', ['Sarova Whitesands', 'Whitesands Mombasa']],
        ['hotels-3', ['Sandzu Beach Mtwapa', 'Serena Mombasa', 'Mombasa beach resort']],
        ['hotels-4', ['EnglishPoint Mombasa', 'Hotel English Point Marina']],
        ['culture-1', ['Mijikenda dance', 'Mijikenda']],
        ['culture-2', ['Gonda dance Giriama', 'Giriama']],
        ['nature-1', ['Haller Park', 'Haller Park Mombasa']],
        ['nature-2', ['Diani beach', 'Mombasa Marine Park']],
    ],
    'zanzibar' => [
        ['hotels-1', ['Zanzibar resort', 'Zanzibar hotel']],
        ['hotels-2', ['Stone Town Zanzibar', 'Stone Town']],
        ['culture-1', ['Zanzibar door', 'Stone Town door']],
        ['culture-2', ['dhow Zanzibar', 'Zanzibar spice farm']],
        ['nature-1', ['red colobus', 'Jozani forest']],
        ['nature-2', ['Zanzibar beach', 'Nungwi']],
    ],
    'dar-es-salaam' => [
        ['hotels-1', ['Dar es Salaam hotel', 'Kilimanjaro Hotel']],
        ['hotels-2', ['Dar es Salaam coast', 'Dar es Salaam']],
        ['culture-1', ['Kariakoo', 'Dar es Salaam market']],
        ['culture-2', ['Tinga Tinga', 'Tanzania art']],
        ['nature-1', ['Bongoyo Island', 'Mbudya Island']],
        ['nature-2', ['Mikumi National Park', 'Mikumi']],
    ],
    'kilimanjaro' => [
        ['hotels-1', ['Arusha hotel', 'Kilimanjaro lodge']],
        ['hotels-2', ['Marangu', 'Moshi Tanzania']],
        ['culture-1', ['Chagga', 'Chaga people']],
        ['culture-2', ['Maasai beadwork', 'Maasai']],
        ['nature-1', ['Mount Kilimanjaro', 'Kilimanjaro summit']],
        ['nature-2', ['Arusha National Park', 'Mount Meru Tanzania']],
    ],
    'kigali' => [
        ['hotels-1', ['Kigali hotel', 'Kigali Serena']],
        ['hotels-2', ['Kigali Convention Centre', 'Kigali city']],
        ['culture-1', ['Kigali market', 'Rwanda market']],
        ['culture-2', ['Intore dance', 'Rwanda dance']],
        ['nature-1', ['mountain gorilla', 'Volcanoes National Park']],
        ['nature-2', ['Nyungwe', 'Nyungwe forest']],
    ],
    'johannesburg' => [
        ['hotels-1', ['Sandton hotel', 'Johannesburg hotel']],
        ['hotels-2', ['Johannesburg skyline', 'Sandton skyline']],
        ['culture-1', ['Soweto', 'Vilakazi Street']],
        ['culture-2', ['Maboneng', 'Johannesburg art']],
        ['nature-1', ['Kruger National Park', 'Kruger safari']],
        ['nature-2', ['Cradle of Humankind', 'Lion Park Johannesburg']],
    ],
    'cape-town' => [
        ['hotels-1', ['Table Bay Hotel', 'Cape Town hotel']],
        ['hotels-2', ['Camps Bay', 'Cape Town waterfront']],
        ['culture-1', ['Bo-Kaap', 'Bo Kaap houses']],
        ['culture-2', ['Cape Town market', 'Cape Malay']],
        ['nature-1', ['Table Mountain', 'Table Mountain Cableway']],
        ['nature-2', ['Boulders Beach penguin', 'African penguin']],
    ],
    'lagos' => [
        ['hotels-1', ['Eko Hotel', 'Lagos hotel']],
        ['hotels-2', ['Victoria Island Lagos', 'Lagos Island']],
        ['culture-1', ['Lagos market', 'Balogun market']],
        ['culture-2', ['Nigerian art', 'Lagos art']],
        ['nature-1', ['Lekki Conservation Centre', 'Lekki canopy']],
        ['nature-2', ['Lagos beach', 'Tarkwa Bay']],
    ],
    'accra' => [
        ['hotels-1', ['Labadi Beach Hotel', 'Accra hotel']],
        ['hotels-2', ['Accra skyline', 'Accra']],
        ['culture-1', ['Cape Coast Castle', 'Elmina Castle']],
        ['culture-2', ['kente weaving', 'kente']],
        ['nature-1', ['Kakum canopy', 'Kakum National Park']],
        ['nature-2', ['Labadi beach', 'Accra beach']],
    ],
    'abidjan' => [
        ['hotels-1', ['Abidjan hotel', 'Sofitel Abidjan']],
        ['hotels-2', ['Abidjan lagoon', 'Abidjan']],
        ['culture-1', ['Abidjan market', 'Treichville']],
        ['culture-2', ['Grand-Bassam', 'Grand Bassam']],
        ['nature-1', ['Banco National Park', 'Banco forest']],
        ['nature-2', ['Ebrie lagoon', 'Abidjan lagoon']],
    ],
    'dakar' => [
        ['hotels-1', ['Dakar hotel', 'Radisson Blu Dakar']],
        ['hotels-2', ['Dakar Corniche', 'Dakar']],
        ['culture-1', ['Gorée Island', 'Goree island']],
        ['culture-2', ['Senegal wrestling', 'Senegal music']],
        ['nature-1', ['Lake Retba', 'Lac Rose Senegal']],
        ['nature-2', ['Senegal baobab', 'Bandia reserve']],
    ],
    'marrakech' => [
        ['hotels-1', ['La Mamounia', 'Marrakech riad']],
        ['hotels-2', ['Marrakech hotel', 'Marrakech pool']],
        ['culture-1', ['Jemaa el-Fnaa', 'Djemaa el Fna']],
        ['culture-2', ['Marrakech souk', 'Moroccan souk']],
        ['nature-1', ['Atlas Mountains Morocco', 'Ourika valley']],
        ['nature-2', ['Jardin Majorelle', 'Majorelle garden']],
    ],
    'sharm-el-sheikh' => [
        ['hotels-1', ['Sharm El Sheikh resort', 'Sharm el Sheikh hotel']],
        ['hotels-2', ['Naama Bay', 'Sharm el Sheikh']],
        ['culture-1', ['Bedouin Sinai', 'Sinai Bedouin']],
        ['culture-2', ['Sharm El Sheikh market', 'Egypt souk']],
        ['nature-1', ['Ras Mohammed', 'Ras Mohammed National Park']],
        ['nature-2', ['Tiran Island', 'Red Sea reef']],
    ],
    'hurghada' => [
        ['hotels-1', ['Hurghada resort', 'Hurghada hotel']],
        ['hotels-2', ['Hurghada marina', 'Hurghada']],
        ['culture-1', ['Hurghada market', 'El Dahar']],
        ['culture-2', ['Egypt desert Bedouin', 'Bedouin safari']],
        ['nature-1', ['Giftun Island', 'Giftun']],
        ['nature-2', ['Red Sea diving', 'Hurghada reef']],
    ],
];

$only = $argv[1] ?? null;

function commonsPick(array $queries, string $ua): ?string
{
    foreach ($queries as $q) {
        $api = 'https://commons.wikimedia.org/w/api.php?action=query&generator=search'
            . '&gsrsearch=' . rawurlencode($q) . '&gsrnamespace=6&gsrlimit=8'
            . '&prop=imageinfo&iiprop=url|size|mime&iiurlwidth=1600&format=json';
        $ch = curl_init($api);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => $ua, CURLOPT_TIMEOUT => 40,
        ]);
        $j = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        foreach ($j['query']['pages'] ?? [] as $p) {
            $i = $p['imageinfo'][0] ?? null;
            if ($i === null) continue;
            if (($i['mime'] ?? '') !== 'image/jpeg') continue;
            if (($i['width'] ?? 0) < 1100) continue;
            return $i['thumburl'] ?? $i['url'];
        }
    }
    return null;
}

$total = 0;
$miss = 0;
foreach ($JOBS as $slug => $slots) {
    if ($only !== null && $only !== $slug) continue;
    $dir = "{$outRoot}/{$slug}";
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    foreach ($slots as [$file, $queries]) {
        $dst = "{$dir}/{$file}.jpg";
        if (file_exists($dst) && filesize($dst) > 25_000) { $total++; continue; }
        $url = commonsPick($queries, $UA);
        if ($url === null) { echo "{$slug}/{$file}: MISS ({$queries[0]})\n"; $miss++; continue; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => $UA, CURLOPT_TIMEOUT => 60,
        ]);
        $bin = curl_exec($ch);
        curl_close($ch);
        $im = @imagecreatefromstring((string) $bin);
        if ($im === false) { echo "{$slug}/{$file}: bad image\n"; $miss++; continue; }
        if (imagesx($im) > 1600) { $im2 = imagescale($im, 1600); imagedestroy($im); $im = $im2; }
        imagejpeg($im, $dst, 82);
        imagedestroy($im);
        $total++;
        echo "{$slug}/{$file}: ok\n";
        usleep(150_000); // be gentle
    }
}
echo "done: {$total} images, {$miss} misses\n";
