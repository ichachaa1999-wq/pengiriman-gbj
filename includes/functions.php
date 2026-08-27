<?php
/**
 * Helper umum: escaping, status badge, CSRF, flash message.
 */

function e($str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF token (disimpan di session).
 * Token hanya dibuat SEKALI per session agar konsisten antara GET (form)
 * dan POST (validasi).
 */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validasi CSRF token dari POST (hash_equals = anti timing attack).
 * Keamanan tetap aktif.
 */
function csrf_valid(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token']);
}

/**
 * Cek & hentikan jika CSRF gagal -> redirect + flash error.
 */
function csrf_check(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!csrf_valid()) {
        if (!headers_sent()) {
            flash_set('Sesi tidak valid, silakan ulangi.', 'danger');
            // Redirect aman ke BASE_URL (hindari HTTP_REFERER yang bisa kosong -> halaman rusak)
            $loc = defined('BASE_URL') ? BASE_URL . '/index.php?page=dashboard' : 'index.php';
            header('Location: ' . $loc);
        }
        exit;
    }
}

/**
 * Render input hidden CSRF.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Set flash message.
 * Menerima urutan fleksibel: flash_set(msg, type) ATAU flash_set(type, msg).
 * Parameter $title opsional: judul spesifik popup notifikasi (mis. "Stok Berhasil").
 * Jika $title null, akan diturunkan dari tipe (success => "Berhasil", danger => "Gagal").
 */
function flash_set($a, $b = 'success', ?string $title = null): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Jika argumen pertama adalah tipe (danger/success/warning/info), tukar.
    $types = ['success', 'danger', 'warning', 'info'];
    if (is_string($a) && in_array(strtolower($a), $types, true) && is_string($b)) {
        $type = strtolower($a);
        $msg  = $b;
    } else {
        $msg  = (string) $a;
        $type = is_string($b) && in_array(strtolower($b), $types, true) ? strtolower($b) : 'success';
    }
    if ($title === null) {
        $title = $type === 'danger' ? 'Gagal' : ($type === 'success' ? 'Berhasil' : ucfirst($type));
    }
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type, 'title' => $title];
}

/**
 * Ambil & hapus flash message.
 */
function flash_get(): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/**
 * Apakah ada flash message?
 */
function flash_has(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return !empty($_SESSION['flash']);
}

/**
 * Tipe flash message saat ini.
 */
function flash_type(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return $_SESSION['flash']['type'] ?? 'success';
}

/**
 * Pesan flash saat ini.
 */
function flash_msg(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return $_SESSION['flash']['msg'] ?? '';
}

/**
 * Badge status berwarna berdasarkan kata kunci.
 */
function status_badge(?string $status): string
{
    $status = trim((string) $status);
    $lower  = mb_strtolower($status);
    $cls    = 'badge-gray';

    if (in_array($lower, ['tiba'], true)) {
        $cls = 'badge-green';
    } elseif (in_array($lower, ['tiba terlambat'], true)) {
        $cls = 'badge-orange';
    } elseif (in_array($lower, ['dalam perjalanan', 'dikirim', 'berjalan', 'proses'], true)) {
        $cls = 'badge-blue';
    } elseif (in_array($lower, ['menunggu pengiriman', 'menunggu', 'belum'], true)) {
        $cls = 'badge-yellow';
    } elseif (in_array($lower, ['terlambat', 'telat'], true)) {
        $cls = 'badge-red';
    } elseif (in_array($lower, ['selesai', 'sudah', 'done', 'lunas', 'normal'], true)) {
        $cls = 'badge-green';
    }
    return '<span class="badge ' . $cls . '">' . e($status ?: '-') . '</span>';
}

/**
 * Format tanggal Indonesia (date only).
 */
function fmt_date(?string $d): string
{
    if (empty($d) || $d === '0000-00-00') {
        return '-';
    }
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt ? $dt->format('d M Y') : e($d);
}

/**
 * Redirect ke halaman dalam aplikasi (via BASE_URL).
 */
function redirect(string $page, array $extra = []): void
{
    // Hanya encode nama halaman, biarkan query string tetap utuh.
    $url = BASE_URL . '/index.php?page=' . rawurlencode($page);
    if ($extra) {
        $url .= '&' . http_build_query($extra);
    }
    header('Location: ' . $url);
    exit;
}
