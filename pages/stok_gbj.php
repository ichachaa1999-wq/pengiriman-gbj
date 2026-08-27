<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$page = 'stok_gbj';
$pageTitle = 'Permintaan Stok';

$permintaan = list_permintaan($pdo);
$stokAktual = list_stok_aktual($pdo);

require_once __DIR__ . '/../includes/layout/header.php';
?>
<div class="content">
  <div class="panel-head">
    <h2>Permintaan Stok</h2>
    <a href="?page=permintaan_stok_form" class="btn btn-primary">+ Buat Permintaan</a>
  </div>

  <section class="panel">
    <h2>Stok Aktual Tersedia</h2>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Jenis Pack</th><th>Pelabuhan</th><th>Jumlah Tersedia</th></tr></thead>
        <tbody>
          <?php if (empty($stokAktual)): ?>
            <tr><td colspan="3" class="muted">Belum ada stok aktual.</td></tr>
          <?php else: foreach ($stokAktual as $s): ?>
            <tr>
              <td><?= e($s['jenis_pack']) ?></td>
              <td><?= e($s['pelabuhan']) ?></td>
              <td class="num"><?= e($s['jumlah_pack']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel">
    <h2>Daftar Permintaan</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>ID</th><th>Jenis Pack</th><th>Pelabuhan</th><th>Jumlah Request</th><th>Sisa Stok Aktual</th><th>Status</th><th class="col-aksi">Aksi</th></tr>
        </thead>
        <tbody>
          <?php if (empty($permintaan)): ?>
            <tr><td colspan="7" class="muted">Belum ada permintaan. Klik "Buat Permintaan".</td></tr>
          <?php else: foreach ($permintaan as $p): ?>
            <tr>
              <td class="mono">#<?= e($p['id']) ?></td>
              <td><?= e($p['jenis_pack']) ?></td>
              <td><?= e($p['pelabuhan']) ?></td>
              <td class="num"><?= e($p['jumlah_request']) ?></td>
              <td class="num"><?= e($p['sisa_stok_aktual']) ?></td>
              <td><span class="badge badge-<?= strtolower(str_replace(' ','-',$p['status'])) ?>"><?= e($p['status']) ?></span></td>
              <td class="col-aksi">
                <?php if ($p['status'] === 'Menunggu SJ'): ?>
                  <a href="?page=surat_jalan_form&permintaan=<?= e($p['id']) ?>" class="btn btn-sm btn-primary">Buat SJ</a>
                <?php else: ?>
                  <span class="badge badge-ok">SJ Dibuat</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
