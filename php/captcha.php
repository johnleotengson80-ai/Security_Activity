<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$code = (string) random_int(100000, 999999);
$_SESSION['captcha_code'] = $code;

header('Content-Type: image/png');
$image = imagecreatetruecolor(180, 60);
$background = imagecolorallocate($image, 240, 240, 240);
$textColor = imagecolorallocate($image, 30, 30, 30);
imagefilledrectangle($image, 0, 0, 180, 60, $background);

for ($line = 0; $line < 5; $line++) {
    $lineColor = imagecolorallocate($image, random_int(120, 220), random_int(120, 220), random_int(120, 220));
    imageline($image, random_int(0, 180), random_int(0, 60), random_int(0, 180), random_int(0, 60), $lineColor);
}

imagestring($image, 5, 55, 20, $code, $textColor);
imagepng($image);
imagedestroy($image);
