<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Название и логотип магазина (white-label, этап 6).
 *
 * Владелец задаёт их в «Настройки → Магазин»; отсюда их берут шапка и меню, страница входа, <title>, favicon и
 * manifest, чек, договор, график, Z-отчёт и сообщения ботов ({shop} в текстах переводов подставляется сам —
 * см. I18n). Пока ничего не задано — нейтральное название продукта и его значок, а не чей-то магазин.
 */
final class Brand
{
    public const DEFAULT_NAME = 'ShopBase';
    public const DEFAULT_LOGO = '/assets/img/shopbase-icon.svg';
    public const DEFAULT_ICON = '/assets/img/shopbase-icon.svg';
    public const SETTING_LOGO = 'shop_logo';

    /** Свой логотип: только наши загрузки (/uploads/brand/…) или картинка из комплекта программы (демо). */
    private const LOGO_PATTERN = '#^/(uploads/brand/[A-Za-z0-9_]{1,64}\.(png|jpg|webp)|assets/img/[A-Za-z0-9_-]{1,64}\.(png|gif|jpg|webp|svg))$#';

    private static ?string $name = null;
    private static ?string $logo = null;
    private static bool $logoLoaded = false;

    /** Сбросить запомненное (после сохранения настроек и в тестах). */
    public static function reset(): void
    {
        self::$name = null;
        self::$logo = null;
        self::$logoLoaded = false;
    }

    public static function name(): string
    {
        if (self::$name === null) {
            try {
                $name = ShopInfo::name();
            } catch (\Throwable $e) {
                // Нет базы (страница «база недоступна», мастер до создания таблиц) — название из config.php.
                $name = (string) (Config::get('company', [])['name'] ?? '');
            }
            $name = trim($name);
            self::$name = $name !== '' ? $name : self::DEFAULT_NAME;
        }
        return self::$name;
    }

    /** Адрес загруженного логотипа или null, если свой логотип не задан (или файл пропал). */
    public static function customLogo(): ?string
    {
        if (!self::$logoLoaded) {
            self::$logoLoaded = true;
            try {
                $value = trim((string) Settings::get(self::SETTING_LOGO, ''));
            } catch (\Throwable $e) {
                $value = '';
            }
            self::$logo = self::validLogo($value) ? $value : null;
        }
        return self::$logo;
    }

    public static function logoUrl(): string
    {
        return self::customLogo() ?? self::DEFAULT_LOGO;
    }

    /** Значок вкладки и окна программы: свой логотип или значок продукта. */
    public static function iconUrl(): string
    {
        return self::customLogo() ?? self::DEFAULT_ICON;
    }

    public static function iconType(): string
    {
        return match (strtolower(pathinfo(self::iconUrl(), PATHINFO_EXTENSION))) {
            'svg'  => 'image/svg+xml',
            'jpg'  => 'image/jpeg',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            default => 'image/png',
        };
    }

    /** Безопасен ли сохранённый адрес логотипа и есть ли файл на диске. */
    public static function validLogo(string $url): bool
    {
        if ($url === '' || !preg_match(self::LOGO_PATTERN, $url)) {
            return false;
        }
        if (str_starts_with($url, '/uploads/brand/')) {
            return is_file(Paths::uploads() . '/brand/' . basename($url));
        }
        return is_file(Paths::root() . '/public' . $url);
    }

    /** Файл загруженного логотипа на диске (для удаления при замене) или null. */
    public static function uploadedFile(?string $url): ?string
    {
        if ($url === null || !preg_match('#^/uploads/brand/[A-Za-z0-9_]{1,64}\.(png|jpg|webp)$#', $url)) {
            return null;
        }
        $file = Paths::uploads() . '/brand/' . basename($url);
        return is_file($file) ? $file : null;
    }

    /** Web App Manifest с названием и значком магазина. */
    public static function manifest(): array
    {
        $icon = self::iconUrl();
        $type = self::iconType();
        return [
            'name'             => self::name(),
            'short_name'       => mb_substr(self::name(), 0, 12),
            'description'      => I18n::t('app.tagline'),
            'lang'             => I18n::lang(),
            'start_url'        => '/',
            'scope'            => '/',
            'display'          => 'standalone',
            'background_color' => '#f4f1f6',
            'theme_color'      => '#6d2c5e',
            'icons'            => [
                ['src' => $icon, 'sizes' => 'any', 'type' => $type, 'purpose' => 'any'],
            ],
        ];
    }
}
