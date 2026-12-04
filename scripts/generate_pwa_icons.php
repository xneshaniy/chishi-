<?php
/**
 * Generate PWA icons for Chishti Tobacco ERP
 */
$sizes = [192, 512];
$dir = __DIR__ . '/../assets/img';

foreach ($sizes as $s) {
    $im = imagecreatetruecolor($s, $s);
    imagealphablending($im, true);
    imagesavealpha($im, true);

    // Brand green background #0e5a34
    $bg = imagecolorallocate($im, 14, 90, 52);
    imagefilledrectangle($im, 0, 0, $s, $s, $bg);

    // Decorative golden circle & ring
    $gold = imagecolorallocate($im, 240, 206, 90);
    $goldDark = imagecolorallocate($im, 180, 140, 30);
    $white = imagecolorallocate($im, 255, 255, 255);
    $black = imagecolorallocate($im, 15, 15, 15);

    $cx = (int)($s / 2);
    $cy = (int)($s / 2);
    $radius = (int)($s * 0.42);

    // Outer gold border ring
    imagesetthickness($im, max(3, (int)($s / 50)));
    imagearc($im, $cx, $cy, $radius * 2, $radius * 2, 0, 360, $gold);
    imagearc($im, $cx, $cy, (int)($radius * 1.9), (int)($radius * 1.9), 0, 360, $goldDark);

    // Draw stylized tobacco leaf crest / monogram in center
    // Using built-in font for crisp text if TTF not available
    $fontFile = 'C:\\Windows\\Fonts\\georgiab.ttf';
    if (!file_exists($fontFile)) {
        $fontFile = 'C:\\Windows\\Fonts\\arialbd.ttf';
    }

    if (file_exists($fontFile) && function_exists('imagettftext')) {
        // CTC text in gold & white
        $fontSize = (int)($s * 0.22);
        $box = imagettfbbox($fontSize, 0, $fontFile, 'CTC');
        $textWidth = abs($box[4] - $box[0]);
        $textHeight = abs($box[5] - $box[1]);
        $tx = (int)(($s - $textWidth) / 2);
        $ty = (int)($cy + ($textHeight * 0.2));

        // Shadow
        imagettftext($im, $fontSize, 0, $tx + 2, $ty + 2, $goldDark, $fontFile, 'CTC');
        // Main text
        imagettftext($im, $fontSize, 0, $tx, $ty, $gold, $fontFile, 'CTC');

        // Subtitle "CHISHTI"
        $subSize = (int)($s * 0.065);
        $box2 = imagettfbbox($subSize, 0, $fontFile, 'CHISHTI');
        $sw = abs($box2[4] - $box2[0]);
        $sx = (int)(($s - $sw) / 2);
        imagettftext($im, $subSize, 0, $sx, (int)($ty + $s * 0.16), $white, $fontFile, 'CHISHTI');

        // "PVT LTD"
        $erpSize = (int)($s * 0.055);
        $box3 = imagettfbbox($erpSize, 0, $fontFile, 'PVT LTD');
        $ew = abs($box3[4] - $box3[0]);
        $ex = (int)(($s - $ew) / 2);
        imagettftext($im, $erpSize, 0, $ex, (int)($ty - $s * 0.16), $gold, $fontFile, 'PVT LTD');
    } else {
        // Fallback without TTF
        $str = 'CTC';
        $font = 5;
        $tw = imagefontwidth($font) * strlen($str);
        $th = imagefontheight($font);
        imagestring($im, $font, ($s - $tw) / 2, ($s - $th) / 2, $str, $gold);
    }

    // Save standard icon
    imagepng($im, "$dir/icon-$s.png", 9);

    // Save maskable icon
    imagepng($im, "$dir/icon-maskable-$s.png", 9);

    imagedestroy($im);
}

// Also create apple-touch-icon.png (180x180)
copy("$dir/icon-192.png", "$dir/apple-touch-icon.png");

echo "Icons generated successfully in assets/img/\n";
