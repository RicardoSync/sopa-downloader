<?php
use App\Core\View;

foreach ($_SESSION['flash'] ?? [] as $f): ?>
    <div class="alert alert-<?= View::e($f['type']) ?> alert-dismissible fade show" role="alert">
        <?= View::e($f['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
<?php endforeach;
unset($_SESSION['flash']);
