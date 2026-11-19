<?php
/**
 * Рисует значок программы ShopBase (installer/launcher/app_icon.ico) — тот же знак, что public/assets/img/shopbase-icon.svg:
 * лиловый квадрат со скруглёнными углами, белая витрина с дверью и золотой навес. Нейтральный значок продукта, а не логотип
 * конкретного магазина (этап 6). Запуск (нужен GD):
 *   docker compose exec -T app php installer/tools/make_icon.php
 * ICO собирается из PNG-кадров 16/24/32/48/64/256 — так его понимают Windows Vista и новее.
 */

declare(strict_types=1);

if (!function_exists('imagecreatetruecolor')) {
    fwrite(STDERR, "Нужен PHP с расширением GD\n");
    exit(1);
}

function drawFrame(int $size): string
{
    $k = 4; // рисуем крупнее и уменьшаем — так края гладкие
    $s = $size * $k;
    $u = $s / 64; // единица = 1/64 стороны, как во viewBox SVG
    $p = static fn(float $v): int => (int) round($v * $u);

    $im = imagecreatetruecolor($s, $s);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefilledrectangle($im, 0, 0, $s, $s, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagealphablending($im, true);

    $purple = imagecolorallocate($im, 0x6d, 0x2c, 0x5e);
    $white = imagecolorallocate($im, 0xff, 0xff, 0xff);
    $gold = imagecolorallocate($im, 0xf3, 0xc9, 0x69);

    $roundRect = static function (int $x1, int $y1, int $x2, int $y2, int $r, int $color) use ($im): void {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    };

    $roundRect(0, 0, $s - 1, $s - 1, $p(14), $purple);       // фон
    $roundRect($p(16), $p(24), $p(48), $p(51), $p(2), $white); // витрина
    imagefilledrectangle($im, $p(27), $p(34), $p(37), $p(51), $purple); // дверь
    $roundRect($p(12), $p(13), $p(52), $p(23), $p(2), $gold);  // навес
    foreach ([17, 27, 37, 47] as $cx) {                        // фестоны навеса
        imagefilledellipse($im, $p($cx), $p(23), $p(10), $p(10), $gold);
    }

    $out = imagecreatetruecolor($size, $size);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefilledrectangle($out, 0, 0, $size, $size, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $s, $s);
    ob_start();
    imagepng($out, null, 9);
    return (string) ob_get_clean();
}

$sizes = [16, 24, 32, 48, 64, 256];
$frames = array_map('drawFrame', $sizes);

$ico = pack('vvv', 0, 1, count($sizes));
$offset = 6 + 16 * count($sizes);
foreach ($sizes as $i => $size) {
    $dim = $size >= 256 ? 0 : $size;
    $ico .= pack('CCCCvvVV', $dim, $dim, 0, 0, 1, 32, strlen($frames[$i]), $offset);
    $offset += strlen($frames[$i]);
}
$ico .= implode('', $frames);

$root = dirname(__DIR__, 2);
file_put_contents($root . '/installer/launcher/app_icon.ico', $ico);
file_put_contents($root . '/installer/launcher/app_icon_256.png', $frames[count($frames) - 1]);
echo 'OK: installer/launcher/app_icon.ico (' . strlen($ico) . " байт)\n";
