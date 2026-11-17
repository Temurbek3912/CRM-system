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

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Куки сессии помечаются как secure автоматически, если запрос пришёл
            // по HTTPS — не нужно вручную помнить переключить это в конфиге.
            // Config::get('force_https_cookies') остаётся как ручной override
            // на случай прокси/нестандартной настройки сервера.
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (bool) Config::get('force_https_cookies', false);

            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => $isHttps,
            ]);
            session_start();
        }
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
        // Пароль «по умолчанию» (он написан в документации) — до смены показываем заметное напоминание.
        $_SESSION['weak_password'] = in_array($password, ['543210', 'demo1234', '123456'], true);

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
