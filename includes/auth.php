<?php
/**
 * Fungsi autentikasi & proteksi halaman.
 */
require_once __DIR__ . '/session.php';

/**
 * Cek apakah user sudah login. Jika belum, redirect ke login.
 */
function require_login(): void
{
    if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_id'])) {
        header('Location: ' . BASE_URL . '/index.php?page=login');
        exit;
    }
}

/**
 * Cek apakah user sudah login (boolean).
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_id']);
}

/**
 * Proses login: verifikasi username & password (password_verify).
 */
function do_login(string $username, string $password): bool
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT id_admin, username, password FROM admin WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $row = $stmt->fetch();

    if ($row && password_verify($password, $row['password'])) {
        // Pastikan kita menulis session dengan benar:
        // 1) regenerate id (cegah fixation)
        // 2) set data login
        // 3) set ulang token CSRF agar konsisten dengan session baru
        // 4) tulis & tutup session agar cookie benar-benar terkirim
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_id']         = $row['id_admin'];
        $_SESSION['admin_username']   = $row['username'];
        $_SESSION['csrf_token']       = bin2hex(random_bytes(32));
        session_write_close();
        return true;
    }
    return false;
}

/**
 * Logout: hapus session.
 */
function do_logout(): void
{
    // Baca path cookie yang sedang aktif agar cookie lama benar-benar dihapus
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    $_SESSION = [];
    session_destroy();
}
