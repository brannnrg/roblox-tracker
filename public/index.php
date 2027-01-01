<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
start_app_session();

$user         = current_user();
$csrf         = csrf_token();
$presets      = farm_presets();
$flashError   = (string) ($_SESSION['flash_error'] ?? '');
$flashSuccess = (string) ($_SESSION['flash_success'] ?? '');
$authTab      = (string) ($_SESSION['auth_tab'] ?? 'login');
unset($_SESSION['flash_error'], $_SESSION['flash_success'], $_SESSION['auth_tab']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>GROWBLOX — World Farming Tracker</title>
    <meta name="description" content="Catat world farming Growtopia & Growblox per akun: hitung otomatis waktu plant, panen real-time, dan status world ready.">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/style.css?v=2">
</head>
<body>

<div class="bg-grid" aria-hidden="true"></div>
<div class="bg-glow bg-glow-1" aria-hidden="true"></div>
<div class="bg-glow bg-glow-2" aria-hidden="true"></div>

<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="/">
            <span class="brand-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 64 64" fill="none">
                    <rect x="16" y="40" width="32" height="12" rx="3" fill="#166534"/>
                    <rect x="29" y="22" width="6" height="20" rx="2" fill="#4ADE80"/>
                    <path d="M32 24 C20 24, 14 16, 16 10 C24 9, 31 15, 32 24 Z" fill="#A3E635"/>
                    <path d="M32 24 C44 24, 50 16, 48 10 C40 9, 33 15, 32 24 Z" fill="#22C55E"/>
                </svg>
            </span>
            <span class="brand-text">
                <strong>GROWBLOX</strong>
                <small>FARM TRACKER</small>
            </span>
        </a>

        <div class="topbar-right">
            <a class="btn btn-ghost btn-sm" href="https://ergigibrani.my.id">&larr; <span class="hide-xs">ergigibrani.my.id</span><span class="show-xs">Profile</span></a>
            <?php if ($user): ?>
                <button type="button" class="btn btn-ghost btn-sm" id="notifToggle" title="Aktifkan notifikasi saat world ready panen">
                    <span class="notif-dot" id="notifDot"></span>
                    <span class="hide-xs" id="notifLabel">Notif Ready</span>
                </button>
                <div class="user-chip" title="<?= esc($user['email']) ?>">
                    <span class="user-avatar"><?= esc(strtoupper(substr($user['username'], 0, 1))) ?></span>
                    <span class="user-name">@<?= esc($user['username']) ?></span>
                </div>
                <form action="/auth.php" method="post" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-outline btn-sm">Keluar</button>
                </form>
            <?php endif ?>
        </div>
    </div>
</header>

<main class="wrap main-stage">
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-error"><?= esc($flashError) ?></div>
    <?php endif ?>
    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success"><?= esc($flashSuccess) ?></div>
    <?php endif ?>

    <?php if (! $user): ?>
        <!-- ==================== LANDING + AUTH (BELUM LOGIN) ==================== -->
        <section class="auth-hero">
            <div class="auth-pitch">
                <div class="pill-live"><span class="pulse-dot"></span> GROWTOPIA &amp; GROWBLOX FARMING CONSOLE</div>
                <h1>Pantau Semua World Farm Kamu Secara Real-Time.</h1>
                <p class="pitch-lead">
                    Catat setiap world farming, waktu tanam (<em>plant</em>), estimasi panen otomatis dengan
                    hitung mundur per detik, dan lihat langsung world mana saja yang sudah <strong>READY PANEN</strong>.
                </p>

                <div class="feature-grid">
                    <div class="feat-item">
                        <div class="feat-badge">01</div>
                        <div>
                            <strong>Private Per Akun</strong>
                            <span>Tiap akun punya daftar world &amp; catatan farming masing-masing.</span>
                        </div>
                    </div>
                    <div class="feat-item">
                        <div class="feat-badge">02</div>
                        <div>
                            <strong>Preset Bibit Akurat</strong>
                            <span>Laser Grid, Chand, Pepper, FTank, Sorcerer, Science Station &amp; Custom.</span>
                        </div>
                    </div>
                    <div class="feat-item">
                        <div class="feat-badge">03</div>
                        <div>
                            <strong>1-Klik Plant &amp; Panen</strong>
                            <span>Reset timer tanam ulang atau tandai selesai panen dalam satu klik.</span>
                        </div>
                    </div>
                    <div class="feat-item">
                        <div class="feat-badge">04</div>
                        <div>
                            <strong>Notifikasi Ready</strong>
                            <span>Filter instan world siap panen + peringatan otomatis saat timer 00:00:00.</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="auth-panel">
                <div class="auth-tabs" role="tablist">
                    <button type="button" class="auth-tab <?= $authTab === 'login' ? 'active' : '' ?>" data-auth-tab="login">Masuk</button>
                    <button type="button" class="auth-tab <?= $authTab === 'register' ? 'active' : '' ?>" data-auth-tab="register">Daftar Akun</button>
                </div>

                <!-- Form Login -->
                <form action="/auth.php" method="post" class="auth-form <?= $authTab === 'login' ? 'active' : '' ?>" id="formLogin">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                    <input type="hidden" name="action" value="login">

                    <div class="field">
                        <label for="login_identity">Username atau Email</label>
                        <input id="login_identity" type="text" name="identity" placeholder="Contoh: ergi atau email@domain.com" required autocomplete="username">
                    </div>

                    <div class="field">
                        <label for="login_password">Password</label>
                        <input id="login_password" type="password" name="password" placeholder="Masukkan password" required autocomplete="current-password">
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Masuk ke Farm Console &rarr;</button>
                </form>

                <!-- Form Register -->
                <form action="/auth.php" method="post" class="auth-form <?= $authTab === 'register' ? 'active' : '' ?>" id="formRegister">
                    <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                    <input type="hidden" name="action" value="register">

                    <div class="field">
                        <label for="reg_username">Username</label>
                        <input id="reg_username" type="text" name="username" placeholder="Contoh: ergifarm" required minlength="3" maxlength="32" autocomplete="username">
                    </div>

                    <div class="field">
                        <label for="reg_email">Email</label>
                        <input id="reg_email" type="email" name="email" placeholder="nama@domain.com" required maxlength="150" autocomplete="email">
                    </div>

                    <div class="field">
                        <label for="reg_password">Password (min. 6 karakter)</label>
                        <input id="reg_password" type="password" name="password" placeholder="Minimal 6 karakter" required minlength="6" autocomplete="new-password">
                    </div>

                    <div class="field">
                        <label for="reg_confirm">Konfirmasi Password</label>
                        <input id="reg_confirm" type="password" name="password_confirm" placeholder="Ulangi password" required minlength="6" autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Buat Akun &amp; Mulai Catat &rarr;</button>
                </form>
            </div>
        </section>

    <?php else: ?>
        <!-- ==================== FARMING DASHBOARD (SUDAH LOGIN) ==================== -->
        <section class="dash-head">
            <div>
                <div class="pill-live"><span class="pulse-dot"></span> LIVE TIMER &middot; <span id="liveClock">--:--:-- WIB</span></div>
                <h1>World Farming Dashboard</h1>
                <p class="dash-sub">Catatan private milik <strong>@<?= esc($user['username']) ?></strong> &mdash; pantau kapan plant, kapan panen, dan world yang siap dipanen.</p>
            </div>
            <div class="dash-actions">
                <button type="button" class="btn btn-primary" id="btnAddWorld">+ Tambah World</button>
            </div>
        </section>

        <!-- 4 Live KPI Cards -->
        <section class="kpi-grid">
            <div class="kpi-card kpi-ready" data-quick-filter="ready">
                <div class="kpi-top">
                    <span>READY PANEN</span>
                    <span class="kpi-tag tag-ready">SIAP!</span>
                </div>
                <div class="kpi-val" id="statReady">0</div>
                <div class="kpi-foot">World siap dipanen sekarang</div>
            </div>

            <div class="kpi-card kpi-growing" data-quick-filter="growing">
                <div class="kpi-top">
                    <span>SEDANG TUMBUH</span>
                    <span class="kpi-tag tag-growing">GROWING</span>
                </div>
                <div class="kpi-val" id="statGrowing">0</div>
                <div class="kpi-foot" id="statNextHarvest">Belum ada timer aktif</div>
            </div>

            <div class="kpi-card kpi-empty" data-quick-filter="empty">
                <div class="kpi-top">
                    <span>SIAP PLANT</span>
                    <span class="kpi-tag tag-empty">KOSONG</span>
                </div>
                <div class="kpi-val" id="statEmpty">0</div>
                <div class="kpi-foot">World kosong siap ditanam</div>
            </div>

            <div class="kpi-card" data-quick-filter="all">
                <div class="kpi-top">
                    <span>TOTAL WORLD</span>
                    <span class="kpi-tag">TRACKED</span>
                </div>
                <div class="kpi-val" id="statTotal">0</div>
                <div class="kpi-foot" id="statTrees">0 pohon tercatat</div>
            </div>
        </section>

        <!-- Filter Pills + Search + Sort -->
        <section class="controls-bar">
            <div class="filter-pills" id="filterPills" role="tablist">
                <button type="button" class="pill active" data-filter="all">Semua</button>
                <button type="button" class="pill" data-filter="ready">Ready Panen</button>
                <button type="button" class="pill" data-filter="growing">Sedang Tumbuh</button>
                <button type="button" class="pill" data-filter="empty">Siap Plant</button>
            </div>

            <div class="search-sort">
                <input type="text" id="searchInput" placeholder="Cari nama world / bibit..." aria-label="Cari world">
                <select id="sortSelect" aria-label="Urutkan world">
                    <option value="soonest">Urut: Terdekat Panen</option>
                    <option value="name">Urut: Nama World A-Z</option>
                    <option value="newest">Urut: Terbaru Ditambah</option>
                </select>
            </div>
        </section>

        <!-- World Cards Grid -->
        <section class="worlds-grid" id="worldsGrid">
            <div class="empty-box">Memuat data world farming...</div>
        </section>

        <!-- Modal Tambah / Edit World -->
        <div class="modal-backdrop" id="worldModal" hidden>
            <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
                <div class="modal-head">
                    <h2 id="modalTitle">Tambah World Farming</h2>
                    <button type="button" class="modal-close" id="modalClose" aria-label="Tutup">&times;</button>
                </div>

                <form id="worldForm">
                    <input type="hidden" id="fId" value="">

                    <div class="form-row">
                        <div class="field">
                            <label for="fWorldName">Nama World</label>
                            <input id="fWorldName" type="text" placeholder="Contoh: FARMERG1" required maxlength="48" style="text-transform:uppercase;">
                        </div>
                        <div class="field">
                            <label for="fTreeCount">Jumlah Pohon / Seed</label>
                            <input id="fTreeCount" type="number" min="0" max="100000" value="2600" placeholder="2600">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="field">
                            <label for="fPreset">Preset Bibit Growtopia</label>
                            <select id="fPreset">
                                <?php foreach ($presets as $k => $pr): ?>
                                    <option value="<?= esc($k) ?>" data-minutes="<?= (int) $pr['minutes'] ?>" data-label="<?= esc($pr['label']) ?>">
                                        <?= esc($pr['label']) ?> (<?= esc($pr['tag']) ?>)
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="fFarmable">Nama Bibit / Item</label>
                            <input id="fFarmable" type="text" placeholder="Laser Grid (LGrid)" required maxlength="80">
                        </div>
                    </div>

                    <div class="field">
                        <label>Durasi Tumbuh Penuh (Hari / Jam / Menit)</label>
                        <div class="dur-grid">
                            <div class="dur-box">
                                <input id="fDurDays" type="number" min="0" max="365" value="3">
                                <span>Hari</span>
                            </div>
                            <div class="dur-box">
                                <input id="fDurHours" type="number" min="0" max="23" value="7">
                                <span>Jam</span>
                            </div>
                            <div class="dur-box">
                                <input id="fDurMins" type="number" min="0" max="59" value="16">
                                <span>Menit</span>
                            </div>
                        </div>
                    </div>

                    <div class="field">
                        <label for="fPlantMode">Status Penanaman Saat Ini</label>
                        <select id="fPlantMode">
                            <option value="now">Tanam Sekarang (mulai hitung dari detik ini)</option>
                            <option value="remaining">Sudah Ditanam (masukkan sisa waktu panen)</option>
                            <option value="empty">Kosong / Siap Plant (belum ditanam)</option>
                            <option value="keep" id="optKeep" hidden>Pertahankan Timer Saat Ini</option>
                        </select>
                    </div>

                    <div class="field" id="remainingWrap" hidden>
                        <label>Sisa Waktu Menuju Panen (Hari / Jam / Menit)</label>
                        <div class="dur-grid">
                            <div class="dur-box">
                                <input id="fRemDays" type="number" min="0" max="365" value="0">
                                <span>Hari</span>
                            </div>
                            <div class="dur-box">
                                <input id="fRemHours" type="number" min="0" max="23" value="12">
                                <span>Jam</span>
                            </div>
                            <div class="dur-box">
                                <input id="fRemMins" type="number" min="0" max="59" value="0">
                                <span>Menit</span>
                            </div>
                        </div>
                    </div>

                    <div class="field">
                        <label for="fNotes">Catatan (opsional)</label>
                        <input id="fNotes" type="text" placeholder="Contoh: Full plat, ada Magplant / pintu sebelah kanan" maxlength="255">
                    </div>

                    <div class="modal-foot">
                        <button type="button" class="btn btn-outline" id="modalCancel">Batal</button>
                        <button type="submit" class="btn btn-primary" id="modalSubmit">Simpan World</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            window.GROWBLOX_CONFIG = {
                csrfToken: <?= json_encode($csrf) ?>,
                presets: <?= json_encode($presets, JSON_UNESCAPED_UNICODE) ?>
            };
        </script>
    <?php endif ?>
</main>

<div class="toast-stack" id="toastStack" aria-live="polite"></div>

<script src="/js/app.js?v=1"></script>
</body>
</html>
