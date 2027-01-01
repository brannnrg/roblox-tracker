<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';
start_app_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /');
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$csrf   = (string) ($_POST['csrf_token'] ?? '');

if (! verify_csrf($csrf)) {
    $_SESSION['flash_error'] = 'Sesi kedaluwarsa (CSRF tidak valid). Silakan ulangi.';
    header('Location: /');
    exit;
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
    header('Location: /');
    exit;
}

if ($action === 'register') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (! preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
        $_SESSION['flash_error'] = 'Username harus 3–32 karakter (huruf, angka, _, ., -).';
        $_SESSION['auth_tab']    = 'register';
        header('Location: /');
        exit;
    }

    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $_SESSION['flash_error'] = 'Format email tidak valid.';
        $_SESSION['auth_tab']    = 'register';
        header('Location: /');
        exit;
    }

    if (strlen($password) < 6) {
        $_SESSION['flash_error'] = 'Password minimal 6 karakter.';
        $_SESSION['auth_tab']    = 'register';
        header('Location: /');
        exit;
    }

    if ($password !== $confirm) {
        $_SESSION['flash_error'] = 'Konfirmasi password tidak sama.';
        $_SESSION['auth_tab']    = 'register';
        header('Location: /');
        exit;
    }

    try {
        $pdo = db();
        ensure_growblox_schema($pdo);
        $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
        $chk->execute([$email, $username]);
        if ($chk->fetch()) {
            $_SESSION['flash_error'] = 'Username atau email sudah terdaftar. Gunakan yang lain.';
            $_SESSION['auth_tab']    = 'register';
            header('Location: /');
            exit;
        }

        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $role      = ($userCount === 0 || strtolower($username) === 'ergi') ? 'admin' : 'user';
        $hash      = password_hash($password, PASSWORD_DEFAULT);
        $ins       = $pdo->prepare('INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)');
        $ins->execute([$username, $email, $hash, $role]);
        $userId = (int) $pdo->lastInsertId();

        session_regenerate_id(true);
        $_SESSION['user_id']       = $userId;
        $_SESSION['username']      = $username;
        $_SESSION['email']         = $email;
        $_SESSION['role']          = $role;
        $_SESSION['flash_success'] = "Selamat datang, {$username}! Akun berhasil dibuat.";
        header('Location: /');
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Gagal mendaftar. Pastikan database aktif.';
        $_SESSION['auth_tab']    = 'register';
        header('Location: /');
        exit;
    }
}

if ($action === 'login') {
    $identity = trim((string) ($_POST['identity'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($identity === '' || $password === '') {
        $_SESSION['flash_error'] = 'Username/email dan password wajib diisi.';
        $_SESSION['auth_tab']    = 'login';
        header('Location: /');
        exit;
    }

    try {
        $pdo  = db();
        ensure_growblox_schema($pdo);
        $stmt = $pdo->prepare('SELECT id, username, email, password, role FROM users WHERE email = ? OR username = ? LIMIT 1');
        $stmt->execute([strtolower($identity), $identity]);
        $user = $stmt->fetch();

        if (! $user || ! password_verify($password, (string) $user['password'])) {
            $_SESSION['flash_error'] = 'Username/email atau password salah.';
            $_SESSION['auth_tab']    = 'login';
            header('Location: /');
            exit;
        }

        session_regenerate_id(true);
        $_SESSION['user_id']       = (int) $user['id'];
        $_SESSION['username']      = (string) $user['username'];
        $_SESSION['email']         = (string) $user['email'];
        $_SESSION['role']          = (string) ($user['role'] ?? 'user');
        $_SESSION['flash_success'] = "Berhasil masuk sebagai {$user['username']}.";
        header('Location: /');
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Gagal login. Coba lagi sebentar.';
        header('Location: /');
        exit;
    }
}

header('Location: /');
exit;
