<?php
// Generates the official Dong Khoi Store favicon SVG and converts to PNG/ICO

$svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="512" height="512">
  <defs>
    <!-- Background Gradient -->
    <linearGradient id="bgGrad" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#188bf6"/>
      <stop offset="50%" stop-color="#0b74e5"/>
      <stop offset="100%" stop-color="#00479e"/>
    </linearGradient>

    <!-- Gold Accent Gradient -->
    <linearGradient id="goldGrad" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#ffe259"/>
      <stop offset="100%" stop-color="#ffa726"/>
    </linearGradient>

    <!-- Subtle Drop Shadow -->
    <filter id="dropShadow" x="-10%" y="-10%" width="130%" height="130%">
      <feDropShadow dx="0" dy="12" stdDeviation="16" flood-color="#001a40" flood-opacity="0.35"/>
    </filter>

    <filter id="iconShadow" x="-10%" y="-10%" width="130%" height="130%">
      <feDropShadow dx="0" dy="6" stdDeviation="8" flood-color="#002b66" flood-opacity="0.25"/>
    </filter>
  </defs>

  <!-- Outer Rounded Container -->
  <rect x="20" y="20" width="472" height="472" rx="112" fill="url(#bgGrad)" filter="url(#dropShadow)"/>
  
  <!-- Subtle border highlight -->
  <rect x="22" y="22" width="468" height="468" rx="110" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="4"/>

  <!-- Shopping Bag Handle (Top) -->
  <path d="M 186 168 A 70 70 0 0 1 326 168" fill="none" stroke="url(#goldGrad)" stroke-width="26" stroke-linecap="round"/>

  <!-- Shopping Bag / Storefront Body Background -->
  <path d="M 112 186 L 400 186 L 372 404 C 370 418 358 428 344 428 L 168 428 C 154 428 142 418 140 404 Z" 
        fill="#ffffff" filter="url(#iconShadow)"/>

  <!-- Bag Fold / Rim Accent -->
  <path d="M 106 186 C 106 180 110 176 116 176 L 396 176 C 402 176 406 180 406 186 L 402 206 L 110 206 Z" 
        fill="url(#goldGrad)"/>

  <!-- Monogram "DK" inside Bag -->
  <!-- Letter D -->
  <path d="M 180 236 L 226 236 C 254 236 274 252 274 286 C 274 320 254 336 226 336 L 180 336 Z M 204 258 L 204 314 L 224 314 C 238 314 248 304 248 286 C 248 268 238 258 224 258 Z" 
        fill="#0b74e5"/>

  <!-- Letter K -->
  <path d="M 288 236 L 312 236 L 312 278 L 338 236 L 366 236 L 332 284 L 370 336 L 342 336 L 312 292 L 312 336 L 288 336 Z" 
        fill="#0b74e5"/>

  <!-- Underline Accent in Bag -->
  <rect x="180" y="358" width="160" height="12" rx="6" fill="url(#goldGrad)"/>

  <!-- Mini Star/Sparkle at top-right of Bag -->
  <path d="M 400 110 L 406 126 L 422 132 L 406 138 L 400 154 L 394 138 L 378 132 L 394 126 Z" fill="url(#goldGrad)"/>
</svg>
SVG;

$assetsDir = __DIR__ . '/../assets/images';
if (!is_dir($assetsDir)) {
    mkdir($assetsDir, 0777, true);
}

// 1. Save SVG
$svgFile = $assetsDir . '/favicon.svg';
file_put_contents($svgFile, $svg);
echo "Saved SVG: $svgFile\n";

// 2. Generate PNG images using GD
function createPngIcon($size, $svgPath, $outputPath) {
    $img = imagecreatetruecolor($size, $size);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
    imagefilledrectangle($img, 0, 0, $size, $size, $transparent);
    imagealphablending($img, true);

    // Scaling factor
    $s = $size / 512.0;

    // Colors
    $bluePrimary = imagecolorallocate($img, 11, 116, 229);
    $blueDark    = imagecolorallocate($img, 0, 71, 158);
    $gold        = imagecolorallocate($img, 255, 180, 0);
    $white       = imagecolorallocate($img, 255, 255, 255);

    // Draw background rounded rectangle (anti-aliased corners)
    $radius = intval(112 * $s);
    $x1 = intval(20 * $s);
    $y1 = intval(20 * $s);
    $x2 = intval(492 * $s);
    $y2 = intval(492 * $s);

    // Fill gradient vertically
    for ($y = $y1; $y <= $y2; $y++) {
        $ratio = ($y - $y1) / max(1, ($y2 - $y1));
        $r = intval(24 * (1 - $ratio) + 0 * $ratio);
        $g = intval(139 * (1 - $ratio) + 71 * $ratio);
        $b = intval(246 * (1 - $ratio) + 158 * $ratio);
        $c = imagecolorallocate($img, $r, $g, $b);

        // Calculate horizontal bounds with corner rounding
        $dx = 0;
        if ($y < $y1 + $radius) {
            $dy = ($y1 + $radius) - $y;
            $dx = $radius - sqrt(max(0, $radius * $radius - $dy * $dy));
        } elseif ($y > $y2 - $radius) {
            $dy = $y - ($y2 - $radius);
            $dx = $radius - sqrt(max(0, $radius * $radius - $dy * $dy));
        }
        $lineX1 = intval($x1 + $dx);
        $lineX2 = intval($x2 - $dx);
        if ($lineX2 >= $lineX1) {
            imageline($img, $lineX1, $y, $lineX2, $y, $c);
        }
    }

    // Draw Shopping Bag handle (arc)
    $handleThick = max(2, intval(26 * $s));
    imagesetthickness($img, $handleThick);
    imagearc($img, intval(256 * $s), intval(170 * $s), intval(140 * $s), intval(140 * $s), 180, 360, $gold);
    imagesetthickness($img, 1);

    // Draw White Bag Body
    $pts = [
        intval(112 * $s), intval(186 * $s),
        intval(400 * $s), intval(186 * $s),
        intval(372 * $s), intval(414 * $s),
        intval(140 * $s), intval(414 * $s)
    ];
    imagefilledpolygon($img, $pts, 4, $white);

    // Draw Gold Rim
    imagefilledrectangle($img, intval(106 * $s), intval(176 * $s), intval(406 * $s), intval(196 * $s), $gold);

    // Draw "DK" or Emblem depending on size
    if ($size >= 32) {
        // High-res rendering: D and K letters
        // Letter D
        $dLeft = intval(180 * $s);
        $dTop = intval(236 * $s);
        $dWidth = intval(46 * $s);
        $dHeight = intval(100 * $s);
        $th = max(2, intval(24 * $s));
        
        // D stem
        imagefilledrectangle($img, $dLeft, $dTop, $dLeft + $th, $dTop + $dHeight, $bluePrimary);
        // D top & bottom
        imagefilledrectangle($img, $dLeft, $dTop, $dLeft + $dWidth, $dTop + $th, $bluePrimary);
        imagefilledrectangle($img, $dLeft, $dTop + $dHeight - $th, $dLeft + $dWidth, $dTop + $dHeight, $bluePrimary);
        // D right curve
        imagefilledellipse($img, $dLeft + $dWidth, $dTop + intval($dHeight / 2), intval(56 * $s), $dHeight, $bluePrimary);
        imagefilledellipse($img, $dLeft + $dWidth - intval(10 * $s), $dTop + intval($dHeight / 2), intval(30 * $s), $dHeight - intval(2 * $th), $white);
        imagefilledrectangle($img, $dLeft + $th, $dTop + $th, $dLeft + $dWidth - intval(10 * $s), $dTop + $dHeight - $th, $white);

        // Letter K
        $kLeft = intval(288 * $s);
        $kTop = intval(236 * $s);
        imagefilledrectangle($img, $kLeft, $kTop, $kLeft + $th, $kTop + $dHeight, $bluePrimary);
        
        imagesetthickness($img, $th);
        imageline($img, $kLeft + $th, $kTop + intval($dHeight / 2), intval(355 * $s), $kTop + intval(6 * $s), $bluePrimary);
        imageline($img, $kLeft + $th, $kTop + intval($dHeight / 2), intval(355 * $s), $kTop + $dHeight - intval(6 * $s), $bluePrimary);
        imagesetthickness($img, 1);

        // Gold underline
        imagefilledrectangle($img, intval(180 * $s), intval(360 * $s), intval(340 * $s), intval(372 * $s), $gold);
    } else {
        // Small icon (16x16) crisp block letters
        $c = $bluePrimary;
        imagefilledrectangle($img, intval(150 * $s), intval(230 * $s), intval(230 * $s), intval(350 * $s), $c);
        imagefilledrectangle($img, intval(280 * $s), intval(230 * $s), intval(360 * $s), intval(350 * $s), $c);
        imagefilledrectangle($img, intval(180 * $s), intval(265 * $s), intval(205 * $s), intval(315 * $s), $white);
    }

    imagepng($img, $outputPath);
    imagedestroy($img);
    echo "Saved PNG ($size x $size): $outputPath\n";
}

createPngIcon(512, $svgFile, $assetsDir . '/logo.png');
createPngIcon(180, $svgFile, $assetsDir . '/apple-touch-icon.png');
createPngIcon(64, $svgFile, $assetsDir . '/favicon-64x64.png');
createPngIcon(32, $svgFile, $assetsDir . '/favicon-32x32.png');
createPngIcon(16, $svgFile, $assetsDir . '/favicon-16x16.png');

// 3. Build multi-resolution ICO file (containing 16x16, 32x32, 48x48)
function buildIcoFile($pngSizes, $assetsDir, $icoPath) {
    $imagesData = [];
    foreach ($pngSizes as $sz) {
        $pngPath = $assetsDir . "/favicon-{$sz}x{$sz}.png";
        if (file_exists($pngPath)) {
            $imagesData[] = [
                'width'  => $sz,
                'height' => $sz,
                'data'   => file_get_contents($pngPath)
            ];
        }
    }

    $numImages = count($imagesData);
    $header = pack('vvv', 0, 1, $numImages);
    $entries = '';
    $dataBlock = '';
    $offset = 6 + ($numImages * 16);

    foreach ($imagesData as $img) {
        $w = ($img['width'] >= 256) ? 0 : $img['width'];
        $h = ($img['height'] >= 256) ? 0 : $img['height'];
        $len = strlen($img['data']);

        $entries .= pack('CCCCvvVV', $w, $h, 0, 0, 1, 32, $len, $offset);
        $dataBlock .= $img['data'];
        $offset += $len;
    }

    file_put_contents($icoPath, $header . $entries . $dataBlock);
    echo "Saved ICO: $icoPath (" . strlen($header . $entries . $dataBlock) . " bytes)\n";
}

createPngIcon(48, $svgFile, $assetsDir . '/favicon-48x48.png');
buildIcoFile([16, 32, 48], $assetsDir, $assetsDir . '/favicon.ico');

echo "Favicon generation complete!\n";
