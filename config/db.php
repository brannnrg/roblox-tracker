<?php

declare(strict_types=1);

/**
 * Core Bootstrap, Env Loader, PDO MySQL, Session, CSRF, & Growtopia Farmable Presets.
 */

function load_env_file(string $path): void
{
    if (! is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (! is_array($lines)) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if (strlen($val) >= 2 && (($val[0] === '"' && str_ends_with($val, '"')) || ($val[0] === "'" && str_ends_with($val, "'")))) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
        }
    }
}

load_env_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

date_default_timezone_set(env_val('APP_TIMEZONE', 'Asia/Jakarta'));

function env_val(string $key, string $default = ''): string
{
    $val = getenv($key);
    return $val === false ? $default : (string) $val;
}

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name('growblox_sid');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 14, // 14 hari
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = env_val('DB_HOST', '127.0.0.1');
    $port = env_val('DB_PORT', '3306');
    $name = env_val('DB_NAME', 'db_growblox');
    $user = env_val('DB_USER', 'root');
    $pass = env_val('DB_PASS', '');

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

function csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    start_app_session();
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

function current_user(): ?array
{
    start_app_session();
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $uid = (int) $_SESSION['user_id'];
    // Pastikan kolom role & seed_presets tersedia lalu sinkronkan role terbaru dari DB
    $role = (string) ($_SESSION['role'] ?? 'user');
    try {
        $pdo = db();
        ensure_growblox_schema($pdo);
        $st = $pdo->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch();
        if ($row && ! empty($row['role'])) {
            $role = (string) $row['role'];
            $_SESSION['role'] = $role;
        }
    } catch (Throwable $e) {
        // Fallback ke session role
    }

    return [
        'id'       => $uid,
        'username' => (string) ($_SESSION['username'] ?? ''),
        'email'    => (string) ($_SESSION['email'] ?? ''),
        'role'     => $role,
    ];
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function default_seed_presets(): array
{
    return [
        'ftank'      => ['label' => 'Fish Tank (FTank)',      'seconds' => 75350,  'color' => '#38BDF8', 'sort' => 1],
        'pepper'     => ['label' => 'Pepper Tree',            'seconds' => 3825,   'color' => '#FB7185', 'sort' => 2],
        'chand'      => ['label' => 'Chandelier (Chand)',     'seconds' => 632700, 'color' => '#FBBF24', 'sort' => 3],
        'laser_grid' => ['label' => 'Laser Grid (LGrid)',     'seconds' => 285360, 'color' => '#22D3EE', 'sort' => 4],
        'sorcerer'   => ['label' => "Sorcerer's Stone",       'seconds' => 411960, 'color' => '#A855F7', 'sort' => 5],
        'venus'      => ['label' => 'Venus Guytrap',          'seconds' => 103020, 'color' => '#4ADE80', 'sort' => 6],
        'htb'        => ['label' => 'High Tech Block',        'seconds' => 240000, 'color' => '#60A5FA', 'sort' => 7],
        'sci_stat'   => ['label' => 'Science Station',        'seconds' => 43200,  'color' => '#34D399', 'sort' => 8],
        'tackle'     => ['label' => 'Tackle Box',             'seconds' => 172800, 'color' => '#F97316', 'sort' => 9],
        'atm'        => ['label' => 'ATM Machine',            'seconds' => 82800,  'color' => '#A3E635', 'sort' => 10],
    ];
}

function format_duration_tag(int $totalSeconds): string
{
    $s = max(1, $totalSeconds);
    $d = intdiv($s, 86400);
    $h = intdiv($s % 86400, 3600);
    $m = intdiv($s % 3600, 60);
    $sec = $s % 60;
    $parts = [];
    if ($d > 0) $parts[] = $d . 'h';
    if ($h > 0 || $d > 0) $parts[] = $h . 'j';
    $parts[] = $m . 'm';
    if ($sec > 0) $parts[] = $sec . 'd';
    return implode(' ', $parts);
}

/**
 * Auto-migrasi aman agar VPS langsung sinkron tanpa perlu SQL manual.
 */
function ensure_growblox_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        // 1. Kolom role di users (otomatis set 'ergi' / akun pertama sebagai admin)
        if (! $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch()) {
            $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('admin','user') NOT NULL DEFAULT 'user' AFTER password");
            $pdo->exec("UPDATE users SET role = 'admin' WHERE username = 'ergi' OR id = 1");
        } else {
            // Pastikan akun ergi selalu admin
            $pdo->exec("UPDATE users SET role = 'admin' WHERE username = 'ergi' AND role <> 'admin'");
        }

        // 2. Kolom duration_seconds di farm_worlds
        if (! $pdo->query("SHOW COLUMNS FROM farm_worlds LIKE 'duration_seconds'")->fetch()) {
            $pdo->exec('ALTER TABLE farm_worlds ADD COLUMN duration_seconds INT UNSIGNED NOT NULL DEFAULT 86400 AFTER duration_minutes');
            $pdo->exec('UPDATE farm_worlds SET duration_seconds = duration_minutes * 60');
        }

        // 3. Tabel seed_presets + seed awal jika masih kosong
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS seed_presets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                preset_key VARCHAR(40) NOT NULL,
                label VARCHAR(80) NOT NULL,
                duration_seconds INT UNSIGNED NOT NULL DEFAULT 86400,
                color VARCHAR(16) NOT NULL DEFAULT '#22C55E',
                sort_order INT UNSIGNED NOT NULL DEFAULT 10,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_seed_presets_key (preset_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $cnt = (int) $pdo->query('SELECT COUNT(*) FROM seed_presets')->fetchColumn();
        if ($cnt === 0) {
            $ins = $pdo->prepare('INSERT INTO seed_presets (preset_key, label, duration_seconds, color, sort_order) VALUES (?, ?, ?, ?, ?)');
            foreach (default_seed_presets() as $k => $v) {
                $ins->execute([$k, $v['label'], $v['seconds'], $v['color'], $v['sort']]);
            }
        }
    } catch (Throwable $e) {
        // Fallback aman
    }
}

/**
 * Daftar preset bibit aktif dari tabel seed_presets (dapat diedit langsung oleh Admin).
 */
function farm_presets(): array
{
    $out = [];
    try {
        $pdo = db();
        ensure_growblox_schema($pdo);
        $rows = $pdo->query('SELECT * FROM seed_presets ORDER BY sort_order ASC, id ASC')->fetchAll();
        foreach ($rows as $r) {
            $sec = max(1, (int) $r['duration_seconds']);
            $out[(string) $r['preset_key']] = [
                'id'      => (int) $r['id'],
                'label'   => (string) $r['label'],
                'minutes' => max(1, (int) round($sec / 60)),
                'seconds' => $sec,
                'tag'     => format_duration_tag($sec),
                'color'   => (string) $r['color'],
            ];
        }
    } catch (Throwable $e) {
        foreach (default_seed_presets() as $k => $v) {
            $out[$k] = [
                'label'   => $v['label'],
                'minutes' => max(1, (int) round($v['seconds'] / 60)),
                'seconds' => $v['seconds'],
                'tag'     => format_duration_tag($v['seconds']),
                'color'   => $v['color'],
            ];
        }
    }

    $out['custom'] = [
        'label'   => 'Custom Durasi',
        'minutes' => 1440,
        'seconds' => 86400,
        'tag'     => 'Bebas',
        'color'   => '#94A3B8',
    ];
    return $out;
}

function is_valid_discord_webhook(string $url): bool
{
    return (bool) preg_match('#^https://(discord\.com|discordapp\.com)/api/webhooks/\d+/[A-Za-z0-9_\-]+$#', $url);
}

/**
 * Mengirim embed notifikasi ke Discord Webhook (mendukung cURL & stream context).
 */
function send_discord_webhook(string $webhookUrl, array $embed, string $content = ''): array
{
    if (! is_valid_discord_webhook($webhookUrl)) {
        return ['ok' => false, 'error' => 'URL Discord Webhook tidak valid. Harus diawali https://discord.com/api/webhooks/...'];
    }

    $body = [
        'username' => 'GROWBLOX Farm Tracker',
        'embeds'   => [$embed],
    ];
    if ($content !== '') {
        $body['content'] = $content;
    }

    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (function_exists('curl_init')) {
        $ch = curl_init($webhookUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'code' => $code];
        }
        return ['ok' => false, 'error' => $err !== '' ? $err : "Discord menolak request (HTTP {$code})."];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json; charset=utf-8\r\n",
            'content'       => $json,
            'timeout'       => 12,
            'ignore_errors' => true,
        ],
    ]);
    @file_get_contents($webhookUrl, false, $ctx);
    $statusLine = $http_response_header[0] ?? '';
    if (preg_match('/\s(2\d\d)\s/', $statusLine)) {
        return ['ok' => true, 'code' => 204];
    }
    return ['ok' => false, 'error' => 'Gagal menghubungi Discord (' . $statusLine . ').'];
}
