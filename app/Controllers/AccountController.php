<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\DAO\UserDAO;

final class AccountController extends Controller
{
    public function index(): void
    {
        $this->requireAuth();
        $this->view('account/index', ['title' => 'Cuenta']);
    }

    public function password(): void
    {
        $userId = $this->requireAuth();
        $this->requirePost();

        $current = (string) ($_POST['current'] ?? '');
        $new     = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');

        $users = new UserDAO();
        $user = $users->findById($userId);

        if (!$user || !password_verify($current, $user->passwordHash)) {
            $this->flash('danger', 'La contraseña actual no es correcta.');
        } elseif (strlen($new) < 8) {
            $this->flash('danger', 'La nueva contraseña debe tener al menos 8 caracteres.');
        } elseif ($new !== $confirm) {
            $this->flash('danger', 'Las contraseñas nuevas no coinciden.');
        } else {
            $users->updatePassword($userId, password_hash($new, PASSWORD_DEFAULT));
            $this->flash('success', 'Contraseña actualizada. Ya puedes borrar APP_ADMIN_PASS del .env');
        }
        $this->redirect('account/index');
    }
}
