<?php
use App\Core\View;
?>
<div class="alert alert-warning d-none" id="aria2-warning">
    <i class="bi bi-exclamation-triangle-fill"></i> <span></span>
</div>

<datalist id="folder-list">
    <?php foreach ($folders as $f): ?>
        <option value="<?= View::e($f) ?>">
    <?php endforeach; ?>
</datalist>

<!-- Tráfico de red -->
<div class="card shadow-sm mb-4 net-card">
    <div class="card-body pb-2">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h2 class="h6 m-0"><i class="bi bi-activity"></i> Tráfico de red</h2>
                <select class="form-select form-select-sm w-auto" id="net-iface" aria-label="Interfaz de red"></select>
            </div>
            <div class="d-flex flex-wrap gap-3 small net-legend">
                <span><i class="net-swatch net-swatch-rx"></i> Bajada <b id="net-rx-now">—</b></span>
                <span><i class="net-swatch net-swatch-tx"></i> Subida <b id="net-tx-now">—</b></span>
                <span class="text-body-secondary">Pico <span id="net-peak">—</span></span>
            </div>
        </div>
        <div class="net-chart" id="net-chart">
            <svg id="net-svg" role="img" aria-label="Velocidad de bajada y subida de los últimos 2 minutos"></svg>
            <div class="net-tip d-none" id="net-tip"></div>
        </div>
    </div>
</div>

<!-- Barra de herramientas -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        <h2 class="h5 m-0">Descargas</h2>
        <button class="btn btn-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#add-modal">
            <i class="bi bi-plus-lg"></i> Agregar
        </button>
        <button class="btn btn-sm btn-outline-secondary" id="clear-finished" type="button">
            <i class="bi bi-trash3"></i> Limpiar terminadas
        </button>
    </div>
    <div class="disk-mini small text-body-secondary d-flex align-items-center gap-2" title="Espacio en disco">
        <i class="bi bi-hdd"></i>
        <div class="progress" role="progressbar" style="height: 8px; width: 120px">
            <div class="progress-bar" id="disk-bar" style="width: 0"></div>
        </div>
        <span id="disk-text">—</span>
    </div>
</div>

<div id="download-list" class="vstack gap-2">
    <div class="text-center text-body-secondary py-5" id="empty-state">
        <div class="spinner-border spinner-border-sm"></div> Cargando…
    </div>
</div>

<!-- Modal: agregar descargas -->
<div class="modal fade" id="add-modal" tabindex="-1" aria-labelledby="add-modal-title">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header pb-0 border-bottom-0 flex-column align-items-stretch">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="modal-title" id="add-modal-title"><i class="bi bi-cloud-plus"></i> Agregar descargas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#add-form" type="button" role="tab">
                            <i class="bi bi-link-45deg"></i> Enlaces
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#torrent-form" type="button" role="tab">
                            <i class="bi bi-magnet"></i> Archivo .torrent
                        </button>
                    </li>
                </ul>
            </div>

            <div class="tab-content d-flex flex-column flex-grow-1" style="min-height: 0">
                <!-- Enlaces http/https/ftp/magnet -->
                <form id="add-form" class="tab-pane fade show active flex-column" autocomplete="off" novalidate>
                    <div class="modal-body">
                        <div id="url-rows" class="vstack gap-2"></div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                            <button class="btn btn-sm btn-outline-secondary" type="button" id="add-row">
                                <i class="bi bi-plus"></i> Otro enlace
                            </button>
                            <span class="form-text m-0">
                                Pega varios enlaces a la vez y se separan solos · <kbd>Enter</kbd> nueva fila · <kbd>Ctrl</kbd>+<kbd>Enter</kbd> descargar
                            </span>
                        </div>

                        <hr>
                        <div class="row g-2 mb-2">
                            <div class="col-sm-4">
                                <label class="form-label small" for="connections">Conexiones por archivo</label>
                                <select class="form-select" id="connections" name="connections">
                                    <?php foreach ([1, 2, 4, 8, 16] as $n): ?>
                                        <option value="<?= $n ?>" <?= $n === $defaultConnections ? 'selected' : '' ?>><?= $n ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small" for="subdir">Carpeta</label>
                                <input class="form-control" id="subdir" name="subdir" list="folder-list" placeholder="raíz">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small" for="speed_limit">Límite (KB/s)</label>
                                <input class="form-control" id="speed_limit" name="speed_limit" type="number" min="0" step="1" placeholder="sin límite">
                            </div>
                        </div>

                        <a class="small d-inline-block" data-bs-toggle="collapse" href="#advanced" role="button">
                            <i class="bi bi-gear"></i> Opciones para un solo enlace
                        </a>
                        <div class="collapse" id="advanced">
                            <div class="row g-2 mt-1">
                                <div class="col-sm-5">
                                    <label class="form-label small" for="file_name">Guardar como</label>
                                    <input class="form-control form-control-sm single-only" id="file_name" name="file_name" placeholder="nombre automático">
                                </div>
                                <div class="col-sm-7">
                                    <label class="form-label small" for="checksum">SHA-256 esperado</label>
                                    <input class="form-control form-control-sm font-monospace single-only" id="checksum" name="checksum"
                                           maxlength="64" placeholder="aria2 verificará el archivo al terminar">
                                </div>
                            </div>
                            <div class="form-text" id="single-hint">Solo se usan cuando hay un único enlace.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cerrar</button>
                        <button class="btn btn-primary" type="submit" id="add-submit">
                            <i class="bi bi-download"></i> Descargar <span id="url-count"></span>
                        </button>
                    </div>
                </form>

                <!-- Subir .torrent -->
                <form id="torrent-form" class="tab-pane fade flex-column" autocomplete="off">
                    <div class="modal-body">
                        <label class="torrent-drop w-100" for="torrents">
                            <i class="bi bi-file-earmark-arrow-up display-6 d-block"></i>
                            <span id="torrent-label">Arrastra aquí tus .torrent o haz clic para elegirlos</span>
                            <input class="visually-hidden" type="file" id="torrents" name="torrents[]" accept=".torrent,application/x-bittorrent" multiple required>
                        </label>
                        <div class="row g-2 mt-2">
                            <div class="col-sm-6">
                                <label class="form-label small" for="t_subdir">Carpeta</label>
                                <input class="form-control" id="t_subdir" name="subdir" list="folder-list" placeholder="raíz">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small" for="t_speed_limit">Límite (KB/s)</label>
                                <input class="form-control" id="t_speed_limit" name="speed_limit" type="number" min="0" placeholder="sin límite">
                            </div>
                        </div>
                        <div class="form-text">Los enlaces <code>magnet:</code> van en la pestaña "Enlaces".</div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cerrar</button>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-upload"></i> Subir y descargar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: límite de velocidad de una descarga -->
<div class="modal fade" id="limit-modal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <form class="modal-content" id="limit-form">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-speedometer"></i> Límite de velocidad</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="small text-body-secondary text-break mb-2" id="limit-name"></div>
                <div class="input-group">
                    <input class="form-control" type="number" min="0" id="limit-value" required>
                    <span class="input-group-text">KB/s</span>
                </div>
                <div class="form-text">0 = sin límite. Se aplica al momento.</div>
                <div class="d-flex flex-wrap gap-1 mt-2">
                    <?php foreach ([0 => 'Sin límite', 512 => '512 KB/s', 1024 => '1 MB/s', 5120 => '5 MB/s', 10240 => '10 MB/s'] as $v => $l): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-limit="<?= $v ?>"><?= $l ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary" type="submit">Aplicar</button>
            </div>
        </form>
    </div>
</div>

<script>window.SOPA_PAGE = 'downloads';</script>
