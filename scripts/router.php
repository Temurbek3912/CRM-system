<?php

/**
 * Роутер для встроенного сервера PHP:  php -S 127.0.0.1:8000 -t public scripts/router.php
 *
 * Без него `php -S` сам отдаёт 404 на любой адрес, похожий на файл (с точкой в конце): поэтому
 * не работали «Экспорт в CSV» (/reports/export.csv) и «Скачать резервную копию» (/settings/backup.sql).
 * .htaccess встроенный сервер не читает, поэтому правило «есть файл — отдать, иначе index.php» — здесь.
 *
 * Существующие статические файлы (css, js, картинки, загруженные фото) отдаются как есть.
 * Любой .php, кроме единой точки входа, НЕ исполняется — даже если он как-то оказался в public/uploads.
 */

$public = realpath(__DIR__ . '/../public');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

if ($path !== '/' && !str_ends_with(strtolower($path), '.php')) {
    $file = realpath($public . $path);
    if ($file !== false && is_file($file) && str_starts_with($file, $public . DIRECTORY_SEPARATOR)) {
        return false; // встроенный сервер отдаст файл сам, с правильным типом
    }
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require $public . '/index.php';
