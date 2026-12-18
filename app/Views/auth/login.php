<?php
use App\Core\Csrf;
use App\Core\View;
use App\Config\Env;
?>
<div class="row justify-content-center">
    <div class="col-sm-8 col-md-5 col-lg-4">
        <div class="text-center mb-4">
            <i class="bi bi-lightning-charge-fill text-warning display-4"></i>
            <h1 class="h4 mt-2"><?= View::e(Env::get('APP_NAME', 'Sopa Downloader')) ?></h1>
        </div>
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger py-2"><?= View::e($error) ?></div>
                <?php endif; ?>
                <form method="post" action="<?= View::url('auth/login') ?>">
                    <input type="hidden" name="_csrf" value="<?= View::e(Csrf::token()) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="username">Usuario</label>
                        <input class="form-control" id="username" name="username" required autofocus
                               autocomplete="username" value="<?= View::e($username) ?>">
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="password">Contraseña</label>
                        <input class="form-control" id="password" name="password" type="password" required
                               autocomplete="current-password">
                    </div>
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-box-arrow-in-right"></i> Entrar
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
