<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;

class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            header('Location: /dashboard');
            exit;
        }
        // Новая база без сотрудников — сначала владелец создаёт себе учётную запись (пароля по умолчанию нет).
        if (SetupController::isNeeded()) {
            header('Location: /setup');
            exit;
        }
        View::render('auth/login', ['error' => $_SESSION['login_error'] ?? null], withLayout: false);
        unset($_SESSION['login_error']);
    }

    public function login(): void
    {
        Csrf::requireValid();

        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        [$ok, $error] = Auth::attempt($username, $password);

        if (!$ok) {
            $_SESSION['login_error'] = $error;
            header('Location: /login');
            exit;
        }

        header('Location: /dashboard');
        exit;
    }

    public function logout(): void
    {
        // Выход — только POST с токеном: иначе любая чужая страница могла бы незаметно разлогинить
        // сотрудника (картинкой или ссылкой на /logout). Без верного токена выхода нет — просто на главную.
        $token = $_POST['_csrf'] ?? '';
        if (!Csrf::verify(is_string($token) ? $token : '')) {
            header('Location: /');
            exit;
        }

        Auth::logout();
        header('Location: /login');
        exit;
    }
}
