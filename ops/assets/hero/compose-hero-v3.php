<?php
// Build the final hero asset at hero aspect (1900x700): flat sky canvas
// matching v2's own sky tone (#b9d6eb) so the pasted jet region blends
// invisibly + jet scaled ~72% width in the bottom band. CSS cloud
// billows then finish the cloud-sea effect over the bottom edge.
$src = imagecreatefromjpeg(__DIR__ . '/../../../apps/web/public/images/hero-jet-v2.jpg');
if (!$src) { fwrite(STDERR, "load failed\n"); exit(1); }

$W = 1900; $H = 700;
$out = imagecreatetruecolor($W, $H);
$sky = imagecolorallocate($out, 185, 214, 235); // v2's uniform sky tone
imagefilledrectangle($out, 0, 0, $W, $H, $sky);

// Jet region of v2: x20-1885, y300-815 (fuselage + wings + tail).
imagecopyresampled(
    $out, $src,
    265, 235,          // dest x,y — bottom band, jet ends ~y635
    20, 300,           // src x,y
    1370, 400,         // dest w,h  (~72% width)
    1865, 515          // src w,h
);

imagejpeg($out, __DIR__ . '/../../../apps/web/public/images/hero-jet-v3.jpg', 86);
echo "done\n";
