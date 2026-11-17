<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\AdminBotService;
use App\Core\AppLog;
use App\Core\Auth;
use App\Core\BackupGenerator;
use App\Core\ClientBotService;
use App\Core\CloudBackup;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\I18n;
use App\Core\Settings;
use App\Core\TelegramNotifier;
use App\Core\View;

class SettingsController
{
    public function index(): void
    {
        Auth::requireLogin();
        $db = Database::connection();
        $isOwner = Auth::role() === 'owner';

        $users = [];
        if ($isOwner) {
            $stmt = $db->prepare('SELECT id, full_name, username, phone, role, is_active, last_login_at, telegram_chat_id FROM users WHERE branch_id = :b ORDER BY full_name');
            $stmt->execute(['b' => Auth::branchId()]);
            $users = $stmt->fetchAll();
        }

        $log = $db->prepare(
            'SELECT a.*, u.full_name FROM activity_log a
             LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.created_at DESC LIMIT 50'
        );
        $log->execute();

        $myUser = $db->prepare('SELECT telegram_chat_id, language FROM users WHERE id = :id');
        $myUser->execute(['id' => Auth::userId()]);
        $myTelegram = $myUser->fetch();

        View::render('settings/index', [
            'isOwner'            => $isOwner,
            'users'              => $users,
            'log'                => $log->fetchAll(),
            'clientBotToken'     => Settings::get('telegram_client_bot_token', ''),
            'clientBotUser'      => Settings::get('telegram_client_bot_username', ''),
            'staffBotToken'      => Settings::get('telegram_staff_bot_token', ''),
            'staffBotUser'       => Settings::get('telegram_staff_bot_username', ''),
            'staffBotLang'       => I18n::normalize(Settings::get('telegram_staff_bot_lang')),
            'linkedClients'      => $this->countLinkedClients(),
            'myTelegramLinked'   => !empty($myTelegram['telegram_chat_id']),
            'myBotLang'          => (string) ($myTelegram['language'] ?? ''),
            'myTelegramLinkUrl'  => TelegramNotifier::linkUrl(TelegramNotifier::STAFF, Auth::userId()),
            'cloudBackupFolder'  => CloudBackup::folderPath() ?? '',
            'cloudBackupLastAt'  => CloudBackup::lastBackupAt(),
            'healthLog'          => $isOwner ? AppLog::recentLines(30) : [],
            'healthDataSize'     => $isOwner ? $this->formatBytes(strlen(BackupGenerator::generate())) : null,
            'healthPhpVersion'   => PHP_VERSION,
            'healthCurl'         => function_exists('curl_init'),
            'errors'             => [],
        ]);
    }

    private function countLinkedClients(): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS c FROM clients WHERE branch_id = :b AND telegram_chat_id IS NOT NULL'
        );
        $stmt->execute(['b' => Auth::branchId()]);
        return (int) $stmt->fetch()['c'];
    }

    public function saveTelegramClient(): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $token = trim($_POST['telegram_bot_token'] ?? '');
        $username = trim(ltrim($_POST['telegram_bot_username'] ?? '', '@'));

        Settings::set('telegram_client_bot_token', $token ?: null);
        Settings::set('telegram_client_bot_username', $username ?: null);
        Settings::set('telegram_client_update_offset', '0'); // токен мог смениться на другого бота

        Activity::log('update', 'settings', null, 'telegram_client_bot_configured=' . ($token ? '1' : '0'));
        $_SESSION['flash_success'] = $token ? t('flash.client_bot_on') : t('flash.client_bot_off');
        header('Location: /settings');
        exit;
    }

    public function saveTelegramStaff(): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $token = trim($_POST['telegram_bot_token'] ?? '');
        $username = trim(ltrim($_POST['telegram_bot_username'] ?? '', '@'));

        Settings::set('telegram_staff_bot_token', $token ?: null);
        Settings::set('telegram_staff_bot_username', $username ?: null);
        Settings::set('telegram_staff_bot_lang', I18n::normalize($_POST['telegram_bot_lang'] ?? null));
        Settings::set('telegram_staff_update_offset', '0');

        Activity::log('update', 'settings', null, 'telegram_staff_bot_configured=' . ($token ? '1' : '0'));
        $_SESSION['flash_success'] = $token ? t('flash.staff_bot_on') : t('flash.staff_bot_off');
        header('Location: /settings');
        exit;
    }

    public function checkClientBotNow(): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $linked = ClientBotService::pollAndLink();
        $_SESSION['flash_success'] = $linked > 0
            ? t('flash.linked_clients', ['n' => $linked])
            : t('flash.no_new_links');

        header('Location: /settings');
        exit;
    }

    /**
     * Доступно любому сотруднику — язык, на котором бот для персонала пишет
     * лично ему. Пустое/неизвестное значение = «как в настройках магазина» (NULL).
     */
    public function saveMyBotLanguage(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $raw  = $_POST['bot_lang'] ?? '';
        $lang = (is_string($raw) && array_key_exists($raw, I18n::AVAILABLE)) ? $raw : null;

        Database::connection()
            ->prepare('UPDATE users SET language = :lang WHERE id = :id')
            ->execute(['lang' => $lang, 'id' => Auth::userId()]);

        Activity::log('update', 'user', Auth::userId(), 'telegram_lang=' . ($lang ?? 'default'));
        $_SESSION['flash_success'] = t('flash.my_bot_lang_saved');
        header('Location: /settings');
        exit;
    }

    /** Доступно любому сотруднику — проверяет, не подключился ли он сам только что через свою ссылку. */
    public function checkStaffBotNow(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $linked = AdminBotService::pollAndHandle();
        $_SESSION['flash_success'] = $linked > 0
            ? t('flash.linked_staff', ['n' => $linked])
            : t('flash.no_new_links');

        header('Location: /settings');
        exit;
    }

    public function updatePassword(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();

        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');

        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute(['id' => Auth::userId()]);
        $user = $stmt->fetch();

        $errors = [];
        if (!$user || !password_verify($current, $user['password_hash'])) {
            $errors[] = t('err.password_current_wrong');
        }
        if (mb_strlen($new) < Auth::MIN_PASSWORD_LENGTH) {
            $errors[] = t('err.password_too_short', ['n' => Auth::MIN_PASSWORD_LENGTH]);
        }
        if ($new !== $confirm) {
            $errors[] = t('err.password_mismatch');
        }

        if ($errors) {
            $_SESSION['flash_error'] = implode(' ', $errors);
            header('Location: /settings');
            exit;
        }

        $db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
           ->execute(['hash' => password_hash($new, PASSWORD_DEFAULT), 'id' => Auth::userId()]);
        unset($_SESSION['weak_password']);

        Activity::log('password_change', 'user', Auth::userId());
        $_SESSION['flash_success'] = t('flash.password_changed');
        header('Location: /settings');
        exit;
    }

    public function createUser(): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $role     = in_array($_POST['role'] ?? '', ['manager', 'cashier'], true) ? $_POST['role'] : 'cashier';
        $password = (string) ($_POST['password'] ?? '');

        $errors = [];
        if ($fullName === '' || $username === '') {
            $errors[] = t('err.staff_name_login_required');
        }
        if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.]{3,50}$/', $username)) {
            $errors[] = t('err.staff_login_format');
        }
        if (mb_strlen($password) < Auth::MIN_PASSWORD_LENGTH) {
            $errors[] = t('err.staff_password_short', ['n' => Auth::MIN_PASSWORD_LENGTH]);
        }

        $db = Database::connection();

        if (!$errors) {
            $exists = $db->prepare('SELECT id FROM users WHERE username = :username');
            $exists->execute(['username' => $username]);
            if ($exists->fetch()) {
                $errors[] = t('err.staff_login_taken');
            }
        }

        if ($errors) {
            $_SESSION['flash_error'] = implode(' ', $errors);
            header('Location: /settings');
            exit;
        }

        $db->prepare(
            'INSERT INTO users (branch_id, full_name, username, phone, password_hash, role, is_active, created_at)
             VALUES (:branch_id, :full_name, :username, :phone, :hash, :role, 1, NOW())'
        )->execute([
            'branch_id' => Auth::branchId(),
            'full_name' => $fullName,
            'username'  => $username,
            'phone'     => $phone,
            'hash'      => password_hash($password, PASSWORD_DEFAULT),
            'role'      => $role,
        ]);

        Activity::log('create', 'user', (int) $db->lastInsertId(), "full_name={$fullName}, role={$role}");
        $_SESSION['flash_success'] = t('flash.staff_added');
        header('Location: /settings');
        exit;
    }

    public function toggleUser(int $id): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        if ($id === Auth::userId()) {
            $_SESSION['flash_error'] = t('flash.cannot_disable_self');
            header('Location: /settings');
            exit;
        }

        $db = Database::connection();
        $stmt = $db->prepare('SELECT is_active FROM users WHERE id = :id AND branch_id = :b');
        $stmt->execute(['id' => $id, 'b' => Auth::branchId()]);
        $user = $stmt->fetch();

        if (!$user) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $newState = (int) $user['is_active'] === 1 ? 0 : 1;
        $db->prepare('UPDATE users SET is_active = :a WHERE id = :id')->execute(['a' => $newState, 'id' => $id]);

        Activity::log($newState ? 'user_enable' : 'user_disable', 'user', $id);
        header('Location: /settings');
        exit;
    }

    /**
     * Владелец назначает новый пароль сотруднику напрямую, без необходимости
     * знать его текущий пароль — например, если сотрудник его забыл, или при
     * увольнении/подозрении на утечку. Обычная самостоятельная смена пароля
     * (updatePassword() выше) при этом никуда не делась — сотрудник всё
     * равно может сам сменить свой пароль в любой момент.
     */
    public function resetUserPassword(int $id): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');

        $errors = [];
        if (mb_strlen($new) < Auth::MIN_PASSWORD_LENGTH) {
            $errors[] = t('err.password_too_short', ['n' => Auth::MIN_PASSWORD_LENGTH]);
        }
        if ($new !== $confirm) {
            $errors[] = t('err.password_mismatch');
        }

        $db = Database::connection();
        $stmt = $db->prepare('SELECT id, full_name FROM users WHERE id = :id AND branch_id = :b');
        $stmt->execute(['id' => $id, 'b' => Auth::branchId()]);
        $user = $stmt->fetch();

        if (!$user) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        if ($errors) {
            $_SESSION['flash_error'] = implode(' ', $errors);
            header('Location: /settings');
            exit;
        }

        $db->prepare('UPDATE users SET password_hash = :hash, failed_logins = 0, locked_until = NULL WHERE id = :id')
           ->execute(['hash' => password_hash($new, PASSWORD_DEFAULT), 'id' => $id]);

        Activity::log('password_change', 'user', $id, 'reset_by_owner');
        $_SESSION['flash_success'] = t('flash.staff_password_set', ['name' => $user['full_name']]);
        header('Location: /settings');
        exit;
    }

    /**
     * Резервная копия данных (без структуры — структура уже в database/schema.sql
     * и не меняется при обычной работе). Формируется прямо в PHP, без mysqldump —
     * на обычном хостинге доступ к консольным утилитам может быть закрыт,
     * а этот способ работает всегда и в один клик.
     */
    public function saveCloudBackup(): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $folder = trim($_POST['backup_cloud_folder'] ?? '');
        Settings::set('backup_cloud_folder', $folder ?: null);

        if ($folder === '') {
            Activity::log('update', 'settings', null, 'cloud_backup_disabled');
            $_SESSION['flash_success'] = t('flash.cloud_backup_off');
            header('Location: /settings');
            exit;
        }

        Activity::log('update', 'settings', null, 'cloud_backup_folder_set');

        // Сразу пробуем один раз — чтобы владелец увидел результат немедленно,
        // а не ждал сутки до первой автоматической попытки.
        $result = CloudBackup::runNow();
        $_SESSION[$result['ok'] ? 'flash_success' : 'flash_error'] = $result['message'];

        header('Location: /settings');
        exit;
    }

    public function runCloudBackupNow(): void
    {
        Auth::requireRole(['owner']);
        Csrf::requireValid();

        $result = CloudBackup::runNow();
        $_SESSION[$result['ok'] ? 'flash_success' : 'flash_error'] = $result['message'];

        header('Location: /settings');
        exit;
    }

    public function backup(): void
    {
        Auth::requireRole(['owner']);

        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="qarz_backup_' . date('Y-m-d_H-i') . '.sql"');

        echo BackupGenerator::generate();

        Activity::log('backup_download', 'system');
        exit;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' ' . t('unit.b');
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1) . ' ' . t('unit.kb');
        }
        return round($bytes / (1024 * 1024), 2) . ' ' . t('unit.mb');
    }
}
