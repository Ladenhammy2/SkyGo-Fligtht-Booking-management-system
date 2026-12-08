<?php
// One-off composite: SkyGo livery onto the WestJet 737-600 approach photo
// (1920x1287, CC BY-SA 2.0, Wikimedia Commons). Regenerate with:
//   php ops/assets/hero/composite-westjet.php
$src = __DIR__ . '/source-westjet.jpg';
$im = imagecreatefromjpeg($src);
if (!$im) { fwrite(STDERR, "load failed\n"); exit(1); }

// Clone-patch: copy a clean fuselage slice over the markings so the
// shading gradient survives instead of a flat rectangle. Tones sampled
// from the source: fuselage band ~ (165-180), rear ~ (155), wing ~ (97).
imagecopy($im, $im, 380, 668, 380, 636, 450, 42);   // WESTJET wordmark + trailing "ws" mark

// "BOEING 737-600" — shaded fuselage, flat fill (local tone ~155).
$rear = imagecolorallocate($im, 158, 156, 148);
imagefilledpolygon($im, [1096, 736, 1276, 736, 1276, 772, 1096, 772], 4, $rear);

// Rear registration C-GWSB — flat fill; cloning above hits the tail swoosh.
imagefilledpolygon($im, [1402, 678, 1514, 678, 1514, 703, 1402, 703], 4, $rear);

// Underwing reg C-GWSB — steep diagonal on the dark shaded wing underside.
$wing = imagecolorallocate($im, 98, 97, 85);
imagefilledpolygon($im, [978, 608, 1045, 598, 1074, 498, 958, 510], 4, $wing);

// Tail: cover the white arrow on the light-blue band with a gold chevron.
$gold = imagecolorallocate($im, 198, 154, 42);
imagefilledpolygon($im, [1545, 470, 1657, 450, 1662, 475, 1558, 500], 4, $gold);

// SKYGO titles — navy bold over the patched wordmark area.
$navy = imagecolorallocate($im, 16, 34, 64);
imagettftext($im, 58, 0, 400, 706, $navy, 'C:/Windows/Fonts/arialbd.ttf', 'SKYGO');

imagejpeg($im, __DIR__ . '/../../../apps/web/public/images/hero-jet.jpg', 86);
echo "done\n";
