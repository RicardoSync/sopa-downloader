<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Config\Env;

$route = $_GET['r'] ?? 'downloads/index';
$nav = [
    'downloads/index' => ['Descargas', 'bi-cloud-arrow-down'],
    'files/index'     => ['Archivos', 'bi-folder2-open'],
    'settings/index'  => ['Ajustes', 'bi-sliders'],
    'account/index'   => ['Cuenta', 'bi-person-gear'],
];
?>
<!doctype html>
<html lang="es">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <meta name="csrf-token" content="<?= View::e(Csrf::token()) ?>">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand-md sopa-nav sticky-top" data-bs-theme="dark">
    <div class="container">
        <a class="navbar-brand" href="<?= View::url('downloads/index') ?>" title="<?= View::e(Env::get('APP_NAME', 'Sopa Downloader')) ?>">
            <?php $logo = 'horizontal'; require __DIR__ . '/partials/logo.php'; ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <?php foreach ($nav as $r => [$label, $icon]): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $route === $r ? 'active' : '' ?>" href="<?= View::url($r) ?>">
                            <i class="bi <?= $icon ?>"></i> <?= $label ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <span class="badge text-bg-secondary d-none" id="global-speed" title="Velocidad total">
                    <i class="bi bi-speedometer2"></i> <span>0 B/s</span>
                </span>
                <button class="btn btn-sm btn-outline-light d-none" id="notify-toggle" type="button"
                        title="Activar notificaciones del navegador">
                    <i class="bi bi-bell"></i>
                </button>
                <button class="btn btn-sm btn-outline-light" id="theme-toggle" type="button" title="Cambiar tema">
                    <i class="bi bi-circle-half"></i>
                </button>
                <form method="post" action="<?= View::url('auth/logout') ?>" class="m-0">
                    <input type="hidden" name="_csrf" value="<?= View::e(Csrf::token()) ?>">
                    <button class="btn btn-sm btn-outline-light" type="submit" title="Salir">
                        <i class="bi bi-box-arrow-right"></i> <?= View::e(Auth::username()) ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</nav>

<main class="container py-4">
    <?php require __DIR__ . '/partials/flash.php'; ?>
    <?= $content ?>
</main>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script>window.SOPA = { base: <?= json_encode(View::basePath()) ?> };</script>
<script src="<?= View::asset('js/app.js') ?>"></script>
</body>
</html>
