<?php
use App\Core\Csrf;
use App\Core\View;

/** @var App\DTO\FileDTO[] $items */
$barClass = $disk['percent'] >= 90 ? 'bg-danger' : ($disk['percent'] >= 75 ? 'bg-warning' : 'bg-success');
$csrf = View::e(Csrf::token());

// Migas de pan: raíz / isos / ubuntu
$crumbs = [];
$acc = '';
foreach ($path === '' ? [] : explode('/', $path) as $seg) {
    $acc = ltrim("{$acc}/{$seg}", '/');
    $crumbs[] = [$seg, $acc];
}
$parent = $path === '' ? null : (dirname($path) === '.' ? '' : dirname($path));
?>
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
            <div><i class="bi bi-hdd"></i> <code class="small"><?= View::e($dir) ?></code></div>
            <div class="small text-body-secondary">
                Libre <strong><?= View::bytes($disk['free']) ?></strong> de <?= View::bytes($disk['total']) ?>
            </div>
        </div>
        <div class="progress" role="progressbar" style="height: 8px">
            <div class="progress-bar <?= $barClass ?>" style="width: <?= $disk['percent'] ?>%"></div>
        </div>
        <?php if ($disk['percent'] >= 90): ?>
            <div class="small text-danger mt-2">
                <i class="bi bi-exclamation-triangle"></i> El disco está casi lleno: las descargas grandes fallarán.
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <nav aria-label="Ruta">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item <?= $path === '' ? 'active' : '' ?>">
                    <a href="<?= View::url('files/index') ?>"><i class="bi bi-house"></i> Descargas</a>
                </li>
                <?php foreach ($crumbs as $i => [$label, $rel]): ?>
                    <?php if ($i === count($crumbs) - 1): ?>
                        <li class="breadcrumb-item active"><?= View::e($label) ?></li>
                    <?php else: ?>
                        <li class="breadcrumb-item"><a href="<?= View::url('files/index', ['path' => $rel]) ?>"><?= View::e($label) ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ol>
        </nav>
        <div class="d-flex gap-2">
            <input class="form-control form-control-sm w-auto" type="search" id="file-filter" placeholder="Buscar…">
            <button class="btn btn-sm btn-outline-primary text-nowrap" type="button" data-bs-toggle="collapse" data-bs-target="#mkdir-box">
                <i class="bi bi-folder-plus"></i> Carpeta
            </button>
        </div>
    </div>

    <div class="collapse border-bottom" id="mkdir-box">
        <form method="post" action="<?= View::url('files/mkdir') ?>" class="p-3 d-flex gap-2">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>">
            <input type="hidden" name="parent" value="<?= View::e($path) ?>">
            <input class="form-control form-control-sm" name="name" placeholder="Nombre de la nueva carpeta" required maxlength="200">
            <button class="btn btn-sm btn-primary" type="submit">Crear</button>
        </form>
    </div>

    <?php if ($items === [] && $parent === null): ?>
        <div class="card-body text-center text-body-secondary py-5">
            <img class="empty-symbol" src="<?= View::basePath() ?>/assets/brand/sopa-symbol-color.svg" alt=""> Todavía no hay archivos terminados.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="file-table">
                <thead>
                <tr>
                    <th>Nombre</th>
                    <th class="text-end">Tamaño</th>
                    <th class="d-none d-md-table-cell">Fecha</th>
                    <th class="text-end">Acciones</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($parent !== null): ?>
                    <tr>
                        <td colspan="4">
                            <a class="text-decoration-none" href="<?= View::url('files/index', ['path' => $parent]) ?>">
                                <i class="bi bi-arrow-90deg-up"></i> ..
                            </a>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($items as $f): ?>
                    <tr data-name="<?= View::e(mb_strtolower($f->name)) ?>">
                        <td class="text-break">
                            <?php if ($f->isDir): ?>
                                <a class="text-decoration-none fw-semibold" href="<?= View::url('files/index', ['path' => $f->path]) ?>">
                                    <i class="bi bi-folder-fill text-brand"></i> <?= View::e($f->name) ?>
                                </a>
                            <?php else: ?>
                                <i class="bi bi-file-earmark text-body-secondary"></i> <?= View::e($f->name) ?>
                                <div class="font-monospace small text-body-secondary text-break d-none" data-hash-for="<?= View::e($f->path) ?>"></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?= $f->isDir ? '<span class="text-body-secondary small">' . $f->items . ' elem.</span>' : View::bytes($f->size) ?>
                        </td>
                        <td class="d-none d-md-table-cell text-nowrap small text-body-secondary">
                            <?= date('Y-m-d H:i', $f->modifiedAt) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if (!$f->isDir): ?>
                                <a class="btn btn-sm btn-primary" title="Bajar a mi equipo"
                                   href="<?= View::url('files/download', ['path' => $f->path]) ?>">
                                    <i class="bi bi-download"></i>
                                </a>
                                <button class="btn btn-sm btn-outline-secondary" type="button" title="Calcular SHA-256"
                                        data-hash="<?= View::e($f->path) ?>">
                                    <i class="bi bi-fingerprint"></i>
                                </button>
                            <?php endif; ?>
                            <form method="post" action="<?= View::url('files/delete') ?>" class="d-inline"
                                  onsubmit="return confirm(<?= View::e(json_encode($f->isDir
                                      ? "¿Borrar la carpeta \"{$f->name}\" y TODO su contenido?"
                                      : "¿Borrar \"{$f->name}\" del servidor?")) ?>);">
                                <input type="hidden" name="_csrf" value="<?= $csrf ?>">
                                <input type="hidden" name="path" value="<?= View::e($f->path) ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit" title="Borrar">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($items === []): ?>
                    <tr><td colspan="4" class="text-center text-body-secondary py-4">Carpeta vacía</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>window.SOPA_PAGE = 'files';</script>
