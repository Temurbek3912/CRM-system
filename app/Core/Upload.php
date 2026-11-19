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
        $destDir = self::dirFor($subdir);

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

        // Адрес в базе прежний (/uploads/clients/…): фото клиента отдаёт маршрут с проверкой входа
        // (ClientController::photo), а не веб-сервер, поэтому старые записи и резервные копии работают как раньше.
        return [true, '/uploads/' . $subdir . '/' . $filename];
    }

    /**
     * Логотип магазина (этап 6). Строже, чем фото: до 2 МБ, PNG/JPEG/WebP/GIF по СОДЕРЖИМОМУ, не больше 4000×4000.
     * Файл ВСЕГДА перерисовывается через GD в чистый PNG (длинная сторона до 512 px, прозрачность сохраняется), поэтому
     * в папку попадают только пиксели — без метаданных, «склеенных» скриптов и прочего, что было в исходном файле.
     * SVG не принимается сознательно: это не картинка, а документ со скриптами и внешними ссылками, надёжно его
     * очистить без сторонней библиотеки нельзя — а PNG с прозрачностью даёт тот же вид.
     *
     * @return array{0: bool, 1: string} [успех, адрес /uploads/brand/… или текст ошибки]
     */
    public static function logo(array $file): array
    {
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [false, I18n::t('upload.error')];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name']) && PHP_SAPI !== 'cli') {
            return [false, I18n::t('upload.error')];
        }
        if ((int) $file['size'] > self::LOGO_MAX_BYTES || (int) @filesize($file['tmp_name']) > self::LOGO_MAX_BYTES) {
            return [false, I18n::t('upload.logo_too_big')];
        }
        $info = @getimagesize($file['tmp_name']);
        $types = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF];
        if ($info === false || !in_array($info[2], $types, true)) {
            return [false, I18n::t('upload.logo_bad_type')];
        }
        [$w, $h] = $info;
        if ($w < 16 || $h < 16 || $w > 4000 || $h > 4000) {
            return [false, I18n::t('upload.logo_bad_size')];
        }
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
            return [false, I18n::t('upload.logo_no_gd')];
        }

        $src = match ($info[2]) {
            IMAGETYPE_PNG  => @imagecreatefrompng($file['tmp_name']),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false,
            IMAGETYPE_GIF  => @imagecreatefromgif($file['tmp_name']),
            default => false,
        };
        if (!$src) {
            return [false, I18n::t('upload.logo_bad_type')];
        }
        $scale = min(1.0, self::LOGO_MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefilledrectangle($out, 0, 0, $nw, $nh, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $dir = Paths::uploads() . '/brand';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            imagedestroy($out);
            return [false, I18n::t('upload.save_failed')];
        }
        $name = 'logo_' . bin2hex(random_bytes(10)) . '.png';
        $ok = imagepng($out, $dir . '/' . $name, 6);
        imagedestroy($out);
        if (!$ok) {
            return [false, I18n::t('upload.save_failed')];
        }
        return [true, '/uploads/brand/' . $name];
    }

    private const LOGO_MAX_BYTES = 2 * 1024 * 1024;
    private const LOGO_MAX_SIDE = 512;

    /**
     * Папка для файлов раздела. Фото клиентов (там бывают снимки паспортов) лежат вне public/ — в
     * storage/uploads/clients, их по прямой ссылке не открыть. Фото товаров остаются публичными.
     */
    public static function dirFor(string $subdir): string
    {
        return $subdir === 'clients'
            ? Paths::storage() . '/uploads/clients'
            : Paths::uploads() . '/' . $subdir;
    }

    /** Старая публичная папка фото клиентов (до этапа 5.5) — файлы оттуда переносятся в dirFor('clients'). */
    public static function legacyClientDir(): string
    {
        return Paths::uploads() . '/clients';
    }

    /** Имя файла фото, как его создаёт image(): буквы, цифры, «_», расширение картинки. Иначе — null. */
    public static function safeName(string $name): ?string
    {
        return preg_match('/^[A-Za-z0-9_]{1,64}\.(jpg|jpeg|png|webp)$/', $name) ? $name : null;
    }

    /**
     * Путь к фото клиента на диске; если файл ещё в старой публичной папке — сначала переносит его.
     * null — нет такого файла.
     */
    public static function clientPhotoPath(string $name): ?string
    {
        if (self::safeName($name) === null) {
            return null;
        }
        $path = self::dirFor('clients') . '/' . $name;
        if (is_file($path)) {
            return $path;
        }
        $legacy = self::legacyClientDir() . '/' . $name;
        if (is_file($legacy)) {
            self::moveLegacyFile($legacy, $path);
            return is_file($path) ? $path : $legacy;
        }
        return null;
    }

    /**
     * Переносит все фото клиентов из public/uploads/clients в storage/uploads/clients (запускается из
     * scripts/migrate.php и scripts/setup.php при каждом старте; повторный запуск ничего не делает).
     * @return int сколько файлов перенесено
     */
    public static function migrateLegacyClientPhotos(): int
    {
        $legacyDir = self::legacyClientDir();
        if (!is_dir($legacyDir)) {
            return 0;
        }
        $moved = 0;
        foreach (scandir($legacyDir) ?: [] as $name) {
            if (self::safeName($name) === null || !is_file($legacyDir . '/' . $name)) {
                continue;
            }
            if (self::moveLegacyFile($legacyDir . '/' . $name, self::dirFor('clients') . '/' . $name)) {
                $moved++;
            }
        }
        return $moved;
    }

    private static function moveLegacyFile(string $from, string $to): bool
    {
        $dir = dirname($to);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        if (is_file($to)) {
            // Уже перенесён (например, копия осталась после ручного восстановления) — убираем публичный дубль.
            return @unlink($from);
        }
        if (@rename($from, $to)) {
            return true;
        }
        // rename между дисками/томами может не сработать — копируем и удаляем исходник.
        if (@copy($from, $to)) {
            @unlink($from);
            return true;
        }
        return false;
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
