/**
 * RoPulse — SteamDB Telemetry x Dribbble Motion-UI Engine
 */
(function () {
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var finePointer = window.matchMedia && window.matchMedia('(pointer: fine)').matches;

    // 1. Scroll progress bar
    var progressBar = document.getElementById('scrollProgress');
    window.addEventListener('scroll', function () {
        if (!progressBar) return;
        var y = window.scrollY || document.documentElement.scrollTop;
        var max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
        progressBar.style.width = Math.min(100, (y / max) * 100).toFixed(2) + '%';
    }, { passive: true });

    // 2. Interactive Kinetic Radar Particle Canvas
    var canvas = document.getElementById('radarCanvas');
    if (canvas && !reducedMotion) {
        var ctx = canvas.getContext('2d');
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        var w = 0, h = 0, mx = -999, my = -999;

        function resize() {
            w = window.innerWidth;
            h = window.innerHeight;
            canvas.width = Math.round(w * dpr);
            canvas.height = Math.round(h * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        }
        resize();
        window.addEventListener('resize', resize, { passive: true });
        window.addEventListener('mousemove', function (e) { mx = e.clientX; my = e.clientY; }, { passive: true });

        var nodes = [];
        for (var i = 0; i < 34; i++) {
            nodes.push({
                x: Math.random() * 1400,
                y: Math.random() * 900,
                vx: (Math.random() - 0.5) * 0.35,
                vy: (Math.random() - 0.5) * 0.35,
                r: 1.3 + Math.random() * 1.4
            });
        }

        (function tick() {
            ctx.clearRect(0, 0, w, h);
            for (var i = 0; i < nodes.length; i++) {
                var n = nodes[i];
                n.x += n.vx;
                n.y += n.vy;
                if (n.x < 0 || n.x > w) n.vx *= -1;
                if (n.y < 0 || n.y > h) n.vy *= -1;

                var dx = n.x - mx;
                var dy = n.y - my;
                var dist = Math.sqrt(dx * dx + dy * dy);
                if (dist < 170) {
                    ctx.beginPath();
                    ctx.moveTo(n.x, n.y);
                    ctx.lineTo(mx, my);
                    ctx.strokeStyle = 'rgba(210, 255, 0, ' + ((1 - dist / 170) * 0.22).toFixed(3) + ')';
                    ctx.lineWidth = 1;
                    ctx.stroke();
                }

                ctx.beginPath();
                ctx.arc(n.x, n.y, n.r, 0, Math.PI * 2);
                ctx.fillStyle = dist < 170 ? 'rgba(210, 255, 0, 0.7)' : 'rgba(56, 189, 248, 0.24)';
                ctx.fill();
            }
            window.requestAnimationFrame(tick);
        })();
    }

    // 3. Rolling Odometer Count-Up for KPIs
    if (!reducedMotion) {
        document.querySelectorAll('[data-countup]').forEach(function (el) {
            var target = parseInt(el.getAttribute('data-countup') || '0', 10);
            if (!target || isNaN(target)) return;
            var start = performance.now();
            var duration = 850;
            function step(now) {
                var p = Math.min(1, (now - start) / duration);
                var eased = 1 - Math.pow(1 - p, 3);
                el.textContent = Math.round(target * eased).toLocaleString('en-US');
                if (p < 1) window.requestAnimationFrame(step);
            }
            window.requestAnimationFrame(step);
        });
    }

    // 4. 3D Tilt + Cursor Spotlight on Podium Cards, KPI Cards & Leaderboard Rows
    if (finePointer && !reducedMotion) {
        document.querySelectorAll('[data-tilt]').forEach(function (card) {
            card.addEventListener('mousemove', function (e) {
                var r = card.getBoundingClientRect();
                var px = (e.clientX - r.left) / r.width;
                var py = (e.clientY - r.top) / r.height;
                card.style.setProperty('--cx', (px * 100).toFixed(1) + '%');
                card.style.setProperty('--cy', (py * 100).toFixed(1) + '%');
                card.style.setProperty('--spot', '1');
                var rx = (0.5 - py) * 7;
                var ry = (px - 0.5) * 7;
                card.style.transform = 'perspective(850px) rotateX(' + rx.toFixed(2) + 'deg) rotateY(' + ry.toFixed(2) + 'deg)';
            }, { passive: true });
            card.addEventListener('mouseleave', function () {
                card.style.setProperty('--spot', '0');
                card.style.transform = '';
            });
        });

        document.querySelectorAll('.map-row').forEach(function (row) {
            row.addEventListener('mousemove', function (e) {
                var r = row.getBoundingClientRect();
                row.style.setProperty('--cx', (((e.clientX - r.left) / r.width) * 100).toFixed(1) + '%');
                row.style.setProperty('--cy', (((e.clientY - r.top) / r.height) * 100).toFixed(1) + '%');
                row.style.setProperty('--spot', '1');
            }, { passive: true });
            row.addEventListener('mouseleave', function () {
                row.style.setProperty('--spot', '0');
            });
        });
    }

    // 5. Sync Live button spin feedback
    var syncForm = document.getElementById('syncForm');
    var syncBtn = document.getElementById('syncBtn');
    if (syncForm && syncBtn) {
        syncForm.addEventListener('submit', function () {
            syncBtn.classList.add('is-syncing');
            syncBtn.querySelector('span:last-child').textContent = 'Syncing...';
        });
    }

    // 6. Sliding Segmented Sort Tabs + Live Search Filter
    var sortTabs = document.getElementById('sortTabs');
    var sortSlider = document.getElementById('sortSlider');
    var board = document.getElementById('mapBoard');
    var searchInput = document.getElementById('mapSearch');

    function moveSlider(btn) {
        if (!sortSlider || !sortTabs || !btn) return;
        var br = sortTabs.getBoundingClientRect();
        var pr = btn.getBoundingClientRect();
        sortSlider.style.width = pr.width.toFixed(1) + 'px';
        sortSlider.style.height = pr.height.toFixed(1) + 'px';
        sortSlider.style.transform = 'translate(' + (pr.left - br.left - 4).toFixed(1) + 'px, ' + (pr.top - br.top - 4).toFixed(1) + 'px)';
    }

    if (sortTabs) {
        var initBtn = sortTabs.querySelector('.seg-btn.active');
        setTimeout(function () { moveSlider(initBtn); }, 50);
        window.addEventListener('resize', function () { moveSlider(sortTabs.querySelector('.seg-btn.active')); }, { passive: true });

        sortTabs.querySelectorAll('.seg-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                sortTabs.querySelectorAll('.seg-btn').forEach(function (b) { b.classList.toggle('active', b === btn); });
                moveSlider(btn);
                var mode = btn.getAttribute('data-sort');
                if (!board) return;
                var rows = Array.prototype.slice.call(board.querySelectorAll('.map-row'));
                rows.sort(function (a, b) {
                    if (mode === 'visits') {
                        return Number(b.getAttribute('data-visits-num')) - Number(a.getAttribute('data-visits-num'));
                    }
                    if (mode === 'rating') {
                        return Number(b.getAttribute('data-rating-num')) - Number(a.getAttribute('data-rating-num'));
                    }
                    if (mode === 'trending') {
                        var ta = a.getAttribute('data-sort-tag') === 'top-trending' ? 1 : 0;
                        var tb = b.getAttribute('data-sort-tag') === 'top-trending' ? 1 : 0;
                        if (tb !== ta) return tb - ta;
                    }
                    return Number(b.getAttribute('data-playing-num')) - Number(a.getAttribute('data-playing-num'));
                });
                rows.forEach(function (r, idx) {
                    r.style.setProperty('--ri', String(idx));
                    board.appendChild(r);
                });
            });
        });
    }

    if (searchInput && board) {
        searchInput.addEventListener('input', function () {
            var q = searchInput.value.trim().toLowerCase();
            board.querySelectorAll('.map-row').forEach(function (row) {
                var n = row.getAttribute('data-name-lower') || '';
                var c = row.getAttribute('data-creator-lower') || '';
                row.classList.toggle('is-hidden', q !== '' && n.indexOf(q) === -1 && c.indexOf(q) === -1);
            });
        });
    }

    // 7. Spring Slide-Over Telemetry Drawer + SVG Area Chart
    var drawer = document.getElementById('inspectorDrawer');
    var backdrop = document.getElementById('drawerBackdrop');
    var closeBtn = document.getElementById('drawerClose');
    var copyIdBtn = document.getElementById('dCopyId');
    var activePlaceId = '';

    function closeDrawer() {
        if (drawer) {
            drawer.classList.remove('open');
            drawer.setAttribute('aria-hidden', 'true');
        }
        if (backdrop) {
            backdrop.classList.remove('open');
            backdrop.setAttribute('aria-hidden', 'true');
        }
    }

    function renderAreaChart(svg, values) {
        if (!svg) return;
        if (!Array.isArray(values) || values.length < 2) values = [10, 12, 11, 14, 15];
        var min = Math.min.apply(null, values);
        var max = Math.max.apply(null, values);
        var span = Math.max(1, max - min);
        var W = 380, H = 140, pad = 12;
        var step = (W - pad * 2) / (values.length - 1);
        var pts = values.map(function (v, i) {
            var x = pad + i * step;
            var y = H - pad - ((v - min) / span) * (H - pad * 2);
            return [x, y];
        });
        var line = pts.map(function (p) { return p[0].toFixed(1) + ',' + p[1].toFixed(1); }).join(' ');
        var area = pad + ',' + (H - pad) + ' ' + line + ' ' + (W - pad) + ',' + (H - pad);

        svg.innerHTML =
            '<defs><linearGradient id="ccuGrad" x1="0" y1="0" x2="0" y2="1">' +
            '<stop offset="0%" stop-color="#D2FF00" stop-opacity="0.38"/>' +
            '<stop offset="100%" stop-color="#D2FF00" stop-opacity="0.0"/>' +
            '</linearGradient></defs>' +
            '<polygon points="' + area + '" fill="url(#ccuGrad)"/>' +
            '<polyline points="' + line + '" fill="none" stroke="#D2FF00" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>' +
            '<circle cx="' + pts[pts.length - 1][0].toFixed(1) + '" cy="' + pts[pts.length - 1][1].toFixed(1) + '" r="5" fill="#D2FF00" stroke="#090C12" stroke-width="2"/>';
    }

    document.addEventListener('click', function (e) {
        var item = e.target.closest('.js-open-map');
        if (!item || !drawer) return;

        activePlaceId = item.getAttribute('data-place') || '';
        document.getElementById('dRank').textContent = '#' + (item.getAttribute('data-rank') || '1');
        document.getElementById('dGenre').textContent = item.getAttribute('data-genre') || 'All';
        document.getElementById('dName').textContent = item.getAttribute('data-name') || '';
        document.getElementById('dCreator').textContent = 'by ' + (item.getAttribute('data-creator') || 'Creator');
        document.getElementById('dIcon').src = item.getAttribute('data-icon') || '';
        document.getElementById('dPlaying').textContent = item.getAttribute('data-playing') || '0';
        document.getElementById('dPeak').textContent = item.getAttribute('data-peak') || '0';
        document.getElementById('dVisits').textContent = item.getAttribute('data-visits') || '0';
        document.getElementById('dFavs').textContent = item.getAttribute('data-favorites') || '0';
        document.getElementById('dRating').textContent = item.getAttribute('data-rating') || '0%';
        document.getElementById('dVoteFill').style.width = Math.min(100, Math.max(0, Number(item.getAttribute('data-rating-num') || 0))) + '%';
        document.getElementById('dUp').textContent = '👍 ' + Number(item.getAttribute('data-up') || 0).toLocaleString('en-US');
        document.getElementById('dDown').textContent = '👎 ' + Number(item.getAttribute('data-down') || 0).toLocaleString('en-US');
        document.getElementById('dPlayUrl').href = item.getAttribute('data-url') || '#';
        document.getElementById('dChartPeak').textContent = 'PEAK ' + (item.getAttribute('data-peak') || '0');

        try {
            var hist = JSON.parse(item.getAttribute('data-history') || '[]');
            renderAreaChart(document.getElementById('dAreaChart'), hist);
        } catch (err) {}

        drawer.classList.add('open');
        drawer.setAttribute('aria-hidden', 'false');
        if (backdrop) {
            backdrop.classList.add('open');
            backdrop.setAttribute('aria-hidden', 'false');
        }
    });

    if (copyIdBtn) {
        copyIdBtn.addEventListener('click', function () {
            if (!activePlaceId) return;
            if (navigator.clipboard) navigator.clipboard.writeText(activePlaceId);
            var orig = copyIdBtn.textContent;
            copyIdBtn.textContent = 'Copied!';
            setTimeout(function () { copyIdBtn.textContent = orig; }, 1400);
        });
    }
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (backdrop) backdrop.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); });
})();
