<?php

namespace App\Core;

/**
 * Безопасная загрузка изображений.
 * - Тип файла проверяется по содержимому (getimagesize), а не по расширению —
 *   расширение легко подделать, реальные байты файла подделать нельзя.
 * - Имя файла всегда генерируется заново (случайное) — не берётся из исходного
 *   имени файла пользователя, чтобы нельзя было подсунуть путь вида "../../".
 */
class Upload
{
    private const ALLOWED = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];
    private const MAX_BYTES = 8 * 1024 * 1024; // 8 МБ — телефоны снимают крупно, обрезаем уже после загрузки
    private const MAX_SIDE = 1920; // длинная сторона фото после обработки, px
    private const JPEG_QUALITY = 85;
    private const WEBP_QUALITY = 82;

    /**
     * Переводить ли JPEG/PNG в WebP при сохранении. По умолчанию выключено —
     * чтобы включить, поставьте true (или вынесите в config.php как
     * Config::get('uploads.convert_to_webp', false), если захотите менять
     * без правки кода). Реальный выигрыш WebP над уже пересжатым JPEG
     * того же качества — обычно 20–35%, а не "в 3–5 раз": тот кратный
     * выигрыш, который вы обычно видите, даёт в первую очередь сам resize
     * до разумного размера — телефон снимает в 12–48 Мп, а на экране
     * фото показывается от силы в 1920px, остальное — просто лишний вес.
     */
    private const CONVERT_TO_WEBP = false;

    /**
     * @return array{0: bool, 1: string} [успех, путь_для_сохранения_в_БД_или_текст_ошибки]
     */
    public static function image(array $file, string $subdir): array
    {
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [true, '']; // фото необязательно
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [false, I18n::t('upload.error')];
        }
        if ($file['size'] > self::MAX_BYTES) {
            return [false, I18n::t('upload.too_big')];
        }

        $info = @getimagesize($file['tmp_name']);
        if ($info === false || !isset(self::ALLOWED[$info[2]])) {
            return [false, I18n::t('upload.bad_type')];
        }

        $sourceType = $info[2];
        $outputType = (self::CONVERT_TO_WEBP && $sourceType !== IMAGETYPE_PNG && function_exists('imagewebp'))
            ? IMAGETYPE_WEBP
            : $sourceType;
        // PNG сознательно не переводим в WebP автоматически: PNG обычно
        // используют ради прозрачности или точной цветопередачи (логотипы,
        // документы) — авто-конвертация там чаще мешает, чем помогает.

        $ext = self::ALLOWED[$outputType];
        $filename = bin2hex(random_bytes(12)) . '.' . $ext;
        $destDir = dirname(__DIR__, 2) . '/public/uploads/' . $subdir;

        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $destPath = $destDir . '/' . $filename;

        // Если есть GD — приводим фото к разумному размеру и разворачиваем
        // по EXIF (телефоны часто сохраняют кадр "лёжа" с флагом поворота,
        // без этого шага фото на карточках показывалось бы боком). Если GD
        // недоступен — просто сохраняем файл как есть, как раньше.
        if (!self::optimizeAndSave($file['tmp_name'], $destPath, $sourceType, $outputType)) {
            // GD не справился (или недоступен) — сохраняем исходный файл
            // без обработки. Раз мы уже решили выходной формат = входному
            // в этом случае (см. $outputType выше при недоступном imagewebp),
            // move_uploaded_file тут всегда безопасен.
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                return [false, I18n::t('upload.save_failed')];
            }
        }

        return [true, '/uploads/' . $subdir . '/' . $filename];
    }

    /** @return bool true, если файл уже записан на диск через GD (и move_uploaded_file делать не нужно) */
    private static function optimizeAndSave(string $tmpPath, string $destPath, int $sourceType, int $outputType): bool
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('getimagesize')) {
            return false;
        }

        try {
            $src = match ($sourceType) {
                IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($tmpPath) : false,
                IMAGETYPE_PNG  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($tmpPath) : false,
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
                default => false,
            };
            if (!$src) {
                return false;
            }

            $src = self::applyExifRotation($src, $tmpPath, $sourceType);

            $width = imagesx($src);
            $height = imagesy($src);
            $longSide = max($width, $height);

            if ($longSide > self::MAX_SIDE) {
                $scale = self::MAX_SIDE / $longSide;
                $newWidth = max(1, (int) round($width * $scale));
                $newHeight = max(1, (int) round($height * $scale));

                $resized = imagecreatetruecolor($newWidth, $newHeight);
                if ($outputType === IMAGETYPE_PNG || $outputType === IMAGETYPE_WEBP) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                    imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                }
                imagecopyresampled($resized, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($src);
                $src = $resized;
            }

            $ok = match ($outputType) {
                IMAGETYPE_JPEG => imagejpeg($src, $destPath, self::JPEG_QUALITY),
                IMAGETYPE_PNG  => imagepng($src, $destPath, 6),
                IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($src, $destPath, self::WEBP_QUALITY) : false,
                default => false,
            };
            imagedestroy($src);

            return (bool) $ok;
        } catch (\Throwable $e) {
            AppLog::write('Photo optimize failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Разворачивает изображение по EXIF-ориентации (актуально для JPEG с телефонов). */
    private static function applyExifRotation($image, string $tmpPath, int $imageType)
    {
        if ($imageType !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($tmpPath);
        $orientation = $exif['Orientation'] ?? 1;

        $rotated = match ($orientation) {
            3       => imagerotate($image, 180, 0),
            6       => imagerotate($image, -90, 0),
            8       => imagerotate($image, 90, 0),
            default => false,
        };

        if ($rotated !== false) {
            imagedestroy($image);
            return $rotated;
        }

        return $image;
    }
}
