<?php
/**
 * Router utama aplikasi Pengiriman GBJ.
 */
// Cegah browser menyimpan cache halaman.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$page = $_GET['page'] ?? 'login';
$publicPages = ['login', 'auth'];

if (!in_array($page, $publicPages, true)) {
    require_login();
}

if ($page === 'login') {
    if (is_logged_in()) {
        header('Location: ' . BASE_URL . '/index.php?page=dashboard');
        exit;
    }
    require __DIR__ . '/pages/login.php';
} elseif ($page === 'auth') {
    require __DIR__ . '/pages/auth.php';
} elseif ($page === 'logout') {
    do_logout();
    header('Location: ' . BASE_URL . '/index.php?page=login&status=logout');
    exit;
} elseif ($page === 'dashboard') {
    require __DIR__ . '/pages/dashboard.php';
} elseif ($page === 'stok_gbk') {
    require __DIR__ . '/pages/stok_gbk.php';
} elseif ($page === 'permintaan_stok_form') {
    require __DIR__ . '/pages/permintaan_stok_form.php';
} elseif ($page === 'surat_jalan') {
    require __DIR__ . '/pages/surat_jalan.php';
} elseif ($page === 'surat_jalan_form') {
    require __DIR__ . '/pages/surat_jalan_form.php';
} elseif ($page === 'surat_jalan_detail') {
    require __DIR__ . '/pages/surat_jalan_detail.php';
} elseif ($page === 'surat_jalan_konfirmasi') {
    require __DIR__ . '/pages/surat_jalan_konfirmasi.php';
} elseif ($page === 'surat_jalan_kirim') {
    require __DIR__ . '/pages/surat_jalan_kirim.php';
} elseif ($page === 'surat_jalan_hapus') {
    require __DIR__ . '/pages/surat_jalan_hapus.php';
} elseif ($page === 'stok_pelabuhan') {
    require __DIR__ . '/pages/stok_pelabuhan.php';
} elseif ($page === 'riwayat') {
    require __DIR__ . '/pages/riwayat.php';
} else {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
       . '<meta http-equiv="Cache-Control" content="no-store"><title>Halaman tidak ditemukan</title>'
       . '<style>body{font-family:sans-serif;background:#0f1f3d;color:#fff;text-align:center;padding:60px}'
       . 'a{color:#fff;background:#1e3a8a;padding:10px 20px;border-radius:8px;text-decoration:none}</style></head>'
       . '<body><h1>404 — Halaman tidak ditemukan</h1>'
       . '<p>Halaman yang Anda tuju tidak tersedia.</p>'
       . '<p><a href="' . BASE_URL . '/index.php?page=dashboard">Kembali ke Dashboard</a></p>'
       . '</body></html>';
}
