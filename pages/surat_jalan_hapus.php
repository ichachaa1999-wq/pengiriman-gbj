<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        // cek belum tiba
        $stmt = $pdo->prepare('SELECT pelabuhan_sudah_masuk FROM surat_jalan WHERE id = ?');
        $stmt->execute([$id]);
        $r = $stmt->fetch();
        if ($r && (int)$r['pelabuhan_sudah_masuk'] === 1) {
            flash_set('Surat Jalan sudah tiba di pelabuhan, tidak dapat dihapus.', 'danger');
        } else {
            $res = hapus_surat_jalan($pdo, $id);
            flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Data Berhasil Dihapus' : 'Gagal Menghapus');
        }
    }
}
redirect('surat_jalan');
