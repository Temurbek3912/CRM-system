<?php
/**
 * Конфигурация для Docker-среды разработки (docker compose up).
 * Подключается через переменную окружения QARZ_CONFIG — config/config.php на диске не нужен и не трогается.
 */
return [
    'db' => [
        'host'     => getenv('QARZ_DB_HOST') ?: 'db',
        'port'     => (int) (getenv('QARZ_DB_PORT') ?: 3306),
        'database' => getenv('QARZ_DB_NAME') ?: 'qarz_pro',
        'user'     => getenv('QARZ_DB_USER') ?: 'qarz',
        'password' => getenv('QARZ_DB_PASSWORD') ?: 'qarz',
        'charset'  => 'utf8mb4',
    ],
    'company' => [
        'name' => 'ShopBase', // своё название владелец задаёт в «Настройки → Магазин»
    ],
    'force_https_cookies'   => false,
    'login_max_attempts'    => 5,
    'login_lockout_minutes' => 15,
    'session_idle_minutes'  => 30,
    'overdue_critical_days' => 14,
    // Режим разработки: образец компонентов /dev/ui (этап 7.1). У магазина (установщик, config.php) его нет.
    'app_debug'             => true,
];
