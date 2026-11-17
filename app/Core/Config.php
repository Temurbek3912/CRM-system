<?php

namespace App\Core;

class Config
{
    private static ?array $data = null;

    private static function load(): array
    {
        if (self::$data === null) {
            $path = dirname(__DIR__, 2) . '/config/config.php';
            if (!file_exists($path)) {
                http_response_code(500);
                die(I18n::t('fatal.config_missing'));
            }
            self::$data = require $path;
        }

        return self::$data;
    }

    public static function get(string $key, $default = null)
    {
        $data = self::load();
        return $data[$key] ?? $default;
    }
}
