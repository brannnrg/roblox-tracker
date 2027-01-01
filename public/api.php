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

    $computedStatus = 'empty';
    if ($r['status'] === 'growing' && $harvestTs !== null) {
        $computedStatus = ($harvestTs <= $nowTs) ? 'ready' : 'growing';
    }

    return [
        'id'               => (int) $r['id'],
        'world_name'       => (string) $r['world_name'],
        'farmable'         => (string) $r['farmable'],
        'preset_key'       => (string) $r['preset_key'],
        'duration_minutes' => (int) $r['duration_minutes'],
        'tree_count'       => (int) $r['tree_count'],
        'status'           => $computedStatus,
        'planted_at'       => $r['planted_at'],
        'harvest_at'       => $r['harvest_at'],
        'planted_ts'       => $plantedTs,
        'harvest_ts'       => $harvestTs,
        'total_harvests'   => (int) $r['total_harvests'],
        'notes'            => (string) ($r['notes'] ?? ''),
    ];
}

function fetch_user_worlds(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM farm_worlds WHERE user_id = ? ORDER BY id DESC');
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();
    return array_map('format_world_row', $rows);
}

// GET /api.php -> daftar semua world milik akun yang sedang login
if ($method === 'GET') {
    json_response([
        'ok'          => true,
        'server_time' => time(),
        'worlds'      => fetch_user_worlds($userId),
    ]);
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
        $duration = (int) ($data['duration_minutes'] ?? 0);
        if ($duration < 1 && $presetKey !== 'custom') {
            $duration = (int) $presets[$presetKey]['minutes'];
        }
        $duration  = max(1, min(525600, $duration)); // 1 menit s.d. 1 tahun
        $treeCount = max(0, min(100000, (int) ($data['tree_count'] ?? 0)));
        $notes     = mb_substr(trim((string) ($data['notes'] ?? '')), 0, 255);
        $plantMode = (string) ($data['plant_mode'] ?? 'now'); // 'now' | 'remaining' | 'empty' | 'keep'

        if (mb_strlen($worldName) < 1 || mb_strlen($worldName) > 48) {
            json_response(['ok' => false, 'error' => 'Nama world wajib diisi (1–48 karakter).'], 422);
        }
        if ($farmable === '') {
            json_response(['ok' => false, 'error' => 'Nama bibit / farmable wajib diisi.'], 422);
        }

        $status    = 'empty';
        $plantedAt = null;
        $harvestAt = null;

        if ($plantMode === 'now') {
            $now       = time();
            $status    = 'growing';
            $plantedAt = date('Y-m-d H:i:s', $now);
            $harvestAt = date('Y-m-d H:i:s', $now + ($duration * 60));
        } elseif ($plantMode === 'remaining') {
            $remMin    = max(0, min(525600, (int) ($data['remaining_minutes'] ?? 0)));
            $now       = time();
            $harvestTs = $now + ($remMin * 60);
            $plantedTs = max(0, $harvestTs - ($duration * 60));
            $status    = 'growing';
            $plantedAt = date('Y-m-d H:i:s', $plantedTs);
            $harvestAt = date('Y-m-d H:i:s', $harvestTs);
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO farm_worlds (user_id, world_name, farmable, preset_key, duration_minutes, tree_count, status, planted_at, harvest_at, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId, $worldName, $farmable, $presetKey, $duration, $treeCount,
                $status, $plantedAt, $harvestAt, $notes !== '' ? $notes : null,
            ]);

            json_response([
                'ok'          => true,
                'message'     => "World {$worldName} berhasil ditambahkan!",
                'server_time' => time(),
                'worlds'      => fetch_user_worlds($userId),
            ]);
        }

        // UPDATE existing world (strictly owned by $userId)
        $id = (int) ($data['id'] ?? 0);
        $own = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $own->execute([$id, $userId]);
        $existing = $own->fetch();
        if (! $existing) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        if ($plantMode === 'keep') {
            $status    = (string) $existing['status'];
            $plantedAt = $existing['planted_at'];
            $harvestAt = $existing['harvest_at'];
        }

        $upd = $pdo->prepare(
            'UPDATE farm_worlds
             SET world_name = ?, farmable = ?, preset_key = ?, duration_minutes = ?, tree_count = ?,
                 status = ?, planted_at = ?, harvest_at = ?, notes = ?
             WHERE id = ? AND user_id = ?'
        );
        $upd->execute([
            $worldName, $farmable, $presetKey, $duration, $treeCount,
            $status, $plantedAt, $harvestAt, $notes !== '' ? $notes : null,
            $id, $userId,
        ]);

        json_response([
            'ok'          => true,
            'message'     => "World {$worldName} berhasil diperbarui.",
            'server_time' => time(),
            'worlds'      => fetch_user_worlds($userId),
        ]);
    }

    // 1-klik: TANAM SEKARANG (Plant / Re-Plant)
    if ($action === 'plant') {
        $id   = (int) ($data['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row  = $stmt->fetch();
        if (! $row) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        $now       = time();
        $dur       = max(1, (int) $row['duration_minutes']);
        $plantedAt = date('Y-m-d H:i:s', $now);
        $harvestAt = date('Y-m-d H:i:s', $now + ($dur * 60));

        $upd = $pdo->prepare(
            'UPDATE farm_worlds SET status = ?, planted_at = ?, harvest_at = ? WHERE id = ? AND user_id = ?'
        );
        $upd->execute(['growing', $plantedAt, $harvestAt, $id, $userId]);

        json_response([
            'ok'          => true,
            'message'     => "World {$row['world_name']} mulai ditanam! Timer panen aktif.",
            'server_time' => time(),
            'worlds'      => fetch_user_worlds($userId),
        ]);
    }

    // 1-klik: PANEN SELESAI (ubah status ke empty / Siap Plant & tambah counter panen)
    if ($action === 'harvest') {
        $id   = (int) ($data['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM farm_worlds WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row  = $stmt->fetch();
        if (! $row) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        $upd = $pdo->prepare(
            'UPDATE farm_worlds
             SET status = ?, planted_at = NULL, harvest_at = NULL, total_harvests = total_harvests + 1
             WHERE id = ? AND user_id = ?'
        );
        $upd->execute(['empty', $id, $userId]);

        json_response([
            'ok'          => true,
            'message'     => "Panen {$row['world_name']} dicatat! Status sekarang Siap Plant.",
            'server_time' => time(),
            'worlds'      => fetch_user_worlds($userId),
        ]);
    }

    // HAPUS WORLD
    if ($action === 'delete') {
        $id  = (int) ($data['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM farm_worlds WHERE id = ? AND user_id = ?');
        $del->execute([$id, $userId]);
        if ($del->rowCount() < 1) {
            json_response(['ok' => false, 'error' => 'World tidak ditemukan.'], 404);
        }

        json_response([
            'ok'          => true,
            'message'     => 'World berhasil dihapus.',
            'server_time' => time(),
            'worlds'      => fetch_user_worlds($userId),
        ]);
    }

    json_response(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 400);
}

json_response(['ok' => false, 'error' => 'Method tidak diizinkan.'], 405);
