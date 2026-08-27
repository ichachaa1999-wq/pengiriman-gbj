<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$page = 'dashboard';
$pageTitle = 'Dashboard';

require_once __DIR__ . '/../includes/layout/header.php';
// Layout (sidebar + topbar) dikirim utuh di akhir script (PHP auto-flush).
// Tidak ada flush() di sini agar header + filter render bersama (tanpa ruang kosong).

// Sinkronkan status semua SJ ke aturan backend (sumber utama).
// Dijalankan SETELAH layout dikirim, namun SEBELUM query status di bawah
// agar tabel menampilkan status yang sudah tersinkron.
sinkron_semua_status_sj($pdo);

/* ============================================================
 * RINGKASAN DASHBOARD (sumber data terbaru, SELECT murni)
 * - stok aktual      -> stok_aktual
 * - permintaan       -> permintaan_stok
 * - surat jalan      -> surat_jalan / detail_surat_jalan
 * - stok pelabuhan   -> stok_pelabuhan
 * Tidak menggunakan stok_gbk sebagai sumber stok aktual.
 * Tidak ada penulisan ke DB (status dihitung dari aturan).
 * ============================================================ */

// Total Stok Aktual (saldo tersedia)
$total_stok_aktual = (int) $pdo->query('SELECT COALESCE(SUM(jumlah_pack),0) FROM stok_aktual')->fetchColumn();

// Permintaan Menunggu SJ = permintaan_stok yang BELUM punya Surat Jalan
$permintaan_menunggu_sj = (int) $pdo->query(
    'SELECT COUNT(*) FROM permintaan_stok p
     WHERE NOT EXISTS (
         SELECT 1 FROM detail_surat_jalan d
         JOIN surat_jalan s ON s.id = d.surat_jalan_id
         WHERE d.si = p.si
     )'
)->fetchColumn();

// Status Surat Jalan (sudah disinkron ke aturan backend via sinkron_semua_status_sj di atas)
// Sudah Tiba = Tiba atau Tiba Terlambat (sudah dikonfirmasi tiba)
$sudah_tiba = (int) $pdo->query("SELECT COUNT(*) FROM surat_jalan WHERE status IN ('Tiba','Tiba Terlambat')")->fetchColumn();
// Terlambat = status Terlambat (belum tiba & lewat jadwal)
$terlambat = (int) $pdo->query("SELECT COUNT(*) FROM surat_jalan WHERE status = 'Terlambat'")->fetchColumn();
// Menunggu Pengiriman
$menunggu_pengiriman = (int) $pdo->query("SELECT COUNT(*) FROM surat_jalan WHERE status = 'Menunggu Pengiriman'")->fetchColumn();
// Dalam Perjalanan
$dalam_perjalanan = (int) $pdo->query("SELECT COUNT(*) FROM surat_jalan WHERE status = 'Dalam Perjalanan'")->fetchColumn();

// Total Stok Pelabuhan (barang yang sudah masuk)
$total_stok_pelabuhan = (int) $pdo->query('SELECT COALESCE(SUM(jumlah_pack),0) FROM stok_pelabuhan')->fetchColumn();

$stats = [
    ['label' => 'Total Stok Aktual',     'value' => $total_stok_aktual . ' Pack', 'cls' => 'stat-blue'],
    ['label' => 'Permintaan Menunggu SJ','value' => $permintaan_menunggu_sj,       'cls' => 'stat-gray'],
    ['label' => 'Menunggu Pengiriman',   'value' => $menunggu_pengiriman,         'cls' => 'stat-yellow'],
    ['label' => 'Dalam Perjalanan',      'value' => $dalam_perjalanan,            'cls' => 'stat-indigo'],
    ['label' => 'Terlambat',             'value' => $terlambat,                   'cls' => 'stat-red'],
    ['label' => 'Sudah Tiba',            'value' => $sudah_tiba,                  'cls' => 'stat-green'],
    ['label' => 'Total Stok Pelabuhan',  'value' => $total_stok_pelabuhan . ' Pack', 'cls' => 'stat-purple'],
];

// Surat Jalan Terbaru
$recent = $pdo->query('
    SELECT sj.id, sj.no_surat, sj.si, sj.pelabuhan, sj.tanggal_perkiraan_tiba, sj.status,
           (SELECT GROUP_CONCAT(d.jenis_pack ORDER BY d.jenis_pack SEPARATOR \', \')
            FROM detail_surat_jalan d WHERE d.surat_jalan_id = sj.id) AS jenis,
           (SELECT COALESCE(SUM(d.jumlah_pack),0)
            FROM detail_surat_jalan d WHERE d.surat_jalan_id = sj.id) AS jumlah
    FROM surat_jalan sj
    ORDER BY sj.id DESC
    LIMIT 8
')->fetchAll();

?>
<div class="content dashboard-content">
  <div class="stats">
    <div class="stats-row row-1">
      <?php foreach (array_slice($stats, 0, 4) as $s): ?>
        <div class="stat-card <?= $s['cls'] ?>">
          <div class="stat-value"><?= e($s['value']) ?></div>
          <div class="stat-label"><?= e($s['label']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="stats-row row-2">
      <?php foreach (array_slice($stats, 4, 3) as $s): ?>
        <div class="stat-card <?= $s['cls'] ?>">
          <div class="stat-value"><?= e($s['value']) ?></div>
          <div class="stat-label"><?= e($s['label']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($terlambat > 0): ?>
  <div class="alert alert-warn">
    <strong>⚠️ Surat Jalan Terlambat</strong><br>
    Ada <?= e($terlambat) ?> Surat Jalan yang melewati tanggal perkiraan tiba.
  </div>
  <?php endif; ?>

  <div class="recent">
    <h2>Surat Jalan Terbaru</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>No.</th>
            <th>No Surat</th>
            <th>SI</th>
            <th>Jenis Pack</th>
            <th>Jumlah Pack</th>
            <th>Pelabuhan</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recent)): ?>
            <tr><td colspan="7" class="empty">Belum ada Surat Jalan.</td></tr>
          <?php else: $no = 1; foreach ($recent as $r): ?>
          <tr>
            <td class="num"><?= $no++ ?></td>
            <td><?= e($r['no_surat']) ?></td>
            <td><?= e($r['si']) ?></td>
            <td><?= e($r['jenis'] ?: '-') ?></td>
            <td class="num"><?= e($r['jumlah']) ?> Pack</td>
            <td><?= e($r['pelabuhan']) ?></td>
            <td><?= status_badge($r['status']) ?></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
