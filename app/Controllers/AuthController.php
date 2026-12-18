<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\DAO\LoginAttemptDAO;
use App\DAO\UserDAO;

final class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_MINUTES = 15;

    public function login(): void
    {
        if (Auth::check()) {
            $this->redirect('downloads/index');
        }

        $error = null;
        $username = '';

        if ($this->isPost()) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $attempts = new LoginAttemptDAO();
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if (!Csrf::valid(Csrf::fromRequest())) {
                $error = 'La sesión expiró, intenta de nuevo.';
            } elseif ($attempts->countRecent($ip, self::WINDOW_MINUTES) >= self::MAX_ATTEMPTS) {
                $error = 'Demasiados intentos fallidos. Espera ' . self::WINDOW_MINUTES . ' minutos.';
            } else {
                $users = new UserDAO();
                $user = $users->findByUsername($username);
                if ($user && password_verify($password, $user->passwordHash)) {
                    if (password_needs_rehash($user->passwordHash, PASSWORD_DEFAULT)) {
                        $users->updatePassword($user->id, password_hash($password, PASSWORD_DEFAULT));
                    }
                    $attempts->clear($ip);
                    $users->touchLogin($user->id);
                    Auth::login($user->id, $user->username);
                    $this->redirect('downloads/index');
                }
                $attempts->record($ip);
                $error = 'Usuario o contraseña incorrectos.';
            }
        }

        $this->view('auth/login', ['error' => $error, 'username' => $username, 'title' => 'Entrar'], 'layout_guest');
    }

    public function logout(): void
    {
        $this->requirePost();
        Auth::logout();
        $this->redirect('auth/login');
    }
}
