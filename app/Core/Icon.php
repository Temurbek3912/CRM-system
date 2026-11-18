<?php

namespace App\Core;

/**
 * Небольшой набор собственных line-иконок (без внешних библиотек и шрифтов)
 * — используется на главном экране, в боковом меню и в паре ключевых мест
 * интерфейса, где важен цельный, а не "иконка из первого попавшегося набора",
 * вид. Каждая иконка — простой SVG 24×24, stroke=currentColor, наследует
 * цвет и размер от обёртки (.tile-icon, .btn и т.д.).
 */
class Icon
{
    private const PATHS = [
        'cart' => '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2.5 3h2.2l1.9 11.2a2 2 0 0 0 2 1.66h8.6a2 2 0 0 0 1.97-1.63L20.6 7.5H6.1"/>',
        'users' => '<circle cx="8.5" cy="8" r="3.2"/><path d="M2.8 19.2c.7-3.3 3-5.1 5.7-5.1s5 1.8 5.7 5.1"/><circle cx="17" cy="8.6" r="2.6"/><path d="M15.7 14.3c2.2.3 3.9 1.9 4.5 4.9"/>',
        'user-plus' => '<circle cx="9.5" cy="8" r="3.4"/><path d="M3 19.4c.7-3.5 3.1-5.3 6.5-5.3s5.8 1.8 6.5 5.3"/><path d="M18.5 4.5v6M15.5 7.5h6"/>',
        'box' => '<path d="M3.3 7.4 12 3l8.7 4.4L12 11.8 3.3 7.4Z"/><path d="M3.3 7.4v9.2L12 21l8.7-4.4V7.4"/><path d="M12 11.8V21"/>',
        'wallet' => '<path d="M3 7.2A2.2 2.2 0 0 1 5.2 5h12.6A2.2 2.2 0 0 1 20 7.2v10.1a2.2 2.2 0 0 1-2.2 2.2H5.2A2.2 2.2 0 0 1 3 17.3V7.2Z"/><path d="M14.5 12.2h4.8v3.4h-4.8a1.7 1.7 0 0 1 0-3.4Z"/>',
        'chart' => '<path d="M4 20V10M10.5 20V4M17 20v-7"/><path d="M3 20.5h18"/>',
        'undo' => '<path d="M7.5 9.5H3.8V5.8"/><path d="M4 9.7A8 8 0 1 1 5.6 17"/>',
        'gear' => '<circle cx="12" cy="12" r="3.1"/><path d="M12 3.5v2.3M12 18.2v2.3M20.5 12h-2.3M5.8 12H3.5M17.8 6.2l-1.6 1.6M7.8 16.2l-1.6 1.6M17.8 17.8l-1.6-1.6M7.8 7.8 6.2 6.2"/>',
        'logout' => '<path d="M9.5 4.5H5.8A1.8 1.8 0 0 0 4 6.3v11.4a1.8 1.8 0 0 0 1.8 1.8h3.7"/><path d="M20 12H10.3M17 8.5 20.5 12 17 15.5"/>',
        'camera' => '<path d="M4 8.2A1.8 1.8 0 0 1 5.8 6.4h1.6l1-1.7h7.2l1 1.7h1.6A1.8 1.8 0 0 1 20 8.2v9A1.8 1.8 0 0 1 18.2 19H5.8A1.8 1.8 0 0 1 4 17.2v-9Z"/><circle cx="12" cy="12.4" r="3.3"/>',
        'barcode' => '<path d="M4 5v14M8 5v14M11 5v14M15 5v14M17.6 5v14M20 5v14" stroke-width="1.6"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.2"/><path d="M20 20l-4.8-4.8"/>',
        'phone' => '<path d="M6 3.5 9 4l1 3.6-2 1.7a11.3 11.3 0 0 0 5.7 5.7l1.7-2 3.6 1v3a1.4 1.4 0 0 1-1.5 1.4A16 16 0 0 1 4.6 5.1 1.4 1.4 0 0 1 6 3.5Z"/>',
        'home' => '<path d="M4 11.2 12 4l8 7.2"/><path d="M6 9.7V20h12V9.7"/><path d="M9.8 20v-5.4h4.4V20"/>',
        'receipt' => '<path d="M6 3.5h12v17l-2.3-1.5-2 1.5-2-1.5-2 1.5-2-1.5L6 20.5v-17Z"/><path d="M8.5 8h7M8.5 11.3h7M8.5 14.6h4"/>',
        'tag' => '<path d="M11.6 3.5h5A1.9 1.9 0 0 1 18.5 5.4v5L9.6 19.3a1.9 1.9 0 0 1-2.7 0L3.7 16.1a1.9 1.9 0 0 1 0-2.7L11.6 3.5Z"/><circle cx="14.4" cy="8.6" r="1.4"/>',
        'check' => '<path d="M4 12.5 9.5 18 20 6.2"/>',
        'plus' => '<path d="M12 4.5v15M4.5 12h15"/>',
        'edit' => '<path d="M14.2 4.8 19.2 9.8 8.3 20.7 3.8 21.2l.5-4.5 9.9-10.9Z"/><path d="M12.1 6.9l5 5"/>',
        'trash' => '<path d="M4.5 7h15M9.5 7V5a1.5 1.5 0 0 1 1.5-1.5h2A1.5 1.5 0 0 1 14.5 5v2"/><path d="M6.5 7 7.3 19a2 2 0 0 0 2 1.9h5.4a2 2 0 0 0 2-1.9L17.5 7"/>',
        'bell' => '<path d="M6 10.2a6 6 0 0 1 12 0c0 4 1.3 5.4 1.3 5.4H4.7S6 14.2 6 10.2Z"/><path d="M10 19a2 2 0 0 0 4 0"/>',
        'cloud' => '<path d="M7.3 18.2a4.1 4.1 0 0 1-.4-8.2 5.6 5.6 0 0 1 10.8-1.6 3.9 3.9 0 0 1-.6 9.8H7.3Z"/>',
        'printer' => '<path d="M6.5 8.5V4h11v4.5"/><rect x="4" y="8.5" width="16" height="7" rx="1.6"/><path d="M6.5 14.5h11V20h-11v-5.5Z"/>',
        'menu' => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
        'chevron-right' => '<path d="M9 5.5 15.5 12 9 18.5"/>',
        'chevron-left' => '<path d="M15 5.5 8.5 12 15 18.5"/>',
        'card' => '<rect x="3.3" y="5.5" width="17.4" height="13" rx="2"/><path d="M3.3 9.7h17.4M6.5 15h4"/>',
        'calendar' => '<rect x="3.8" y="5.2" width="16.4" height="15" rx="2"/><path d="M3.8 9.8h16.4M8 3.3v3.4M16 3.3v3.4"/>',
        'alert' => '<path d="M12 3.8 21 19.5H3L12 3.8Z"/><path d="M12 10v4M12 16.8v.1"/>',
        'sparkle' => '<path d="M12 3.5 13.6 9.4 19.5 11 13.6 12.6 12 18.5 10.4 12.6 4.5 11 10.4 9.4 12 3.5Z"/>',
        'eye' => '<path d="M2.8 12S6 6 12 6s9.2 6 9.2 6-3.2 6-9.2 6-9.2-6-9.2-6Z"/><circle cx="12" cy="12" r="2.6"/>',
        'package-down' => '<path d="M3.3 7.4 12 3l8.7 4.4L12 11.8 3.3 7.4Z"/><path d="M3.3 7.4v9.2L12 21l8.7-4.4V7.4"/><path d="M12 11.8V21"/><path d="M12 6.5v3M10.3 8l1.7 1.7L13.7 8" stroke="var(--accent, #b9783a)"/>',
        'swap' => '<path d="M4 8h13.5M14 4.5 17.5 8 14 11.5"/><path d="M20 16H6.5M10 12.5 6.5 16l3.5 3.5"/>',
        'x' => '<path d="M5.5 5.5 18.5 18.5M18.5 5.5 5.5 18.5"/>',
        'more' => '<circle cx="5.5" cy="12" r="1.3" fill="currentColor"/><circle cx="12" cy="12" r="1.3" fill="currentColor"/><circle cx="18.5" cy="12" r="1.3" fill="currentColor"/>',
        'clock' => '<circle cx="12" cy="12" r="8.3"/><path d="M12 7.5V12l3 2"/>',
        'cash' => '<rect x="2.8" y="6.2" width="18.4" height="11.6" rx="1.8"/><circle cx="12" cy="12" r="2.6"/><path d="M6 9.5v5M18 9.5v5"/>',
    ];

    public static function svg(string $name, string $class = '', float $strokeWidth = 0): string
    {
        $body = self::PATHS[$name] ?? self::PATHS['sparkle'];
        $sw = $strokeWidth > 0 ? $strokeWidth : 1.8;
        $cls = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';
        return '<svg' . $cls . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $sw . '" '
            . 'stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg">' . $body . '</svg>';
    }
}
