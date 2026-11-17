<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\AppLog;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;

/**
 * Мастер первого запуска: в новой базе нет ни одного сотрудника — владелец сам задаёт себе логин и пароль.
 *
 * Раньше владелец nishonova/543210 создавался прямо в schema.sql, а пароль был написан в README и
 * инструкциях — то есть известен любому, кто их видел. Теперь пароль по умолчанию не существует.
 * Мастер доступен ТОЛЬКО пока в таблице users пусто; как только владелец создан, адрес /setup
 * просто ведёт на вход (повторно «перехватить» программу через него нельзя).
 */
class SetupController
{
    public static function isNeeded(): bool
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
    }

    public function show(): void
    {
        if (!self::isNeeded()) {
            header('Location: /login');
            exit;
        }
        $old = $_SESSION['setup_old'] ?? [];
        $errors = $_SESSION['setup_errors'] ?? [];
        unset($_SESSION['setup_old'], $_SESSION['setup_errors']);
        View::render('auth/setup', ['errors' => $errors, 'old' => $old], withLayout: false);
    }

    public function store(): void
    {
        Csrf::requireValid();

        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['password_confirm'] ?? '');

        $errors = [];
        if ($fullName === '' || $username === '') {
            $errors[] = t('err.staff_name_login_required');
        }
        if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.]{3,50}$/', $username)) {
            $errors[] = t('err.staff_login_format');
        }
        if (mb_strlen($password) < Auth::MIN_PASSWORD_LENGTH) {
            $errors[] = t('err.staff_password_short', ['n' => Auth::MIN_PASSWORD_LENGTH]);
        } elseif ($password !== $confirm) {
            $errors[] = t('err.setup_password_mismatch');
        }

        if ($errors) {
            $_SESSION['setup_errors'] = $errors;
            $_SESSION['setup_old'] = ['full_name' => $fullName, 'username' => $username];
            header('Location: /setup');
            exit;
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            // Блокирующее чтение: два одновременных «Создать» не создадут двух владельцев.
            $count = (int) $db->query('SELECT COUNT(*) FROM users FOR UPDATE')->fetchColumn();
            if ($count > 0) {
                $db->rollBack();
                header('Location: /login');
                exit;
            }

            $branchId = (int) $db->query('SELECT id FROM branches ORDER BY id LIMIT 1')->fetchColumn();
            if ($branchId === 0) {
                $db->exec("INSERT INTO branches (name) VALUES ('Made in Moda')");
                $branchId = (int) $db->lastInsertId();
            }

            $db->prepare(
                "INSERT INTO users (branch_id, full_name, username, phone, password_hash, role, is_active, created_at)
                 VALUES (:branch_id, :full_name, :username, '', :hash, 'owner', 1, NOW())"
            )->execute([
                'branch_id' => $branchId,
                'full_name' => $fullName,
                'username'  => $username,
                'hash'      => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            AppLog::write('Setup failed: ' . $e->getMessage());
            $_SESSION['setup_errors'] = [t('err.setup_failed')];
            $_SESSION['setup_old'] = ['full_name' => $fullName, 'username' => $username];
            header('Location: /setup');
            exit;
        }

        // Сразу входим под новым владельцем — тем же путём, что и обычный вход.
        Auth::attempt($username, $password);
        Activity::log('create', 'user', Auth::userId(), 'first-run setup: owner');
        $_SESSION['flash_success'] = t('flash.setup_done');
        header('Location: /dashboard');
        exit;
    }
}
