<?php

declare(strict_types=1);

/**
 * Fetch one real photo per destination city and store it as
 * apps/web/public/images/destinations/{slug}.jpg.
 *
 * Source: Wikipedia REST page-summary lead image (the same hand-picked
 * photo that tops each city's article — almost always a skyline or
 * landmark). Downloaded via Commons Special:FilePath?width=1600 so we get
 * a pre-sized JPEG, then normalised through GD for uniform web weight.
 *
 * Run:  php ops/assets/destinations/fetch-images.php
 */

$slugs = [
    'juba'        => 'Juba',
    'addis-ababa' => 'Addis Ababa',
    'nairobi'     => 'Nairobi',
    'dubai'       => 'Dubai',
    'cairo'       => 'Cairo',
    'entebbe'     => 'Entebbe',
    'khartoum'    => 'Khartoum',
    'istanbul'    => 'Istanbul',
    'jeddah'      => 'Jeddah',
    'wau'         => 'Wau, South Sudan',
    'malakal'     => 'Malakal',
    'doha'        => 'Doha',
    'mombasa'       => 'Mombasa',
    'zanzibar'      => 'Zanzibar City',
    'dar-es-salaam' => 'Dar es Salaam',
    'kilimanjaro'   => 'Mount Kilimanjaro',
    'kigali'        => 'Kigali',
    'johannesburg'  => 'Johannesburg',
    'cape-town'     => 'Cape Town',
    'lagos'         => 'Lagos',
    'accra'         => 'Accra',
    'abidjan'       => 'Abidjan',
    'dakar'         => 'Dakar',
    'marrakech'     => 'Marrakesh',
    'sharm-el-sheikh' => 'Sharm El Sheikh',
    'hurghada'      => 'Hurghada',
];

$outDir = dirname(__DIR__, 3) . '/apps/web/public/images/destinations';
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

$ua = 'SkyGoAssets/1.0 (asset fetch; contact local dev)';

function httpGet(string $url, string $ua): string|false
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_USERAGENT => $ua,
        CURLOPT_TIMEOUT => 40,
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return $body === false ? false : $body;
}

foreach ($slugs as $slug => $title) {
    $dst = $outDir . '/' . $slug . '.jpg';
    if (file_exists($dst) && filesize($dst) > 30_000) {
        echo "{$slug}: exists, skipping\n";
        continue;
    }
    $api = 'https://en.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode($title);
    $json = httpGet($api, $ua);
    $meta = $json ? json_decode($json, true) : null;
    $imgUrl = $meta['originalimage']['source'] ?? $meta['thumbnail']['source'] ?? null;

    if ($imgUrl === null) {
        echo "{$slug}: NO IMAGE ({$title})\n";
        continue;
    }

    // Route through Special:FilePath for a 1600px JPEG thumbnail when the
    // source is a Commons file — keeps weight sane and dodges webp/heic.
    if (str_contains($imgUrl, '/wikipedia/commons/')) {
        $file = rawurldecode(basename(parse_url($imgUrl, PHP_URL_PATH)));
        $imgUrl = 'https://commons.wikimedia.org/wiki/Special:FilePath/'
            . rawurlencode($file) . '?width=1600';
    }

    $bin = httpGet($imgUrl, $ua);
    if ($bin === false || strlen($bin) < 30_000) {
        echo "{$slug}: download failed/small ({$imgUrl})\n";
        continue;
    }

    $src = @imagecreatefromstring($bin);
    if ($src === false) {
        echo "{$slug}: not an image ({$imgUrl})\n";
        continue;
    }

    $w = imagesx($src);
    $h = imagesy($src);
    $dst = $outDir . '/' . $slug . '.jpg';
    imagejpeg($src, $dst, 84);
    imagedestroy($src);
    echo sprintf("%-13s %sx%s -> %s (%d KB)\n", $slug, $w, $h, basename($imgUrl), (int) (filesize($dst) / 1024));
}
