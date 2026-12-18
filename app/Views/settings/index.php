<?php
use App\Core\Csrf;
use App\Core\View;
use App\Services\SettingsService as S;

$verbs = ['added' => 'se agrega', 'done' => 'termina', 'error' => 'falla', 'cancelled' => 'se cancela', 'retry' => 'se reinicia'];
// Íconos de Bootstrap para cada evento (en la interfaz no se usan emojis)
$eventIcons = [
    'added'     => 'bi-plus-circle text-body-secondary',
    'done'      => 'bi-check-circle-fill text-success',
    'error'     => 'bi-x-circle-fill text-danger',
    'cancelled' => 'bi-slash-circle text-body-secondary',
    'retry'     => 'bi-arrow-clockwise text-body-secondary',
];
?>
<div class="row g-4">
    <div class="col-lg-6">
        <form class="card" method="post" action="<?= View::url('settings/save') ?>">
            <input type="hidden" name="_csrf" value="<?= View::e(Csrf::token()) ?>">
            <div class="card-header fw-semibold"><i class="bi bi-sliders"></i> Ajustes de descarga</div>
            <div class="card-body">
                <div class="mb-4">
                    <label class="form-label" for="global_limit">Límite de velocidad global</label>
                    <div class="input-group">
                        <input class="form-control" type="number" min="0" id="global_limit" name="global_download_limit"
                               value="<?= (int) $settings[S::GLOBAL_LIMIT] ?>">
                        <span class="input-group-text">KB/s</span>
                    </div>
                    <div class="form-text">
                        Suma de todas las descargas. 0 = sin límite. Útil para no saturar tu conexión
                        (ej. 5120 = 5 MB/s).
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label" for="concurrent">Descargas simultáneas</label>
                    <input class="form-control" type="number" min="1" max="20" id="concurrent" name="max_concurrent_downloads"
                           value="<?= (int) $settings[S::CONCURRENT] ?>">
                    <div class="form-text">El resto queda "En cola" y empieza cuando se libera un lugar.</div>
                </div>

                <div class="mb-2">
                    <label class="form-label" for="seed">Torrents: compartir al terminar (ratio)</label>
                    <input class="form-control" type="number" min="0" max="10" step="0.1" id="seed" name="bt_seed_ratio"
                           value="<?= View::e($settings[S::SEED_RATIO]) ?>">
                    <div class="form-text">
                        0 = dejar de compartir en cuanto termine. 1.0 = subir tanto como se bajó.
                        Aplica a torrents nuevos.
                    </div>
                </div>
            </div>
            <div class="card-footer text-end">
                <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> Guardar</button>
            </div>
        </form>
    </div>
    <!-- Telegram -->
    <div class="col-lg-6">
        <form class="card" method="post" action="<?= View::url('settings/telegram') ?>" id="tg-form" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= View::e(Csrf::token()) ?>">
            <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-telegram"></i> Avisos por Telegram</span>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="tg_enabled" name="tg_enabled" value="1"
                        <?= $telegram['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="tg_enabled">Activos</label>
                </div>
            </div>
            <div class="card-body">
                <ol class="small text-body-secondary ps-3 mb-3">
                    <li>En Telegram abre <b>@BotFather</b>, envía <code>/newbot</code> y copia el token.</li>
                    <li>Abre tu bot y presiona <b>Iniciar</b> (o agrégalo a un grupo y escribe algo).</li>
                    <li>Pega el token, presiona <b>Detectar</b>, elige el chat y guarda.</li>
                </ol>

                <div class="mb-3">
                    <label class="form-label" for="tg_token">Token del bot</label>
                    <input class="form-control font-monospace" type="password" id="tg_token" name="tg_token"
                           placeholder="<?= $telegram['token_mask'] !== '' ? View::e($telegram['token_mask']) : '123456789:AA…' ?>">
                    <?php if ($telegram['token_mask'] !== ''): ?>
                        <div class="form-text">Hay un token guardado; deja el campo vacío para conservarlo.</div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="tg_chat_id">Chat(s)</label>
                    <div class="input-group">
                        <input class="form-control font-monospace" id="tg_chat_id" name="tg_chat_id"
                               value="<?= View::e($telegram['chats']) ?>" placeholder="ID de chat o grupo, separados por coma">
                        <button class="btn btn-outline-secondary" type="button" id="tg-detect">
                            <i class="bi bi-search"></i> Detectar
                        </button>
                    </div>
                    <div id="tg-chats" class="d-flex flex-wrap gap-1 mt-2"></div>
                </div>

                <div class="mb-2">
                    <span class="form-label d-block">Avisar cuando una descarga…</span>
                    <?php foreach ($events as $key => [, $label]): ?>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" name="tg_events[]" value="<?= $key ?>" id="ev-<?= $key ?>"
                                <?= in_array($key, $telegram['events'], true) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="ev-<?= $key ?>"><i class="bi <?= $eventIcons[$key] ?? 'bi-bell' ?>"></i> <?= View::e($verbs[$key] ?? $label) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($telegram['last_error']): ?>
                    <div class="alert alert-warning small py-2 mt-3 mb-0">
                        <i class="bi bi-exclamation-triangle"></i> Último error: <?= View::e($telegram['last_error']) ?>
                    </div>
                <?php elseif ($telegram['last_sent']): ?>
                    <div class="small text-body-secondary mt-3">
                        <i class="bi bi-check2-circle text-success"></i> Último aviso enviado: <?= View::e($telegram['last_sent']) ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <button class="btn btn-outline-secondary" type="button" id="tg-test">
                    <i class="bi bi-send"></i> Enviar prueba
                </button>
                <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> Guardar</button>
            </div>
        </form>
    </div>
</div>

<script>window.SOPA_PAGE = 'settings';</script>
