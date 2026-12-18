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

    const fmtLimit = (kb) => (kb >= 1024 ? `${(kb / 1024).toFixed(kb % 1024 ? 1 : 0)} MB/s` : `${kb} KB/s`);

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
        const t = new bootstrap.Toast(el, { delay: 6000 });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        t.show();
    }

    /** body: objeto (se envía como JSON) o FormData (multipart). */
    async function api(route, { method = 'GET', body } = {}) {
        const isForm = body instanceof FormData;
        const res = await fetch(url(route), {
            method,
            headers: {
                'Accept': 'application/json',
                'X-CSRF-Token': csrf,
                ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
            credentials: 'same-origin',
        });
        if (res.status === 401) {
            location.href = url('auth/login');
            throw new Error('Sesión expirada');
        }
        try { return await res.json(); } catch { throw new Error(`Error del servidor (${res.status})`); }
    }

    // ── Tema ─────────────────────────────────────────────────
    document.getElementById('theme-toggle')?.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', next);
        localStorage.setItem('theme', next);
    });

    // ── Notificaciones del navegador (requieren HTTPS o localhost) ──
    const canNotify = 'Notification' in window && window.isSecureContext;
    const notifyBtn = document.getElementById('notify-toggle');
    function refreshNotifyBtn() {
        if (!notifyBtn || !canNotify) return;
        notifyBtn.classList.remove('d-none');
        const on = Notification.permission === 'granted';
        notifyBtn.innerHTML = `<i class="bi ${on ? 'bi-bell-fill text-success' : 'bi-bell'}"></i>`;
        notifyBtn.title = on ? 'Notificaciones activadas' : 'Activar notificaciones del navegador';
    }
    notifyBtn?.addEventListener('click', async () => {
        if (Notification.permission === 'denied') {
            toast('Las notificaciones están bloqueadas en la configuración del navegador', 'warning');
        } else if (Notification.permission !== 'granted') {
            await Notification.requestPermission();
        } else {
            toast('Las notificaciones ya están activadas', 'success');
        }
        refreshNotifyBtn();
    });
    refreshNotifyBtn();

    function notify(title, body, type) {
        toast(`${title}: ${body}`, type);
        if (canNotify && Notification.permission === 'granted' && document.hidden) {
            try { new Notification(title, { body, tag: `sopa-${body}` }); } catch { /* móvil sin SW */ }
        }
    }

    // ── Página de archivos ───────────────────────────────────
    if (window.SOPA_PAGE === 'files') {
        document.getElementById('file-filter')?.addEventListener('input', (e) => {
            const q = e.target.value.trim().toLowerCase();
            document.querySelectorAll('#file-table tbody tr[data-name]').forEach((tr) => {
                tr.hidden = q !== '' && !tr.dataset.name.includes(q);
            });
        });

        document.querySelectorAll('[data-hash]').forEach((btn) => btn.addEventListener('click', async () => {
            const path = btn.dataset.hash;
            const out = [...document.querySelectorAll('[data-hash-for]')].find((el) => el.dataset.hashFor === path);
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            try {
                const r = await api('files/hash', { method: 'POST', body: { path } });
                if (!r.ok) throw new Error(r.error);
                out.textContent = `SHA-256: ${r.sha256}`;
                out.classList.remove('d-none');
                navigator.clipboard?.writeText(r.sha256).then(() => toast('SHA-256 copiado al portapapeles', 'success'), () => {});
            } catch (e) {
                toast(e.message);
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-fingerprint"></i>';
            }
        }));
    }

    // ── Ajustes: Telegram ────────────────────────────────────
    if (window.SOPA_PAGE === 'settings') {
        const tgToken = document.getElementById('tg_token');
        const tgChat = document.getElementById('tg_chat_id');
        const chatsBox = document.getElementById('tg-chats');

        const busy = async (btn, fn) => {
            const html = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> ${esc(btn.textContent.trim())}`;
            try { await fn(); } catch (e) { toast(e.message); } finally { btn.disabled = false; btn.innerHTML = html; }
        };

        document.getElementById('tg-detect')?.addEventListener('click', (e) => busy(e.currentTarget, async () => {
            const r = await api('settings/tgdetect', { method: 'POST', body: { token: tgToken.value } });
            if (!r.ok) throw new Error(r.error);
            chatsBox.innerHTML = '';
            if (!r.chats.length) {
                chatsBox.innerHTML = `<span class="small text-body-secondary">Todavía no hay chats: abre ${esc(r.bot)} en Telegram,
                    presiona <b>Iniciar</b> (o escribe en el grupo donde lo agregaste) y vuelve a detectar.</span>`;
                return;
            }
            const current = () => tgChat.value.split(/[\s,;]+/).filter(Boolean);
            for (const c of r.chats) {
                const b = document.createElement('button');
                b.type = 'button';
                b.title = `ID ${c.id}`;
                b.className = `btn btn-sm ${current().includes(c.id) ? 'btn-primary' : 'btn-outline-primary'}`;
                b.innerHTML = `<i class="bi ${c.type === 'private' ? 'bi-person' : 'bi-people'}"></i> ${esc(c.title)}`;
                b.addEventListener('click', () => {
                    const list = current();
                    const i = list.indexOf(c.id);
                    i === -1 ? list.push(c.id) : list.splice(i, 1);
                    tgChat.value = list.join(',');
                    b.classList.toggle('btn-primary', i === -1);
                    b.classList.toggle('btn-outline-primary', i !== -1);
                });
                chatsBox.appendChild(b);
            }
            toast(`Bot ${r.bot}: elige a qué chat(s) avisar y guarda`, 'success');
        }));

        document.getElementById('tg-test')?.addEventListener('click', (e) => busy(e.currentTarget, async () => {
            const r = await api('settings/tgtest', { method: 'POST', body: { token: tgToken.value, chats: tgChat.value } });
            if (!r.ok) throw new Error(r.error);
            toast(`Mensaje de prueba enviado por ${r.bot}. Recuerda guardar.`, 'success');
        }));
    }

    // ── Velocidad global en la barra ─────────────────────────
    const speedBadge = document.getElementById('global-speed');
    function updateGlobal(stat) {
        if (!speedBadge) return;
        speedBadge.className = `badge ${stat.alive ? (stat.speed > 0 ? 'text-bg-success' : 'text-bg-secondary') : 'text-bg-danger'}`;
        speedBadge.querySelector('span').textContent = stat.alive ? `${fmtBytes(stat.speed)}/s` : 'aria2 apagado';
    }

    if (window.SOPA_PAGE !== 'downloads') return;

    // ── Página de descargas ──────────────────────────────────
    const list = document.getElementById('download-list');
    const warning = document.getElementById('aria2-warning');
    const baseTitle = document.title;
    const STATUS = {
        queued:    ['En cola', 'secondary'],
        active:    ['Descargando', 'primary'],
        paused:    ['Pausada', 'warning'],
        done:      ['Completada', 'done'],
        error:     ['Error', 'danger'],
        cancelled: ['Cancelada', 'danger'],
    };
    const ACTIONS = {
        queued:    ['limit', 'pause', 'cancel'],
        active:    ['limit', 'pause', 'cancel'],
        paused:    ['limit', 'resume', 'cancel'],
        done:      ['open', 'remove'],
        error:     ['retry', 'remove'],
        cancelled: ['retry', 'remove'],
    };
    const BUTTONS = {
        limit:  '<button class="btn btn-sm btn-outline-secondary" data-op="limit" title="Límite de velocidad"><i class="bi bi-speedometer"></i></button>',
        pause:  '<button class="btn btn-sm btn-outline-warning" data-op="pause" title="Pausar"><i class="bi bi-pause-fill"></i></button>',
        resume: '<button class="btn btn-sm btn-outline-success" data-op="resume" title="Reanudar"><i class="bi bi-play-fill"></i></button>',
        cancel: '<button class="btn btn-sm btn-outline-danger" data-op="cancel" title="Cancelar y borrar lo descargado"><i class="bi bi-x-lg"></i></button>',
        retry:  '<button class="btn btn-sm btn-outline-primary" data-op="retry" title="Reintentar"><i class="bi bi-arrow-clockwise"></i></button>',
        remove: '<button class="btn btn-sm btn-outline-secondary" data-op="remove" title="Quitar de la lista"><i class="bi bi-trash3"></i></button>',
        open:   '<a class="btn btn-sm btn-outline-success" data-op="open" title="Ver en archivos"><i class="bi bi-folder2-open"></i></a>',
    };
    const cards = new Map();      // id -> elemento
    const lastStatus = new Map(); // id -> estado anterior (para notificar cambios)
    const byId = new Map();       // id -> datos actuales

    function createCard(d) {
        const el = document.createElement('div');
        el.className = 'card shadow-sm dl-card';
        el.dataset.id = d.id;
        el.innerHTML = `
            <div class="card-body py-3">
                <div class="d-flex justify-content-between gap-3 align-items-start">
                    <div class="flex-grow-1" style="min-width:0">
                        <div class="fw-semibold dl-name"><i class="bi dl-kind me-1"></i><span></span></div>
                        <div class="dl-url text-body-secondary"></div>
                    </div>
                    <div class="d-flex gap-1 flex-shrink-0 dl-actions"></div>
                </div>
                <div class="progress mt-2" role="progressbar"><div class="progress-bar"></div></div>
                <div class="d-flex flex-wrap justify-content-between gap-2 mt-1 dl-meta">
                    <span>
                        <span class="badge dl-status"></span>
                        <span class="dl-tags"></span>
                        <span class="dl-size text-body-secondary"></span>
                    </span>
                    <span class="dl-speed text-body-secondary"></span>
                </div>
                <div class="small text-danger mt-1 dl-error d-none"></div>
            </div>`;
        return el;
    }

    function updateCard(el, d) {
        const seeding = d.kind === 'torrent' && d.status === 'active' && d.progress >= 100;
        const [label, color] = seeding ? ['Compartiendo', 'info'] : (STATUS[d.status] || [d.status, 'secondary']);
        const q = (s) => el.querySelector(s);

        q('.dl-kind').className = `bi dl-kind me-1 ${d.kind === 'torrent' ? 'bi-magnet text-info' : 'bi-file-earmark-arrow-down text-body-secondary'}`;
        q('.dl-name span').textContent = d.file_name;
        q('.dl-url').textContent = d.url;
        q('.dl-url').title = d.url;

        const bar = q('.progress-bar');
        bar.style.width = `${d.progress}%`;
        bar.classList.toggle('progress-bar-striped', d.status === 'active');
        bar.classList.toggle('progress-bar-animated', d.status === 'active');

        const badge = q('.dl-status');
        badge.className = `badge text-bg-${color} dl-status`;
        badge.textContent = `${label}${d.status === 'done' || seeding ? '' : ` · ${d.progress}%`}`;

        const tags = [];
        if (d.subdir) tags.push(`<span class="badge bg-body-secondary text-body border" title="Carpeta"><i class="bi bi-folder"></i> ${esc(d.subdir)}</span>`);
        if (d.speed_limit > 0) tags.push(`<span class="badge bg-body-secondary text-body border" title="Límite"><i class="bi bi-speedometer"></i> ${fmtLimit(d.speed_limit)}</span>`);
        if (d.has_checksum) tags.push('<span class="badge bg-body-secondary text-body border" title="Se verificará el SHA-256"><i class="bi bi-shield-check"></i> SHA-256</span>');
        q('.dl-tags').innerHTML = tags.join(' ');

        q('.dl-size').textContent = d.total_bytes > 0
            ? `${fmtBytes(d.completed_bytes)} / ${fmtBytes(d.total_bytes)}`
            : (d.completed_bytes > 0 ? fmtBytes(d.completed_bytes) : '');

        q('.dl-speed').innerHTML = d.status === 'active' && !seeding
            ? `<i class="bi bi-speedometer2"></i> ${fmtBytes(d.download_speed)}/s`
              + ` · <i class="bi bi-diagram-3"></i> ${d.connections}${d.kind === 'torrent' ? ' peers' : `/${d.max_connections}`}`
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
            if (open) open.href = url('files/index', d.subdir ? { path: d.subdir } : {});
        }
    }

    function notifyChanges(downloads, firstLoad) {
        for (const d of downloads) {
            const prev = lastStatus.get(d.id);
            lastStatus.set(d.id, d.status);
            if (firstLoad || prev === undefined || prev === d.status) continue;
            if (d.status === 'done') notify('Descarga completada', d.file_name, 'success');
            if (d.status === 'error') notify('Descarga con error', d.file_name, 'danger');
        }
    }

    function updateTitle(downloads) {
        const active = downloads.filter((d) => d.status === 'active' && d.total_bytes > 0);
        if (!active.length) { document.title = baseTitle; return; }
        const done = active.reduce((a, d) => a + d.completed_bytes, 0);
        const total = active.reduce((a, d) => a + d.total_bytes, 0);
        document.title = `(${Math.floor(done * 100 / total)}%) ${baseTitle}`;
    }

    function render(downloads) {
        const seen = new Set();
        let prev = null;
        byId.clear();
        for (const d of downloads) {
            const key = String(d.id);
            seen.add(key);
            byId.set(key, d);
            let el = cards.get(key);
            if (!el) {
                el = createCard(d);
                cards.set(key, el);
            }
            updateCard(el, d);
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
            empty.innerHTML = `<img class="empty-symbol" src="${window.SOPA.base}/assets/brand/sopa-symbol-color.svg" alt="">No hay descargas. Presiona <b>Agregar</b> o pega un enlace aquí (Ctrl+V).`;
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

    // ── Gráfica de tráfico de red ────────────────────────────
    /** bits/s → "12.3 Mbps" (unidades decimales, como las de los proveedores de internet). */
    const UNITS = [['Gbps', 1e9], ['Mbps', 1e6], ['Kbps', 1e3]];
    const fmtBps = (v) => {
        for (const [name, div] of UNITS) {
            if (v >= div) { const x = v / div; return `${x.toFixed(x < 10 ? 2 : x < 100 ? 1 : 0)} ${name}`; }
        }
        return `${Math.round(v)} bps`;
    };

    function createNetChart() {
        const WINDOW = 120; // segundos visibles
        const STORE = 'sopa-net';
        const box = document.getElementById('net-chart');
        const svg = document.getElementById('net-svg');
        const tip = document.getElementById('net-tip');
        const select = document.getElementById('net-iface');
        const $ = (id) => document.getElementById(id);

        let iface = localStorage.getItem('sopa-iface') || '';
        let prev = null;    // última lectura de contadores {t, rx, tx}
        let samples = [];   // [{t, rx, tx}] en bits/s
        let hoverX = null;

        // Conservar la historia al cambiar de página y volver
        try {
            const saved = JSON.parse(sessionStorage.getItem(STORE) || 'null');
            if (saved && saved.iface === iface) ({ samples = [], prev = null } = saved);
        } catch { /* sin historia */ }

        select.addEventListener('change', () => {
            iface = select.value;
            localStorage.setItem('sopa-iface', iface);
            samples = [];
            prev = null;
            draw();
        });

        const niceStep = (raw) => {
            const p = 10 ** Math.floor(Math.log10(raw));
            return [1, 2, 2.5, 5, 10].map((m) => m * p).find((s) => s >= raw);
        };

        function update(net) {
            const names = Object.keys(net?.ifaces || {});
            if (!names.length) { samples = []; draw(); return; }
            if (!net.ifaces[iface]) {
                iface = net.ifaces[net.default] ? net.default : names[0];
                samples = [];
                prev = null;
            }
            const key = names.join(',');
            if (select.dataset.key !== key) {
                select.innerHTML = names.map((n) =>
                    `<option value="${esc(n)}">${esc(n)}${n === net.default ? ' · internet' : ''}</option>`).join('');
                select.dataset.key = key;
            }
            select.value = iface;

            const cur = { t: net.t, ...net.ifaces[iface] };
            if (prev && cur.t > prev.t) {
                const dt = cur.t - prev.t;
                const drx = cur.rx - prev.rx;
                const dtx = cur.tx - prev.tx;
                // Contador reiniciado (interfaz reconectada) o lectura muy vieja: no se grafica ese tramo
                if (drx >= 0 && dtx >= 0 && dt < 60) samples.push({ t: cur.t, rx: (drx * 8) / dt, tx: (dtx * 8) / dt });
            }
            prev = cur;
            samples = samples.filter((s) => s.t >= cur.t - WINDOW);
            try { sessionStorage.setItem(STORE, JSON.stringify({ iface, samples, prev })); } catch { /* lleno */ }
            draw();
        }

        function draw() {
            const W = box.clientWidth, H = box.clientHeight;
            if (!W) return;
            const m = { l: 68, r: 10, t: 8, b: 22 };
            const pw = W - m.l - m.r, ph = H - m.t - m.b;
            svg.setAttribute('viewBox', `0 0 ${W} ${H}`);

            const last = samples[samples.length - 1];
            const now = last ? last.t : (prev?.t || 0);
            const peakRx = samples.reduce((a, s) => Math.max(a, s.rx), 0);
            const peakTx = samples.reduce((a, s) => Math.max(a, s.tx), 0);
            const step = niceStep(Math.max(peakRx, peakTx, 8e3) / 4);
            const max = step * 4;
            const [uName, uDiv] = UNITS.find(([, d]) => max >= d) || ['bps', 1];
            const x = (t) => m.l + pw * (1 - (now - t) / WINDOW);
            const y = (v) => m.t + ph * (1 - v / max);

            let out = '';
            for (let i = 0; i <= 4; i++) {
                const yy = Math.round(y(step * i)) + 0.5;
                out += `<line class="grid" x1="${m.l}" x2="${W - m.r}" y1="${yy}" y2="${yy}"/>`
                    + `<text class="axis-label" x="${m.l - 8}" y="${yy + 4}" text-anchor="end">${+(step * i / uDiv).toFixed(2)} ${uName}</text>`;
            }
            // En pantallas angostas solo se dejan los extremos y la mitad para que no se encimen
            const ticks = pw < 420 ? [[120, 'hace 2 min'], [60, '60 s'], [0, 'ahora']]
                : [[120, 'hace 2 min'], [90, '90 s'], [60, '60 s'], [30, '30 s'], [0, 'ahora']];
            for (const [sec, label] of ticks) {
                const anchor = sec === 120 ? 'start' : sec === 0 ? 'end' : 'middle';
                out += `<text class="axis-label" x="${m.l + pw * (1 - sec / WINDOW)}" y="${H - 5}" text-anchor="${anchor}">${label}</text>`;
            }

            if (samples.length >= 2) {
                const pts = (k) => samples.map((s) => `${x(s.t).toFixed(1)},${y(s[k]).toFixed(1)}`).join(' L');
                const base = y(0).toFixed(1);
                out += `<path class="area-rx" d="M${x(samples[0].t).toFixed(1)},${base} L${pts('rx')} L${x(now).toFixed(1)},${base} Z"/>`
                    + `<path class="line line-tx" d="M${pts('tx')}"/>`
                    + `<path class="line line-rx" d="M${pts('rx')}"/>`;
            } else {
                out += `<text class="empty" x="${m.l + pw / 2}" y="${m.t + ph / 2}" text-anchor="middle">Midiendo…</text>`;
            }

            // Cruz + tooltip al pasar el mouse
            tip.classList.add('d-none');
            if (hoverX !== null && samples.length) {
                const s = samples.reduce((a, b) => (Math.abs(x(b.t) - hoverX) < Math.abs(x(a.t) - hoverX) ? b : a));
                const sx = x(s.t);
                out += `<line class="cross" x1="${sx}" x2="${sx}" y1="${m.t}" y2="${m.t + ph}"/>`
                    + `<circle class="dot dot-tx" cx="${sx}" cy="${y(s.tx)}" r="4"/>`
                    + `<circle class="dot dot-rx" cx="${sx}" cy="${y(s.rx)}" r="4"/>`;
                const ago = Math.round(now - s.t);
                tip.innerHTML = `<div class="text-body-secondary">${ago ? `hace ${ago} s` : 'ahora'}</div>
                    <div><i class="net-swatch net-swatch-rx"></i> Bajada <b>${fmtBps(s.rx)}</b></div>
                    <div><i class="net-swatch net-swatch-tx"></i> Subida <b>${fmtBps(s.tx)}</b></div>`;
                tip.classList.remove('d-none');
                const tw = tip.offsetWidth;
                tip.style.left = `${sx + 12 + tw > W ? sx - 12 - tw : sx + 12}px`;
            }
            svg.innerHTML = out;

            $('net-rx-now').textContent = last ? fmtBps(last.rx) : '—';
            $('net-tx-now').textContent = last ? fmtBps(last.tx) : '—';
            $('net-peak').innerHTML = last
                ? `<i class="bi bi-arrow-down"></i>${fmtBps(peakRx)} · <i class="bi bi-arrow-up"></i>${fmtBps(peakTx)}`
                : '—';
        }

        svg.addEventListener('pointermove', (e) => { hoverX = e.clientX - svg.getBoundingClientRect().left; draw(); });
        svg.addEventListener('pointerleave', () => { hoverX = null; draw(); });
        new ResizeObserver(() => draw()).observe(box);
        draw();
        return { update };
    }
    const netChart = createNetChart();

    let timer = null;
    let firstLoad = true;
    async function refresh() {
        clearTimeout(timer);
        try {
            const data = await api('downloads/list');
            render(data.downloads);
            notifyChanges(data.downloads, firstLoad);
            firstLoad = false;
            updateTitle(data.downloads);
            updateGlobal(data.stat);
            updateDisk(data.disk);
            netChart.update(data.net);
            warning.classList.toggle('d-none', !data.warning);
            warning.querySelector('span').textContent = data.warning || '';
        } catch (e) {
            warning.classList.remove('d-none');
            warning.querySelector('span').textContent = `No se pudo actualizar: ${e.message}`;
        }
        timer = setTimeout(refresh, document.hidden ? 5000 : 1000);
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });

    // Modal de límite por descarga
    const limitModalEl = document.getElementById('limit-modal');
    const limitModal = new bootstrap.Modal(limitModalEl);
    const limitForm = document.getElementById('limit-form');
    limitModalEl.querySelectorAll('[data-limit]').forEach((b) => b.addEventListener('click', () => {
        limitForm.querySelector('#limit-value').value = b.dataset.limit;
    }));
    limitForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const r = await doAction(limitForm.dataset.id, 'limit', Number(limitForm.querySelector('#limit-value').value) || 0);
        if (r) limitModal.hide();
    });

    async function doAction(id, op, value) {
        try {
            const r = await api('downloads/action', { method: 'POST', body: { id, op, value } });
            if (!r.ok) { toast(r.error); return false; }
            return true;
        } catch (err) {
            toast(err.message);
            return false;
        } finally {
            refresh();
        }
    }

    list.addEventListener('click', async (e) => {
        const btn = e.target.closest('button[data-op]');
        if (!btn) return;
        const id = btn.closest('.dl-card').dataset.id;
        const op = btn.dataset.op;

        if (op === 'limit') {
            const d = byId.get(id);
            limitForm.dataset.id = id;
            limitForm.querySelector('#limit-name').textContent = d?.file_name || '';
            limitForm.querySelector('#limit-value').value = d?.speed_limit || 0;
            limitModal.show();
            return;
        }
        if (op === 'cancel' && !confirm('¿Cancelar la descarga y borrar lo descargado?')) return;

        btn.disabled = true;
        await doAction(id, op);
        btn.disabled = false;
    });

    function reportResults(r) {
        if (r.error) toast(r.error);
        (r.results || []).filter((x) => !x.ok).forEach((x) => toast(`${x.url}: ${x.error}`));
        if (r.added) toast(`${r.added} descarga(s) agregada(s)`, 'success');
    }

    // ── Modal: agregar por enlaces ───────────────────────────
    const addModalEl = document.getElementById('add-modal');
    const addModal = bootstrap.Modal.getOrCreateInstance(addModalEl);
    const form = document.getElementById('add-form');
    const rowsBox = document.getElementById('url-rows');
    const URL_RE = /^((https?|ftp):\/\/\S+|magnet:\?\S+)$/i;
    const splitUrls = (text) => String(text || '').split(/\s+/).map((s) => s.trim()).filter(Boolean);
    const showTab = (target) => bootstrap.Tab.getOrCreateInstance(addModalEl.querySelector(`[data-bs-target="${target}"]`)).show();

    function rowIcon(v) {
        if (!v) return 'bi-link-45deg text-body-secondary';
        if (!URL_RE.test(v)) return 'bi-exclamation-circle text-danger';
        return /^magnet:/i.test(v) ? 'bi-magnet text-info' : 'bi-link-45deg text-success';
    }

    function syncRow(row) {
        const v = row.querySelector('input').value.trim();
        row.querySelector('.input-group-text i').className = `bi ${rowIcon(v)}`;
        row.querySelector('input').classList.toggle('is-invalid', v !== '' && !URL_RE.test(v));
    }

    function setRowError(row, msg) {
        const fb = row.querySelector('.invalid-feedback');
        fb.textContent = msg || '';
        fb.classList.toggle('d-none', !msg);
        if (msg) row.querySelector('input').classList.add('is-invalid');
    }

    const rows = () => [...rowsBox.querySelectorAll('.url-row')];
    const rowValues = () => rows().map((r) => r.querySelector('input').value.trim()).filter(Boolean);

    function updateCount() {
        const n = rowValues().length;
        document.getElementById('url-count').textContent = n > 1 ? `(${n})` : '';
        form.querySelectorAll('.single-only').forEach((el) => { el.disabled = n > 1; });
        document.getElementById('single-hint').classList.toggle('text-warning', n > 1);
    }

    function addRow(value = '', focus = true, after = null) {
        const row = document.createElement('div');
        row.className = 'url-row';
        row.innerHTML = `
            <div class="input-group">
                <span class="input-group-text"><i class="bi"></i></span>
                <input class="form-control font-monospace small" type="text" inputmode="url" spellcheck="false"
                       autocapitalize="off" placeholder="https://… · ftp://… · magnet:?xt=…" aria-label="Enlace de descarga">
                <button class="btn btn-outline-secondary" type="button" data-remove title="Quitar"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="invalid-feedback small d-none"></div>`;
        row.querySelector('input').value = value;
        after ? after.after(row) : rowsBox.appendChild(row);
        syncRow(row);
        updateCount();
        if (focus) row.querySelector('input').focus();
        return row;
    }

    /** Llena primero las filas vacías y agrega las que falten. */
    function fillRows(urls) {
        let empty = rows().filter((r) => !r.querySelector('input').value.trim());
        for (const u of urls) {
            const row = empty.shift();
            if (row) { row.querySelector('input').value = u; syncRow(row); } else addRow(u, false);
        }
        updateCount();
    }

    rowsBox.addEventListener('input', (e) => {
        const row = e.target.closest('.url-row');
        if (!row) return;
        setRowError(row, '');
        syncRow(row);
        updateCount();
    });

    // Pegar varios enlaces en una fila → una fila por enlace
    rowsBox.addEventListener('paste', (e) => {
        const input = e.target.closest('input');
        const parts = splitUrls(e.clipboardData?.getData('text'));
        if (!input || parts.length < 2) return;
        e.preventDefault();
        const row = input.closest('.url-row');
        input.value = parts[0];
        syncRow(row);
        let last = row;
        for (const p of parts.slice(1)) last = addRow(p, false, last);
        updateCount();
        toast(`${parts.length} enlaces pegados`, 'success');
    });

    rowsBox.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || !e.target.matches('input')) return;
        e.preventDefault();
        if (e.ctrlKey || e.metaKey) { form.requestSubmit(); return; }
        const row = e.target.closest('.url-row');
        const next = row.nextElementSibling;
        if (next) next.querySelector('input').focus();
        else if (e.target.value.trim()) addRow('', true, row);
    });
    form.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !e.target.closest('#url-rows')) { e.preventDefault(); form.requestSubmit(); }
    });

    rowsBox.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-remove]');
        if (!btn) return;
        const row = btn.closest('.url-row');
        if (rows().length > 1) {
            row.remove();
        } else {
            row.querySelector('input').value = '';
            setRowError(row, '');
            syncRow(row);
        }
        updateCount();
    });

    document.getElementById('add-row').addEventListener('click', () => addRow());
    addRow('', false);

    addModalEl.addEventListener('shown.bs.modal', () => {
        if (!form.classList.contains('active')) return;
        const inputs = [...rowsBox.querySelectorAll('input')];
        (inputs.find((i) => !i.value) || inputs[0]).focus();
    });

    // Ctrl+V en cualquier parte de la página con un enlace → abre el modal ya lleno
    document.addEventListener('paste', (e) => {
        if (e.target.closest?.('input, textarea, select, [contenteditable]') || document.querySelector('.modal.show')) return;
        const urls = splitUrls(e.clipboardData?.getData('text')).filter((u) => URL_RE.test(u));
        if (!urls.length) return;
        e.preventDefault();
        showTab('#add-form');
        fillRows(urls);
        addModal.show();
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const urls = rowValues();
        if (!urls.length) {
            toast('Escribe al menos un enlace', 'warning');
            rowsBox.querySelector('input').focus();
            return;
        }
        const bad = rows().filter((r) => { const v = r.querySelector('input').value.trim(); return v && !URL_RE.test(v); });
        if (bad.length) {
            bad.forEach((r) => setRowError(r, 'No parece un enlace http(s), ftp o magnet'));
            bad[0].querySelector('input').focus();
            return;
        }

        const submit = document.getElementById('add-submit');
        submit.disabled = true;
        try {
            const single = urls.length === 1;
            const r = await api('downloads/add', {
                method: 'POST',
                body: {
                    urls: urls.join('\n'),
                    connections: form.connections.value,
                    subdir: form.subdir.value,
                    speed_limit: form.speed_limit.value,
                    file_name: single ? form.file_name.value : '',
                    checksum: single ? form.checksum.value : '',
                },
            });
            if (r.error) toast(r.error);

            // Las que entraron se quitan; las que fallaron se quedan con su error
            const results = new Map((r.results || []).map((x) => [x.url, x]));
            for (const row of rows()) {
                const res = results.get(row.querySelector('input').value.trim());
                if (res?.ok) row.remove();
                else if (res) setRowError(row, res.error);
            }
            if (!rows().length) addRow('', false);
            updateCount();

            if (r.added) {
                toast(`${r.added} descarga(s) agregada(s)`, 'success');
                form.file_name.value = '';
                form.checksum.value = '';
                if (!rowValues().length) addModal.hide();
            }
        } catch (err) {
            toast(err.message);
        } finally {
            submit.disabled = false;
            refresh();
        }
    });

    // ── Modal: subir .torrent (clic o arrastrar) ────────────
    const tform = document.getElementById('torrent-form');
    const tinput = document.getElementById('torrents');
    const tlabel = document.getElementById('torrent-label');
    const tdefault = tlabel.textContent;
    const drop = tform.querySelector('.torrent-drop');
    const showFiles = () => {
        tlabel.textContent = tinput.files.length ? [...tinput.files].map((f) => f.name).join(', ') : tdefault;
    };
    const setTorrents = (fileList) => {
        const files = [...fileList].filter((f) => /\.torrent$/i.test(f.name));
        if (!files.length) { toast('Solo se aceptan archivos .torrent', 'warning'); return false; }
        const dt = new DataTransfer();
        files.forEach((f) => dt.items.add(f));
        tinput.files = dt.files;
        showFiles();
        return true;
    };
    tinput.addEventListener('change', showFiles);
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('dragover'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.remove('dragover'); }));
    drop.addEventListener('drop', (e) => setTorrents(e.dataTransfer.files));

    // Soltar un .torrent en cualquier parte de la página abre el modal
    document.addEventListener('dragover', (e) => { if (e.dataTransfer?.types.includes('Files')) e.preventDefault(); });
    document.addEventListener('drop', (e) => {
        if (!e.dataTransfer?.files.length || e.target.closest('.torrent-drop')) return;
        e.preventDefault();
        if (setTorrents(e.dataTransfer.files)) { showTab('#torrent-form'); addModal.show(); }
    });

    tform.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!tinput.files.length) { toast('Elige al menos un archivo .torrent', 'warning'); return; }
        const submit = tform.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
            const r = await api('downloads/torrent', { method: 'POST', body: new FormData(tform) });
            reportResults(r);
            if (r.added) {
                tform.reset();
                showFiles();
                if (!(r.results || []).some((x) => !x.ok)) addModal.hide();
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
