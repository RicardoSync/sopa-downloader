'use strict';

(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const url = (route, params = {}) =>
        `${window.SOPA.base}/index.php?` + new URLSearchParams({ r: route, ...params });

    // ── Utilidades ───────────────────────────────────────────
    const fmtBytes = (b) => {
        const u = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        b = Number(b) || 0;
        while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
        return `${b.toFixed(i === 0 ? 0 : 1)} ${u[i]}`;
    };

    const fmtEta = (s) => {
        if (s == null) return '';
        const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
        if (h) return `${h}h ${m}m`;
        if (m) return `${m}m ${sec}s`;
        return `${sec}s`;
    };

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) =>
        ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function toast(message, type = 'danger') {
        const box = document.getElementById('toasts');
        if (!box) return alert(message);
        const el = document.createElement('div');
        el.className = `toast align-items-center text-bg-${type} border-0`;
        el.innerHTML = `<div class="d-flex"><div class="toast-body">${esc(message)}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
        box.appendChild(el);
        const t = new bootstrap.Toast(el, { delay: 5000 });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        t.show();
    }

    async function api(route, { method = 'GET', body } = {}) {
        const res = await fetch(url(route), {
            method,
            headers: {
                'Accept': 'application/json',
                'X-CSRF-Token': csrf,
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'same-origin',
        });
        if (res.status === 401) {
            location.href = url('auth/login');
            throw new Error('Sesión expirada');
        }
        let data;
        try { data = await res.json(); } catch { throw new Error(`Error del servidor (${res.status})`); }
        return data;
    }

    // ── Tema ─────────────────────────────────────────────────
    document.getElementById('theme-toggle')?.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', next);
        localStorage.setItem('theme', next);
    });

    // ── Página de archivos: filtro ───────────────────────────
    if (window.SOPA_PAGE === 'files') {
        document.getElementById('file-filter')?.addEventListener('input', (e) => {
            const q = e.target.value.trim().toLowerCase();
            document.querySelectorAll('#file-table tbody tr').forEach((tr) => {
                tr.hidden = q !== '' && !tr.dataset.name.includes(q);
            });
        });
    }

    // ── Velocidad global en la barra (todas las páginas) ─────
    const speedBadge = document.getElementById('global-speed');
    function updateGlobal(stat) {
        if (!speedBadge) return;
        speedBadge.classList.remove('d-none');
        speedBadge.className = `badge ${stat.alive ? (stat.speed > 0 ? 'text-bg-success' : 'text-bg-secondary') : 'text-bg-danger'}`;
        speedBadge.querySelector('span').textContent = stat.alive ? `${fmtBytes(stat.speed)}/s` : 'aria2 apagado';
    }

    if (window.SOPA_PAGE !== 'downloads') return;

    // ── Página de descargas ──────────────────────────────────
    const list = document.getElementById('download-list');
    const warning = document.getElementById('aria2-warning');
    const STATUS = {
        queued:    ['En cola', 'secondary'],
        active:    ['Descargando', 'primary'],
        paused:    ['Pausada', 'warning'],
        done:      ['Completada', 'success'],
        error:     ['Error', 'danger'],
        cancelled: ['Cancelada', 'danger'],
    };
    const ACTIONS = {
        queued:    ['pause', 'cancel'],
        active:    ['pause', 'cancel'],
        paused:    ['resume', 'cancel'],
        done:      ['open', 'remove'],
        error:     ['retry', 'remove'],
        cancelled: ['retry', 'remove'],
    };
    const BUTTONS = {
        pause:  '<button class="btn btn-sm btn-outline-warning" data-op="pause" title="Pausar"><i class="bi bi-pause-fill"></i></button>',
        resume: '<button class="btn btn-sm btn-outline-success" data-op="resume" title="Reanudar"><i class="bi bi-play-fill"></i></button>',
        cancel: '<button class="btn btn-sm btn-outline-danger" data-op="cancel" title="Cancelar y borrar parcial"><i class="bi bi-x-lg"></i></button>',
        retry:  '<button class="btn btn-sm btn-outline-primary" data-op="retry" title="Reintentar"><i class="bi bi-arrow-clockwise"></i></button>',
        remove: '<button class="btn btn-sm btn-outline-secondary" data-op="remove" title="Quitar de la lista"><i class="bi bi-trash3"></i></button>',
        open:   '<a class="btn btn-sm btn-outline-success" data-op="open" title="Ver en archivos"><i class="bi bi-folder2-open"></i></a>',
    };
    const cards = new Map(); // id -> elemento

    function createCard(d) {
        const el = document.createElement('div');
        el.className = 'card shadow-sm dl-card';
        el.dataset.id = d.id;
        el.innerHTML = `
            <div class="card-body py-3">
                <div class="d-flex justify-content-between gap-3 align-items-start">
                    <div class="min-w-0 flex-grow-1" style="min-width:0">
                        <div class="fw-semibold dl-name"></div>
                        <div class="dl-url text-body-secondary"></div>
                    </div>
                    <div class="d-flex gap-1 flex-shrink-0 dl-actions"></div>
                </div>
                <div class="progress mt-2" role="progressbar"><div class="progress-bar"></div></div>
                <div class="d-flex flex-wrap justify-content-between gap-2 mt-1 dl-meta">
                    <span><span class="badge dl-status"></span> <span class="dl-size text-body-secondary"></span></span>
                    <span class="dl-speed text-body-secondary"></span>
                </div>
                <div class="small text-danger mt-1 dl-error d-none"></div>
            </div>`;
        return el;
    }

    function updateCard(el, d) {
        const [label, color] = STATUS[d.status] || [d.status, 'secondary'];
        const q = (s) => el.querySelector(s);

        q('.dl-name').textContent = d.file_name;
        q('.dl-url').textContent = d.url;
        q('.dl-url').title = d.url;

        const bar = q('.progress-bar');
        bar.style.width = `${d.progress}%`;
        bar.textContent = '';
        bar.classList.toggle('progress-bar-striped', d.status === 'active');
        bar.classList.toggle('progress-bar-animated', d.status === 'active');

        const badge = q('.dl-status');
        badge.className = `badge text-bg-${color} dl-status`;
        badge.textContent = `${label}${d.status === 'done' ? '' : ` · ${d.progress}%`}`;

        q('.dl-size').textContent = d.total_bytes > 0
            ? `${fmtBytes(d.completed_bytes)} / ${fmtBytes(d.total_bytes)}`
            : (d.completed_bytes > 0 ? fmtBytes(d.completed_bytes) : '');

        q('.dl-speed').innerHTML = d.status === 'active'
            ? `<i class="bi bi-speedometer2"></i> ${fmtBytes(d.download_speed)}/s`
              + ` · <i class="bi bi-diagram-3"></i> ${d.connections}/${d.max_connections}`
              + (d.eta != null ? ` · <i class="bi bi-clock"></i> ${fmtEta(d.eta)}` : '')
            : '';

        const err = q('.dl-error');
        err.textContent = d.error_message || '';
        err.classList.toggle('d-none', !d.error_message);

        // Los botones solo se reconstruyen si cambia el estado (para no perder clics)
        if (el.dataset.status !== d.status) {
            el.dataset.status = d.status;
            q('.dl-actions').innerHTML = (ACTIONS[d.status] || []).map((a) => BUTTONS[a]).join('');
            const open = q('[data-op="open"]');
            if (open) open.href = url('files/index');
        }
    }

    function render(downloads) {
        const seen = new Set();
        let prev = null;
        for (const d of downloads) {
            seen.add(String(d.id));
            let el = cards.get(String(d.id));
            if (!el) {
                el = createCard(d);
                cards.set(String(d.id), el);
            }
            updateCard(el, d);
            // Mantener el orden que manda el servidor
            const expectedPos = prev ? prev.nextSibling : list.firstChild;
            if (el !== expectedPos) list.insertBefore(el, expectedPos);
            prev = el;
        }
        for (const [id, el] of cards) {
            if (!seen.has(id)) { el.remove(); cards.delete(id); }
        }

        let empty = document.getElementById('empty-state');
        if (downloads.length === 0) {
            if (!empty) {
                empty = document.createElement('div');
                empty.id = 'empty-state';
                empty.className = 'text-center text-body-secondary py-5';
                list.appendChild(empty);
            }
            empty.innerHTML = '<i class="bi bi-cloud-arrow-down display-6 d-block mb-2"></i>No hay descargas. Pega un enlace para empezar.';
        } else if (empty) {
            empty.remove();
        }
    }

    function updateDisk(disk) {
        const bar = document.getElementById('disk-bar');
        bar.style.width = `${disk.percent}%`;
        bar.className = `progress-bar ${disk.percent >= 90 ? 'bg-danger' : disk.percent >= 75 ? 'bg-warning' : 'bg-success'}`;
        document.getElementById('disk-text').textContent = `${fmtBytes(disk.free)} libres de ${fmtBytes(disk.total)}`;
    }

    let timer = null;
    async function refresh() {
        clearTimeout(timer);
        try {
            const data = await api('downloads/list');
            render(data.downloads);
            updateGlobal(data.stat);
            updateDisk(data.disk);
            warning.classList.toggle('d-none', !data.warning);
            warning.querySelector('span').textContent = data.warning || '';
        } catch (e) {
            warning.classList.remove('d-none');
            warning.querySelector('span').textContent = `No se pudo actualizar: ${e.message}`;
        }
        timer = setTimeout(refresh, document.hidden ? 5000 : 1000);
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });

    // Acciones de cada descarga
    list.addEventListener('click', async (e) => {
        const btn = e.target.closest('button[data-op]');
        if (!btn) return;
        const id = btn.closest('.dl-card').dataset.id;
        const op = btn.dataset.op;
        if (op === 'cancel' && !confirm('¿Cancelar la descarga y borrar lo descargado?')) return;

        btn.disabled = true;
        try {
            const r = await api('downloads/action', { method: 'POST', body: { id, op } });
            if (!r.ok) toast(r.error);
        } catch (err) {
            toast(err.message);
        } finally {
            btn.disabled = false;
            refresh();
        }
    });

    // Agregar descargas
    const form = document.getElementById('add-form');
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
            const r = await api('downloads/add', {
                method: 'POST',
                body: {
                    urls: form.urls.value,
                    connections: form.connections.value,
                    file_name: form.file_name.value,
                },
            });
            if (r.error) toast(r.error);
            (r.results || []).filter((x) => !x.ok).forEach((x) => toast(`${x.url}: ${x.error}`));
            if (r.added) {
                toast(`${r.added} descarga(s) agregada(s)`, 'success');
                form.urls.value = '';
                form.file_name.value = '';
            }
        } catch (err) {
            toast(err.message);
        } finally {
            submit.disabled = false;
            refresh();
        }
    });

    document.getElementById('clear-finished').addEventListener('click', async () => {
        try {
            const r = await api('downloads/clear', { method: 'POST' });
            if (!r.ok) toast(r.error);
        } catch (err) {
            toast(err.message);
        }
        refresh();
    });

    refresh();
})();
