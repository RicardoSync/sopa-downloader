<?php
use App\Core\View;
?>
<div class="alert alert-warning d-none" id="aria2-warning">
    <i class="bi bi-exclamation-triangle-fill"></i> <span></span>
</div>

<div class="row g-4">
    <!-- Formulario para agregar -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold"><i class="bi bi-plus-circle"></i> Nueva descarga</div>
            <div class="card-body">
                <form id="add-form" autocomplete="off">
                    <div class="mb-3">
                        <label class="form-label" for="urls">Enlace(s) de descarga</label>
                        <textarea class="form-control font-monospace small" id="urls" name="urls" rows="4" required
                                  placeholder="https://ejemplo.com/archivo.iso&#10;Uno por línea"></textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="connections">Conexiones</label>
                            <select class="form-select" id="connections" name="connections">
                                <?php foreach ([1, 2, 4, 8, 16] as $n): ?>
                                    <option value="<?= $n ?>" <?= $n === $defaultConnections ? 'selected' : '' ?>><?= $n ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="file_name">Nombre <span class="text-body-secondary small">(opcional)</span></label>
                            <input class="form-control" id="file_name" name="file_name" placeholder="auto">
                        </div>
                    </div>
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-download"></i> Descargar
                    </button>
                    <div class="form-text">El nombre solo se usa cuando agregas un único enlace.</div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mt-4">
            <div class="card-body">
                <div class="d-flex justify-content-between small mb-1">
                    <span><i class="bi bi-hdd"></i> Disco</span>
                    <span id="disk-text" class="text-body-secondary">—</span>
                </div>
                <div class="progress" role="progressbar" style="height: 8px">
                    <div class="progress-bar" id="disk-bar" style="width: 0"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista de descargas -->
    <div class="col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h5 m-0">Descargas</h2>
            <button class="btn btn-sm btn-outline-secondary" id="clear-finished" type="button">
                <i class="bi bi-trash3"></i> Limpiar terminadas
            </button>
        </div>
        <div id="download-list" class="vstack gap-2">
            <div class="text-center text-body-secondary py-5" id="empty-state">
                <div class="spinner-border spinner-border-sm"></div> Cargando…
            </div>
        </div>
    </div>
</div>

<script>window.SOPA_PAGE = 'downloads';</script>
