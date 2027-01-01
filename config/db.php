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
    return [
        'id'       => (int) $_SESSION['user_id'],
        'username' => (string) ($_SESSION['username'] ?? ''),
        'email'    => (string) ($_SESSION['email'] ?? ''),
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

/**
 * Daftar preset bibit & provider Growtopia / Growblox (durasi akurat sampai detik).
 */
function farm_presets(): array
{
    return [
        'ftank'      => ['label' => 'Fish Tank (FTank)',      'minutes' => 1256,  'seconds' => 75350,  'tag' => '20j 55m 50d', 'color' => '#38BDF8'],
        'pepper'     => ['label' => 'Pepper Tree',            'minutes' => 64,    'seconds' => 3825,   'tag' => '1j 3m 45d',   'color' => '#FB7185'],
        'chand'      => ['label' => 'Chandelier (Chand)',     'minutes' => 10545, 'seconds' => 632700, 'tag' => '7h 7j 45m',   'color' => '#FBBF24'],
        'laser_grid' => ['label' => 'Laser Grid (LGrid)',     'minutes' => 4756,  'seconds' => 285360, 'tag' => '3h 7j 16m',   'color' => '#22D3EE'],
        'sorcerer'   => ['label' => "Sorcerer's Stone",       'minutes' => 6866,  'seconds' => 411960, 'tag' => '4h 18j 26m',  'color' => '#A855F7'],
        'venus'      => ['label' => 'Venus Guytrap',          'minutes' => 1717,  'seconds' => 103020, 'tag' => '1h 4j 37m',   'color' => '#4ADE80'],
        'htb'        => ['label' => 'High Tech Block',        'minutes' => 4000,  'seconds' => 240000, 'tag' => '2h 18j 40m',  'color' => '#60A5FA'],
        'sci_stat'   => ['label' => 'Science Station',        'minutes' => 720,   'seconds' => 43200,  'tag' => '12j 0m',      'color' => '#34D399'],
        'tackle'     => ['label' => 'Tackle Box',             'minutes' => 2880,  'seconds' => 172800, 'tag' => '2h 0j 0m',    'color' => '#F97316'],
        'atm'        => ['label' => 'ATM Machine',            'minutes' => 1380,  'seconds' => 82800,  'tag' => '23j 0m',      'color' => '#A3E635'],
        'custom'     => ['label' => 'Custom Durasi',          'minutes' => 1440,  'seconds' => 86400,  'tag' => 'Bebas',       'color' => '#94A3B8'],
    ];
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
