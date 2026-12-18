<?php
use App\Core\Csrf;
use App\Core\View;

$barClass = $disk['percent'] >= 90 ? 'bg-danger' : ($disk['percent'] >= 75 ? 'bg-warning' : 'bg-success');
?>
<div class="card shadow-sm mb-4">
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

<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-folder2-open"></i> Archivos descargados</span>
        <input class="form-control form-control-sm w-auto" type="search" id="file-filter" placeholder="Buscar…">
    </div>
    <?php if ($files === []): ?>
        <div class="card-body text-center text-body-secondary py-5">
            <i class="bi bi-inbox display-6 d-block mb-2"></i> Todavía no hay archivos terminados.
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
                <?php foreach ($files as $f): ?>
                    <tr data-name="<?= View::e(mb_strtolower($f->name)) ?>">
                        <td class="text-break"><i class="bi bi-file-earmark text-body-secondary"></i> <?= View::e($f->name) ?></td>
                        <td class="text-end text-nowrap"><?= View::bytes($f->size) ?></td>
                        <td class="d-none d-md-table-cell text-nowrap small text-body-secondary">
                            <?= date('Y-m-d H:i', $f->modifiedAt) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-primary" title="Bajar a mi equipo"
                               href="<?= View::url('files/download', ['name' => $f->name]) ?>">
                                <i class="bi bi-download"></i>
                            </a>
                            <form method="post" action="<?= View::url('files/delete') ?>" class="d-inline"
                                  onsubmit="return confirm('¿Borrar este archivo del servidor?');">
                                <input type="hidden" name="_csrf" value="<?= View::e(Csrf::token()) ?>">
                                <input type="hidden" name="name" value="<?= View::e($f->name) ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit" title="Borrar">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>window.SOPA_PAGE = 'files';</script>
