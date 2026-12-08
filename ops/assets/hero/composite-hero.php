<?php
// One-off composite: SkyGo livery onto the 737 departure photo (1920x1280).
// Source: Wikimedia Commons "Ryanair Boeing 737-800 Oporto Departure"
// (CC BY-SA) — titles/livery overpainted; regenerate with:
//   php ops/assets/hero/composite-hero.php
$src = __DIR__ . '/source-737.jpg';
$im = imagecreatefromjpeg($src);
imagealphablending($im, true);
$font = 'C:/Windows/Fonts/arialbd.ttf';
$navy = imagecolorallocate($im, 10, 28, 66);
$white = imagecolorallocate($im, 244, 246, 250);
$tailBlue = imagecolorallocate($im, 20, 35, 75);

// 1) white band over the RYANAIR wordmark strip
imagefilledpolygon($im, [805, 592, 1265, 568, 1262, 662, 805, 662], 4, $white);

// 2) cover the nose harp sliver next to the door window
imagefilledrectangle($im, 1255, 545, 1300, 610, $white);

// 3) cover tail harp — tight rectangle inside the tail body
imagefilledrectangle($im, 140, 540, 265, 665, $tailBlue);

// 4) cover the rear registration text
imagefilledrectangle($im, 435, 685, 480, 702, $white);

// 5) SKYGO wordmark along the fuselage strip
imagettftext($im, 80, 5, 870, 648, $navy, $font, 'SKYGO');

// 6) grade: darken + cool navy tint so white hero copy reads on it
imagefilter($im, IMG_FILTER_BRIGHTNESS, -55);
imagefilter($im, IMG_FILTER_COLORIZE, 10, 25, 55);

imagejpeg($im, __DIR__ . '/../../../apps/web/public/images/hero-plane.jpg', 82);
echo "done\n";
