(function () {
    'use strict';

    // ==================== 1. AUTH TAB SWITCHER ====================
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
    var IS_ADMIN = !!window.GROWBLOX_CONFIG.isAdmin;
    var PRESETS = window.GROWBLOX_CONFIG.presets || {};
    var worlds = [];
    var accounts = [];
    var savedDiscordWebhook = '';
    var clockOffsetSec = 0;

    var activeMainTab = 'worlds';
    var activeFilter = 'all';
    var searchTerm = '';
    var sortBy = 'soonest';

    var accFilter = 'all';
    var accSearch = '';

    var notifiedIds = {};
    var notifEnabled = localStorage.getItem('growblox_notif') === '1';

    var gridEl = document.getElementById('worldsGrid');
    var accGridEl = document.getElementById('accountsGrid');
    var modalEl = document.getElementById('worldModal');
    var formEl = document.getElementById('worldForm');
    var breakModalEl = document.getElementById('breakModal');
    var breakFormEl = document.getElementById('breakForm');
    var accModalEl = document.getElementById('accountModal');
    var accFormEl = document.getElementById('accountForm');
    var discordModalEl = document.getElementById('discordModal');
    var discordFormEl = document.getElementById('discordForm');
    var discordDot = document.getElementById('discordDot');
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
        setTimeout(function () { el.remove(); }, 3500);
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

    function fmtElapsed(totalSec) {
        var s = Math.max(0, totalSec);
        var h = Math.floor(s / 3600);
        var m = Math.floor((s % 3600) / 60);
        var sec = s % 60;
        var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
        return pad(h) + ':' + pad(m) + ':' + pad(sec);
    }

    function fmtDateTime(ts) {
        if (!ts) return '—';
        var dt = new Date(ts * 1000);
        return dt.toLocaleString('id-ID', {
            day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false
        }).replace('.', ':') + ' WIB';
    }

    function getLiveStatus(w, nowSec) {
        if (w.status === 'breaking') return 'breaking';
        if (w.status === 'empty' || !w.harvest_ts) return 'empty';
        return w.harvest_ts <= nowSec ? 'ready' : 'growing';
    }

    // ==================== 2. BROWSER NOTIFICATION, CHIME ALARM & BLINKING TAB TITLE ====================
    var notifBtn = document.getElementById('notifToggle');
    var notifDot = document.getElementById('notifDot');
    var notifLabel = document.getElementById('notifLabel');
    var testNotifBtn = document.getElementById('btnTestNotif');
    var baseTitle = 'GROWBLOX — World Farming & Account Tracker';
    var lastReadyCount = 0;
    var titleBlinkToggle = false;
    var audioCtx = null;

    // Synthesize crisp 4-note gaming harvest chime via Web Audio API (no external audio file needed)
    function playHarvestChime() {
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return;
            if (!audioCtx) audioCtx = new AC();
            if (audioCtx.state === 'suspended') audioCtx.resume();

            var notes = [523.25, 659.25, 783.99, 1046.5]; // C5 -> E5 -> G5 -> C6
            var start = audioCtx.currentTime;
            notes.forEach(function (freq, idx) {
                var osc = audioCtx.createOscillator();
                var gain = audioCtx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, start + idx * 0.11);

                gain.gain.setValueAtTime(0.0001, start + idx * 0.11);
                gain.gain.exponentialRampToValueAtTime(0.18, start + idx * 0.11 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + idx * 0.11 + 0.38);

                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(start + idx * 0.11);
                osc.stop(start + idx * 0.11 + 0.4);
            });
        } catch (e) {
            // Ignore autoplay restriction if user hasn't interacted yet
        }
    }

    function sendDesktopNotification(title, body) {
        if (notifEnabled && ('Notification' in window) && Notification.permission === 'granted') {
            try {
                new Notification(title, { body: body, icon: '/favicon.svg' });
            } catch (e) {}
        }
    }

    function syncNotifUI() {
        var active = notifEnabled && ('Notification' in window) && Notification.permission === 'granted';
        if (notifDot) notifDot.classList.toggle('is-on', active);
        if (notifLabel) notifLabel.textContent = active ? 'Notif Aktif' : 'Notif Ready';
    }
    syncNotifUI();

    if (notifBtn) {
        notifBtn.addEventListener('click', function () {
            if (!('Notification' in window)) {
                notifEnabled = !notifEnabled;
                localStorage.setItem('growblox_notif', notifEnabled ? '1' : '0');
                showToast(notifEnabled ? 'Suara alarm panen diaktifkan.' : 'Suara alarm panen dimatikan.');
                return;
            }
            if (Notification.permission === 'granted') {
                notifEnabled = !notifEnabled;
                localStorage.setItem('growblox_notif', notifEnabled ? '1' : '0');
                syncNotifUI();
                if (notifEnabled) playHarvestChime();
                showToast(notifEnabled ? 'Notifikasi & suara alarm diaktifkan.' : 'Notifikasi panen dimatikan.');
            } else {
                Notification.requestPermission().then(function (perm) {
                    notifEnabled = perm === 'granted';
                    localStorage.setItem('growblox_notif', notifEnabled ? '1' : '0');
                    syncNotifUI();
                    if (notifEnabled) playHarvestChime();
                    showToast(notifEnabled ? 'Notifikasi & suara alarm diaktifkan!' : 'Izin notifikasi ditolak (suara alarm tetap tersedia).', !notifEnabled);
                });
            }
        });
    }

    if (testNotifBtn) {
        testNotifBtn.addEventListener('click', function () {
            playHarvestChime();
            showToast('TES NOTIF: World FARMERG1 (Laser Grid) siap dipanen!');
            if (('Notification' in window) && Notification.permission === 'granted') {
                new Notification('GROWBLOX — TES NOTIFIKASI PANEN!', {
                    body: 'Suara alarm & notifikasi panen berfungsi normal!',
                    icon: '/favicon.svg'
                });
            } else if (('Notification' in window) && Notification.permission === 'default') {
                Notification.requestPermission().then(function (perm) {
                    if (perm === 'granted') {
                        notifEnabled = true;
                        localStorage.setItem('growblox_notif', '1');
                        syncNotifUI();
                        new Notification('GROWBLOX — TES NOTIFIKASI PANEN!', {
                            body: 'Notifikasi Windows/HP & suara alarm aktif!',
                            icon: '/favicon.svg'
                        });
                    }
                });
            }
        });
    }

    // ==================== 3. MAIN TAB SWITCHER (WORLDS vs DATA AKUN vs ADMIN PRESETS) ====================
    var viewWorlds = document.getElementById('viewWorlds');
    var viewAccounts = document.getElementById('viewAccounts');
    var viewPresets = document.getElementById('viewPresets');

    function switchMainTab(tab) {
        activeMainTab = tab;
        document.querySelectorAll('[data-main-tab]').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-main-tab') === tab);
        });
        if (viewWorlds) viewWorlds.hidden = tab !== 'worlds';
        if (viewAccounts) viewAccounts.hidden = tab !== 'accounts';
        if (viewPresets) viewPresets.hidden = tab !== 'presets';
    }

    document.querySelectorAll('[data-main-tab]').forEach(function (b) {
        b.addEventListener('click', function () {
            switchMainTab(b.getAttribute('data-main-tab') || 'worlds');
        });
    });

    // ==================== 4. API CLIENT ====================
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
                if (!json.ok) throw new Error(json.error || 'Terjadi kesalahan server.');
                if (json.server_time) {
                    clockOffsetSec = json.server_time - Math.floor(Date.now() / 1000);
                }
                if (Array.isArray(json.worlds)) worlds = json.worlds;
                if (Array.isArray(json.accounts)) accounts = json.accounts;
                if (json.presets && typeof json.presets === 'object') {
                    PRESETS = json.presets;
                    rebuildPresetSelect();
                    if (IS_ADMIN) renderAdminPresets();
                }
                if (typeof json.discord_webhook === 'string') {
                    savedDiscordWebhook = json.discord_webhook;
                    if (discordDot) discordDot.classList.toggle('is-on', savedDiscordWebhook !== '');
                }
                renderAll();
                renderAccounts();
                populateWorkerSelects();
                if (json.message) showToast(json.message);
                return json;
            })
            .catch(function (err) {
                showToast(err.message || 'Koneksi gagal.', true);
            });
    }

    function populateWorkerSelects() {
        var readyAccs = accounts.filter(function (a) { return a.is_ready_farm; });
        var grindingCount = accounts.length - readyAccs.length;

        ['fWorkerSelect', 'bWorkerSelect'].forEach(function (selId) {
            var sel = document.getElementById(selId);
            if (!sel) return;
            var prev = sel.value;
            var html = '<option value="">-- Tanpa akun / Ketik manual --</option>';
            readyAccs.forEach(function (a) {
                var tag = a.state === 'working' ? ' [Kerja: ' + a.working_world + ']' : ' [Ready]';
                html += '<option value="' + a.id + '">' + escHtml(a.nick) + ' (Lv.' + a.level + ')' + escHtml(tag) + '</option>';
            });
            if (grindingCount > 0) {
                html += '<option value="" disabled>── ' + grindingCount + ' akun masih Grinding (&lt;Lv.10) ──</option>';
            }
            sel.innerHTML = html;
            if (prev) sel.value = prev;
        });
    }

    // ==================== 5. RENDER WORLDS ====================
    function renderAll() {
        var nowSec = nowServerSec();
        var readyCount = 0, breakCount = 0, growingCount = 0, emptyCount = 0, totalTrees = 0;
        var soonestSec = Infinity, soonestName = '';
        var activeWorkers = [];

        worlds.forEach(function (w) {
            var st = getLiveStatus(w, nowSec);
            totalTrees += Number(w.tree_count || 0);
            if (st === 'ready') readyCount++;
            else if (st === 'breaking') {
                breakCount++;
                if (w.worker_nick) activeWorkers.push(w.worker_nick);
            } else if (st === 'growing') {
                growingCount++;
                var rem = w.harvest_ts - nowSec;
                if (rem < soonestSec) { soonestSec = rem; soonestName = w.world_name; }
            } else {
                emptyCount++;
            }
        });

        var setTxt = function (id, val) { var el = document.getElementById(id); if (el) el.textContent = val; };
        lastReadyCount = readyCount;
        if (readyCount === 0) document.title = baseTitle;
        setTxt('tabWorldCount', worlds.length);
        setTxt('statReady', readyCount);
        setTxt('statBreaking', breakCount);
        setTxt('statGrowing', growingCount);
        setTxt('statEmpty', emptyCount);
        setTxt('statTrees', totalTrees.toLocaleString('id-ID') + ' pohon tercatat');
        setTxt('statBreakingWorkers', activeWorkers.length > 0 ? 'Kerja: ' + activeWorkers.slice(0, 2).join(', ') : (breakCount > 0 ? 'Sedang proses break' : 'Belum ada yang break'));
        setTxt('statNextHarvest', soonestSec < Infinity ? 'Terdekat: ' + soonestName + ' (' + fmtDurationShort(soonestSec) + ')' : 'Belum ada timer aktif');

        var list = worlds.filter(function (w) {
            var st = getLiveStatus(w, nowSec);
            if (activeFilter !== 'all' && st !== activeFilter) return false;
            if (searchTerm !== '') {
                var hay = (w.world_name + ' ' + w.farmable + ' ' + w.worker_nick + ' ' + w.notes).toLowerCase();
                if (hay.indexOf(searchTerm) === -1) return false;
            }
            return true;
        });

        list.sort(function (a, b) {
            if (sortBy === 'name') return a.world_name.localeCompare(b.world_name);
            if (sortBy === 'newest') return b.id - a.id;
            var rank = { ready: 0, breaking: 1, growing: 2, empty: 3 };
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
                    ? 'Klik tombol "+ Tambah World" untuk mulai mencatat jadwal plant, break, & panen Growtopia kamu.'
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
            var totalSec = Math.max(1, Number(w.duration_seconds || (w.duration_minutes || 1) * 60));
            var pct = st === 'ready' ? 100 : (st === 'breaking' ? 100 : (st === 'empty' ? 0 : Math.min(99, Math.max(2, Math.round(((totalSec - remSec) / totalSec) * 100)))));

            var badgeHtml = st === 'ready'
                ? '<span class="status-badge status-ready"><span class="pulse-dot"></span>READY PANEN</span>'
                : (st === 'breaking'
                    ? '<span class="status-badge status-breaking">PROSES BREAK</span>'
                    : (st === 'growing'
                        ? '<span class="status-badge status-growing">TUMBUH &middot; ' + pct + '%</span>'
                        : '<span class="status-badge status-empty">SIAP PLANT</span>'));

            var timerLabel = st === 'breaking' ? 'DURASI PROSES BREAK' : (st === 'empty' ? 'STATUS WORLD' : 'HITUNG MUNDUR PANEN');
            var timerText = st === 'ready'
                ? 'READY PANEN!'
                : (st === 'breaking'
                    ? 'BREAKING &middot; ' + fmtElapsed(w.break_started_ts ? nowSec - w.break_started_ts : 0)
                    : (st === 'growing' ? fmtDurationShort(remSec) : 'World Kosong — Siap Ditanam'));

            var workerBanner = w.worker_nick
                ? '<div class="worker-banner">'
                    + '<div class="worker-banner-left"><span class="worker-dot"></span><span>Lagi Kerja:</span> <span class="worker-nick">' + escHtml(w.worker_nick) + '</span></div>'
                    + (w.worker_level ? '<span class="worker-lvl">Lv.' + w.worker_level + '</span>' : '')
                  + '</div>'
                : '';

            var actionHtml = '';
            if (st === 'empty') {
                actionHtml = '<button type="button" class="btn btn-primary btn-sm btn-grow" data-act="plant" data-id="' + w.id + '">Tanam Sekarang</button>'
                    + '<button type="button" class="btn btn-ghost btn-sm" data-act="open_break" data-id="' + w.id + '">Break</button>';
            } else if (st === 'ready') {
                actionHtml = '<button type="button" class="btn btn-violet btn-sm btn-grow" data-act="open_break" data-id="' + w.id + '">Mulai Break</button>'
                    + '<button type="button" class="btn btn-lime btn-sm" data-act="harvest" data-id="' + w.id + '" title="Langsung tandai kosong">Kosong</button>';
            } else if (st === 'breaking') {
                actionHtml = '<button type="button" class="btn btn-primary btn-sm btn-grow" data-act="plant" data-id="' + w.id + '">Selesai &rarr; Tanam</button>'
                    + '<button type="button" class="btn btn-outline btn-sm" data-act="harvest" data-id="' + w.id + '">Kosong</button>';
            } else {
                actionHtml = '<button type="button" class="btn btn-outline btn-sm btn-grow" data-act="open_break" data-id="' + w.id + '">Mulai Break</button>'
                    + '<button type="button" class="btn btn-ghost btn-sm" data-act="plant" data-id="' + w.id + '" title="Reset timer tanam sekarang">Re-Plant</button>';
            }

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
                + workerBanner
                + '<div class="wc-timer-box">'
                + '  <div class="wc-timer-label"><span>' + timerLabel + '</span><span>Panen #' + (w.total_harvests || 0) + '</span></div>'
                + '  <div class="wc-countdown" data-cd-id="' + w.id + '">' + timerText + '</div>'
                + '  <div class="progress-track"><div class="progress-fill" data-bar-id="' + w.id + '" style="width:' + pct + '%"></div></div>'
                + '</div>'
                + '<div class="wc-meta">'
                + '  <div class="wc-meta-cell"><span>' + (st === 'breaking' ? 'Mulai Break' : 'Waktu Plant') + '</span><strong>' + fmtDateTime(st === 'breaking' ? w.break_started_ts : w.planted_ts) + '</strong></div>'
                + '  <div class="wc-meta-cell"><span>Estimasi Panen</span><strong>' + fmtDateTime(w.harvest_ts) + '</strong></div>'
                + '</div>'
                + (w.notes ? '<div class="wc-notes">' + escHtml(w.notes) + '</div>' : '')
                + '<div class="wc-actions">'
                +    actionHtml
                + '  <button type="button" class="btn btn-ghost btn-sm" data-act="edit" data-id="' + w.id + '">Edit</button>'
                + '  <button type="button" class="btn btn-danger-ghost btn-sm" data-act="delete" data-id="' + w.id + '">&times;</button>'
                + '</div>'
                + '</article>';
        }).join('');
    }

    // ==================== 6. RENDER DATA AKUN FARM (LV.10+ RULE) ====================
    function renderAccounts() {
        var readyCnt = 0, workCnt = 0, grindCnt = 0;
        accounts.forEach(function (a) {
            if (a.state === 'ready') readyCnt++;
            else if (a.state === 'working') workCnt++;
            else grindCnt++;
        });

        var setTxt = function (id, val) { var el = document.getElementById(id); if (el) el.textContent = val; };
        setTxt('accStatReady', readyCnt);
        setTxt('accStatWorking', workCnt);
        setTxt('accStatGrinding', grindCnt);
        setTxt('tabAccReadyCount', (readyCnt + workCnt) + ' Ready');

        var list = accounts.filter(function (a) {
            if (accFilter !== 'all' && a.state !== accFilter) return false;
            if (accSearch !== '') {
                var hay = (a.nick + ' ' + a.notes + ' ' + (a.working_world || '')).toLowerCase();
                if (hay.indexOf(accSearch) === -1) return false;
            }
            return true;
        });

        if (!accGridEl) return;

        if (list.length === 0) {
            accGridEl.innerHTML = '<div class="empty-box">'
                + '<h3>' + (accounts.length === 0 ? 'Belum ada data akun farm' : 'Tidak ada akun di filter ini') + '</h3>'
                + '<p>' + (accounts.length === 0
                    ? 'Tambahkan akun GrowID kamu di sini. Akun di bawah Lv.10 otomatis ditandai Grinding, dan Lv.10+ otomatis Ready Farm!'
                    : 'Coba ganti filter atau pencarian nick.') + '</p>'
                + (accounts.length === 0 ? '<button type="button" class="btn btn-primary" id="btnEmptyAcc">+ Tambah Akun Pertama</button>' : '')
                + '</div>';
            var ea = document.getElementById('btnEmptyAcc');
            if (ea) ea.addEventListener('click', function () { openAccountModal(null); });
            return;
        }

        accGridEl.innerHTML = list.map(function (a) {
            var badge = a.state === 'ready'
                ? '<span class="status-badge status-ready">READY FARM</span>'
                : (a.state === 'working'
                    ? '<span class="status-badge status-breaking">LAGI KERJA</span>'
                    : '<span class="status-badge status-empty">GRINDING</span>');

            var pct = Math.min(100, Math.round((a.level / 10) * 100));
            var lvlLabel = a.is_ready_farm
                ? 'Level ' + a.level + ' (Siap Kerja!)'
                : 'Level ' + a.level + ' / 10 (' + (10 - a.level) + ' lvl lagi)';

            return '<article class="acc-card is-' + a.state + '">'
                + '<div class="acc-head">'
                + '  <h3 class="acc-nick">' + escHtml(a.nick) + '</h3>'
                +    badge
                + '</div>'
                + '<div>'
                + '  <div class="acc-lvl-row"><span>' + lvlLabel + '</span><strong>Lv.' + a.level + '</strong></div>'
                + '  <div class="progress-track"><div class="progress-fill" style="width:' + pct + '%;' + (a.is_ready_farm ? 'background:linear-gradient(90deg,#22C55E,#A3E635)' : 'background:linear-gradient(90deg,#F59E0B,#FBBF24)') + '"></div></div>'
                + '</div>'
                + (a.working_world ? '<div class="acc-job">Sedang kerja di world: <strong>' + escHtml(a.working_world) + '</strong></div>' : '')
                + (a.notes ? '<div class="wc-notes">' + escHtml(a.notes) + '</div>' : '')
                + '<div class="wc-actions">'
                + '  <button type="button" class="btn ' + (a.is_ready_farm ? 'btn-outline' : 'btn-primary') + ' btn-sm btn-grow" data-acc-act="lvlup" data-id="' + a.id + '">+1 Level</button>'
                + '  <button type="button" class="btn btn-ghost btn-sm" data-acc-act="edit" data-id="' + a.id + '">Edit</button>'
                + '  <button type="button" class="btn btn-danger-ghost btn-sm" data-acc-act="delete" data-id="' + a.id + '">&times;</button>'
                + '</div>'
                + '</article>';
        }).join('');
    }

    // ==================== 7. LIVE 1-SECOND TICKER ====================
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
            var cdEl = document.querySelector('[data-cd-id="' + w.id + '"]');
            if (w.status === 'breaking' && w.break_started_ts) {
                if (cdEl) cdEl.textContent = 'BREAKING · ' + fmtElapsed(nowSec - w.break_started_ts);
                return;
            }
            if (w.status !== 'growing' || !w.harvest_ts) return;

            var rem = w.harvest_ts - nowSec;
            if (rem <= 0) {
                if (!notifiedIds[w.id]) {
                    notifiedIds[w.id] = true;
                    needsFullRerender = true;
                    playHarvestChime();
                    showToast('READY PANEN! World ' + w.world_name + ' sudah siap dipanen!');
                    sendDesktopNotification(
                        'GROWBLOX — READY PANEN!',
                        'World ' + w.world_name + ' (' + w.farmable + ') sudah siap dipanen sekarang!'
                    );
                }
                return;
            }
            if (cdEl) cdEl.textContent = fmtDurationShort(rem);
            var barEl = document.querySelector('[data-bar-id="' + w.id + '"]');
            if (barEl) {
                var totalSec = Math.max(1, Number(w.duration_seconds || (w.duration_minutes || 1) * 60));
                var pct = Math.min(99, Math.max(2, Math.round(((totalSec - rem) / totalSec) * 100)));
                barEl.style.width = pct + '%';
            }
        });

        if (needsFullRerender) renderAll();

        // Judul tab berkedip otomatis jika ada world READY PANEN
        if (lastReadyCount > 0) {
            titleBlinkToggle = !titleBlinkToggle;
            document.title = titleBlinkToggle
                ? '(' + lastReadyCount + ' READY!) GROWBLOX'
                : 'PANEN SEKARANG! • GROWBLOX';
        }
    }
    setInterval(tickClockAndTimers, 1000);

    // ==================== 8. FILTERS & CARD ACTIONS ====================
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

    document.querySelectorAll('#accFilterPills .pill').forEach(function (p) {
        p.addEventListener('click', function () {
            accFilter = p.getAttribute('data-acc-filter') || 'all';
            document.querySelectorAll('#accFilterPills .pill').forEach(function (x) { x.classList.toggle('active', x === p); });
            renderAccounts();
        });
    });

    document.querySelectorAll('.kpi-card[data-acc-quick]').forEach(function (card) {
        card.addEventListener('click', function () {
            accFilter = card.getAttribute('data-acc-quick') || 'all';
            document.querySelectorAll('#accFilterPills .pill').forEach(function (x) {
                x.classList.toggle('active', x.getAttribute('data-acc-filter') === accFilter);
            });
            renderAccounts();
        });
    });

    var searchEl = document.getElementById('searchInput');
    if (searchEl) searchEl.addEventListener('input', function () { searchTerm = searchEl.value.trim().toLowerCase(); renderAll(); });

    var sortEl = document.getElementById('sortSelect');
    if (sortEl) sortEl.addEventListener('change', function () { sortBy = sortEl.value; renderAll(); });

    var accSearchEl = document.getElementById('accSearchInput');
    if (accSearchEl) accSearchEl.addEventListener('input', function () { accSearch = accSearchEl.value.trim().toLowerCase(); renderAccounts(); });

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
            } else if (act === 'open_break') {
                openBreakModal(w);
            } else if (act === 'edit') {
                openModal(w);
            } else if (act === 'delete') {
                if (confirm('Hapus world ' + w.world_name + ' dari daftar farming?')) {
                    apiCall({ action: 'delete', id: id });
                }
            }
        });
    }

    if (accGridEl) {
        accGridEl.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-acc-act]');
            if (!btn) return;
            var act = btn.getAttribute('data-acc-act');
            var id = Number(btn.getAttribute('data-id'));
            var a = accounts.find(function (item) { return item.id === id; });
            if (!a) return;

            if (act === 'lvlup') {
                apiCall({ action: 'acc_level_up', id: id });
            } else if (act === 'edit') {
                openAccountModal(a);
            } else if (act === 'delete') {
                if (confirm('Hapus akun ' + a.nick + ' (Lv.' + a.level + ')?')) {
                    apiCall({ action: 'acc_delete', id: id });
                }
            }
        });
    }

    // ==================== 9. MODALS ====================
    var fPreset = document.getElementById('fPreset');
    var fFarmable = document.getElementById('fFarmable');
    var fDurDays = document.getElementById('fDurDays');
    var fDurHours = document.getElementById('fDurHours');
    var fDurMins = document.getElementById('fDurMins');
    var fDurSecs = document.getElementById('fDurSecs');
    var fPlantMode = document.getElementById('fPlantMode');
    var remWrap = document.getElementById('remainingWrap');
    var optKeep = document.getElementById('optKeep');

    function setDurationInputs(totalSeconds) {
        var s = Math.max(1, Math.floor(totalSeconds));
        fDurDays.value = Math.floor(s / 86400);
        fDurHours.value = Math.floor((s % 86400) / 3600);
        fDurMins.value = Math.floor((s % 3600) / 60);
        if (fDurSecs) fDurSecs.value = s % 60;
    }

    if (fPreset) {
        fPreset.addEventListener('change', function () {
            var key = fPreset.value;
            var pr = PRESETS[key];
            if (pr && key !== 'custom') {
                fFarmable.value = pr.label;
                setDurationInputs(pr.seconds || (pr.minutes * 60));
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
        populateWorkerSelects();
        document.getElementById('modalTitle').textContent = world ? 'Edit World — ' + world.world_name : 'Tambah World Farming';
        document.getElementById('fId').value = world ? world.id : '';
        document.getElementById('fWorldName').value = world ? world.world_name : '';
        document.getElementById('fTreeCount').value = world ? world.tree_count : 2600;
        document.getElementById('fNotes').value = world ? (world.notes || '') : '';
        document.getElementById('fWorkerSelect').value = world && world.worker_account_id ? String(world.worker_account_id) : '';
        document.getElementById('fWorkerNick').value = world && !world.worker_account_id ? (world.worker_nick || '') : '';

        if (world) {
            fPreset.value = PRESETS[world.preset_key] ? world.preset_key : 'custom';
            fFarmable.value = world.farmable;
            setDurationInputs(world.duration_seconds || ((world.duration_minutes || 1440) * 60));
            optKeep.hidden = false;
            fPlantMode.value = 'keep';
        } else {
            fPreset.value = 'ftank';
            fFarmable.value = PRESETS.ftank ? PRESETS.ftank.label : 'Fish Tank (FTank)';
            setDurationInputs(PRESETS.ftank ? PRESETS.ftank.seconds : 75350);
            optKeep.hidden = true;
            fPlantMode.value = 'now';
        }
        remWrap.hidden = fPlantMode.value !== 'remaining';
        modalEl.hidden = false;
        setTimeout(function () { document.getElementById('fWorldName').focus(); }, 40);
    }

    function openBreakModal(world) {
        if (!breakModalEl) return;
        populateWorkerSelects();
        document.getElementById('bWorldId').value = world.id;
        document.getElementById('breakModalTitle').textContent = 'Mulai Break — ' + world.world_name;
        document.getElementById('bWorkerSelect').value = world.worker_account_id ? String(world.worker_account_id) : '';
        document.getElementById('bWorkerNick').value = !world.worker_account_id ? (world.worker_nick || '') : '';
        breakModalEl.hidden = false;
    }

    var aLevelInput = document.getElementById('aLevel');
    var aLevelHint = document.getElementById('aLevelHint');
    function syncLevelHint() {
        if (!aLevelInput || !aLevelHint) return;
        var lvl = Number(aLevelInput.value || 1);
        if (lvl >= 10) {
            aLevelHint.classList.add('is-ready');
            aLevelHint.innerHTML = 'Level ' + lvl + ' (&ge;10) &rarr; Status otomatis <strong>READY FARM</strong> dan bisa langsung dijadikan akun kerja!';
        } else {
            aLevelHint.classList.remove('is-ready');
            aLevelHint.innerHTML = 'Level ' + lvl + ' (&lt;10) &rarr; Status otomatis <strong>GRINDING</strong> (harus naik ke Lv.10 dulu sebelum bisa kerja).';
        }
    }
    if (aLevelInput) aLevelInput.addEventListener('input', syncLevelHint);

    function openAccountModal(acc) {
        if (!accModalEl) return;
        document.getElementById('accModalTitle').textContent = acc ? 'Edit Akun — ' + acc.nick : 'Tambah Akun Farm';
        document.getElementById('aId').value = acc ? acc.id : '';
        document.getElementById('aNick').value = acc ? acc.nick : '';
        document.getElementById('aLevel').value = acc ? acc.level : 1;
        document.getElementById('aNotes').value = acc ? (acc.notes || '') : '';
        syncLevelHint();
        accModalEl.hidden = false;
        setTimeout(function () { document.getElementById('aNick').focus(); }, 40);
    }

    function openDiscordModal() {
        if (!discordModalEl) return;
        var inp = document.getElementById('dWebhookUrl');
        if (inp) inp.value = savedDiscordWebhook || '';
        discordModalEl.hidden = false;
        setTimeout(function () { if (inp) inp.focus(); }, 40);
    }

    function closeAllModals() {
        if (modalEl) modalEl.hidden = true;
        if (breakModalEl) breakModalEl.hidden = true;
        if (accModalEl) accModalEl.hidden = true;
        if (discordModalEl) discordModalEl.hidden = true;
    }

    var bindClick = function (id, fn) { var el = document.getElementById(id); if (el) el.addEventListener('click', fn); };
    bindClick('btnAddWorld', function () { openModal(null); });
    bindClick('btnAddAccount', function () { openAccountModal(null); });
    bindClick('btnAddAccount2', function () { openAccountModal(null); });
    bindClick('btnDiscordSettings', openDiscordModal);
    bindClick('modalClose', closeAllModals);
    bindClick('modalCancel', closeAllModals);
    bindClick('breakClose', closeAllModals);
    bindClick('breakCancel', closeAllModals);
    bindClick('accClose', closeAllModals);
    bindClick('accCancel', closeAllModals);
    bindClick('discordClose', closeAllModals);
    bindClick('discordCancel', closeAllModals);

    [modalEl, breakModalEl, accModalEl, discordModalEl].forEach(function (m) {
        if (m) m.addEventListener('click', function (e) { if (e.target === m) closeAllModals(); });
    });

    var btnTestDiscord = document.getElementById('btnTestDiscord');
    if (btnTestDiscord) {
        btnTestDiscord.addEventListener('click', function () {
            var url = (document.getElementById('dWebhookUrl').value || '').trim();
            apiCall({ action: 'test_discord', discord_webhook: url });
        });
    }

    if (discordFormEl) {
        discordFormEl.addEventListener('submit', function (e) {
            e.preventDefault();
            var url = (document.getElementById('dWebhookUrl').value || '').trim();
            apiCall({ action: 'save_discord', discord_webhook: url })
                .then(function (res) { if (res && res.ok) closeAllModals(); });
        });
    }

    if (formEl) {
        formEl.addEventListener('submit', function (e) {
            e.preventDefault();
            var idVal = document.getElementById('fId').value;
            var durSec = (Number(fDurDays.value || 0) * 86400)
                + (Number(fDurHours.value || 0) * 3600)
                + (Number(fDurMins.value || 0) * 60)
                + Number((fDurSecs && fDurSecs.value) || 0);
            var remSec = (Number(document.getElementById('fRemDays').value || 0) * 86400)
                + (Number(document.getElementById('fRemHours').value || 0) * 3600)
                + (Number(document.getElementById('fRemMins').value || 0) * 60)
                + Number((document.getElementById('fRemSecs') && document.getElementById('fRemSecs').value) || 0);

            apiCall({
                action: idVal ? 'update' : 'create',
                id: idVal ? Number(idVal) : undefined,
                world_name: document.getElementById('fWorldName').value.trim(),
                tree_count: Number(document.getElementById('fTreeCount').value || 0),
                preset_key: fPreset.value,
                farmable: fFarmable.value.trim(),
                duration_seconds: Math.max(1, durSec),
                duration_minutes: Math.max(1, Math.round(durSec / 60)),
                plant_mode: fPlantMode.value,
                remaining_seconds: Math.max(0, remSec),
                worker_account_id: document.getElementById('fWorkerSelect').value || null,
                worker_nick: document.getElementById('fWorkerNick').value.trim(),
                notes: document.getElementById('fNotes').value.trim()
            }).then(function (res) { if (res && res.ok) closeAllModals(); });
        });
    }

    if (breakFormEl) {
        breakFormEl.addEventListener('submit', function (e) {
            e.preventDefault();
            apiCall({
                action: 'start_break',
                id: Number(document.getElementById('bWorldId').value),
                worker_account_id: document.getElementById('bWorkerSelect').value || null,
                worker_nick: document.getElementById('bWorkerNick').value.trim()
            }).then(function (res) { if (res && res.ok) closeAllModals(); });
        });
    }

    if (accFormEl) {
        accFormEl.addEventListener('submit', function (e) {
            e.preventDefault();
            var idVal = document.getElementById('aId').value;
            apiCall({
                action: idVal ? 'acc_update' : 'acc_create',
                id: idVal ? Number(idVal) : undefined,
                nick: document.getElementById('aNick').value.trim(),
                level: Number(document.getElementById('aLevel').value || 1),
                notes: document.getElementById('aNotes').value.trim()
            }).then(function (res) { if (res && res.ok) closeAllModals(); });
        });
    }

    function rebuildPresetSelect() {
        var sel = document.getElementById('fPreset');
        if (!sel) return;
        var prev = sel.value;
        var html = '';
        Object.keys(PRESETS).forEach(function (k) {
            var pr = PRESETS[k];
            html += '<option value="' + escHtml(k) + '" data-minutes="' + (pr.minutes || 0) + '" data-label="' + escHtml(pr.label) + '">'
                + escHtml(pr.label) + ' (' + escHtml(pr.tag || '') + ')</option>';
        });
        sel.innerHTML = html;
        if (prev && PRESETS[prev]) sel.value = prev;
    }

    function renderAdminPresets() {
        var container = document.getElementById('presetAdminList');
        if (!container) return;
        var keys = Object.keys(PRESETS).filter(function (k) { return k !== 'custom'; });
        container.innerHTML = keys.map(function (k) {
            var pr = PRESETS[k];
            var s = Math.max(1, Number(pr.seconds || (pr.minutes * 60) || 60));
            var d = Math.floor(s / 86400);
            var h = Math.floor((s % 86400) / 3600);
            var m = Math.floor((s % 3600) / 60);
            var sec = s % 60;
            return '<div class="preset-row" data-pkey="' + escHtml(k) + '">'
                + '<div class="preset-row-meta">'
                + '  <span class="preset-key-tag"><span class="seed-dot" style="background:' + escHtml(pr.color || '#22C55E') + '"></span>' + escHtml(k) + ' &middot; ' + escHtml(pr.tag || '') + '</span>'
                + '  <input type="text" class="pr-label" value="' + escHtml(pr.label) + '" maxlength="80">'
                + '</div>'
                + '<div class="dur-grid dur-grid-4">'
                + '  <div class="dur-box"><input type="number" class="pr-d" min="0" max="365" value="' + d + '"><span>H</span></div>'
                + '  <div class="dur-box"><input type="number" class="pr-h" min="0" max="23" value="' + h + '"><span>J</span></div>'
                + '  <div class="dur-box"><input type="number" class="pr-m" min="0" max="59" value="' + m + '"><span>M</span></div>'
                + '  <div class="dur-box"><input type="number" class="pr-s" min="0" max="59" value="' + sec + '"><span>D</span></div>'
                + '</div>'
                + '<div class="preset-row-actions">'
                + '  <button type="button" class="btn btn-primary btn-sm" data-pr-act="save">Simpan</button>'
                + '  <button type="button" class="btn btn-danger-ghost btn-sm" data-pr-act="delete">&times;</button>'
                + '</div>'
                + '</div>';
        }).join('');
    }

    var presetAdminList = document.getElementById('presetAdminList');
    if (presetAdminList) {
        presetAdminList.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-pr-act]');
            if (!btn) return;
            var row = btn.closest('.preset-row');
            if (!row) return;
            var key = row.getAttribute('data-pkey');
            var act = btn.getAttribute('data-pr-act');

            if (act === 'delete') {
                if (confirm('Hapus preset seed "' + key + '"?')) {
                    apiCall({ action: 'preset_delete', preset_key: key });
                }
                return;
            }

            if (act === 'save') {
                var label = row.querySelector('.pr-label').value.trim();
                var durSec = (Number(row.querySelector('.pr-d').value || 0) * 86400)
                    + (Number(row.querySelector('.pr-h').value || 0) * 3600)
                    + (Number(row.querySelector('.pr-m').value || 0) * 60)
                    + Number(row.querySelector('.pr-s').value || 0);
                var syncEl = document.getElementById('presetSyncWorlds');
                apiCall({
                    action: 'preset_save',
                    preset_key: key,
                    label: label,
                    duration_seconds: Math.max(1, durSec),
                    color: (PRESETS[key] && PRESETS[key].color) || '#22C55E',
                    sync_worlds: syncEl ? syncEl.checked : false
                });
            }
        });
    }

    var presetAddForm = document.getElementById('presetAddForm');
    if (presetAddForm) {
        presetAddForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var durSec = (Number(document.getElementById('pNewD').value || 0) * 86400)
                + (Number(document.getElementById('pNewH').value || 0) * 3600)
                + (Number(document.getElementById('pNewM').value || 0) * 60)
                + Number(document.getElementById('pNewS').value || 0);
            apiCall({
                action: 'preset_save',
                preset_key: document.getElementById('pNewKey').value.trim(),
                label: document.getElementById('pNewLabel').value.trim(),
                duration_seconds: Math.max(1, durSec),
                color: document.getElementById('pNewColor').value || '#22C55E',
                sync_worlds: false
            }).then(function (res) {
                if (res && res.ok) presetAddForm.reset();
            });
        });
    }

    // Initial load
    apiCall(null);
    tickClockAndTimers();
})();
