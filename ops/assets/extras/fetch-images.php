<?php

declare(strict_types=1);

/**
 * Fetch product images for the homepage "Travel extras" showcase:
 * apps/web/public/images/extras/{ancillary-code-lower}.jpg
 *
 * Same strategy as destinations: Commons API list=search per slot,
 * first JPEG hit >= 1100px wide wins, downloaded at 1600px.
 *
 * Run:  php ops/assets/extras/fetch-images.php [only-file-stem]
 */

$UA = 'SkyGoAssets/1.0 (asset fetch; contact local dev)';
$outDir = dirname(__DIR__, 3) . '/apps/web/public/images/extras';

// file stem (lowercase ancillary code) => [query, fallback, ...]
$JOBS = [
    'wchr'         => ['airport wheelchair passenger', 'wheelchair airport terminal', 'airport special assistance', 'wheelchair travel airport'],
    'xbag'         => ['baggage carousel luggage', 'suitcases travel', 'luggage airport'],
    'car-compact'  => ['Toyota Corolla 2019', 'Volkswagen Golf 2020', 'compact car'],
    'hotel-nbo'    => ['luxury hotel room interior', 'hotel suite bedroom', 'hotel lobby interior modern'],
    'lng'          => ['airport lounge interior', 'business class lounge', 'airport lounge'],
    'meal'         => ['airline meal tray', 'inflight meal', 'airline food'],
    'prbrd'        => ['airport departure gate passengers', 'aircraft boarding stairs passengers', 'airport gate queue'],
    'sports'       => ['golf bag travel', 'golf clubs bag', 'bicycle case travel'],
    'transfer-jub' => ['Mercedes-Benz E-Class sedan', 'hotel shuttle van', 'airport limousine'],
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

if (!is_dir($outDir)) mkdir($outDir, 0777, true);
$total = 0;
$miss = 0;
foreach ($JOBS as $file => $queries) {
    if ($only !== null && $only !== $file) continue;
    $dst = "{$outDir}/{$file}.jpg";
    if (file_exists($dst) && filesize($dst) > 25_000) { $total++; continue; }
    $url = commonsPick($queries, $UA);
    if ($url === null) { echo "{$file}: MISS ({$queries[0]})\n"; $miss++; continue; }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => $UA, CURLOPT_TIMEOUT => 60,
    ]);
    $bin = curl_exec($ch);
    curl_close($ch);
    $im = @imagecreatefromstring((string) $bin);
    if ($im === false) { echo "{$file}: bad image\n"; $miss++; continue; }
    if (imagesx($im) > 1600) { $im2 = imagescale($im, 1600); imagedestroy($im); $im = $im2; }
    imagejpeg($im, $dst, 82);
    imagedestroy($im);
    $total++;
    echo "{$file}: ok\n";
    usleep(150_000); // be gentle
}
echo "done: {$total} images, {$miss} misses\n";
