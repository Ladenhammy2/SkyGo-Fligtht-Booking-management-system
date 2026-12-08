<?php
// One-off composite: SkyGo "black bizjet" hero from the G650 B-602M photo
// (1920x1280, CC BY-SA 4.0, Wikimedia Commons). Order matters:
//   1) charcoal remap inside plane mask rects on the ORIGINAL pixels —
//      the sky is still strongly blue here (b-r ~160), so b>r+50 is a
//      reliable sky-skip
//   2) lighten the remaining blue sky to a pale cloud tone
//   3) polygon-smooth the tail fin + lower wing (kills livery ghosts and
//      mottle while preserving silhouette + window/engine detail);
//      clone-patch the "RIZHAO STEEL" title strip; drop the nose gear
//   4) silver SKYGO titles + warm nacelle glow
// Regenerate: php ops/assets/hero/composite-g650.php
$im = imagecreatefromjpeg(__DIR__ . '/source-g650.jpg');
if (!$im) { fwrite(STDERR, "load failed\n"); exit(1); }
$w = imagesx($im); $h = imagesy($im);

// PASS 1 — charcoal remap inside plane mask rects (sky still blue).
// Rects err toward covering too much; the blue skip protects the sky.
$masks = [
    [50, 370, 440, 700],    // tail assembly
    [50, 540, 1780, 810],   // fuselage + nacelles + nose + belly edge
    [440, 300, 940, 800],   // swept upper wing
    [370, 640, 1130, 1010], // lower wing / belly shadow
];
foreach ($masks as [$x0, $y0, $x1, $y1]) {
    for ($y = $y0; $y <= $y1; $y++) {
        for ($x = $x0; $x <= $x1; $x++) {
            $c = imagecolorat($im, $x, $y);
            $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            if ($b > $r + 50) continue; // true sky (still blue)
            $lum = (int)(0.299 * $r + 0.587 * $g + 0.114 * $b);
            $reddish = $r > $g + 15 && $r > $b + 15;
            if ($lum <= 55 && ! $reddish) continue; // windows/deep shadow stay
            $nl = $lum > 235 ? 105 : (int)(12 + $lum * 0.15);
            imagesetpixel($im, $x, $y, imagecolorallocate($im, $nl, $nl, min(255, $nl + 5)));
        }
    }
}

// PASS 2 — lighten the sky.
for ($y = 0; $y < $h; $y++) {
    for ($x = 0; $x < $w; $x++) {
        $c = imagecolorat($im, $x, $y);
        $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
        if ($b > $r + 20 && $b > $g + 10) {
            imagesetpixel($im, $x, $y, imagecolorallocate($im,
                (int)($r * 0.2 + 232 * 0.8),
                (int)($g * 0.2 + 242 * 0.8),
                (int)($b * 0.2 + 250 * 0.8)));
        }
    }
}

// PASS 3 — polish on the finished charcoal.
// Smooth: inside the polygon, clamp any pixel brighter than 55 -> 42.
// Sky stays untouched (it's ~235); plane shading below 55 is preserved.
$smooth = function (array $poly, int $x0, int $y0, int $x1, int $y1) use ($im): void {
    $n = (int)(count($poly) / 2);
    for ($y = $y0; $y <= $y1; $y++) {
        for ($x = $x0; $x <= $x1; $x++) {
            $inside = false;
            for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                $xi = $poly[$i * 2]; $yi = $poly[$i * 2 + 1];
                $xj = $poly[$j * 2]; $yj = $poly[$j * 2 + 1];
                if (($yi > $y) !== ($yj > $y)
                    && $x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi) {
                    $inside = ! $inside;
                }
            }
            if (! $inside) continue;
            $c = imagecolorat($im, $x, $y);
            $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            if ($b > $r + 35) continue; // lightened sky (~48) — never touch
            imagesetpixel($im, $x, $y, imagecolorallocate($im, 42, 42, 46));
        }
    }
};
// Tail fin + tailplanes.
$smooth([45, 435, 110, 380, 200, 380, 260, 470, 300, 480, 355, 560,
         435, 570, 435, 720, 230, 720], 45, 375, 435, 720);
// Lower wing + belly shadow + mains gear zone (below fuselage bottom ~y760,
// clear of the window row at ~y665).
$smooth([380, 700, 460, 640, 620, 640, 640, 790, 1130, 790, 1130, 1010,
         380, 1010], 380, 640, 1130, 1010);
// Upper wing surface incl. the wingtip (stops above the window row ~y665).
$smooth([440, 320, 470, 295, 560, 290, 940, 580, 940, 645, 560, 645, 470, 500],
        440, 290, 940, 645);
// Mid fuselage-top + pylon zone behind the wing (windows ~dark already,
// RIZHAO clone takes over at x1128).
$smooth([430, 635, 1125, 635, 1125, 810, 430, 810], 430, 635, 1125, 810);
// Forward lower fuselage — below the window row/SKYGO (~y690 down to belly).
$smooth([1125, 690, 1610, 690, 1610, 830, 1125, 830], 1125, 690, 1610, 830);

// Last slivers: mid-lum non-sky spots -> 42 (sky ~235 stays untouched).
$patch = function (int $x0, int $y0, int $x1, int $y1) use ($im): void {
    for ($y = $y0; $y <= $y1; $y++) {
        for ($x = $x0; $x <= $x1; $x++) {
            $c = imagecolorat($im, $x, $y);
            $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
            $lum = (int)(0.299 * $r + 0.587 * $g + 0.114 * $b);
            if ($lum > 55 && $lum < 205 && $b < $r + 45) {
                imagesetpixel($im, $x, $y, imagecolorallocate($im, 42, 42, 46));
            }
        }
    }
};
$patch(290, 480, 340, 530);   // tail-fin tip whites
$patch(95, 580, 135, 625);    // left tailplane tip
$patch(1560, 770, 1610, 805); // bump under the nose
// Nose cone (SKYGO titles are drawn after this, so they survive).
$smooth([1600, 660, 1700, 640, 1775, 700, 1780, 770, 1650, 800, 1600, 800],
        1595, 635, 1785, 805);

// "RIZHAO STEEL" strip + tail reg <- clean dark areas nearby.
imagecopy($im, $im, 1128, 642, 1128, 700, 292, 48);
imagecopy($im, $im, 548, 598, 700, 598, 105, 45); // "B-602M"

// Nose gear: replace the below-belly zone with sky cloned from the left.
imagecopy($im, $im, 1600, 800, 1510, 800, 60, 80);

// Warm engine glow at the nacelle intake.
imageellipse($im, 585, 725, 36, 36, imagecolorallocatealpha($im, 255, 150, 60, 105));
imagefilledellipse($im, 585, 725, 18, 18, imagecolorallocatealpha($im, 255, 170, 80, 100));

// SKYGO titles — pale silver on the forward fuselage band.
$title = imagecolorallocate($im, 225, 230, 236);
imagettftext($im, 30, 0, 1445, 672, $title, 'C:/Windows/Fonts/arialbd.ttf', 'SKYGO');

imagejpeg($im, __DIR__ . '/../../../apps/web/public/images/hero-jet.jpg', 88);
echo "done\n";
