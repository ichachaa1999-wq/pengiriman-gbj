<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$page = 'surat_jalan';
$pageTitle = 'Detail Surat Jalan';

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM surat_jalan WHERE id = ?');
$stmt->execute([$id]);
$sj = $stmt->fetch();
if (!$sj) {
    flash_set('Surat jalan tidak ditemukan.', 'danger');
    redirect('surat_jalan');
}

// Sinkron status (Tiba / Tiba Terlambat / Terlambat) tanpa ubah data lain
sinkron_status_sj($pdo, $id);
$stmt->execute([$id]);
$sj = $stmt->fetch();
if (!$sj) {
    flash_set('Surat jalan tidak ditemukan.', 'danger');
    redirect('surat_jalan');
}

$details = detail_sj($pdo, $id);
$totalPack = total_pack_sj($pdo, $id);

// Tanggal tiba (dari stok_pelabuhan) untuk ditampilkan di info card
$spStmt = $pdo->prepare('SELECT tanggal_tiba, jam_masuk FROM stok_pelabuhan WHERE no_surat = ? ORDER BY id DESC LIMIT 1');
$spStmt->execute([$sj['no_surat']]);
$spRow = $spStmt->fetch();

require_once __DIR__ . '/../includes/layout/header.php';
?>
<div class="content">
  <div class="panel-head">
    <h2 class="sub-head text-center">Detail Surat Jalan</h2>
  </div>

  <div class="card-detail">
    <div class="row"><span>No Surat</span><b><?= e($sj['no_surat']) ?></b></div>
    <div class="row"><span>No Mobil</span><b><?= e($sj['no_mobil']) ?></b></div>
    <div class="row"><span>No Vendor</span><b><?= e($sj['no_vendor']) ?></b></div>
    <div class="row"><span>Pelabuhan</span><b><?= e($sj['pelabuhan']) ?></b></div>
    <div class="row"><span>Tanggal Surat</span><b><?= fmt_date($sj['tanggal_surat']) ?></b></div>
    <div class="row"><span>Tanggal Tiba</span><b><?= fmt_date($spRow['tanggal_tiba'] ?? null) ?></b></div>
    <div class="row"><span>Total Jumlah</span><b><?= e($totalPack) ?> pack</b></div>
    <div class="row"><span>Pelabuhan Masuk</span><b><?= (int)$sj['pelabuhan_sudah_masuk']===1 ? 'Sudah' : 'Belum' ?></b></div>
  </div>

  <section class="panel">
    <h2 class="sub-head text-center">Detail SI</h2>
    <div class="table-wrap">
      <table class="table tbl-detail-si">
        <thead><tr><th>SI</th><th>Jenis Pack</th><th>Jumlah Pack</th></tr></thead>
        <tbody>
          <?php foreach ($details as $d): ?>
          <tr>
            <td><?= e($d['si']) ?></td>
            <td><?= e($d['jenis_pack']) ?></td>
            <td><?= e($d['jumlah_pack']) ?> Pack</td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr><th colspan="2">Total</th><th><?= e($totalPack) ?></th></tr>
        </tfoot>
      </table>
    </div>
  </section>

  <?php if ((int)$sj['pelabuhan_sudah_masuk'] !== 1): ?>
    <p class="hint">Untuk memulai pengiriman, gunakan tombol <b>Mulai Pengiriman</b> pada daftar Surat Jalan.</p>
  <?php else:
    $sp = $pdo->prepare('SELECT tanggal_tiba, jam_masuk FROM stok_pelabuhan WHERE no_surat = ? ORDER BY id DESC LIMIT 1');
    $sp->execute([$sj['no_surat']]);
    $spRow = $sp->fetch();
  ?>
    <div class="alert alert-ok">
      Barang sudah dikonfirmasi masuk pelabuhan pada
      <?= fmt_date($spRow['tanggal_tiba'] ?? null) ?> jam <?= e($spRow['jam_masuk'] ?? '') ?>.
    </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
