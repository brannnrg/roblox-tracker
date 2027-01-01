<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
start_app_session();

$user = current_user();
if (! $user) {
    json_response(['ok' => false, 'error' => 'Silakan login terlebih dahulu.'], 401);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$userId = $user['id'];

function format_world_row(array $r): array
{
    $nowTs     = time();
    $plantedTs = ! empty($r['planted_at']) ? strtotime((string) $r['planted_at']) : null;
    $harvestTs = ! empty($r['harvest_at']) ? strtotime((string) $r['harvest_at']) : null;
    $breakTs   = ! empty($r['break_started_at']) ? strtotime((string) $r['break_started_at']) : null;

    $computedStatus = 'empty';
    if ($r['status'] === 'breaking') {
        $computedStatus = 'breaking';
    } elseif ($r['status'] === 'growing' && $harvestTs !== null) {
        $computedStatus = ($harvestTs <= $nowTs) ? 'ready' : 'growing';
    }

    $durSec = isset($r['duration_seconds']) && (int) $r['duration_seconds'] > 0
        ? (int) $r['duration_seconds']
        : ((int) $r['duration_minutes'] * 60);

    return [
        'id'                => (int) $r['id'],
        'world_name'        => (string) $r['world_name'],
        'farmable'          => (string) $r['farmable'],
        'preset_key'        => (string) $r['preset_key'],
        'duration_minutes'  => (int) $r['duration_minutes'],
        'duration_seconds'  => $durSec,
        'tree_count'        => (int) $r['tree_count'],
        'status'            => $computedStatus,
        'planted_at'        => $r['planted_at'],
        'harvest_at'        => $r['harvest_at'],
        'planted_ts'        => $plantedTs,
        'harvest_ts'        => $harvestTs,
        'break_started_ts'  => $breakTs,
        'worker_account_id' => $r['worker_account_id'] !== null ? (int) $r['worker_account_id'] : null,
        'worker_nick'       => (string) ($r['joined_worker_nick'] ?? $r['worker_nick'] ?? ''),
        'worker_level'      => isset($r['joined_worker_level']) ? (int) $r['joined_worker_level'] : null,
        'total_harvests'    => (int) $r['total_harvests'],
        'notes'             => (string) ($r['notes'] ?? ''),
    ];
}

function fetch_user_state(int $userId): array
{
    $pdo = db();
    ensure_growblox_schema($pdo);

    $wStmt = $pdo->prepare(
        'SELECT w.*, a.nick AS joined_worker_nick, a.level AS joined_worker_level
         FROM farm_worlds w
         LEFT JOIN farm_accounts a ON a.id = w.worker_account_id AND a.user_id = w.user_id
         WHERE w.user_id = ?
         ORDER BY w.id DESC'
    );
    $wStmt->execute([$userId]);
    $worlds = array_map('format_world_row', $wStmt->fetchAll());

    // Peta akun yang sedang dipakai kerja di world mana
    $workingMap = [];
    foreach ($worlds as $w) {
        if ($w['worker_account_id'] !== null && in_array($w['status'], ['breaking', 'ready', 'growing'], true)) {
            $workingMap[$w['worker_account_id']] = [
                'world_id'   => $w['id'],
                'world_name' => $w['world_name'],
                'status'     => $w['status'],
            ];
        }
    }

    $aStmt = $pdo->prepare('SELECT * FROM farm_accounts WHERE user_id = ? ORDER BY level DESC, id DESC');
    $aStmt->execute([$userId]);
    $accounts = [];
    foreach ($aStmt->fetchAll() as $a) {
        $aid   = (int) $a['id'];
        $lvl   = (int) $a['level'];
        $job   = $workingMap[$aid] ?? null;
        $state = $lvl < 10 ? 'grinding' : ($job ? 'working' : 'ready');

        $accounts[] = [
            'id'            => $aid,
            'nick'          => (string) $a['nick'],
            'level'         => $lvl,
            'is_ready_farm' => $lvl >= 10,
            'state'         => $state, // 'grinding' | 'ready' | 'working'
            'working_world' => $job ? $job['world_name'] : null,
            'notes'         => (string) ($a['notes'] ?? ''),
        ];
    }

    $uStmt = $pdo->prepare('SELECT discord_webhook FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $uRow = $uStmt->fetch();

    return [
        'server_time'     => time(),
        'discord_webhook' => (string) ($uRow['discord_webhook'] ?? ''),
        'presets'         => farm_presets(),
        'worlds'          => $worlds,
        'accounts'        => $accounts,
    ];
}

function resolve_worker(PDO $pdo, int $userId, $rawAccId, string $rawNick): array
{
    $accId = is_numeric($rawAccId) && (int) $rawAccId > 0 ? (int) $rawAccId : null;
    if ($accId !== null) {
        $stmt = $pdo->prepare('SELECT id, nick, level FROM farm_accounts WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$accId, $userId]);
        $acc = $stmt->fetch();
        if (! $acc) {
            json_response(['ok' => false, 'error' => 'Akun farm yang dipilih tidak ditemukan.'], 422);
        }
        if ((int) $acc['level'] < 10) {
            json_response(['ok' => false, 'error' => "Akun {$acc['nick']} masih Lv.{$acc['level']}! Harus grinding sampai minimal Lv.10 dulu sebelum bisa kerja."], 422);
        }
        return [(int) $acc['id'], (string) $acc['nick']];
    }

    $nick = mb_substr(trim($rawNick), 0, 48);
    return [null, $nick !== '' ? $nick : null];
}

// GET /api.php -> kembalikan seluruh worlds & accounts milik user login
if ($method === 'GET') {
    json_response(array_merge(['ok' => true], fetch_user_state($userId)));
}

// POST /api.php -> semua mutasi wajib CSRF
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    if (! is_array($data)) {
        $data = $_POST;
    }

    $csrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $data['csrf_token'] ?? '');
    if (! verify_csrf($csrf)) {
        json_response(['ok' => false, 'error' => 'Token CSRF tidak valid. Muat ulang halaman.'], 403);
    }

    $action  = (string) ($data['action'] ?? '');
    $presets = farm_presets();
    $pdo     = db();

    // ==================== ADMIN ONLY: KELOLA PRESET WAKTU DEFAULT SEED ====================
    if ($action === 'preset_save' || $action === 'preset_delete') {
        if (($user['role'] ?? 'user') !== 'admin') {
            json_response(['ok' => false, 'error' => 'Khusus akun Admin yang dapat mengubah waktu default seed.'], 403);
        }

        if ($action === 'preset_delete') {
            $key = trim((string) ($data['preset_key'] ?? ''));
            if ($key === '' || $key === 'custom') {
                json_response(['ok' => false, 'error' => 'Preset ini tidak dapat dihapus.'], 422);
            }
            $del = $pdo->prepare('DELETE FROM seed_presets WHERE preset_key = ?');
            $del->execute([$key]);
            json_response(array_merge(['ok' => true, 'message' => "Preset seed '{$key}' dihapus."], fetch_user_state($userId)));
        }

        $key   = strtolower(trim((string) ($data['preset_key'] ?? '')));
        $key   = preg_replace('/[^a-z0-9_]/', '_', $key) ?? '';
        $label = trim((string) ($data['label'] ?? ''));
        $sec   = max(1, min(31536000, (int) ($data['duration_seconds'] ?? 0)));
        $color = trim((string) ($data['color'] ?? '#22C55E'));
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $color = '#22C55E';
        }
        $syncExisting = ! empty($data['sync_worlds']);

        if ($key === '' || $key === 'custom' || mb_strlen($key) > 40) {
            json_response(['ok' => false, 'error' => 'Kode preset wajib diisi (huruf kecil/angka/_).'], 422);
        }
        if (mb_strlen($label) < 2 || mb_strlen($label) > 80) {
            json_response(['ok' => false, 'error' => 'Nama bibit wajib 2–80 karakter.'], 422);
        }

        $chk = $pdo->prepare('SELECT id FROM seed_presets WHERE preset_key = ? LIMIT 1');
        $chk->execute([$key]);
        if ($chk->fetch()) {
            $pdo->prepare('UPDATE seed_presets SET label = ?, duration_seconds = ?, color = ? WHERE preset_key = ?')
                ->execute([$label, $sec, $color, $key]);
        } else {
            $maxSort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 10) FROM seed_presets')->fetchColumn();
            $pdo->prepare('INSERT INTO seed_presets (preset_key, label, duration_seconds, color, sort_order) VALUES (?, ?, ?, ?, ?)')
                ->execute([$key, $label, $sec, $color, $maxSort + 1]);
        }

        if ($syncExisting) {
            $mins = max(1, (int) round($sec / 60));
            $pdo->prepare('UPDATE farm_worlds SET farmable = ?, duration_minutes = ?, duration_seconds = ? WHERE preset_key = ?')
                ->execute([$label, $mins, $sec, $key]);
        }

        $tag = format_duration_tag($sec);
        json_response(array_merge([
            'ok'      => true,
            'message' => "Default seed {$label} diperbarui menjadi {$tag}" . ($syncExisting ? ' & disinkronkan ke semua world!' : '!'),
        ], fetch_user_state($userId)));
    }

    // ==================== DISCORD WEBHOOK PER AKUN ====================
    if ($action === 'save_discord') {
        $url = trim((string) ($data['discord_webhook'] ?? ''));
        if ($url !== '' && ! is_valid_discord_webhook($url)) {
            json_response(['ok' => false, 'error' => 'URL Discord Webhook tidak valid. Harus diawali https://discord.com/api/webhooks/...'], 422);
        }
        $pdo->prepare('UPDATE users SET discord_webhook = ? WHERE id = ?')
            ->execute([$url !== '' ? $url : null, $userId]);

        $msg = $url !== ''
            ? 'Discord Webhook tersimpan! Notifikasi otomatis 24 jam aktif.'
            : 'Discord Webhook dihapus / dimatikan.';
        json_response(array_merge(['ok' => true, 'message' => $msg], fetch_user_state($userId)));
    }

    if ($action === 'test_discord') {
        $url = trim((string) ($data['discord_webhook'] ?? ''));
        if ($url === '') {
            $uStmt = $pdo->prepare('SELECT discord_webhook FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $url = (string) (($uStmt->fetch())['discord_webhook'] ?? '');
        }
        if ($url === '') {
            json_response(['ok' => false, 'error' => 'Masukkan URL Discord Webhook terlebih dahulu.'], 422);
        }

        $appUrl = rtrim(env_val('APP_URL', 'https://roblox.ergigibrani.my.id'), '/');
        $embed  = [
            'title'       => 'READY PANEN! — Tes Notifikasi GROWBLOX',
            'description' => "Hai **@{$user['username']}**, Discord Webhook akun kamu berhasil terhubung! Setiap kali ada world matang (00:00:00), notifikasi otomatis masuk ke channel ini 24 jam nonstop.",
            'color'       => 2278750,
            'fields'      => [
                ['name' => 'Akun',      'value' => '@' . $user['username'], 'inline' => true],
                ['name' => 'Status',    'value' => 'WEBHOOK AKTIF',         'inline' => true],
                ['name' => 'Dashboard', 'value' => $appUrl,                 'inline' => false],
            ],
            'footer'      => ['text' => 'GROWBLOX Farm Tracker • Tes Koneksi'],
            'timestamp'   => gmdate('c'),
        ];

        $res = send_discord_webhook($url, $embed);
        if (! $res['ok']) {
            json_response(['ok' => false, 'error' => $res['error']], 400);
        }
        json_response(['ok' => true, 'message' => 'Tes notifikasi berhasil dikirim ke Discord! Cek channel kamu.']);
    }

    // ==================== CRUD DATA AKUN FARM (LVL 10 RULE) ====================
    if ($action === 'acc_create' || $action === 'acc_update') {
        $nick  = trim((string) ($data['nick'] ?? ''));
        $level = max(1, min(125, (int) ($data['level'] ?? 1)));
        $notes = mb_substr(trim((string) ($data['notes'] ?? '')), 0, 255);

        if (mb_strlen($nick) < 2 || mb_strlen($nick) > 48) {
            json_response(['ok' => false, 'error' => 'Nick / GrowID akun wajib 2–48 karakter.'], 422);
        }

        if ($action === 'acc_create') {
            $ins = $pdo->prepare('INSERT INTO farm_accounts (user_id, nick, level, notes) VALUES (?, ?, ?, ?)');
            $ins->execute([$userId, $nick, $level, $notes !== '' ? $notes : null]);
            $msg = $level >= 10
                ? "Akun {$nick} (Lv.{$level}) ditambahkan — status READY FARM!"
                : "Akun {$nick} (Lv.{$level}) ditambahkan — perlu grinding ke Lv.10.";
            json_response(array_merge(['ok' => true, 'message' => $msg], fetch_user_state($userId)));
        }

        $id  = (int) ($data['id'] ?? 0);
        $upd = $pdo->prepare('UPDATE farm_accounts SET nick = ?, level = ?, notes = ? WHERE id = ? AND user_id = ?');
        $upd->execute([$nick, $level, $notes !== '' ? $notes : null, $id, $userId]);
        if ($upd->rowCount() === 0) {
            // Cek apakah memang ada (bisa saja nilai tidak berubah)
            $chk = $pdo->prepare('SELECT id FROM farm_accounts WHERE id = ? AND user_id = ?');
            $chk->execute([$id, $userId]);
            if (! $chk->fetch()) {
                json_response(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 404);
            }
        }
        // Sinkronkan nick di world jika akun sedang bekerja; jika turun < 10 lepas dari world
        if ($level < 10) {
            $pdo->prepare('UPDATE farm_worlds SET worker_account_id = NULL, worker_nick = NULL WHERE worker_account_id = ? AND user_id = ?')
                ->execute([$id, $userId]);
        } else {
            $pdo->prepare('UPDATE farm_worlds SET worker_nick = ? WHERE worker_account_id = ? AND user_id = ?')
                ->execute([$nick, $id, $userId]);
        }

        json_response(array_merge(['ok' => true, 'message' => "Akun {$nick} (Lv.{$level}) diperbarui."], fetch_user_state($userId)));
    }

    if ($action === 'acc_level_up') {
        $id  = (int) ($data['id'] ?? 0);
        $chk = $pdo->prepare('SELECT id, nick, level FROM farm_accounts WHERE id = ? AND user_id = ? LIMIT 1');
        $chk->execute([$id, $userId]);
        $acc = $chk->fetch();
        if (! $acc) {
            json_response(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 404);
        }
        $newLvl = min(125, (int) $acc['level'] + 1);
        $pdo->prepare('UPDATE farm_accounts SET level = ? WHERE id = ? AND user_id = ?')
            ->execute([$newLvl, $id, $userId]);

        $msg = $newLvl === 10
            ? "LEVEL UP! {$acc['nick']} mencapai Lv.10 — sekarang READY FARM & bisa kerja!"
            : "{$acc['nick']} naik ke Lv.{$newLvl}.";
        json_response(array_merge(['ok' => true, 'message' => $msg], fetch_user_state($userId)));
    }

    if ($action === 'acc_delete') {
        $id  = (int) ($data['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM farm_accounts WHERE id = ? AND user_id = ?');
        $del->execute([$id, $userId]);
        if ($del->rowCount() < 1) {
            json_response(['ok' => false, 'error' => 'Akun tidak ditemukan.'], 404);
        }
        json_response(array_merge(['ok' => true, 'message' => 'Akun farm dihapus.'], fetch_user_state($userId)));
    }

    // ==================== CRUD WORLD FARMING ====================
    if ($action === 'create' || $action === 'update') {
        $worldName = strtoupper(trim((string) ($data['world_name'] ?? '')));
        $worldName = preg_replace('/[^A-Z0-9_\- ]/', '', $worldName) ?? '';
        $presetKey = (string) ($data['preset_key'] ?? 'custom');
        if (! isset($presets[$presetKey])) {
            $presetKey = 'custom';
        }

        $farmable = trim((string) ($data['farmable'] ?? ''));
        if ($farmable === '' && $presetKey !== 'custom') {
            $farmable = $presets[$presetKey]['label'];
        }
        $durationSec = (int) ($data['duration_seconds'] ?? 0);
        if ($durationSec < 1) {
            $durationMinIn = (int) ($data['duration_minutes'] ?? 0);
            if ($durationMinIn > 0) {
                $durationSec = $durationMinIn * 60;
            } elseif ($presetKey !== 'custom') {
                $durationSec = (int) $presets[$presetKey]['seconds'];
            } else {
                $durationSec = 86400;
            }
        }
        $durationSec = max(1, min(31536000, $durationSec));
        $duration    = max(1, (int) round($durationSec / 60));
        $treeCount   = max(0, min(100000, (int) ($data['tree_count'] ?? 0)));
        $notes       = mb_substr(trim((string) ($data['notes'] ?? '')), 0, 255);
        $plantMode   = (string) ($data['plant_mode'] ?? 'now'); // 'now' | 'remaining' | 'breaking' | 'empty' | 'keep'

        if (mb_strlen($worldName) < 1 || mb_strlen($worldName) > 48) {
            json_response(['ok' => false, 'error' => 'Nama world wajib diisi (1–48 karakter).'], 422);
        }
        if ($farmable === '') {
            json_response(['ok' => false, 'error' => 'Nama bibit / farmable wajib diisi.'], 422);
        }

        ensure_growblox_schema($pdo);

        [$workerAccId, $workerNick] = resolve_worker(
            $pdo,
            $userId,
            $data['worker_account_id'] ?? null,
            (string) ($data['worker_nick'] ?? '')
        );

        $status         = 'empty';
        $plantedAt      = null;
        $harvestAt      = null;
        $breakStartedAt = null;
        $notifiedAt     = null;

        if ($plantMode === 'now') {
            $now       = time();
            $status    = 'growing';
            $plantedAt = date('Y-m-d H:i:s', $now);
            $harvestAt = date('Y-m-d H:i:s', $now + $durationSec);
        } elseif ($plantMode === 'ready') {
            $now        = time();
            $status     = 'growing';
            $plantedAt  = date('Y-m-d H:i:s', max(0, $now - $durationSec));
            $harvestAt  = date('Y-m-d H:i:s', $now);
            $notifiedAt = date('Y-m-d H:i:s', $now); // Tidak perlu spam Discord karena baru ditambah dalam kondisi ready
        } elseif ($plantMode === 'remaining') {
            $remSec = isset($data['remaining_seconds'])
                ? max(0, min(31536000, (int) $data['remaining_seconds']))
                : max(0, min(525600, (int) ($data['remaining_minutes'] ?? 0))) * 60;
            $now       = time();
            $harvestTs = $now + $remSec;
            $plantedTs = max(0, $harvestTs - $durationSec);
            $status    = 'growing';
            $plantedAt = date('Y-m-d H:i:s', $plantedTs);
            $harvestAt = date('Y-m-d H:i:s', $harvestTs);
        } elseif ($plantMode === 'breaking') {
            $status         = 'breaking';
            $breakStartedAt = date('Y-m-d H:i:s');
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO farm_worlds
                    (user_id, world_name, farmable, preset_key, duration_minutes, duration_seconds, tree_count, status, planted_at, harvest_at, discord_notified_at, break_started_at, worker_account_id, worker_nick, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId, $worldName, $farmable, $presetKey, $duration, $durationSec, $treeCount,
                $status, $plantedAt, $harvestAt, $notifiedAt, $breakStartedAt, $workerAccId, $workerNick,
                $notes !== '' ? $notes : null,
            ]);

            json_response(array_merge([
                'ok'      => true,
                'message' => "World {$worldName} berhasil ditambahkan!",
            ], fetch_user_state($userId)));
        }

        $id  = (int) ($data['id'] ?? 0);
        $own = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $own->execute([$id, $userId]);
        $existing = $own->fetch();
        if (! $existing) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        if ($plantMode === 'keep') {
            $status         = (string) $existing['status'];
            $plantedAt      = $existing['planted_at'];
            $harvestAt      = $existing['harvest_at'];
            $breakStartedAt = $existing['break_started_at'];
        }

        $upd = $pdo->prepare(
            'UPDATE farm_worlds
             SET world_name = ?, farmable = ?, preset_key = ?, duration_minutes = ?, duration_seconds = ?, tree_count = ?,
                 status = ?, planted_at = ?, harvest_at = ?, discord_notified_at = ?, break_started_at = ?,
                 worker_account_id = ?, worker_nick = ?, notes = ?
             WHERE id = ? AND user_id = ?'
        );
        $resetNotif = ($plantMode === 'keep') ? $existing['discord_notified_at'] : $notifiedAt;
        $upd->execute([
            $worldName, $farmable, $presetKey, $duration, $durationSec, $treeCount,
            $status, $plantedAt, $harvestAt, $resetNotif, $breakStartedAt,
            $workerAccId, $workerNick, $notes !== '' ? $notes : null,
            $id, $userId,
        ]);

        json_response(array_merge([
            'ok'      => true,
            'message' => "World {$worldName} berhasil diperbarui.",
        ], fetch_user_state($userId)));
    }

    // 1-klik: MULAI BREAK (habis panen -> masuk proses break + opsional assign worker)
    if ($action === 'start_break') {
        $id   = (int) ($data['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row  = $stmt->fetch();
        if (! $row) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        [$workerAccId, $workerNick] = resolve_worker(
            $pdo,
            $userId,
            $data['worker_account_id'] ?? $row['worker_account_id'],
            (string) ($data['worker_nick'] ?? $row['worker_nick'] ?? '')
        );

        $incHarvest = ($row['status'] === 'growing') ? 1 : 0;
        $upd = $pdo->prepare(
            'UPDATE farm_worlds
             SET status = ?, planted_at = NULL, harvest_at = NULL, break_started_at = NOW(),
                 worker_account_id = ?, worker_nick = ?, total_harvests = total_harvests + ?
             WHERE id = ? AND user_id = ?'
        );
        $upd->execute(['breaking', $workerAccId, $workerNick, $incHarvest, $id, $userId]);

        $byTxt = $workerNick ? " oleh {$workerNick}" : '';
        json_response(array_merge([
            'ok'      => true,
            'message' => "World {$row['world_name']} masuk PROSES BREAK{$byTxt}!",
        ], fetch_user_state($userId)));
    }

    // 1-klik: TANAM SEKARANG (Plant / Re-Plant / Selesai Break -> Langsung Tanam)
    if ($action === 'plant') {
        ensure_growblox_schema($pdo);
        $id   = (int) ($data['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row  = $stmt->fetch();
        if (! $row) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        $now       = time();
        $durSec    = isset($row['duration_seconds']) && (int) $row['duration_seconds'] > 0
            ? (int) $row['duration_seconds']
            : max(60, (int) $row['duration_minutes'] * 60);
        $plantedAt = date('Y-m-d H:i:s', $now);
        $harvestAt = date('Y-m-d H:i:s', $now + $durSec);

        // Lepas worker saat selesai break & mulai tumbuh agar akun siap kerja di world lain
        $upd = $pdo->prepare(
            'UPDATE farm_worlds
             SET status = ?, planted_at = ?, harvest_at = ?, discord_notified_at = NULL, break_started_at = NULL,
                 worker_account_id = NULL, worker_nick = NULL
             WHERE id = ? AND user_id = ?'
        );
        $upd->execute(['growing', $plantedAt, $harvestAt, $id, $userId]);

        json_response(array_merge([
            'ok'      => true,
            'message' => "World {$row['world_name']} ditanam! Timer panen berjalan & akun kerja kembali Ready.",
        ], fetch_user_state($userId)));
    }

    // 1-klik: SELESAI BREAK / KOSONGKAN (status -> empty / Siap Plant, lepas worker)
    if ($action === 'harvest' || $action === 'finish_break') {
        $id   = (int) ($data['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row  = $stmt->fetch();
        if (! $row) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        $incHarvest = ($row['status'] === 'growing') ? 1 : 0;
        $upd = $pdo->prepare(
            'UPDATE farm_worlds
             SET status = ?, planted_at = NULL, harvest_at = NULL, break_started_at = NULL,
                 worker_account_id = NULL, worker_nick = NULL, total_harvests = total_harvests + ?
             WHERE id = ? AND user_id = ?'
        );
        $upd->execute(['empty', $incHarvest, $id, $userId]);

        json_response(array_merge([
            'ok'      => true,
            'message' => "World {$row['world_name']} sekarang SIAP PLANT (kosong)!",
        ], fetch_user_state($userId)));
    }

    // HAPUS WORLD
    if ($action === 'delete') {
        $id  = (int) ($data['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM farm_worlds WHERE id = ? AND user_id = ?');
        $del->execute([$id, $userId]);
        if ($del->rowCount() < 1) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        json_response(array_merge([
            'ok'      => true,
            'message' => 'World berhasil dihapus.',
        ], fetch_user_state($userId)));
    }

    json_response(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 400);
}

json_response(['ok' => false, 'error' => 'Method tidak diizinkan.'], 405);
