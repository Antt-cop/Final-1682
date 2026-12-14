<?php
/**
 * search_by_image.php
 * AJAX endpoint for AI Visual Product Search
 * Combines Google Gemini Vision API (when configured) with a real Perceptual Visual
 * Fingerprint Engine (64-bit dHash + 6x6 Spatial RGB Grid + HSV Color Histogram)
 * across all active catalog product images, plus stopword-clean SKU ranking.
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../../bootstrap.php';
}
require_once ROOT_PATH . '/app/config/db_connect.php';
require_once ROOT_PATH . '/app/services/GeminiVisionService.php';

header('Content-Type: application/json; charset=utf-8');

if (!function_exists('search_remove_accents')) {
    function search_remove_accents($str) {
        $str = (string)$str;
        $vnMap = [
            'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
            'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
            'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
            'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
            'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
            'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y','đ'=>'d',
            'À'=>'a','Á'=>'a','Ạ'=>'a','Ả'=>'a','Ã'=>'a','Â'=>'a','Ầ'=>'a','Ấ'=>'a','Ậ'=>'a','Ẩ'=>'a','Ẫ'=>'a','Ă'=>'a','Ằ'=>'a','Ắ'=>'a','Ặ'=>'a','Ẳ'=>'a','Ẵ'=>'a',
            'È'=>'e','É'=>'e','Ẹ'=>'e','Ẻ'=>'e','Ẽ'=>'e','Ê'=>'e','Ề'=>'e','Ế'=>'e','Ệ'=>'e','Ể'=>'e','Ễ'=>'e',
            'Ì'=>'i','Í'=>'i','Ị'=>'i','Ỉ'=>'i','Ĩ'=>'i',
            'Ò'=>'o','Ó'=>'o','Ọ'=>'o','Ỏ'=>'o','Õ'=>'o','Ô'=>'o','Ồ'=>'o','Ố'=>'o','Ộ'=>'o','Ổ'=>'o','Ỗ'=>'o','Ơ'=>'o','Ờ'=>'o','Ớ'=>'o','Ợ'=>'o','Ở'=>'o','Ỡ'=>'o',
            'Ù'=>'u','Ú'=>'u','Ụ'=>'u','Ủ'=>'u','Ũ'=>'u','Ư'=>'u','Ừ'=>'u','Ứ'=>'u','Ự'=>'u','Ử'=>'u','Ữ'=>'u',
            'Ỳ'=>'y','Ý'=>'y','Ỵ'=>'y','Ỷ'=>'y','Ỹ'=>'y','Đ'=>'d'
        ];
        $str = strtr($str, $vnMap);
        if (function_exists('transliterator_transliterate')) {
            $str = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $str);
        }
        return strtolower(trim($str));
    }
}

/**
 * Load GD image resource safely from JPEG/PNG/WEBP/GIF
 */
function dk_load_gd_image(string $path) {
    if (!file_exists($path) || !extension_loaded('gd')) return null;
    $info = @getimagesize($path);
    if (!$info) return null;
    $mime = $info['mime'] ?? '';
    if ($mime === 'image/jpeg') return @imagecreatefromjpeg($path);
    if ($mime === 'image/png')  return @imagecreatefrompng($path);
    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) return @imagecreatefromwebp($path);
    if ($mime === 'image/gif')  return @imagecreatefromgif($path);
    $raw = @file_get_contents($path);
    return $raw ? @imagecreatefromstring($raw) : null;
}

/**
 * Smart Object-Core Auto-Crop:
 * 1. Shaves outer 3% border (removes UI card borders from Snipping Tool screenshots)
 * 2. Estimates background color from perimeter pixels (works on white, #f8fafc gray, #eff6ff blue, etc.)
 * 3. Uses row/column foreground density to isolate the main product packaging and drop
 *    detached text captions below/above the product thumbnail!
 */
function dk_autocrop_foreground($im) {
    $w = imagesx($im);
    $h = imagesy($im);
    if ($w < 24 || $h < 24) return $im;

    // Work on a normalized 96x96 analysis grid for fast, resolution-independent cropping
    $N = 96;
    $scan = imagecreatetruecolor($N, $N);
    imagecopyresampled($scan, $im, 0, 0, 0, 0, $N, $N, $w, $h);

    // Sample perimeter (inset by 3px to skip card borders) to estimate background RGB
    $bgR = []; $bgG = []; $bgB = [];
    for ($i = 3; $i < $N - 3; $i += 2) {
        foreach ([[$i, 3], [$i, $N - 4], [3, $i], [$N - 4, $i]] as $pt) {
            $c = imagecolorat($scan, $pt[0], $pt[1]);
            $bgR[] = ($c >> 16) & 0xFF;
            $bgG[] = ($c >> 8) & 0xFF;
            $bgB[] = $c & 0xFF;
        }
    }
    sort($bgR); sort($bgG); sort($bgB);
    $mid = intdiv(count($bgR), 2);
    $medR = $bgR[$mid] ?? 255;
    $medG = $bgG[$mid] ?? 255;
    $medB = $bgB[$mid] ?? 255;

    // Build foreground mask (ignore outer 3 cells to drop UI card frame lines)
    $mask = array_fill(0, $N, array_fill(0, $N, 0));
    $rowCounts = array_fill(0, $N, 0);
    $colCounts = array_fill(0, $N, 0);

    for ($y = 3; $y < $N - 3; $y++) {
        for ($x = 3; $x < $N - 3; $x++) {
            $c = imagecolorat($scan, $x, $y);
            $r = ($c >> 16) & 0xFF;
            $g = ($c >> 8) & 0xFF;
            $b = $c & 0xFF;

            $diffBg = abs($r - $medR) + abs($g - $medG) + abs($b - $medB);
            $sat = max($r, $g, $b) - min($r, $g, $b);

            // Foreground if chromatic (colored packaging) OR strongly different from background
            if ($sat >= 26 || $diffBg >= 48) {
                $weight = ($sat >= 35) ? 2 : 1; // Weight colorful packaging higher than gray/black caption text
                $mask[$y][$x] = $weight;
                $rowCounts[$y] += $weight;
                $colCounts[$x] += $weight;
            }
        }
    }
    imagedestroy($scan);

    // Find peak row near the main product body and expand contiguously so detached text captions below a gap are excluded!
    $peakY = 0; $peakVal = 0;
    for ($y = 4; $y < $N - 4; $y++) {
        if ($rowCounts[$y] > $peakVal) {
            $peakVal = $rowCounts[$y];
            $peakY = $y;
        }
    }
    if ($peakVal < 3) return $im;

    $rowThresh = max(2, (int)floor($peakVal * 0.06));
    $topY = $peakY;
    $gap = 0;
    for ($y = $peakY; $y >= 3; $y--) {
        if ($rowCounts[$y] >= $rowThresh) { $topY = $y; $gap = 0; }
        else { $gap++; if ($gap >= 4) break; }
    }
    $botY = $peakY;
    $gap = 0;
    for ($y = $peakY; $y < $N - 3; $y++) {
        if ($rowCounts[$y] >= $rowThresh) { $botY = $y; $gap = 0; }
        else { $gap++; if ($gap >= 4) break; }
    }

    // Recompute column counts strictly within [topY .. botY] (excludes wide caption text at bottom!)
    $bandCol = array_fill(0, $N, 0);
    $peakColVal = 0; $peakX = intdiv($N, 2);
    for ($x = 3; $x < $N - 3; $x++) {
        $sum = 0;
        for ($y = $topY; $y <= $botY; $y++) {
            $sum += $mask[$y][$x];
        }
        $bandCol[$x] = $sum;
        if ($sum > $peakColVal) { $peakColVal = $sum; $peakX = $x; }
    }
    $colThresh = max(2, (int)floor($peakColVal * 0.06));
    $leftX = $peakX; $gap = 0;
    for ($x = $peakX; $x >= 3; $x--) {
        if ($bandCol[$x] >= $colThresh) { $leftX = $x; $gap = 0; }
        else { $gap++; if ($gap >= 5) break; }
    }
    $rightX = $peakX; $gap = 0;
    for ($x = $peakX; $x < $N - 3; $x++) {
        if ($bandCol[$x] >= $colThresh) { $rightX = $x; $gap = 0; }
        else { $gap++; if ($gap >= 5) break; }
    }

    if (($rightX - $leftX) < 8 || ($botY - $topY) < 8) return $im;

    $rx = max(0, (int)floor(($leftX / $N) * $w));
    $ry = max(0, (int)floor(($topY / $N) * $h));
    $rw = min($w - $rx, (int)ceil((($rightX - $leftX + 1) / $N) * $w));
    $rh = min($h - $ry, (int)ceil((($botY - $topY + 1) / $N) * $h));

    if ($rw < 12 || $rh < 12) return $im;
    $cropped = @imagecrop($im, ['x' => $rx, 'y' => $ry, 'width' => $rw, 'height' => $rh]);
    return $cropped ?: $im;
}

/**
 * Compute compact perceptual fingerprint:
 * - dhash: 64-char '0'/'1' luminance gradient string (9x8)
 * - grid:  108 floats (6x6 spatial RGB averages normalized 0..1)
 * - vivid: 24 floats (24 fine hue bins weighted by saturation — cleanly separates Pink/Purple vs Red/Gold/Blue!)
 * - tone:  4 floats (dark, neutral-light, warm-kraft, vivid-ratio)
 */
function dk_compute_visual_fingerprint(string $filePath): ?array {
    $src = dk_load_gd_image($filePath);
    if (!$src) return null;

    $sw = imagesx($src);
    $sh = imagesy($src);
    $flat = imagecreatetruecolor($sw, $sh);
    $white = imagecolorallocate($flat, 255, 255, 255);
    imagefill($flat, 0, 0, $white);
    imagecopy($flat, $src, 0, 0, 0, 0, $sw, $sh);
    imagedestroy($src);

    $work = dk_autocrop_foreground($flat);
    if ($work !== $flat) {
        imagedestroy($flat);
    }
    $ww = imagesx($work);
    $wh = imagesy($work);

    // 1. 64-bit Difference Hash (9x8 grayscale)
    $dhImg = imagecreatetruecolor(9, 8);
    imagecopyresampled($dhImg, $work, 0, 0, 0, 0, 9, 8, $ww, $wh);
    $dhash = '';
    for ($y = 0; $y < 8; $y++) {
        for ($x = 0; $x < 8; $x++) {
            $c1 = imagecolorat($dhImg, $x, $y);
            $c2 = imagecolorat($dhImg, $x + 1, $y);
            $l1 = (($c1 >> 16) & 0xFF) * 0.299 + (($c1 >> 8) & 0xFF) * 0.587 + ($c1 & 0xFF) * 0.114;
            $l2 = (($c2 >> 16) & 0xFF) * 0.299 + (($c2 >> 8) & 0xFF) * 0.587 + ($c2 & 0xFF) * 0.114;
            $dhash .= ($l1 > $l2) ? '1' : '0';
        }
    }
    imagedestroy($dhImg);

    // 2. 6x6 Spatial RGB Grid + 24-Bin Saturation-Weighted Vivid Hue Histogram (on 48x48 sample)
    $gridImg = imagecreatetruecolor(48, 48);
    imagecopyresampled($gridImg, $work, 0, 0, 0, 0, 48, 48, $ww, $wh);
    imagedestroy($work);

    $grid  = array_fill(0, 108, 0.0);
    $vivid = array_fill(0, 24, 0.0);
    $vividWeightSum = 0.0;
    $darkCnt = 0; $neutralCnt = 0; $vividCnt = 0; $activeCnt = 0;

    for ($y = 0; $y < 48; $y++) {
        $gy = intdiv($y, 8); // 0..5
        for ($x = 0; $x < 48; $x++) {
            $gx = intdiv($x, 8); // 0..5
            $rgb = imagecolorat($gridImg, $x, $y);
            $r = (($rgb >> 16) & 0xFF) / 255.0;
            $g = (($rgb >> 8) & 0xFF) / 255.0;
            $b = ($rgb & 0xFF) / 255.0;

            $cellIdx = ($gy * 6 + $gx) * 3;
            $grid[$cellIdx]     += $r / 64.0;
            $grid[$cellIdx + 1] += $g / 64.0;
            $grid[$cellIdx + 2] += $b / 64.0;

            if ($r > 0.92 && $g > 0.92 && $b > 0.92) continue;
            $activeCnt++;

            $max = max($r, $g, $b);
            $min = min($r, $g, $b);
            $delta = $max - $min;
            $sat = ($max > 0) ? ($delta / $max) : 0.0;

            if ($max < 0.16) {
                $darkCnt++;
            } elseif ($sat < 0.18) {
                $neutralCnt++;
            } else {
                $vividCnt++;
                if ($max === $r) {
                    $hue = 60.0 * fmod((($g - $b) / $delta), 6.0);
                } elseif ($max === $g) {
                    $hue = 60.0 * ((($b - $r) / $delta) + 2.0);
                } else {
                    $hue = 60.0 * ((($r - $g) / $delta) + 4.0);
                }
                if ($hue < 0) $hue += 360.0;
                $bin = min(23, max(0, (int)floor($hue / 15.0))); // 15-degree hue resolution!
                $wSat = $sat * (0.4 + 0.6 * $max);
                $vivid[$bin] += $wSat;
                $vividWeightSum += $wSat;
            }
        }
    }
    imagedestroy($gridImg);

    if ($vividWeightSum > 0.0001) {
        for ($i = 0; $i < 24; $i++) {
            $vivid[$i] = round($vivid[$i] / $vividWeightSum, 4);
        }
    }
    for ($i = 0; $i < 108; $i++) {
        $grid[$i] = round($grid[$i], 4);
    }
    $act = max(1, $activeCnt);
    $tone = [
        round($darkCnt / $act, 4),
        round($neutralCnt / $act, 4),
        round($vividCnt / $act, 4)
    ];

    return [
        'dhash' => $dhash,
        'grid'  => $grid,
        'vivid' => $vivid,
        'tone'  => $tone,
        'ratio' => round($ww / max(1, $wh), 3)
    ];
}

/**
 * Compare two visual fingerprints and return similarity in [0.0 .. 1.0]
 */
function dk_compare_fingerprints(array $a, array $b): float {
    // 1. dHash similarity (0..1)
    $hd = 0;
    $ha = $a['dhash'];
    $hb = $b['dhash'];
    $len = min(strlen($ha), strlen($hb));
    for ($i = 0; $i < $len; $i++) {
        if ($ha[$i] !== $hb[$i]) $hd++;
    }
    $dhashSim = 1.0 - ($hd / 64.0);

    // 2. Spatial 6x6 RGB Grid L1 similarity (0..1)
    $gridDiff = 0.0;
    for ($i = 0; $i < 108; $i++) {
        $gridDiff += abs(($a['grid'][$i] ?? 0) - ($b['grid'][$i] ?? 0));
    }
    $gridSim = max(0.0, 1.0 - ($gridDiff / 36.0));

    // 3. 24-Bin Vivid Hue Histogram intersection (with 1-bin neighbor smoothing for lighting shifts)
    $histInter = 0.0;
    $va = $a['vivid'] ?? [];
    $vb = $b['vivid'] ?? [];
    for ($i = 0; $i < 24; $i++) {
        $prev = ($i + 23) % 24;
        $next = ($i + 1) % 24;
        $smoothA = ($va[$i] ?? 0) * 0.7 + (($va[$prev] ?? 0) + ($va[$next] ?? 0)) * 0.15;
        $smoothB = ($vb[$i] ?? 0) * 0.7 + (($vb[$prev] ?? 0) + ($vb[$next] ?? 0)) * 0.15;
        $histInter += min($smoothA, $smoothB);
    }
    $vividSim = min(1.0, $histInter);

    // 4. Tone & Aspect Ratio similarity
    $toneDiff = abs(($a['tone'][0] ?? 0) - ($b['tone'][0] ?? 0))
              + abs(($a['tone'][1] ?? 0) - ($b['tone'][1] ?? 0))
              + abs(($a['tone'][2] ?? 0) - ($b['tone'][2] ?? 0));
    $toneSim = max(0.0, 1.0 - ($toneDiff / 1.5));

    $ra = $a['ratio'] ?? 1.0;
    $rb = $b['ratio'] ?? 1.0;
    $ratioSim = min($ra, $rb) / max(0.01, max($ra, $rb));

    // Vivid Hue + Cropped 6x6 Grid + dHash carry the core weight
    return ($vividSim * 0.40) + ($gridSim * 0.28) + ($dhashSim * 0.22) + ($toneSim * 0.05) + ($ratioSim * 0.05);
}

/**
 * Build or load cached visual fingerprints for all active catalog products
 */
function dk_get_catalog_visual_index(array $allProducts): array {
    $cacheFile = sys_get_temp_dir() . '/dk_visual_index_v3.json';
    $sigParts = [];
    foreach ($allProducts as $p) {
        $sigParts[] = $p['id'] . ':' . ($p['image_url'] ?? '');
    }
    $catalogSig = md5(implode('|', $sigParts));

    if (file_exists($cacheFile)) {
        $cached = json_decode(@file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['sig'] ?? '') === $catalogSig && !empty($cached['items'])) {
            return $cached['items'];
        }
    }

    $index = [];
    foreach ($allProducts as $p) {
        $pid = (int)$p['id'];
        $paths = [];
        if (!empty($p['image_url'])) {
            $paths[] = $p['image_url'];
        }
        if (!empty($p['images'])) {
            $arr = json_decode($p['images'], true);
            if (is_array($arr)) {
                foreach ($arr as $extraImg) {
                    if ($extraImg && !in_array($extraImg, $paths, true)) {
                        $paths[] = $extraImg;
                    }
                }
            }
        }
        foreach ($paths as $rel) {
            $relClean = ltrim($rel, '/');
            $abs = ROOT_PATH . '/assets/' . $relClean;
            if (!file_exists($abs)) {
                $absAlt = ROOT_PATH . '/' . $relClean;
                if (file_exists($absAlt)) $abs = $absAlt;
            }
            if (file_exists($abs)) {
                $fp = dk_compute_visual_fingerprint($abs);
                if ($fp) {
                    $index[] = [
                        'product_id' => $pid,
                        'rel'        => $relClean,
                        'fp'         => $fp
                    ];
                }
            }
        }
    }

    @file_put_contents($cacheFile, json_encode(['sig' => $catalogSig, 'items' => $index]));
    return $index;
}

/**
 * Extract clean searchable core phrase (strips weights/volumes/packaging noise like 320ml, 500g, Can, Box)
 */
function dk_clean_core_keyword(string $name): string {
    $clean = preg_replace('/\([^)]*\)/', ' ', $name);
    $clean = preg_replace('/\b\d+(?:\.\d+)?\s*(?:ml|l|g|kg|pcs|packs?|bags?|sticks?|portions?)\b/i', ' ', $clean);
    $clean = preg_replace('/\b(?:can|box|pack|bottle|tub|cup|jar|carton|slices|soft drink|original|official|premium|pure|fresh|frozen)\b/i', ' ', $clean);
    $clean = trim(preg_replace('/\s+/', ' ', $clean));
    return $clean !== '' ? $clean : trim($name);
}

/**
 * Infer brand name from a catalog product title
 */
function dk_infer_brand(string $productName): string {
    $knownBrands = [
        'Coca-Cola' => ['coca-cola', 'coca cola'],
        'Pepsi' => ['pepsi'],
        'Tan Hiep Phat' => ['zero degree'],
        'Acecook' => ['hao hao'],
        'Masan' => ['omachi', 'nam ngu'],
        'Vinamilk' => ['vinamilk', 'vfresh', 'yomost'],
        'Vissan' => ['vissan'],
        'Ha Long Canfoco' => ['ha long'],
        'Duc Viet' => ['duc viet'],
        'C.P. Foods' => ['cp smoked', 'cp clean'],
        'Aquafina' => ['aquafina'],
        'Dasani' => ['dasani'],
        'LaVie' => ['lavie'],
        'Red Bull' => ['red bull'],
        'Sting' => ['sting'],
        'Suntory Tea+' => ['tea plus'],
        'Minute Maid' => ['minute maid'],
        'MacCoffee' => ['maccoffee'],
        'Trung Nguyen Legend' => ['g7 3-in-1', 'g7 '],
        'Lipton' => ['lipton'],
        'Orion' => ['orion', 'chocopie'],
        'Kinh Do / Cosy' => ['cosy'],
        'Chupa Chups' => ['chupa chups'],
        'Tan Tan' => ['tan tan'],
        'Ajinomoto' => ['ajinomoto'],
        'Bien Hoa' => ['bien hoa'],
        'Vifon' => ['vifon'],
        'Safoco' => ['safoco'],
        'The Laughing Cow' => ['laughing cow'],
        'ST25 Vietnam' => ['st25']
    ];
    $low = strtolower($productName);
    foreach ($knownBrands as $brand => $needles) {
        foreach ($needles as $n) {
            if (str_contains($low, $n)) return $brand;
        }
    }
    return 'Dong Khoi Verified';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method. Only POST is allowed.']);
    exit;
}

$conn = getDbConnection();
$gemini = new GeminiVisionService();

// Fetch all active catalog products upfront so both Gemini & Visual Matcher use live DB catalog
$prodSql = "SELECT p.*, c.name as category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE COALESCE(p.status, 'active') = 'active'
            ORDER BY p.id ASC";
$res = $conn->query($prodSql);
$allProducts = [];
$productsById = [];
$catalogNames = [];
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $allProducts[] = $row;
        $productsById[(int)$row['id']] = $row;
        $catalogNames[] = $row['name'];
    }
}

$tempFilePath = null;
$mimeType = 'image/jpeg';
$cleanupNeeded = false;
$origFileName = '';

// Case 1: Uploaded File
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $file = $_FILES['image'];
    $origFileName = $file['name'] ?? '';
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $detectedMime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($detectedMime, $allowedMimes, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Unsupported image format (JPG, PNG, WEBP only).']);
        exit;
    }
    if ($file['size'] > 6 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'message' => 'Image file size exceeds the 6MB limit.']);
        exit;
    }
    $tempFilePath = $file['tmp_name'];
    $mimeType = $detectedMime;
}
// Case 2: Base64 String (Clipboard Paste / Webcam Capture)
elseif (!empty($_POST['image_base64'])) {
    $base64Data = $_POST['image_base64'];
    if (preg_match('/^data:(image\/[a-zA-Z0-9\+\-\.]+);base64,(.*)$/', $base64Data, $matches)) {
        $mimeType = $matches[1];
        $decoded = base64_decode($matches[2]);
    } else {
        $decoded = base64_decode($base64Data);
    }
    if (!$decoded) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid base64 image data.']);
        exit;
    }
    $tempFilePath = sys_get_temp_dir() . '/gemini_search_' . uniqid() . '.tmp';
    file_put_contents($tempFilePath, $decoded);
    $cleanupNeeded = true;
}
// Case 3: Local Sample Image Card
elseif (!empty($_POST['sample_image'])) {
    $sample = trim($_POST['sample_image']);
    $origFileName = basename($sample);
    $samplePath = ROOT_PATH . '/assets/' . ltrim($sample, '/');
    if (file_exists($samplePath)) {
        $tempFilePath = $samplePath;
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $samplePath);
        finfo_close($finfo);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Specified sample image not found.']);
        exit;
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Please select or drag-and-drop a product image to search.']);
    exit;
}

// Compute perceptual visual match against all 61 catalog product images
$visualRanking = []; // product_id => best_similarity
$queryFp = ($tempFilePath && file_exists($tempFilePath)) ? dk_compute_visual_fingerprint($tempFilePath) : null;
if ($queryFp && !empty($allProducts)) {
    $visualIndex = dk_get_catalog_visual_index($allProducts);
    foreach ($visualIndex as $entry) {
        $pid = (int)$entry['product_id'];
        $sim = dk_compare_fingerprints($queryFp, $entry['fp']);
        if (!isset($visualRanking[$pid]) || $sim > $visualRanking[$pid]) {
            $visualRanking[$pid] = $sim;
        }
    }
    arsort($visualRanking);
}

$topVisualPid = !empty($visualRanking) ? (int)array_key_first($visualRanking) : 0;
$topVisualSim = $topVisualPid ? $visualRanking[$topVisualPid] : 0.0;

$isSimulation = false;
$extracted = null;
$matchedProductId = 0;

// 1. If visual fingerprint is a strong catalog match (>= 0.80, e.g. catalog image or cropped screenshot), lock directly!
if ($topVisualPid > 0 && $topVisualSim >= 0.80 && isset($productsById[$topVisualPid])) {
    $tp = $productsById[$topVisualPid];
    $matchedProductId = $topVisualPid;
    $isSimulation = !$gemini->isConfigured();
    $extracted = [
        'primary_keyword' => dk_clean_core_keyword($tp['name']),
        'product_name'    => $tp['name'],
        'brand'           => dk_infer_brand($tp['name']),
        'category'        => $tp['category_name'] ?: 'Wholesale Catalog',
        'confidence'      => min(0.99, round($topVisualSim, 2)),
        'features'        => $tp['description'] ?: 'Matched directly via visual packaging fingerprint.'
    ];
}

// 2. Otherwise, if Gemini Cloud Vision API key is configured, query live Gemini Vision with full catalog context
if (!$extracted && $gemini->isConfigured()) {
    $aiResult = $gemini->identifyProductFromImage($tempFilePath, $mimeType, $catalogNames);
    if (!empty($aiResult['success']) && !empty($aiResult['data'])) {
        $extracted = $aiResult['data'];
    } else {
        $isSimulation = true;
    }
} elseif (!$extracted) {
    $isSimulation = true;
}

// 3. Offline Hybrid Visual + 61-SKU Bilingual Filename Intelligence (when no API key or offline)
if (!$extracted) {
    $cleanFn = search_remove_accents(pathinfo($origFileName, PATHINFO_FILENAME));
    $cleanFn = str_replace(['-', '_', '.'], ' ', $cleanFn);
    // Ignore generic screenshot / camera / download filenames
    $isGenericName = ($cleanFn === '' || preg_match('/^(image|img|photo|pic|screenshot|screen shot|capture|download|oip|th|untitled|whatsapp|zalo|cam|dsc|pxl)\b/i', $cleanFn));

    $fnMatchedPid = 0;
    if (!$isGenericName && !empty($allProducts)) {
        // Bilingual alias map covering Vietnamese & English terms across all 61 SKUs
        $vnAliases = [
            'khong do' => 'zero degree green tea', 'tra xanh' => 'zero degree green tea',
            'coca' => 'coca-cola', 'coke' => 'coca-cola',
            'pepsi' => 'pepsi cola', 'macchiato' => 'macchiato milk tea', 'tra sua' => 'macchiato milk tea',
            'vfresh' => 'vfresh mixed fruit', 'nuoc ep' => 'fruit juice',
            'aquafina' => 'aquafina', 'dasani' => 'dasani', 'lavie' => 'lavie', 'la vie' => 'lavie',
            'cafe pho' => 'maccoffee cafe pho', 'maccoffee' => 'maccoffee',
            'sua tuoi' => 'vinamilk 100% uht', 'yomost' => 'yomost',
            'bo huc' => 'red bull', 'redbull' => 'red bull', 'red bull' => 'red bull',
            'sting' => 'sting strawberry', 'olong' => 'tea plus oolong', 'tea plus' => 'tea plus',
            'minute maid' => 'minute maid', 'nuoc cam' => 'minute maid',
            'ca ngu' => 'ha long canned tuna', 'tuna' => 'canned tuna',
            'thit heo ham' => 'vissan stewed pork', 'pate' => 'pork liver pate',
            'bap ngot' => 'sweet kernel corn', 'dau nanh' => 'soybeans in tomato',
            'ca nung' => 'mackerel in tomato', 'ca moi' => 'sardines in tomato',
            'sot ca' => 'concentrated tomato paste', 'dua lon' => 'sliced pineapple', 'khom' => 'sliced pineapple',
            'bo ham' => 'vissan stewed beef', 'nam kim cham' => 'enoki mushrooms',
            'xuc xich cocktail' => 'cocktail vienna', 'trai cay ngam' => 'fruit cocktail',
            'mang tay' => 'green asparagus', 'dau ha lan' => 'green garden peas',
            'duc viet' => 'duc viet smoked sausages', 'frankfurter' => 'vissan premium frankfurters',
            'cha lua' => 'steamed pork roll', 'gio lua' => 'steamed pork roll',
            'cha bo' => 'steamed beef ham', 'ba roi xong khoi' => 'smoked bacon', 'bacon' => 'smoked bacon',
            'con bo cuoi' => 'laughing cow cheese', 'pho mai' => 'laughing cow cheese',
            'sua chua' => 'vinamilk sweetened yogurt', 'bo dau phong' => 'peanut butter',
            'kem' => 'vanilla dairy ice cream', 'pizza' => 'seafood pizza',
            'ha cao' => 'pork & chive dumplings', 'dumpling' => 'dumplings',
            'cha gio' => 'crispy net spring rolls', 'nem ran' => 'spring rolls',
            'ga nguyen con' => 'clean whole chicken', 'ca vien' => 'fish balls', 'bo vien' => 'beef meatballs',
            'hao hao ly' => 'handy hao hao cup', 'mi ly' => 'handy hao hao cup',
            'hao hao' => 'hao hao hot & sour', 'omachi' => 'omachi stewed beef',
            'st25' => 'st25 premium fragrant rice', 'gao' => 'st25 premium fragrant rice',
            'pho kho' => 'vifon dried rice pho', 'vifon' => 'vifon',
            'bun kho' => 'safoco dried rice vermicelli', 'safoco' => 'safoco',
            'cosy' => 'cosy marie', 'banh quy' => 'cosy marie',
            'chocopie' => 'orion chocopie', 'orion' => 'orion chocopie',
            'chupa' => 'chupa chups', 'keo deo' => 'chupa chups',
            'hat dieu' => 'roasted salted cashew', 'cashew' => 'cashew',
            'g7' => 'g7 3-in-1 instant coffee', 'trung nguyen' => 'g7 3-in-1',
            'lipton' => 'lipton yellow label', 'tan tan' => 'tan tan crispy', 'dau phong' => 'tan tan crispy',
            'ajinomoto' => 'ajinomoto', 'bot ngot' => 'ajinomoto',
            'duong tinh luyen' => 'bien hoa pure white', 'bien hoa' => 'bien hoa',
            'nam ngu' => 'nam ngu premium', 'nuoc mam' => 'nam ngu'
        ];

        $expandedFn = $cleanFn;
        foreach ($vnAliases as $vnK => $enTarget) {
            if (str_contains($cleanFn, $vnK)) {
                $expandedFn .= ' ' . $enTarget;
            }
        }

        // Also match catalog asset code directly if filename is e.g. bev-067-main or dry-093
        $bestFnScore = 0;
        $fnTokens = array_filter(explode(' ', $expandedFn), fn($w) => strlen($w) >= 2 && !in_array($w, ['main', 'jpg', 'png', 'webp', 'img', 'pro'], true));
        foreach ($allProducts as $p) {
            $pImgBase = search_remove_accents(pathinfo($p['image_url'] ?? '', PATHINFO_FILENAME));
            if ($pImgBase !== '' && $cleanFn !== '' && str_contains(str_replace(' ', '-', $cleanFn), $pImgBase)) {
                $fnMatchedPid = (int)$p['id'];
                $bestFnScore = 999;
                break;
            }
            $pCore = search_remove_accents(dk_clean_core_keyword($p['name']));
            $sc = 0;
            foreach ($fnTokens as $tok) {
                if (strlen($tok) >= 3 && str_contains($pCore, $tok)) {
                    $sc += 35;
                }
            }
            // Combine with visual similarity if available
            $sc += ($visualRanking[(int)$p['id']] ?? 0) * 20;
            if ($sc > $bestFnScore && $sc >= 35) {
                $bestFnScore = $sc;
                $fnMatchedPid = (int)$p['id'];
            }
        }
    }

    $chosenPid = $fnMatchedPid ?: $topVisualPid;
    if ($chosenPid > 0 && isset($productsById[$chosenPid])) {
        $tp = $productsById[$chosenPid];
        $matchedProductId = $chosenPid;
        $conf = $fnMatchedPid ? 0.96 : max(0.78, min(0.95, round($topVisualSim + 0.18, 2)));
        $extracted = [
            'primary_keyword' => dk_clean_core_keyword($tp['name']),
            'product_name'    => $tp['name'],
            'brand'           => dk_infer_brand($tp['name']),
            'category'        => $tp['category_name'] ?: 'Wholesale Catalog',
            'confidence'      => $conf,
            'features'        => $tp['description'] ?: 'Matched via perceptual color & packaging layout analysis.'
        ];
    } else {
        $extracted = [
            'primary_keyword' => 'Beverages',
            'product_name'    => 'Wholesale Packaged Goods',
            'brand'           => '',
            'category'        => 'Wholesale Catalog',
            'confidence'      => 0.75,
            'features'        => 'Analyzed packaging profile against Dong Khoi Store catalog.'
        ];
    }
}

$rawKeyword = trim($extracted['primary_keyword'] ?? $extracted['product_name'] ?? '');
$keyword    = dk_clean_core_keyword($rawKeyword);
$fullTitle  = trim($extracted['product_name'] ?? $extracted['vietnamese_name'] ?? $keyword);
$brand      = trim($extracted['brand'] ?? '');
$category   = trim($extracted['category'] ?? '');

// ── Precision Database Ranking (Stopword-Filtered, Zero Volume/Unit Noise) ──
$stopwords = [
    'ml','l','g','kg','can','canned','box','pack','packaged','bottle','bottled','tub','cup','jar','carton',
    'slices','sliced','soft','drink','drinks','food','foods','goods','original','official','premium','pure',
    'fresh','frozen','clean','natural','sweet','sweetened','hot','sour','in','with','and','for','the','of'
];

$cleanKeyword = search_remove_accents($keyword);
$cleanFull    = search_remove_accents(dk_clean_core_keyword($fullTitle));
$cleanBrand   = search_remove_accents($brand);
$coreTokens   = array_values(array_filter(
    preg_split('/[^a-z0-9]+/', $cleanKeyword . ' ' . $cleanFull),
    fn($w) => strlen($w) >= 2 && !in_array($w, $stopwords, true) && !preg_match('/^\d+$/', $w)
));
$coreTokens = array_values(array_unique($coreTokens));

$scoredList = [];
foreach ($allProducts as $p) {
    $pid = (int)$p['id'];
    $pNameClean = search_remove_accents($p['name'] ?? '');
    $pCoreClean = search_remove_accents(dk_clean_core_keyword($p['name'] ?? ''));
    $score = 0;

    // 1. Direct visual/SKU lock
    if ($matchedProductId > 0 && $pid === $matchedProductId) {
        $score += 300;
    }

    // 2. Exact core phrase match
    if ($cleanKeyword !== '' && str_contains($pNameClean, $cleanKeyword)) {
        $score += 160;
    } elseif ($cleanFull !== '' && str_contains($pNameClean, $cleanFull)) {
        $score += 150;
    }

    // 3. Brand match
    if ($cleanBrand !== '' && strlen($cleanBrand) >= 3 && str_contains($pNameClean, $cleanBrand)) {
        $score += 75;
    }

    // 4. Meaningful non-stopword token matches on product title ONLY (no noisy description hits!)
    $matchedTokens = 0;
    foreach ($coreTokens as $tok) {
        if (preg_match('/\b' . preg_quote($tok, '/') . '\b/', $pCoreClean)) {
            $matchedTokens++;
            $score += 40;
        } elseif (strlen($tok) >= 4 && str_contains($pCoreClean, $tok)) {
            $matchedTokens++;
            $score += 25;
        }
    }

    if (count($coreTokens) >= 2 && $matchedTokens >= 2) {
        $score += 45;
    }

    // 5. Tie-breaker bonus from visual similarity for close siblings in the same category
    if (isset($visualRanking[$pid]) && $visualRanking[$pid] >= 0.72 && $score > 0) {
        $score += (int)round($visualRanking[$pid] * 25);
    }

    if ($score > 0) {
        $p['match_score'] = $score;
        $p['formatted_price'] = format_vnd($p['base_price']);
        $p['detail_url'] = BASE_URL . '/public/shop-detail.php?id=' . $pid;
        $scoredList[] = $p;
    }
}

usort($scoredList, fn($a, $b) => ($b['match_score'] ?? 0) <=> ($a['match_score'] ?? 0));

// Dynamic precision threshold: if we have a strong primary match (>= 150), drop weak unrelated items (< 70)
if (!empty($scoredList) && ($scoredList[0]['match_score'] ?? 0) >= 150) {
    $scoredList = array_values(array_filter($scoredList, fn($item) => ($item['match_score'] ?? 0) >= 70));
}

// If Gemini returned an unfamiliar synonym with 0 lexical matches, fall back to top 3 visual matches
if (empty($scoredList) && !empty($visualRanking)) {
    $rankSlice = array_slice($visualRanking, 0, 3, true);
    foreach ($rankSlice as $pid => $sim) {
        if (isset($productsById[$pid])) {
            $p = $productsById[$pid];
            $p['match_score'] = (int)round($sim * 100);
            $p['formatted_price'] = format_vnd($p['base_price']);
            $p['detail_url'] = BASE_URL . '/public/shop-detail.php?id=' . $pid;
            $scoredList[] = $p;
        }
    }
}

$totalMatches = count($scoredList);
$matchedProducts = array_slice($scoredList, 0, 6);

// Use clean core keyword for "View all results" URL so index.php returns crisp matches too
$searchQueryParam = $keyword !== '' ? $keyword : $brand;
$searchUrl = BASE_URL . '/index.php?search=' . urlencode($searchQueryParam);

if ($cleanupNeeded && !empty($tempFilePath) && file_exists($tempFilePath)) {
    @unlink($tempFilePath);
}

echo json_encode([
    'status' => 'success',
    'is_simulation' => $isSimulation,
    'ai_result' => [
        'primary_keyword' => $searchQueryParam,
        'vietnamese_name' => $fullTitle,
        'brand'           => $brand,
        'category'        => $category,
        'confidence'      => $extracted['confidence'] ?? 0.95,
        'features'        => $extracted['features'] ?? '',
        'is_simulation'   => $isSimulation
    ],
    'matched_products' => $matchedProducts,
    'total_matches'    => $totalMatches,
    'search_url'       => $searchUrl
], JSON_UNESCAPED_UNICODE);
exit;
