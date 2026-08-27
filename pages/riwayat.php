<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();

$hl = trim($_GET['hl'] ?? '');

// ---------- Filter & pencarian (GET) ----------
$cari         = trim($_GET['cari'] ?? '');
$f_pelabuhan  = trim($_GET['pelabuhan'] ?? '');

// Opsi dropdown (dari data tersedia)
$opsiPelabuhan = $pdo->query('SELECT DISTINCT pelabuhan FROM surat_jalan WHERE pelabuhan IS NOT NULL AND pelabuhan <> "" ORDER BY pelabuhan')
  ->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/../includes/layout/header.php';
// Layout (sidebar + topbar) dikirim utuh di akhir script (PHP auto-flush).
// Tidak ada flush() di sini agar header + filter render bersama (tanpa ruang kosong).

// Sinkronkan status semua SJ ke aturan backend (sumber utama) agar data
// pelabuhan_sudah_masuk konsisten. Dijalankan SETELAH layout dikirim,
// namun SEBELUM query arsip di bawah agar baris tiba sudah terarsip.
// Tidak mengubah tanggal/data lain.
// Catatan: kolom status sengaja TIDAK ditampilkan di Arsip (sesuai permintaan),
// yang ditampilkan hanya Tanggal Tiba & Jam Masuk.
sinkron_semua_status_sj($pdo);

// ARSIP = Surat Jalan yang sudah dikonfirmasi tiba di pelabuhan.
// Data otomatis masuk setelah proses "Konfirmasi Tiba" (pelabuhan_sudah_masuk = 1).
// Jumlah Pack diambil dari detail_surat_jalan (otoritatif, sama dengan Surat Jalan),
// BUKAN dari stok aktual. Stok aktual tidak diubah.
// Status diambil dari kolom status (sudah dihitung backend: Tiba / Tiba Terlambat).
$sql = '
    SELECT sj.no_surat, sj.si, sj.no_mobil, sj.no_vendor, sj.pelabuhan,
           COALESCE(SUM(d.jumlah_pack),0) AS jumlah_pack,
           sp.tanggal_tiba, sp.jam_masuk, sj.tanggal_perkiraan_tiba,
           (SELECT GROUP_CONCAT(d2.si ORDER BY d2.si SEPARATOR ", ") FROM detail_surat_jalan d2 WHERE d2.surat_jalan_id = sj.id) AS si_list
    FROM surat_jalan sj
    INNER JOIN stok_pelabuhan sp ON sp.no_surat = sj.no_surat
    LEFT JOIN detail_surat_jalan d ON d.surat_jalan_id = sj.id
    WHERE sj.pelabuhan_sudah_masuk = 1';
$params = [];
if ($cari !== '') {
  $like = '%' . mb_strtolower($cari) . '%';
  $sql .= ' AND (LOWER(sj.no_surat) LIKE ? OR LOWER(sj.si) LIKE ? OR EXISTS (SELECT 1 FROM detail_surat_jalan d3 WHERE d3.surat_jalan_id = sj.id AND LOWER(d3.si) LIKE ?))';
  $params[] = $like; $params[] = $like; $params[] = $like;
}
if ($f_pelabuhan !== '') {
  $sql .= ' AND sj.pelabuhan = ?';
  $params[] = $f_pelabuhan;
}
$sql .= '
    GROUP BY sj.id, sj.no_surat, sj.si, sj.no_mobil, sj.no_vendor, sj.pelabuhan,
             sp.tanggal_tiba, sp.jam_masuk, sj.tanggal_perkiraan_tiba
    ORDER BY sp.tanggal_tiba DESC, sj.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$arsip = $stmt->fetchAll();

$pageTitle  = 'Arsip';
$activeMenu = 'riwayat';
?>
  <!-- Area Pencarian & Filter (di luar card tabel) -->
  <form method="get" action="" class="filter-bar">
    <input type="hidden" name="page" value="riwayat">
    <div class="filter-field filter-search">
      <label for="cari">Cari Surat Jalan</label>
      <input type="text" id="cari" name="cari" placeholder="No Surat / SI..." value="<?= e($cari) ?>">
    </div>
    <div class="filter-field">
      <label for="pelabuhan">Pelabuhan</label>
      <select id="pelabuhan" name="pelabuhan">
        <option value="">Semua Pelabuhan</option>
        <?php foreach ($opsiPelabuhan as $p): ?><option value="<?= e($p) ?>" <?= $f_pelabuhan === $p ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Terapkan Filter</button>
      <a href="?page=riwayat" class="btn btn-secondary">Reset</a>
    </div>
  </form>

  <section class="panel">
    <h2 class="panel-title">Arsip Surat Jalan</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>No.</th>
            <th>No Surat</th>
            <th>SI</th>
            <th>No Mobil</th>
            <th>No Vendor</th>
            <th>Jumlah Pack</th>
            <th>Pelabuhan</th>
            <th>Tgl Tiba</th>
            <th>Jam Masuk</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($arsip)): ?>
            <tr><td colspan="9" class="empty">Belum ada dokumen terarsip.</td></tr>
          <?php else: $no = 1; foreach ($arsip as $r):
            $rowId = 'arsip-row-' . md5((string)$r['no_surat']);
            $isHl  = ($hl !== '' && (string)$r['no_surat'] === $hl);
          ?>
          <tr id="<?= e($rowId) ?>" class="<?= $isHl ? 'row-highlight' : '' ?>">
            <td class="num"><?= $no++ ?></td>
            <td><?= e($r['no_surat']) ?></td>
            <td><?= e($r['si_list'] ?: $r['si']) ?></td>
            <td><?= e($r['no_mobil']) ?></td>
            <td><?= e($r['no_vendor']) ?></td>
            <td><?= e($r['jumlah_pack']) ?> Pack</td>
            <td><?= e($r['pelabuhan']) ?></td>
            <td><?= fmt_date($r['tanggal_tiba']) ?></td>
            <td><?= e($r['jam_masuk'] ?? '-') ?></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php if ($hl !== ''): ?>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    var el = document.querySelector('tr.row-highlight');
    if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  });
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
