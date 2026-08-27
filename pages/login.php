<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

$flash = flash_get();
$logoutOk = ($_GET['status'] ?? '') === 'logout';
if ($logoutOk) {
    // Notifikasi logout sukses (konsisten modal, tidak pakai session yg sudah di-destroy)
    $flash = ['msg' => 'Anda berhasil keluar dari sistem.', 'type' => 'success', 'title' => 'Berhasil Logout'];
}
$csrf = csrf_token();
$notifType  = e($flash['type'] ?? 'success');
$notifTitle = e($flash['title'] ?? ($notifType === 'danger' ? 'Gagal' : 'Berhasil'));
$notifMsg   = e($flash['msg'] ?? '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Login | Pengiriman GBJ</title>
    <?php
    $cssFile = __DIR__ . '/../assets/css/style.css';
    $cssVer  = file_exists($cssFile) ? filemtime($cssFile) : 1;
    ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= $cssVer ?>" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <div class="brand-login">
            <img src="<?= BASE_URL ?>/assets/img/logo-ptabl.png?v=<?= filemtime(__DIR__ . '/../assets/img/logo-ptabl.png') ?>" alt="Logo PT ABL" class="brand-logo-login" />
        </div>
        <h2>Sistem Pengiriman GBJ</h2>
        <p class="sub">Silakan login untuk melanjutkan</p>

        <?php if ($notifMsg): ?>
            <div id="flash-notif" data-type="<?= $notifType ?>" data-title="<?= $notifTitle ?>" data-msg="<?= $notifMsg ?>" hidden></div>
        <?php endif; ?>

        <form method="post" action="<?= BASE_URL ?>/index.php?page=auth">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" autocomplete="username" required />
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required />
            </div>
            <div class="form-actions" style="margin-top:18px;">
                <button type="submit" class="btn" style="width:100%;justify-content:center;">
                    <i class="fa-solid fa-right-to-bracket"></i> Login
                </button>
            </div>
        </form>
    </div>
</div>
<script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
