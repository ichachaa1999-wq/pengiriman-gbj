<?php
/**
 * Konfigurasi & koneksi database aplikasi Pengiriman GBJ
 * Menggunakan user aplikasi 'gbj_app' (bukan root).
 */
define('DB_HOST', 'localhost');
define('DB_NAME', 'db_pengiriman_gbj');
define('DB_USER', 'gbj_app');
define('DB_PASS', 'Gbj@pp_2026_Oracle');

// Base URL aplikasi (relative terhadap DocumentRoot Apache)
define('BASE_URL', '/pengiriman-gbj');

// Penanganan error: jangan tampilkan error mentah ke user (cegah "halaman rusak").
function gbj_error_handler($errno, $errstr, $errfile = '', $errline = 0)
{
    if (!(error_reporting() & $errno)) {
        return false;
    }
    error_log('GBJ Error: ' . $errstr . ' in ' . $errfile . ':' . $errline);
    return true;
}
set_error_handler('gbj_error_handler');
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

// Koneksi PDO dengan prepared statement
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // Jangan tampilkan detail kredensial ke pengguna
    http_response_code(500);
    die('Koneksi database gagal. Silakan hubungi administrator.');
}
