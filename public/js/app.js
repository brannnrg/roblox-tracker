(function () {
    'use strict';

    // ==================== 1. AUTH TAB SWITCHER (GUEST PAGE) ====================
    var authTabs = document.querySelectorAll('[data-auth-tab]');
    authTabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = btn.getAttribute('data-auth-tab');
            authTabs.forEach(function (b) { b.classList.toggle('active', b === btn); });
            var loginForm = document.getElementById('formLogin');
            var regForm = document.getElementById('formRegister');
            if (loginForm) loginForm.classList.toggle('active', target === 'login');
            if (regForm) regForm.classList.toggle('active', target === 'register');
        });
    });

    if (!window.GROWBLOX_CONFIG) return;

    var CSRF = window.GROWBLOX_CONFIG.csrfToken;
    var PRESETS = window.GROWBLOX_CONFIG.presets || {};
    var worlds = [];
    var clockOffsetSec = 0;
    var activeFilter = 'all';
    var searchTerm = '';
    var sortBy = 'soonest';
    var notifiedIds = {};
    var notifEnabled = localStorage.getItem('growblox_notif') === '1';

    var gridEl = document.getElementById('worldsGrid');
    var modalEl = document.getElementById('worldModal');
    var formEl = document.getElementById('worldForm');
    var toastStack = document.getElementById('toastStack');

    function nowServerSec() {
        return Math.floor(Date.now() / 1000) + clockOffsetSec;
    }

    function showToast(msg, isErr) {
        if (!toastStack) return;
        var el = document.createElement('div');
        el.className = 'toast' + (isErr ? ' is-err' : '');
        el.textContent = msg;
        toastStack.appendChild(el);
        setTimeout(function () { el.remove(); }, 3400);
    }

    function escHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmtDurationShort(totalSec) {
        if (totalSec <= 0) return 'READY PANEN!';
        var d = Math.floor(totalSec / 86400);
        var h = Math.floor((totalSec % 86400) / 3600);
        var m = Math.floor((totalSec % 3600) / 60);
        var s = totalSec % 60;
        var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
        if (d > 0) return d + 'h ' + pad(h) + 'j ' + pad(m) + 'm ' + pad(s) + 'd';
        return pad(h) + ':' + pad(m) + ':' + pad(s);
    }

    function fmtDateTime(ts) {
        if (!ts) return '—';
        var dt = new Date(ts * 1000);
        return dt.toLocaleString('id-ID', {
            day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false
        }).replace('.', ':') + ' WIB';
    }

    function getLiveStatus(w, nowSec) {
        if (w.status === 'empty' || !w.harvest_ts) return 'empty';
        return w.harvest_ts <= nowSec ? 'ready' : 'growing';
    }

    // ==================== 2. BROWSER NOTIFICATION TOGGLE ====================
    var notifBtn = document.getElementById('notifToggle');
    var notifDot = document.getElementById('notifDot');
    var notifLabel = document.getElementById('notifLabel');

    function syncNotifUI() {
        var active = notifEnabled && ('Notification' in window) && Notification.permission === 'granted';
        if (notifDot) notifDot.classList.toggle('is-on', active);
        if (notifLabel) notifLabel.textContent = active ? 'Notif Aktif' : 'Notif Ready';
    }
    syncNotifUI();

    if (notifBtn) {
        notifBtn.addEventListener('click', function () {
            if (!('Notification' in window)) {
                showToast('Browser ini tidak mendukung notifikasi.', true);
                return;
            }
            if (Notification.permission === 'granted') {
                notifEnabled = !notifEnabled;
                localStorage.setItem('growblox_notif', notifEnabled ? '1' : '0');
                syncNotifUI();
                showToast(notifEnabled ? 'Notifikasi panen diaktifkan.' : 'Notifikasi panen dimatikan.');
            } else {
                Notification.requestPermission().then(function (perm) {
                    notifEnabled = perm === 'granted';
                    localStorage.setItem('growblox_notif', notifEnabled ? '1' : '0');
                    syncNotifUI();
                    showToast(notifEnabled ? 'Notifikasi panen diaktifkan!' : 'Izin notifikasi ditolak.', !notifEnabled);
                });
            }
        });
    }

    // ==================== 3. API CLIENT ====================
    function apiCall(payload) {
        var opts = payload
            ? {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
                body: JSON.stringify(payload)
            }
            : { method: 'GET' };

        return fetch('/api.php', opts)
            .then(function (res) { return res.json(); })
            .then(function (json) {
                if (!json.ok) {
                    throw new Error(json.error || 'Terjadi kesalahan server.');
                }
                if (json.server_time) {
                    clockOffsetSec = json.server_time - Math.floor(Date.now() / 1000);
                }
                if (Array.isArray(json.worlds)) {
                    worlds = json.worlds;
                    renderAll();
                }
                if (json.message) showToast(json.message);
                return json;
            })
            .catch(function (err) {
                showToast(err.message || 'Koneksi gagal.', true);
            });
    }

    // ==================== 4. RENDER CARDS & STATS ====================
    function renderAll() {
        var nowSec = nowServerSec();
        var readyCount = 0, growingCount = 0, emptyCount = 0, totalTrees = 0;
        var soonestSec = Infinity;
        var soonestName = '';

        worlds.forEach(function (w) {
            var st = getLiveStatus(w, nowSec);
            totalTrees += Number(w.tree_count || 0);
            if (st === 'ready') readyCount++;
            else if (st === 'growing') {
                growingCount++;
                var rem = w.harvest_ts - nowSec;
                if (rem < soonestSec) { soonestSec = rem; soonestName = w.world_name; }
            } else {
                emptyCount++;
            }
        });

        var elR = document.getElementById('statReady');
        var elG = document.getElementById('statGrowing');
        var elE = document.getElementById('statEmpty');
        var elT = document.getElementById('statTotal');
        var elTr = document.getElementById('statTrees');
        var elNext = document.getElementById('statNextHarvest');

        if (elR) elR.textContent = readyCount;
        if (elG) elG.textContent = growingCount;
        if (elE) elE.textContent = emptyCount;
        if (elT) elT.textContent = worlds.length;
        if (elTr) elTr.textContent = totalTrees.toLocaleString('id-ID') + ' pohon tercatat';
        if (elNext) {
            elNext.textContent = soonestSec < Infinity
                ? 'Terdekat: ' + soonestName + ' (' + fmtDurationShort(soonestSec) + ')'
                : 'Belum ada timer aktif';
        }

        // Filter & Sort
        var list = worlds.filter(function (w) {
            var st = getLiveStatus(w, nowSec);
            if (activeFilter !== 'all' && st !== activeFilter) return false;
            if (searchTerm !== '') {
                var hay = (w.world_name + ' ' + w.farmable + ' ' + w.notes).toLowerCase();
                if (hay.indexOf(searchTerm) === -1) return false;
            }
            return true;
        });

        list.sort(function (a, b) {
            if (sortBy === 'name') return a.world_name.localeCompare(b.world_name);
            if (sortBy === 'newest') return b.id - a.id;
            // soonest: ready first, then growing by harvest_ts asc, then empty
            var rank = { ready: 0, growing: 1, empty: 2 };
            var sa = getLiveStatus(a, nowSec), sb = getLiveStatus(b, nowSec);
            if (rank[sa] !== rank[sb]) return rank[sa] - rank[sb];
            if (sa === 'growing') return (a.harvest_ts || 0) - (b.harvest_ts || 0);
            return b.id - a.id;
        });

        if (!gridEl) return;

        if (list.length === 0) {
            gridEl.innerHTML = '<div class="empty-box">'
                + '<h3>' + (worlds.length === 0 ? 'Belum ada world farming' : 'Tidak ada world di filter ini') + '</h3>'
                + '<p>' + (worlds.length === 0
                    ? 'Klik tombol "+ Tambah World" untuk mulai mencatat jadwal plant & panen Growtopia kamu.'
                    : 'Coba ganti filter status atau kata kunci pencarian.') + '</p>'
                + (worlds.length === 0 ? '<button type="button" class="btn btn-primary" id="btnEmptyAdd">+ Tambah World Pertama</button>' : '')
                + '</div>';
            var ea = document.getElementById('btnEmptyAdd');
            if (ea) ea.addEventListener('click', function () { openModal(null); });
            return;
        }

        gridEl.innerHTML = list.map(function (w) {
            var st = getLiveStatus(w, nowSec);
            var preset = PRESETS[w.preset_key] || { color: '#22C55E' };
            var remSec = w.harvest_ts ? Math.max(0, w.harvest_ts - nowSec) : 0;
            var totalSec = Math.max(60, Number(w.duration_minutes || 1) * 60);
            var pct = st === 'ready' ? 100 : (st === 'empty' ? 0 : Math.min(99, Math.max(2, Math.round(((totalSec - remSec) / totalSec) * 100))));

            var badgeHtml = st === 'ready'
                ? '<span class="status-badge status-ready"><span class="pulse-dot"></span>READY PANEN</span>'
                : (st === 'growing'
                    ? '<span class="status-badge status-growing">TUMBUH &middot; ' + pct + '%</span>'
                    : '<span class="status-badge status-empty">SIAP PLANT</span>');

            var timerText = st === 'ready'
                ? 'READY PANEN!'
                : (st === 'growing' ? fmtDurationShort(remSec) : 'World Kosong — Siap Ditanam');

            var primaryBtn = st === 'empty'
                ? '<button type="button" class="btn btn-primary btn-sm btn-grow" data-act="plant" data-id="' + w.id + '">Tanam Sekarang</button>'
                : (st === 'ready'
                    ? '<button type="button" class="btn btn-lime btn-sm btn-grow" data-act="harvest" data-id="' + w.id + '">Panen Selesai</button>'
                    : '<button type="button" class="btn btn-outline btn-sm btn-grow" data-act="harvest" data-id="' + w.id + '">Tandai Panen</button>');

            var replantBtn = st !== 'empty'
                ? '<button type="button" class="btn btn-ghost btn-sm" data-act="plant" data-id="' + w.id + '" title="Reset timer tanam sekarang">Re-Plant</button>'
                : '';

            return '<article class="world-card is-' + st + '" data-world-id="' + w.id + '">'
                + '<div class="wc-head">'
                + '  <div>'
                + '    <h3 class="wc-title">' + escHtml(w.world_name) + '</h3>'
                + '    <div class="wc-sub"><span class="seed-dot" style="background:' + escHtml(preset.color) + '"></span>'
                +        escHtml(w.farmable) + (w.tree_count > 0 ? ' &middot; ' + Number(w.tree_count).toLocaleString('id-ID') + ' pohon' : '')
                + '    </div>'
                + '  </div>'
                +    badgeHtml
                + '</div>'
                + '<div class="wc-timer-box">'
                + '  <div class="wc-timer-label"><span>' + (st === 'empty' ? 'STATUS WORLD' : 'HITUNG MUNDUR PANEN') + '</span><span>Panen #' + (w.total_harvests || 0) + '</span></div>'
                + '  <div class="wc-countdown" data-cd-id="' + w.id + '">' + timerText + '</div>'
                + '  <div class="progress-track"><div class="progress-fill" data-bar-id="' + w.id + '" style="width:' + pct + '%"></div></div>'
                + '</div>'
                + '<div class="wc-meta">'
                + '  <div class="wc-meta-cell"><span>Waktu Plant</span><strong>' + fmtDateTime(w.planted_ts) + '</strong></div>'
                + '  <div class="wc-meta-cell"><span>Estimasi Panen</span><strong>' + fmtDateTime(w.harvest_ts) + '</strong></div>'
                + '</div>'
                + (w.notes ? '<div class="wc-notes">' + escHtml(w.notes) + '</div>' : '')
                + '<div class="wc-actions">'
                +    primaryBtn
                +    replantBtn
                + '  <button type="button" class="btn btn-ghost btn-sm" data-act="edit" data-id="' + w.id + '">Edit</button>'
                + '  <button type="button" class="btn btn-danger-ghost btn-sm" data-act="delete" data-id="' + w.id + '">&times;</button>'
                + '</div>'
                + '</article>';
        }).join('');
    }

    // ==================== 5. LIVE 1-SECOND TICKER ====================
    function tickClockAndTimers() {
        var nowSec = nowServerSec();
        var clockEl = document.getElementById('liveClock');
        if (clockEl) {
            clockEl.textContent = new Date(nowSec * 1000).toLocaleTimeString('id-ID', {
                hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
            }).replace(/\./g, ':') + ' WIB';
        }

        var needsFullRerender = false;
        worlds.forEach(function (w) {
            if (w.status !== 'growing' || !w.harvest_ts) return;
            var rem = w.harvest_ts - nowSec;
            if (rem <= 0) {
                if (!notifiedIds[w.id]) {
                    notifiedIds[w.id] = true;
                    needsFullRerender = true;
                    showToast('READY PANEN! World ' + w.world_name + ' sudah siap dipanen!');
                    if (notifEnabled && ('Notification' in window) && Notification.permission === 'granted') {
                        new Notification('GROWBLOX — READY PANEN!', {
                            body: 'World ' + w.world_name + ' (' + w.farmable + ') sudah siap dipanen sekarang!'
                        });
                    }
                }
                return;
            }
            var cdEl = document.querySelector('[data-cd-id="' + w.id + '"]');
            if (cdEl) cdEl.textContent = fmtDurationShort(rem);
            var barEl = document.querySelector('[data-bar-id="' + w.id + '"]');
            if (barEl) {
                var totalSec = Math.max(60, Number(w.duration_minutes || 1) * 60);
                var pct = Math.min(99, Math.max(2, Math.round(((totalSec - rem) / totalSec) * 100)));
                barEl.style.width = pct + '%';
            }
        });

        if (needsFullRerender) renderAll();
    }
    setInterval(tickClockAndTimers, 1000);

    // ==================== 6. INTERACTIONS (FILTERS, ACTIONS, MODAL) ====================
    document.querySelectorAll('#filterPills .pill').forEach(function (p) {
        p.addEventListener('click', function () {
            activeFilter = p.getAttribute('data-filter') || 'all';
            document.querySelectorAll('#filterPills .pill').forEach(function (x) { x.classList.toggle('active', x === p); });
            renderAll();
        });
    });

    document.querySelectorAll('.kpi-card[data-quick-filter]').forEach(function (card) {
        card.addEventListener('click', function () {
            activeFilter = card.getAttribute('data-quick-filter') || 'all';
            document.querySelectorAll('#filterPills .pill').forEach(function (x) {
                x.classList.toggle('active', x.getAttribute('data-filter') === activeFilter);
            });
            renderAll();
        });
    });

    var searchEl = document.getElementById('searchInput');
    if (searchEl) {
        searchEl.addEventListener('input', function () {
            searchTerm = searchEl.value.trim().toLowerCase();
            renderAll();
        });
    }

    var sortEl = document.getElementById('sortSelect');
    if (sortEl) {
        sortEl.addEventListener('change', function () {
            sortBy = sortEl.value;
            renderAll();
        });
    }

    if (gridEl) {
        gridEl.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-act]');
            if (!btn) return;
            var act = btn.getAttribute('data-act');
            var id = Number(btn.getAttribute('data-id'));
            var w = worlds.find(function (item) { return item.id === id; });
            if (!w) return;

            if (act === 'plant') {
                apiCall({ action: 'plant', id: id });
            } else if (act === 'harvest') {
                apiCall({ action: 'harvest', id: id });
            } else if (act === 'edit') {
                openModal(w);
            } else if (act === 'delete') {
                if (confirm('Hapus world ' + w.world_name + ' dari daftar farming?')) {
                    apiCall({ action: 'delete', id: id });
                }
            }
        });
    }

    // Modal helpers
    var fPreset = document.getElementById('fPreset');
    var fFarmable = document.getElementById('fFarmable');
    var fDurDays = document.getElementById('fDurDays');
    var fDurHours = document.getElementById('fDurHours');
    var fDurMins = document.getElementById('fDurMins');
    var fPlantMode = document.getElementById('fPlantMode');
    var remWrap = document.getElementById('remainingWrap');
    var optKeep = document.getElementById('optKeep');

    function setDurationInputs(totalMinutes) {
        var d = Math.floor(totalMinutes / 1440);
        var h = Math.floor((totalMinutes % 1440) / 60);
        var m = totalMinutes % 60;
        fDurDays.value = d;
        fDurHours.value = h;
        fDurMins.value = m;
    }

    if (fPreset) {
        fPreset.addEventListener('change', function () {
            var key = fPreset.value;
            var pr = PRESETS[key];
            if (pr && key !== 'custom') {
                fFarmable.value = pr.label;
                setDurationInputs(pr.minutes);
            }
        });
    }

    if (fPlantMode) {
        fPlantMode.addEventListener('change', function () {
            remWrap.hidden = fPlantMode.value !== 'remaining';
        });
    }

    function openModal(world) {
        if (!modalEl) return;
        document.getElementById('modalTitle').textContent = world ? 'Edit World — ' + world.world_name : 'Tambah World Farming';
        document.getElementById('fId').value = world ? world.id : '';
        document.getElementById('fWorldName').value = world ? world.world_name : '';
        document.getElementById('fTreeCount').value = world ? world.tree_count : 2600;
        document.getElementById('fNotes').value = world ? (world.notes || '') : '';

        if (world) {
            fPreset.value = PRESETS[world.preset_key] ? world.preset_key : 'custom';
            fFarmable.value = world.farmable;
            setDurationInputs(world.duration_minutes || 1440);
            optKeep.hidden = false;
            fPlantMode.value = 'keep';
        } else {
            fPreset.value = 'laser_grid';
            fFarmable.value = PRESETS.laser_grid ? PRESETS.laser_grid.label : 'Laser Grid (LGrid)';
            setDurationInputs(PRESETS.laser_grid ? PRESETS.laser_grid.minutes : 4756);
            optKeep.hidden = true;
            fPlantMode.value = 'now';
        }
        remWrap.hidden = fPlantMode.value !== 'remaining';
        modalEl.hidden = false;
        setTimeout(function () { document.getElementById('fWorldName').focus(); }, 40);
    }

    function closeModal() {
        if (modalEl) modalEl.hidden = true;
    }

    var btnAdd = document.getElementById('btnAddWorld');
    if (btnAdd) btnAdd.addEventListener('click', function () { openModal(null); });
    var btnClose = document.getElementById('modalClose');
    if (btnClose) btnClose.addEventListener('click', closeModal);
    var btnCancel = document.getElementById('modalCancel');
    if (btnCancel) btnCancel.addEventListener('click', closeModal);
    if (modalEl) {
        modalEl.addEventListener('click', function (e) {
            if (e.target === modalEl) closeModal();
        });
    }

    if (formEl) {
        formEl.addEventListener('submit', function (e) {
            e.preventDefault();
            var idVal = document.getElementById('fId').value;
            var durMin = (Number(fDurDays.value || 0) * 1440) + (Number(fDurHours.value || 0) * 60) + Number(fDurMins.value || 0);
            var remMin = (Number(document.getElementById('fRemDays').value || 0) * 1440)
                + (Number(document.getElementById('fRemHours').value || 0) * 60)
                + Number(document.getElementById('fRemMins').value || 0);

            var payload = {
                action: idVal ? 'update' : 'create',
                id: idVal ? Number(idVal) : undefined,
                world_name: document.getElementById('fWorldName').value.trim(),
                tree_count: Number(document.getElementById('fTreeCount').value || 0),
                preset_key: fPreset.value,
                farmable: fFarmable.value.trim(),
                duration_minutes: Math.max(1, durMin),
                plant_mode: fPlantMode.value,
                remaining_minutes: remMin,
                notes: document.getElementById('fNotes').value.trim()
            };

            apiCall(payload).then(function (res) {
                if (res && res.ok) closeModal();
            });
        });
    }

    // Initial Load
    apiCall(null);
    tickClockAndTimers();
})();
