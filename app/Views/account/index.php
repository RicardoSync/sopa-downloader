<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold">
                <i class="bi bi-key"></i> Cambiar contraseña de <?= View::e(Auth::username()) ?>
            </div>
            <div class="card-body">
                <form method="post" action="<?= View::url('account/password') ?>">
                    <input type="hidden" name="_csrf" value="<?= View::e(Csrf::token()) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="current">Contraseña actual</label>
                        <input class="form-control" type="password" id="current" name="current" required autocomplete="current-password">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new">Nueva contraseña</label>
                        <input class="form-control" type="password" id="new" name="new" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="confirm">Repetir nueva contraseña</label>
                        <input class="form-control" type="password" id="confirm" name="confirm" minlength="8" required autocomplete="new-password">
                    </div>
                    <button class="btn btn-primary w-100" type="submit">Guardar</button>
                </form>
            </div>
        </div>
    </div>
</div>
