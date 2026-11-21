<?php

namespace App\Core;

/**
 * Авторизация пользователей.
 * - Пароли только через password_hash()/password_verify() — никогда открытым текстом.
 * - После успешного входа id сессии пересоздаётся (защита от session fixation).
 * - Блокировка аккаунта после N неудачных попыток подряд (защита от подбора пароля).
 */
class Auth
{
    /** Минимальная длина нового пароля (смена своего, создание и сброс у сотрудника). Вход существующих паролей не затрагивает. */
    public const MIN_PASSWORD_LENGTH = 8;

    /** Тайм-аут бездействия по умолчанию (решение владельца: 30 минут для всех ролей). Меняется в config: session_idle_minutes. */
    public const IDLE_MINUTES_DEFAULT = 30;

    public static function idleTimeoutSeconds(): int
    {
        return max(1, (int) Config::get('session_idle_minutes', self::IDLE_MINUTES_DEFAULT)) * 60;
    }

    /** Истёк ли сеанс: последняя активность была раньше, чем тайм-аут назад. Чистая функция — для тестов. */
    public static function isIdleExpired(?int $lastActivity, int $now, int $timeoutSeconds): bool
    {
        return $lastActivity !== null && ($now - $lastActivity) > $timeoutSeconds;
    }

    /** Запрос пришёл по HTTPS (или владелец сервера указал это вручную: force_https_cookies — для прокси). */
    public static function isSecureRequest(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (bool) Config::get('force_https_cookies', false);
    }

    /**
     * Программу открыли по обычному HTTP не с этого же компьютера (адрес вида 192.168.1.50): пароль и данные
     * клиентов идут по Wi-Fi открытым текстом. Только для предупреждения — ничего не запрещает.
     * Смотрим на адрес в строке браузера (Host), а не на IP клиента: в Docker и за прокси IP — не браузера.
     * Лаунчер Windows и Docker слушают только 127.0.0.1, поэтому там предупреждения не бывает.
     */
    public static function insecureNetworkAccess(): bool
    {
        if (self::isSecureRequest()) {
            return false;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return false; // командная строка, тесты
        }
        // Убрать порт: «localhost:8080», «[::1]:8080».
        $name = preg_match('/^\[([^\]]+)\]/', $host, $m) ? $m[1] : preg_replace('/:\d+$/', '', $host);
        return !($name === 'localhost' || str_ends_with($name, '.localhost') || $name === '::1'
            || preg_match('/^127\.\d+\.\d+\.\d+$/', $name));
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Куки сессии помечаются как secure автоматически, если запрос пришёл
            // по HTTPS — не нужно вручную помнить переключить это в конфиге.
            // Config::get('force_https_cookies') остаётся как ручной override
            // на случай прокси/нестандартной настройки сервера.
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => self::isSecureRequest(),
            ]);
            // Иначе PHP может удалить файл сессии раньше тайм-аута (по умолчанию gc_maxlifetime = 24 мин).
            ini_set('session.gc_maxlifetime', (string) (self::idleTimeoutSeconds() + 600));
            session_start();
            self::enforceIdleTimeout();
        }
    }

    /**
     * Сеанс заканчивается после N минут без запросов к серверу: ноутбук на кассе не остаётся открытым.
     * Страница сама продлевает сеанс, пока сотрудник печатает или кликает (assets/js/app.js → /session/ping),
     * а за минуту до выхода предупреждает.
     */
    private static function enforceIdleTimeout(): void
    {
        if (!self::check()) {
            return;
        }
        $last = isset($_SESSION['last_activity']) ? (int) $_SESSION['last_activity'] : null;
        if (self::isIdleExpired($last, time(), self::idleTimeoutSeconds())) {
            $userId = (int) $_SESSION['user_id'];
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['login_error'] = I18n::t('auth.session_expired', ['minutes' => intdiv(self::idleTimeoutSeconds(), 60)]);
            Activity::logAs($userId, 'logout_timeout', 'user', $userId);
            return;
        }
        if (!self::syncWithDatabase()) {
            return;
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
        // Режим скрытности (этап 7.3): автоскрытие сумм по простою — до отметки активности этого запроса.
        Privacy::onRequest((string) $path);
        // Опрос «сколько осталось» (/session/status) — не работа сотрудника: сеанс он не продлевает.
        if ($path === '/session/status') {
            return;
        }
        $_SESSION['last_activity'] = time();
    }

    /**
     * Сеанс сверяется с базой на каждом запросе (аудит 5.4): раньше уволенный (отключённый) сотрудник оставался
     * в программе, пока сам не выйдет — страница продлевает сеанс, пока ею пользуются; смена роли и сброс пароля
     * владельцем тоже не действовали до повторного входа. Теперь: сотрудник отключён или удалён, либо пароль
     * сменили (не в этом сеансе) — выход; роль и филиал — всегда из базы. Один запрос по первичному ключу.
     *
     * @return bool false — сеанс завершён
     */
    private static function syncWithDatabase(): bool
    {
        $stmt = Database::connection()->prepare('SELECT is_active, role, branch_id, full_name, password_hash, theme FROM users WHERE id = :id');
        $stmt->execute(['id' => (int) $_SESSION['user_id']]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        $sig = $user ? self::passwordSignature((string) $user['password_hash']) : '';
        // Сеансы, открытые до этой проверки, подписи не имеют — принимаем текущую, а не выкидываем всех.
        $_SESSION['pw_sig'] ??= $sig;

        if (!$user || (int) $user['is_active'] !== 1 || !hash_equals((string) $_SESSION['pw_sig'], $sig)) {
            $userId = (int) $_SESSION['user_id'];
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['login_error'] = I18n::t($user && (int) $user['is_active'] !== 1 ? 'auth.account_disabled' : 'auth.session_revoked');
            if ($user) {
                Activity::logAs($userId, 'logout_revoked', 'user', $userId);
            }
            return false;
        }
        $_SESSION['role'] = $user['role'];
        $_SESSION['branch_id'] = $user['branch_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['theme'] = self::normalizeTheme($user['theme'] ?? null);
        // Права сотрудника (этап 7.8) — тоже из базы на каждом запросе: владелец поменял — действует со следующего клика.
        $_SESSION['perm_overrides'] = $user['role'] === 'owner' ? [] : Permissions::overridesFor((int) $_SESSION['user_id']);
        return true;
    }

    /** Тема оформления: только 'light' (по умолчанию) или 'dark' (этап 7.1, решение владельца). */
    public static function normalizeTheme(mixed $theme): string
    {
        return $theme === 'dark' ? 'dark' : 'light';
    }

    /** Тема вошедшего пользователя; без входа (страница входа, мастер) — всегда светлая. */
    public static function theme(): string
    {
        return self::check() ? self::normalizeTheme($_SESSION['theme'] ?? null) : 'light';
    }

    /** Короткая подпись хеша пароля: сменили пароль — подпись другая. Сам хеш в сеанс не кладём. */
    public static function passwordSignature(string $passwordHash): string
    {
        return substr(hash('sha256', $passwordHash), 0, 16);
    }

    /** После смены своего пароля сеанс остаётся, остальные сеансы этого сотрудника — завершатся. */
    public static function refreshPasswordSignature(string $passwordHash): void
    {
        $_SESSION['pw_sig'] = self::passwordSignature($passwordHash);
    }

    /** Сколько секунд осталось до выхода по тайм-ауту (0 — не вошёл). */
    public static function idleRemainingSeconds(): int
    {
        if (!self::check()) {
            return 0;
        }
        $last = isset($_SESSION['last_activity']) ? (int) $_SESSION['last_activity'] : time();
        return max(0, self::idleTimeoutSeconds() - (time() - $last));
    }

    public static function attempt(string $username, string $password): array
    {
        $db = Database::connection();

        $stmt = $db->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if (!$user) {
            return [false, I18n::t('auth.bad_credentials')];
        }

        if ((int) $user['is_active'] === 0) {
            return [false, I18n::t('auth.account_disabled')];
        }

        if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $minutes = ceil((strtotime($user['locked_until']) - time()) / 60);
            return [false, I18n::t('auth.too_many_attempts', ['minutes' => $minutes])];
        }

        if (!password_verify($password, $user['password_hash'])) {
            self::registerFailedAttempt($user);
            return [false, I18n::t('auth.bad_credentials')];
        }

        // Успешный вход — сброс счётчика неудачных попыток.
        $reset = $db->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id');
        $reset->execute(['id' => $user['id']]);

        session_regenerate_id(true);
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['branch_id'] = $user['branch_id'];
        $_SESSION['role']      = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['theme']     = self::normalizeTheme($user['theme'] ?? null);
        $_SESSION['perm_overrides'] = $user['role'] === 'owner' ? [] : Permissions::overridesFor((int) $user['id']);
        $_SESSION['last_activity'] = time();
        $_SESSION['pw_sig'] = self::passwordSignature((string) $user['password_hash']);
        // Пароль «по умолчанию» (он написан в документации) — до смены показываем заметное напоминание.
        $_SESSION['weak_password'] = in_array($password, ['543210', 'demo1234', '123456'], true);
        // Главная всегда открывается скрытой (этап 7.3): новый вход — суммы спрятаны, даже если сеанс был старый.
        Privacy::hide();

        Activity::log('login', 'user', (int) $user['id']);

        return [true, null];
    }

    private static function registerFailedAttempt(array $user): void
    {
        $db = Database::connection();
        $attempts = (int) $user['failed_logins'] + 1;
        $maxAttempts = (int) Config::get('login_max_attempts', 5);

        if ($attempts >= $maxAttempts) {
            $lockoutMinutes = (int) Config::get('login_lockout_minutes', 15);
            $stmt = $db->prepare(
                'UPDATE users SET failed_logins = :a, locked_until = DATE_ADD(NOW(), INTERVAL :m MINUTE) WHERE id = :id'
            );
            $stmt->execute(['a' => $attempts, 'm' => $lockoutMinutes, 'id' => $user['id']]);
        } else {
            $stmt = $db->prepare('UPDATE users SET failed_logins = :a WHERE id = :id');
            $stmt->execute(['a' => $attempts, 'id' => $user['id']]);
        }
    }

    public static function logout(): void
    {
        if (self::check()) {
            Activity::log('logout', 'user', (int) $_SESSION['user_id']);
        }
        $_SESSION = [];
        session_destroy();
    }

    public static function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: /login');
            exit;
        }
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!in_array($_SESSION['role'], $roles, true)) {
            http_response_code(403);
            die(I18n::t('auth.forbidden'));
        }
    }

    /** Проверка прав (App\Core\Permissions: набор роли + отличия сотрудника): нет права — 403. */
    public static function requirePermission(string $ability): void
    {
        self::requireLogin();
        if (!self::can($ability)) {
            http_response_code(403);
            die(I18n::t('auth.forbidden'));
        }
    }

    public static function can(string $ability): bool
    {
        return Permissions::allows(self::role(), $ability, $_SESSION['perm_overrides'] ?? []);
    }

    public static function userId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    public static function branchId(): ?int
    {
        return $_SESSION['branch_id'] ?? null;
    }

    public static function role(): ?string
    {
        return $_SESSION['role'] ?? null;
    }

    public static function fullName(): ?string
    {
        return $_SESSION['full_name'] ?? null;
    }
}
