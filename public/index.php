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
    <title>GROWBLOX — World Farming &amp; Account Tracker</title>
    <meta name="description" content="Catat world farming Growtopia & Growblox per akun: hitung otomatis waktu plant, panen real-time, proses break, nick akun kerja, dan tracking akun Lv.10+.">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/css/style.css?v=5">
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
                <button type="button" class="btn btn-ghost btn-sm" id="btnDiscordSettings" title="Atur Discord Webhook untuk notifikasi 24 jam ke HP">
                    <span class="notif-dot" id="discordDot"></span>
                    <span>Discord</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm" id="notifToggle" title="Aktifkan notifikasi & suara saat world ready panen">
                    <span class="notif-dot" id="notifDot"></span>
                    <span class="hide-xs" id="notifLabel">Notif Ready</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm" id="btnTestNotif" title="Tes suara alarm & pop-up notifikasi">
                    <span class="hide-xs">Tes Notif</span><span class="show-xs">Tes</span>
                </button>
                <div class="user-chip" title="<?= esc($user['email']) ?>">
                    <span class="user-avatar"><?= esc(strtoupper(substr($user['username'], 0, 1))) ?></span>
                    <span class="user-name">@<?= esc($user['username']) ?></span>
                    <?php if (($user['role'] ?? 'user') === 'admin'): ?>
                        <span class="admin-pill">ADMIN</span>
                    <?php endif ?>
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
                <h1>Pantau World Farm, Proses Break, &amp; Akun Kerja Kamu.</h1>
                <p class="pitch-lead">
                    Catat setiap world farming, hitung mundur panen real-time, lacak <strong>Proses Break</strong> lengkap dengan
                    <strong>Nick Akun yang sedang kerja</strong>, serta kelola akun <strong>Ready Farm (Lv.10+)</strong> vs yang masih grinding.
                </p>

                <div class="feature-grid">
                    <div class="feat-item">
                        <div class="feat-badge">01</div>
                        <div>
                            <strong>Private Per Akun</strong>
                            <span>Tiap akun login punya daftar world, proses break, &amp; data akun farm sendiri.</span>
                        </div>
                    </div>
                    <div class="feat-item">
                        <div class="feat-badge">02</div>
                        <div>
                            <strong>Siklus Lengkap 4 Status</strong>
                            <span>Ready Panen &rarr; Proses Break (Nick Kerja) &rarr; Siap Plant &rarr; Sedang Tumbuh.</span>
                        </div>
                    </div>
                    <div class="feat-item">
                        <div class="feat-badge">03</div>
                        <div>
                            <strong>Data Akun Lv.10+ Gate</strong>
                            <span>Pisahkan akun baru yang masih grinding (&lt;Lv.10) vs akun Ready Farm (Lv.10+).</span>
                        </div>
                    </div>
                    <div class="feat-item">
                        <div class="feat-badge">04</div>
                        <div>
                            <strong>Preset Bibit &amp; Notif Ready</strong>
                            <span>Laser Grid, Chand, Pepper, FTank, Sorcerer, Custom + notifikasi otomatis.</span>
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
        <!-- ==================== FARMING & ACCOUNT DASHBOARD (SUDAH LOGIN) ==================== -->
        <section class="dash-head">
            <div>
                <div class="pill-live"><span class="pulse-dot"></span> LIVE TIMER &middot; <span id="liveClock">--:--:-- WIB</span></div>
                <h1>Growblox Farm Console</h1>
                <p class="dash-sub">Catatan private milik <strong>@<?= esc($user['username']) ?></strong> &mdash; kelola world panen/break &amp; akun farm Lv.10+.</p>
            </div>
            <div class="dash-actions">
                <button type="button" class="btn btn-outline" id="btnAddAccount">+ Tambah Akun</button>
                <button type="button" class="btn btn-primary" id="btnAddWorld">+ Tambah World</button>
            </div>
        </section>

        <!-- Primary View Tabs: World Farming vs Data Akun Farm -->
        <nav class="main-tabs" role="tablist">
            <button type="button" class="main-tab active" data-main-tab="worlds">
                <span>World Farming</span>
                <span class="tab-count" id="tabWorldCount">0</span>
            </button>
            <button type="button" class="main-tab" data-main-tab="accounts">
                <span>Data Akun Farm</span>
                <span class="tab-count tab-count-lime" id="tabAccReadyCount">0 Ready</span>
            </button>
            <?php if (($user['role'] ?? 'user') === 'admin'): ?>
                <button type="button" class="main-tab" data-main-tab="presets">
                    <span>Preset Seed</span>
                    <span class="tab-count tab-count-admin">ADMIN</span>
                </button>
            <?php endif ?>
        </nav>

        <!-- ==================== TAB 1: WORLD FARMING ==================== -->
        <div id="viewWorlds">
            <section class="kpi-grid">
                <div class="kpi-card kpi-ready" data-quick-filter="ready">
                    <div class="kpi-top">
                        <span>READY PANEN</span>
                        <span class="kpi-tag tag-ready">SIAP!</span>
                    </div>
                    <div class="kpi-val" id="statReady">0</div>
                    <div class="kpi-foot">World siap dipanen sekarang</div>
                </div>

                <div class="kpi-card kpi-breaking" data-quick-filter="breaking">
                    <div class="kpi-top">
                        <span>PROSES BREAK</span>
                        <span class="kpi-tag tag-breaking">BREAKING</span>
                    </div>
                    <div class="kpi-val" id="statBreaking">0</div>
                    <div class="kpi-foot" id="statBreakingWorkers">Belum ada yang break</div>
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
                    <div class="kpi-foot" id="statTrees">0 pohon tercatat</div>
                </div>
            </section>

            <section class="controls-bar">
                <div class="filter-pills" id="filterPills" role="tablist">
                    <button type="button" class="pill active" data-filter="all">Semua</button>
                    <button type="button" class="pill" data-filter="ready">Ready Panen</button>
                    <button type="button" class="pill" data-filter="breaking">Proses Break</button>
                    <button type="button" class="pill" data-filter="growing">Sedang Tumbuh</button>
                    <button type="button" class="pill" data-filter="empty">Siap Plant</button>
                </div>

                <div class="search-sort">
                    <input type="text" id="searchInput" placeholder="Cari world / bibit / nick..." aria-label="Cari world">
                    <select id="sortSelect" aria-label="Urutkan world">
                        <option value="soonest">Urut: Prioritas (Ready/Break)</option>
                        <option value="name">Urut: Nama World A-Z</option>
                        <option value="newest">Urut: Terbaru Ditambah</option>
                    </select>
                </div>
            </section>

            <section class="worlds-grid" id="worldsGrid">
                <div class="empty-box">Memuat data world farming...</div>
            </section>
        </div>

        <!-- ==================== TAB 2: DATA AKUN FARM (READY LV.10+ vs GRINDING) ==================== -->
        <div id="viewAccounts" hidden>
            <section class="kpi-grid kpi-grid-3">
                <div class="kpi-card kpi-ready" data-acc-quick="ready">
                    <div class="kpi-top">
                        <span>READY FARM (LV.10+)</span>
                        <span class="kpi-tag tag-ready">SIAP KERJA</span>
                    </div>
                    <div class="kpi-val" id="accStatReady">0</div>
                    <div class="kpi-foot">Akun Lv.10+ yang sedang idle</div>
                </div>

                <div class="kpi-card kpi-breaking" data-acc-quick="working">
                    <div class="kpi-top">
                        <span>LAGI KERJA</span>
                        <span class="kpi-tag tag-breaking">WORKING</span>
                    </div>
                    <div class="kpi-val" id="accStatWorking">0</div>
                    <div class="kpi-foot">Sedang ditugaskan di world</div>
                </div>

                <div class="kpi-card kpi-empty" data-acc-quick="grinding">
                    <div class="kpi-top">
                        <span>GRINDING (&lt; LV.10)</span>
                        <span class="kpi-tag tag-empty">BELUM READY</span>
                    </div>
                    <div class="kpi-val" id="accStatGrinding">0</div>
                    <div class="kpi-foot">Harus capai Lv.10 dulu agar bisa kerja</div>
                </div>
            </section>

            <section class="controls-bar">
                <div class="filter-pills" id="accFilterPills" role="tablist">
                    <button type="button" class="pill active" data-acc-filter="all">Semua Akun</button>
                    <button type="button" class="pill" data-acc-filter="ready">Ready Farm (Lv.10+)</button>
                    <button type="button" class="pill" data-acc-filter="working">Lagi Kerja</button>
                    <button type="button" class="pill" data-acc-filter="grinding">Grinding (&lt;Lv.10)</button>
                </div>

                <div class="search-sort">
                    <input type="text" id="accSearchInput" placeholder="Cari nick akun..." aria-label="Cari akun">
                    <button type="button" class="btn btn-primary btn-sm" id="btnAddAccount2">+ Tambah Akun</button>
                </div>
            </section>

            <section class="accounts-grid" id="accountsGrid">
                <div class="empty-box">Memuat data akun farm...</div>
            </section>
        </div>

        <?php if (($user['role'] ?? 'user') === 'admin'): ?>
        <!-- ==================== TAB 3: ADMIN PRESET WAKTU DEFAULT SEED ==================== -->
        <div id="viewPresets" hidden>
            <div class="preset-admin-layout">
                <section class="preset-list-card">
                    <div class="preset-card-head">
                        <div>
                            <h2>Waktu Default Seed (Global)</h2>
                            <p>Ubah durasi default (Hari / Jam / Menit / Detik) langsung dari sini. Semua akun otomatis memakai waktu terbaru.</p>
                        </div>
                        <label class="sync-check">
                            <input type="checkbox" id="presetSyncWorlds" checked>
                            <span>Sinkronkan ke world yang ada</span>
                        </label>
                    </div>
                    <div id="presetAdminList" class="preset-admin-list"></div>
                </section>

                <aside class="preset-add-card">
                    <h3>+ Tambah Preset Seed Baru</h3>
                    <form id="presetAddForm">
                        <div class="field">
                            <label for="pNewKey">Kode Unik (huruf kecil)</label>
                            <input id="pNewKey" type="text" placeholder="Contoh: lgrid_v2" required maxlength="40">
                        </div>
                        <div class="field">
                            <label for="pNewLabel">Nama Seed / Bibit</label>
                            <input id="pNewLabel" type="text" placeholder="Contoh: Laser Grid" required maxlength="80">
                        </div>
                        <div class="field">
                            <label>Durasi Default (Hari / Jam / Mnt / Dtk)</label>
                            <div class="dur-grid dur-grid-4">
                                <div class="dur-box"><input id="pNewD" type="number" min="0" max="365" value="0"><span>H</span></div>
                                <div class="dur-box"><input id="pNewH" type="number" min="0" max="23" value="12"><span>J</span></div>
                                <div class="dur-box"><input id="pNewM" type="number" min="0" max="59" value="0"><span>M</span></div>
                                <div class="dur-box"><input id="pNewS" type="number" min="0" max="59" value="0"><span>D</span></div>
                            </div>
                        </div>
                        <div class="field">
                            <label for="pNewColor">Warna Badge</label>
                            <input id="pNewColor" type="color" value="#22C55E" style="height:38px; padding:4px; cursor:pointer;">
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Tambah Preset Seed</button>
                    </form>
                </aside>
            </div>
        </div>
        <?php endif ?>

        <!-- ==================== MODAL TAMBAH / EDIT WORLD ==================== -->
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
                        <label>Durasi Tumbuh Penuh (Hari / Jam / Menit / Detik)</label>
                        <div class="dur-grid dur-grid-4">
                            <div class="dur-box">
                                <input id="fDurDays" type="number" min="0" max="365" value="0">
                                <span>Hari</span>
                            </div>
                            <div class="dur-box">
                                <input id="fDurHours" type="number" min="0" max="23" value="20">
                                <span>Jam</span>
                            </div>
                            <div class="dur-box">
                                <input id="fDurMins" type="number" min="0" max="59" value="55">
                                <span>Mnt</span>
                            </div>
                            <div class="dur-box">
                                <input id="fDurSecs" type="number" min="0" max="59" value="50">
                                <span>Dtk</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="field">
                            <label for="fPlantMode">Status World Saat Ini</label>
                            <select id="fPlantMode">
                                <option value="now">Tanam Sekarang (mulai hitung)</option>
                                <option value="ready">Ready Panen / Harvest (siap dipanen sekarang)</option>
                                <option value="remaining">Sudah Ditanam (isi sisa waktu)</option>
                                <option value="breaking">Proses Break (sedang di-break)</option>
                                <option value="empty">Kosong / Siap Plant</option>
                                <option value="keep" id="optKeep" hidden>Pertahankan Status Saat Ini</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="fWorkerSelect">Akun Kerja (Ready Lv.10+)</label>
                            <select id="fWorkerSelect">
                                <option value="">-- Tidak ada / Manual --</option>
                            </select>
                        </div>
                    </div>

                    <div class="field" id="remainingWrap" hidden>
                        <label>Sisa Waktu Menuju Panen (Hari / Jam / Menit / Detik)</label>
                        <div class="dur-grid dur-grid-4">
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
                                <span>Mnt</span>
                            </div>
                            <div class="dur-box">
                                <input id="fRemSecs" type="number" min="0" max="59" value="0">
                                <span>Dtk</span>
                            </div>
                        </div>
                    </div>

                    <div class="field">
                        <label for="fWorkerNick">Atau Ketik Nick Kerja Manual (opsional)</label>
                        <input id="fWorkerNick" type="text" placeholder="Kosongkan jika sudah pilih dari daftar akun di atas" maxlength="48">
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

        <!-- ==================== MODAL MULAI BREAK (PILIH NICK AKUN KERJA) ==================== -->
        <div class="modal-backdrop" id="breakModal" hidden>
            <div class="modal-card modal-card-sm" role="dialog" aria-modal="true" aria-labelledby="breakModalTitle">
                <div class="modal-head">
                    <h2 id="breakModalTitle">Mulai Proses Break</h2>
                    <button type="button" class="modal-close" id="breakClose" aria-label="Tutup">&times;</button>
                </div>

                <form id="breakForm">
                    <input type="hidden" id="bWorldId" value="">
                    <p class="modal-desc" id="bWorldDesc">Pilih akun <strong>Ready Farm (Lv.10+)</strong> yang akan mengerjakan proses break di world ini.</p>

                    <div class="field">
                        <label for="bWorkerSelect">Pilih Akun Ready Farm (Lv.10+)</label>
                        <select id="bWorkerSelect">
                            <option value="">-- Tanpa akun / Manual --</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="bWorkerNick">Atau Ketik Nick Manual (opsional)</label>
                        <input id="bWorkerNick" type="text" placeholder="Contoh: GrowWorker01" maxlength="48">
                    </div>

                    <div class="modal-foot">
                        <button type="button" class="btn btn-outline" id="breakCancel">Batal</button>
                        <button type="submit" class="btn btn-violet">Mulai Break Sekarang</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== MODAL TAMBAH / EDIT AKUN FARM ==================== -->
        <div class="modal-backdrop" id="accountModal" hidden>
            <div class="modal-card modal-card-sm" role="dialog" aria-modal="true" aria-labelledby="accModalTitle">
                <div class="modal-head">
                    <h2 id="accModalTitle">Tambah Akun Farm</h2>
                    <button type="button" class="modal-close" id="accClose" aria-label="Tutup">&times;</button>
                </div>

                <form id="accountForm">
                    <input type="hidden" id="aId" value="">

                    <div class="form-row">
                        <div class="field">
                            <label for="aNick">Nick / GrowID</label>
                            <input id="aNick" type="text" placeholder="Contoh: BotLGrid01" required minlength="2" maxlength="48">
                        </div>
                        <div class="field">
                            <label for="aLevel">Level Saat Ini</label>
                            <input id="aLevel" type="number" min="1" max="125" value="1" required>
                        </div>
                    </div>

                    <div class="lvl-hint" id="aLevelHint">Level &lt; 10 &rarr; Status otomatis <strong>Grinding</strong> (belum bisa dijadikan akun kerja).</div>

                    <div class="field">
                        <label for="aNotes">Catatan Akun (opsional)</label>
                        <input id="aNotes" type="text" placeholder="Contoh: Pakai Pickaxe / Rayman / akun baru" maxlength="255">
                    </div>

                    <div class="modal-foot">
                        <button type="button" class="btn btn-outline" id="accCancel">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Akun</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== MODAL PENGATURAN DISCORD WEBHOOK ==================== -->
        <div class="modal-backdrop" id="discordModal" hidden>
            <div class="modal-card modal-card-sm" role="dialog" aria-modal="true" aria-labelledby="discordModalTitle">
                <div class="modal-head">
                    <h2 id="discordModalTitle">Notifikasi Discord 24 Jam</h2>
                    <button type="button" class="modal-close" id="discordClose" aria-label="Tutup">&times;</button>
                </div>

                <form id="discordForm">
                    <p class="modal-desc">
                        Tempel <strong>Discord Webhook URL</strong> channel kamu di sini. Server otomatis mengirim notifikasi
                        <strong>READY PANEN!</strong> setiap menit walaupun browser &amp; laptop sedang mati.
                    </p>

                    <div class="field">
                        <label for="dWebhookUrl">Discord Webhook URL</label>
                        <input id="dWebhookUrl" type="url" placeholder="https://discord.com/api/webhooks/..." maxlength="255">
                    </div>

                    <div class="modal-foot" style="justify-content:space-between;">
                        <button type="button" class="btn btn-outline" id="btnTestDiscord">Tes Kirim</button>
                        <div style="display:flex; gap:8px;">
                            <button type="button" class="btn btn-ghost" id="discordCancel">Tutup</button>
                            <button type="submit" class="btn btn-primary">Simpan</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <script>
            window.GROWBLOX_CONFIG = {
                csrfToken: <?= json_encode($csrf) ?>,
                isAdmin: <?= json_encode(($user['role'] ?? 'user') === 'admin') ?>,
                presets: <?= json_encode($presets, JSON_UNESCAPED_UNICODE) ?>
            };
        </script>
    <?php endif ?>
</main>

<div class="toast-stack" id="toastStack" aria-live="polite"></div>

<script src="/js/app.js?v=6"></script>
</body>
</html>
