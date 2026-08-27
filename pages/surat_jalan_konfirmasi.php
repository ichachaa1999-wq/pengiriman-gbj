<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id     = (int) ($_POST['id'] ?? 0);
    $tgl    = trim($_POST['tanggal_tiba'] ?? '');
    $jam    = trim($_POST['jam_masuk'] ?? '');
    // Status tidak diambil dari input: dihitung otomatis (Tiba / Tiba Terlambat)
    // Status dihitung otomatis oleh fungsi hitung_status_sj() (Tiba / Tiba Terlambat).
    $res = konfirmasi_tiba($pdo, $id, $tgl, $jam, '');
    flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Kedatangan Berhasil' : 'Gagal Menyimpan');
    $go = trim($_POST['redirect'] ?? '');
    redirect($go === 'surat_jalan' ? 'surat_jalan' : 'surat_jalan_detail', $go === 'surat_jalan' ? [] : ['id' => $id]);
}
redirect('surat_jalan');
