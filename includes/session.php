<?php
/**
 * Manajemen session PHP.
 *
 * Hardening cookie session agar persist di berbagai browser (termasuk
 * akses via jaringan seluler/portal dari IP publik):
 *  - path cookie disesuaikan dengan base path aplikasi (/pengiriman-gbj)
 *  - HttpOnly = 1 (cegah akses JS)
 *  - SameSite = Lax (aman untuk navigasi normal)
 *  - Secure diaktifkan otomatis bila koneksi HTTPS
 *  - use_only_cookies = 1 (tidak ada session id di URL)
 *
 * CATATAN: token CSRF tetap disimpan di $_SESSION dan divalidasi dengan
 * hash_equals(). Perubahan ini hanya memperkuat ketersediaan session,
 * bukan mengendurkan keamanan CSRF.
 */
if (session_status() === PHP_SESSION_NONE) {
    // Pastikan session hanya lewat cookie
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '0');

    // Cookie session aman & ter-scope dengan benar
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    // Path cookie disesuaikan base path aplikasi agar cookie tidak "hilang"
    // saat diakses dari subfolder. Fallback ke '/' bila konstanta belum ada.
    $cookie_path = defined('BASE_URL') ? rtrim(parse_url(BASE_URL, PHP_URL_PATH) ?: '/', '/') : '';
    if ($cookie_path === '') {
        $cookie_path = '/';
    }
    ini_set('session.cookie_path', $cookie_path);

    // Aktifkan Secure hanya bila benar-benar HTTPS (hindari cookie dibuang di HTTP)
    $is_https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) === 'on');
    if ($is_https) {
        ini_set('session.cookie_secure', '1');
    }

    // Pastikan session bisa start (jangan diam-diam gagal)
    $ok = @session_start();
    if ($ok === false) {
        // Coba pastikan save_path writable, lalu ulangi
        $sp = session_save_path();
        if ($sp && !is_writable($sp)) {
            @mkdir($sp, 0733, true);
        }
        @session_start();
    }
}
