<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $res = kirim_surat_jalan($pdo, $id);
    flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Pengiriman Dimulai' : 'Gagal Memulai');
    $go = trim($_POST['redirect'] ?? '');
    if ($go === 'surat_jalan') {
        redirect('surat_jalan');
    }
    redirect('surat_jalan_detail', ['id' => $id]);
}
redirect('surat_jalan');
