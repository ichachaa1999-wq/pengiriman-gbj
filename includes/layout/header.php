<?php
/**
 * Layout header: sidebar + topbar + konten awal.
 * $pageTitle dan $activeMenu diset oleh halaman pemanggil.
 */
$activeMenu = $activeMenu ?? '';
$pageTitle  = $pageTitle ?? 'Pengiriman GBJ';
// Label tampilan: halaman Arsip ditampilkan sebagai "Arsip" (tanpa suffix identitas).
$displayTitle = (($page ?? '') === 'riwayat') ? 'Arsip' : $pageTitle;
require_once __DIR__ . '/../functions.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= e($displayTitle === 'Arsip' ? 'Arsip' : $displayTitle . ' | Pengiriman GBJ') ?></title>
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <?php
    $cssFile = __DIR__ . '/../../assets/css/style.css';
    $cssVer  = file_exists($cssFile) ? filemtime($cssFile) : 1;
    $cb = time(); // cache-buster agar browser tidak pakai halaman 404 lama
    ?>>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= $cssVer ?>" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
</head>
<body>
<div class="app">
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <img src="<?= BASE_URL ?>/assets/img/logo-ptabl.png?v=<?= filemtime(__DIR__ . '/../../assets/img/logo-ptabl.png') ?>" alt="Logo PT ABL" class="brand-logo" />
            <span>PT ABL<br><small>Pengiriman GBJ</small></span>
        </div>
        <nav class="nav">
            <a href="<?= BASE_URL ?>/index.php?page=dashboard&v=<?= $cb ?>" class="<?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
                <i class="fa-solid fa-gauge"></i><span>Dashboard</span>
            </a>
            <a href="<?= BASE_URL ?>/index.php?page=stok_gbk&v=<?= $cb ?>" class="<?= $activeMenu === 'stok_gbk' ? 'active' : '' ?>">
                <i class="fa-solid fa-clipboard-list"></i><span>Stok GBJ</span>
            </a>
            <a href="<?= BASE_URL ?>/index.php?page=surat_jalan&v=<?= $cb ?>" class="<?= $activeMenu === 'surat_jalan' ? 'active' : '' ?>">
                <i class="fa-solid fa-truck-fast"></i><span>Surat Jalan</span>
            </a>
            <a href="<?= BASE_URL ?>/index.php?page=stok_pelabuhan&v=<?= $cb ?>" class="<?= $activeMenu === 'stok_pelabuhan' ? 'active' : '' ?>">
                <i class="fa-solid fa-anchor"></i><span>Stok Pelabuhan</span>
            </a>
            <a href="<?= BASE_URL ?>/index.php?page=riwayat&v=<?= $cb ?>" class="<?= $activeMenu === 'riwayat' ? 'active' : '' ?>">
                <i class="fa-solid fa-archive"></i><span>Arsip</span>
            </a>
            <a href="#" id="logoutBtn" class="logout-link">
                <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
            </a>
        </nav>
    </aside>

    <!-- Main -->
    <div class="main">
        <header class="topbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
            <h1 class="page-title"><?= e($displayTitle) ?></h1>
            <div class="user-box">
                <i class="fa-solid fa-user-circle"></i>
                <span><?= e($_SESSION['admin_username'] ?? 'Admin') ?></span>
            </div>
        </header>
        <main class="content">
<?php
$jsTopbar = <<<'JS'
<script>
(function () {
  function setTopbarH() {
    var tb = document.querySelector('.topbar');
    if (tb) document.documentElement.style.setProperty('--topbar-h', tb.offsetHeight + 'px');
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setTopbarH);
  else setTopbarH();
  window.addEventListener('resize', setTopbarH);
})();
</script>
JS;
echo $jsTopbar;
$flash = flash_get();
if ($flash):
    $fType  = e($flash['type'] ?? 'success');
    $fTitle = e($flash['title'] ?? ($fType === 'danger' ? 'Gagal' : 'Berhasil'));
    $fMsg   = e($flash['msg'] ?? '');
?>
            <div id="flash-notif" data-type="<?= $fType ?>" data-title="<?= $fTitle ?>" data-msg="<?= $fMsg ?>" hidden></div>
<?php endif; ?>
