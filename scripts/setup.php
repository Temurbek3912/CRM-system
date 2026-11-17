<?php
/**
 * Полная автоматическая настройка Qarz Pro / Made in Moda.
 *
 * Запускать ТОЛЬКО через CLI (двойным кликом по scripts\setup_and_run.bat,
 * который вызывает этот файл первым шагом) — не открывать в браузере,
 * не класть в public/.
 *
 * Что делает по порядку:
 *   1. Создаёт базу данных, если её ещё нет.
 *   2. Накатывает database/schema.sql, если таблиц ещё нет — этим же шагом
 *      создаётся единственный владелец nishonova/543210 (уже встроено в
 *      schema.sql, отдельно создавать никого не нужно).
 *   3. Догоняет миграцию 006 (колонка username), 007 (clients.language —
 *      язык Telegram-сообщений клиенту) и 008 (users.language — язык бота
 *      для сотрудника), если их ещё нет — на случай если база была создана
 *      до этой версии проекта.
 *   4. Пишет config/config.php под данные из констант ниже.
 *
 * Безопасно запускать повторно — каждый шаг сам проверяет, нужен ли он,
 * и пропускает то, что уже сделано.
 */

// =====================================================================
// НАСТРОЙКИ — поменяйте здесь, если что-то отличается на вашей машине
// =====================================================================
//
// Каждую настройку можно переопределить переменной окружения QARZ_… — так
// этот файл вызывает лаунчер установленной программы (installer/launcher/
// launch.ps1), у которого всё лежит в своих папках и порт базы свой. Если
// переменной нет — берётся значение справа (как было раньше), поэтому
// старый способ запуска через scripts\setup_and_run.bat работает без изменений.
function qarzEnv(string $name, string $default): string
{
    $value = getenv($name);
    return ($value !== false && $value !== '') ? $value : $default;
}

define('PROJECT_DIR', qarzEnv('QARZ_PROJECT_DIR', 'H:\\qarz-pro'));
define('MYSQL_BIN', qarzEnv('QARZ_MYSQL_BIN', 'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysql.exe'));
define('DB_HOST', qarzEnv('QARZ_DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) qarzEnv('QARZ_DB_PORT', '3306'));
define('DB_NAME', qarzEnv('QARZ_DB_NAME', 'qarz_db'));
define('DB_USER', qarzEnv('QARZ_DB_USER', 'root'));
define('DB_PASSWORD', qarzEnv('QARZ_DB_PASSWORD', '123456'));
// =====================================================================

function step(string $text): void
{
    echo "\n== {$text} ==\n";
}

function ok(string $text): void
{
    echo "  [OK] {$text}\n";
}

function skip(string $text): void
{
    echo "  [--] {$text}\n";
}

function fail(string $text): void
{
    echo "  [ОШИБКА] {$text}\n";
}

function fatal(string $text): void
{
    fail($text);
    echo "\nНастройка прервана. Исправьте проблему и запустите скрипт ещё раз — уже\n";
    echo "выполненные шаги он не повторит.\n";
    exit(1);
}

/** Выполняет mysql.exe с произвольным SQL через -e. Бросает наружу stderr при ошибке. */
function runMysqlCommand(string $sql, ?string $database = null): void
{
    $args = [
        MYSQL_BIN,
        '-h', DB_HOST,
        '-P', (string) DB_PORT,
        '-u', DB_USER,
        '-p' . DB_PASSWORD,
        '--default-character-set=utf8mb4',
    ];
    if ($database !== null) {
        $args[] = $database;
    }
    $args[] = '-e';
    $args[] = $sql;

    $cmd = implode(' ', array_map('escapeshellarg', $args));
    exec($cmd . ' 2>&1', $output, $code);

    if ($code !== 0) {
        fatal("mysql.exe вернул ошибку:\n" . implode("\n", $output));
    }
}

/** Импортирует .sql-файл через mysql.exe (< file) — надёжнее, чем гонять через PDO построчно. */
function runMysqlFile(string $filePath, string $database): void
{
    if (!is_file($filePath)) {
        fatal("Файл не найден: {$filePath}");
    }

    $args = [
        MYSQL_BIN,
        '-h', DB_HOST,
        '-P', (string) DB_PORT,
        '-u', DB_USER,
        '-p' . DB_PASSWORD,
        '--default-character-set=utf8mb4',
        $database,
    ];
    $cmd = implode(' ', array_map('escapeshellarg', $args));
    // На Windows cmd.exe перенаправление "<" работает так же, как в Unix shell.
    $cmd .= ' < ' . escapeshellarg($filePath);
    exec($cmd . ' 2>&1', $output, $code);

    if ($code !== 0) {
        fatal("Не удалось импортировать {$filePath}:\n" . implode("\n", $output));
    }
}

function connectPdo(string $database): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, $database);
    return new PDO($dsn, DB_USER, DB_PASSWORD, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
}

echo "=====================================================================\n";
echo " Qarz Pro / Made in Moda — автоматическая настройка\n";
echo "=====================================================================\n";

// --- Проверка окружения -------------------------------------------------
step('Проверяю окружение');

if (!is_file(MYSQL_BIN)) {
    fatal('mysql.exe не найден по пути ' . MYSQL_BIN . ' — поправьте константу MYSQL_BIN в этом файле.');
}
ok('mysql.exe найден');

if (!extension_loaded('pdo_mysql')) {
    fatal('Расширение pdo_mysql не подключено в PHP. Проверьте php.ini (extension=pdo_mysql).');
}
ok('pdo_mysql подключён');

if (!extension_loaded('gd')) {
    fail('Расширение gd не подключено — сжатие фото при загрузке работать не будет ' .
         '(программа не сломается, просто фото будут сохраняться без обработки). ' .
         'Включите extension=gd в php.ini, если нужно сжатие.');
} else {
    ok('gd подключён — сжатие фото будет работать');
}

$schemaPath      = PROJECT_DIR . '\\database\\schema.sql';
$migration006    = PROJECT_DIR . '\\database\\migrations\\006_username_login.sql';
$migration007    = PROJECT_DIR . '\\database\\migrations\\007_client_language.sql';
$migration008    = PROJECT_DIR . '\\database\\migrations\\008_user_language.sql';
$configExample   = PROJECT_DIR . '\\config\\config.example.php';
$configPath      = PROJECT_DIR . '\\config\\config.php';

if (!is_file($schemaPath)) {
    fatal("Не найден {$schemaPath} — проверьте константу PROJECT_DIR в этом файле.");
}

// --- Шаг 1: база данных --------------------------------------------------
step('Создаю базу данных, если её ещё нет');
runMysqlCommand(sprintf(
    'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;',
    DB_NAME
));
ok('База ' . DB_NAME . ' на месте');

// --- Шаг 2: структура таблиц ----------------------------------------------
step('Проверяю структуру таблиц');
$pdo = connectPdo(DB_NAME);
$hasUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();

if (!$hasUsers) {
    echo "  Таблиц ещё нет — импортирую schema.sql (создаст структуру,\n";
    echo "  филиал и владельца nishonova/543210)...\n";
    runMysqlFile($schemaPath, DB_NAME);
    ok('schema.sql импортирован');
} else {
    skip('Таблицы уже есть — schema.sql не трогаю (чтобы не потерять ваши данные)');
}

// --- Шаг 3: догоняем миграцию username, если база старая -------------------
step('Проверяю колонку username в users');
$pdo = connectPdo(DB_NAME); // переподключаемся на случай, если schema.sql только что всё создал
$hasUsername = $pdo->query("SHOW COLUMNS FROM users LIKE 'username'")->fetchColumn();

if (!$hasUsername) {
    if (is_file($migration006)) {
        echo "  Колонки username нет — применяю миграцию 006...\n";
        runMysqlFile($migration006, DB_NAME);
        ok('Миграция 006 применена');
    } else {
        fatal('Колонки username нет, а файл миграции 006 не найден: ' . $migration006);
    }
} else {
    skip('Колонка username уже есть');
}

// --- Шаг 3б: догоняем миграцию language (язык сообщений клиенту) -----------
step('Проверяю колонку language в clients');
$pdo = connectPdo(DB_NAME);
$hasLanguage = $pdo->query("SHOW COLUMNS FROM clients LIKE 'language'")->fetchColumn();

if (!$hasLanguage) {
    if (is_file($migration007)) {
        echo "  Колонки language нет — применяю миграцию 007...\n";
        runMysqlFile($migration007, DB_NAME);
        ok('Миграция 007 применена');
    } else {
        fatal('Колонки language нет, а файл миграции 007 не найден: ' . $migration007);
    }
} else {
    skip('Колонка language уже есть');
}

// --- Шаг 3в: догоняем миграцию 008 (users.language — язык бота для сотрудника) ---
step('Проверяю колонку language в users');
$pdo = connectPdo(DB_NAME);
$hasUserLanguage = $pdo->query("SHOW COLUMNS FROM users LIKE 'language'")->fetchColumn();

if (!$hasUserLanguage) {
    if (is_file($migration008)) {
        echo "  Колонки language у сотрудников нет — применяю миграцию 008...\n";
        runMysqlFile($migration008, DB_NAME);
        ok('Миграция 008 применена');
    } else {
        fatal('Колонки users.language нет, а файл миграции 008 не найден: ' . $migration008);
    }
} else {
    skip('Колонка users.language уже есть');
}

// --- Шаг 4: config.php -------------------------------------------------------
step('Пишу config/config.php');

if (!is_file($configExample)) {
    fatal("Не найден {$configExample} — не могу собрать config.php.");
}

$configDir = dirname($configPath);
if (!is_dir($configDir)) {
    mkdir($configDir, 0755, true);
}

if (is_file($configPath)) {
    // Файл уже существует (не первый запуск, или его правили руками) —
    // меняем ТОЛЬКО блок 'db', остальные настройки (название компании,
    // тайм-ауты и т.п.) не трогаем.
    $existing = require $configPath;
    if (!is_array($existing)) {
        $existing = [];
    }
    $existing['db'] = [
        'host'     => DB_HOST,
        'port'     => DB_PORT,
        'database' => DB_NAME,
        'user'     => DB_USER,
        'password' => DB_PASSWORD,
        'charset'  => 'utf8mb4',
    ];
    $body = "<?php\n/**\n * Конфигурация приложения. Блок 'db' обновлён скриптом scripts/setup.php,\n"
          . " * остальное — как было настроено вручную.\n */\n\nreturn "
          . var_export($existing, true) . ";\n";
    file_put_contents($configPath, $body);
    ok('config/config.php обновлён (блок db), остальные настройки сохранены');
} else {
    // Первый запуск — создаём файл целиком по образцу config.example.php,
    // аккуратно отформатированный, чтобы было приятно потом туда заглянуть.
    $configContents = <<<'PHP'
<?php
/**
 * Конфигурация приложения.
 * Этот файл создан автоматически скриптом scripts/setup.php при первом
 * запуске. Дальше можно редактировать вручную — повторные запуски
 * setup.php поменяют только блок 'db', остальное не тронут.
 */

return [
    'db' => [
        'host'     => '{$escHost}',
        'port'     => {$portVal},
        'database' => '{$escDb}',
        'user'     => '{$escUser}',
        'password' => '{$escPass}',
        'charset'  => 'utf8mb4',
    ],

    'company' => [
        'name' => 'Made in Moda',
        'logo' => '/assets/img/logo.gif',
    ],

    'force_https_cookies' => false,
    'login_max_attempts' => 5,
    'login_lockout_minutes' => 15,
    'overdue_critical_days' => 14,
];

PHP;

    // Используем 'PHP' в кавычках выше (nowdoc) специально — обычный heredoc
    // сам попытался бы интерполировать {$escHost} как переменную ещё до
    // того, как мы её подставим, и упал бы с "Undefined variable". Nowdoc
    // оставляет текст буквально таким, как написан, а подстановку делаем сами.
    $configContents = strtr($configContents, [
        '{$escHost}' => addslashes(DB_HOST),
        '{$portVal}' => (string) DB_PORT,
        '{$escDb}'   => addslashes(DB_NAME),
        '{$escUser}' => addslashes(DB_USER),
        '{$escPass}' => addslashes(DB_PASSWORD),
    ]);

    file_put_contents($configPath, $configContents);
    ok('config/config.php создан (host=' . DB_HOST . ', db=' . DB_NAME . ')');
}

echo "\n=====================================================================\n";
echo " Готово! Вход в систему:\n";
echo "   nishonova / 543210\n";
echo "=====================================================================\n";
