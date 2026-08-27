<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$page = 'surat_jalan';
$pageTitle = 'Surat Jalan';

// ---------- Filter & pencarian (GET) ----------
$cari         = trim($_GET['cari'] ?? '');
$f_pelabuhan  = trim($_GET['pelabuhan'] ?? '');
$f_masuk      = trim($_GET['masuk'] ?? '');

// Opsi dropdown (dari data tersedia, tidak hard-code)
$opsiPelabuhan = $pdo->query('SELECT DISTINCT pelabuhan FROM surat_jalan WHERE pelabuhan IS NOT NULL AND pelabuhan <> "" ORDER BY pelabuhan')
  ->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/../includes/layout/header.php';
// Layout (sidebar + topbar) dikirim utuh di akhir script (PHP auto-flush).
// Tidak ada flush() di sini agar header + filter render bersama (tanpa ruang kosong).

// Sinkron status Surat Jalan (Tiba / Tiba Terlambat / Terlambat) tanpa ubah data lain.
// Dijalankan SETELAH layout dikirim, namun SEBELUM query list di bawah
// agar tabel menampilkan status yang sudah tersinkron.
sinkron_semua_status_sj($pdo);

// ---------- Query list dengan prepared statement ----------
$sql = '
    SELECT sj.id, sj.si, sj.no_surat, sj.no_mobil, sj.no_vendor, sj.pelabuhan,
           sj.tanggal_surat, sj.pelabuhan_sudah_masuk, sj.status,
           (SELECT tanggal_tiba FROM stok_pelabuhan WHERE no_surat = sj.no_surat ORDER BY id DESC LIMIT 1) AS tanggal_tiba,
           (SELECT GROUP_CONCAT(d.si ORDER BY d.si SEPARATOR ", ") FROM detail_surat_jalan d WHERE d.surat_jalan_id = sj.id) AS si_list
    FROM surat_jalan sj
    WHERE 1=1';
$params = [];
if ($cari !== '') {
  $like = '%' . mb_strtolower($cari) . '%';
  $sql .= ' AND (LOWER(sj.no_surat) LIKE ? OR LOWER(sj.si) LIKE ? OR EXISTS (SELECT 1 FROM detail_surat_jalan d WHERE d.surat_jalan_id = sj.id AND LOWER(d.si) LIKE ?))';
  $params[] = $like; $params[] = $like; $params[] = $like;
}
if ($f_pelabuhan !== '') {
  $sql .= ' AND sj.pelabuhan = ?';
  $params[] = $f_pelabuhan;
}
if ($f_masuk !== '') {
  $sql .= ' AND sj.pelabuhan_sudah_masuk = ?';
  $params[] = (int) $f_masuk;
}
$sql .= ' ORDER BY sj.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$list = $stmt->fetchAll();

// si list per SJ (untuk tampilan kolom SI)
$siPerSj = [];
foreach ($list as $r) {
  $siPerSj[$r['id']] = $r['si_list'] ?: $r['si'];
}

?>
  <!-- Area Pencarian & Filter (di luar card tabel) -->
  <form method="get" action="" class="filter-bar">
    <input type="hidden" name="page" value="surat_jalan">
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
    <div class="filter-field">
      <label for="masuk">Pelabuhan Masuk</label>
      <select id="masuk" name="masuk">
        <option value="">Semua</option>
        <option value="1" <?= ($_GET['masuk'] ?? '') === '1' ? 'selected' : '' ?>>Sudah Masuk</option>
        <option value="0" <?= ($_GET['masuk'] ?? '') === '0' ? 'selected' : '' ?>>Belum Masuk</option>
      </select>
    </div>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Terapkan Filter</button>
      <a href="?page=surat_jalan" class="btn btn-secondary">Reset</a>
    </div>
  </form>

  <section class="panel">
    <h2 class="panel-title">Daftar Surat Jalan</h2>
    <div class="table-wrap">
      <table class="table tbl-sj">
        <thead>
          <tr>
            <th>No.</th>
            <th>No Surat</th><th>SI</th><th>No Mobil</th><th>No Vendor</th><th>Jumlah Pack</th>
            <th>Pelabuhan</th><th>Tgl Surat</th><th>Tgl Tiba</th><th>Pelabuhan Masuk</th><th>Status</th><th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($list)): ?>
            <tr><td colspan="12" class="empty">Belum ada Surat Jalan.</td></tr>
          <?php else: $no = 1; foreach ($list as $r): ?>
          <tr>
            <td><?= $no++ ?></td>
            <td><?= e($r['no_surat']) ?></td>
            <td><?= e($siPerSj[$r['id']] ?? $r['si']) ?></td>
            <td><?= e($r['no_mobil']) ?></td>
            <td><?= e($r['no_vendor']) ?></td>
            <td><?= e(total_pack_sj($pdo, (int)$r['id'])) ?></td>
            <td><?= e($r['pelabuhan']) ?></td>
            <td><?= fmt_date($r['tanggal_surat']) ?></td>
            <td><?= fmt_date($r['tanggal_tiba'] ?? null) ?></td>
            <td><?= (int)$r['pelabuhan_sudah_masuk'] === 1 ? '<span class="badge badge-ok">Ya</span>' : '<span class="badge">Belum</span>' ?></td>
            <td>
              <?php
                // Tampilkan status sederhana (3 label saja)
                $stReal = (string)($r['status'] ?? '');
                if ((int)$r['pelabuhan_sudah_masuk'] === 1 || in_array($stReal, ['Tiba','Tiba Terlambat','Terlambat'], true)) {
                    $stLabel = 'Sudah Tiba'; $stCls = 'badge-ok';
                } elseif ($stReal === 'Dalam Perjalanan') {
                    $stLabel = 'Dalam Perjalanan'; $stCls = 'badge-blue';
                } else {
                    $stLabel = 'Menunggu Pengiriman'; $stCls = 'badge-yellow';
                }
              ?>
              <span class="badge <?= $stCls ?>"><?= e($stLabel) ?></span>
            </td>
            <td class="aksi-col">
              <?php if ((int)$r['pelabuhan_sudah_masuk'] === 1): ?>
                <!-- Sudah tiba: Tiba / Tiba Terlambat -->
                <a href="?page=surat_jalan_detail&id=<?= e($r['id']) ?>" class="btn btn-sm"><i class="fa-solid fa-eye"></i> Lihat Detail</a>
                <a href="?page=riwayat&hl=<?= urlencode((string)$r['no_surat']) ?>" class="btn btn-sm btn-secondary"><i class="fa-solid fa-box-archive"></i> Buka Arsip</a>
              <?php else: ?>
                <?php if (($r['status'] ?? '') === 'Menunggu Pengiriman'): ?>
                  <!-- Menunggu Pengiriman: bisa Mulai Pengiriman -->
                  <form method="post" action="?page=surat_jalan_kirim" class="block" id="form-kirim-<?= e($r['id']) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                    <input type="hidden" name="redirect" value="surat_jalan">
                    <button type="button" class="btn btn-sm btn-blue" onclick="bukaModalKirim('form-kirim-<?= e($r['id']) ?>')">Mulai Pengiriman</button>
                  </form>
                <?php elseif (in_array(($r['status'] ?? ''), ['Dalam Perjalanan','Terlambat'], true)): ?>
                  <!-- Dalam Perjalanan / Terlambat: bisa Konfirmasi Tiba langsung dari daftar -->
                  <button type="button" class="btn btn-sm btn-green" onclick="bukaModalTiba(<?= (int)$r['id'] ?>)"><i class="fa-solid fa-circle-check"></i> Konfirmasi Tiba</button>
                <?php endif; ?>
                <a href="?page=surat_jalan_detail&id=<?= e($r['id']) ?>" class="btn btn-sm"><i class="fa-solid fa-eye"></i> Lihat Detail</a>
               <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>

<!-- Modal konfirmasi Mulai Pengiriman -->
<div class="modal-overlay" id="modalKirim" style="display:none;">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="modalKirimTitle">
    <h3 class="modal-title" id="modalKirimTitle">Mulai Pengiriman</h3>
    <p class="modal-msg">Lanjutkan untuk memulai proses pengiriman?</p>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" onclick="tutupModalKirim()">Batal</button>
      <button type="button" class="btn btn-primary" id="modalKirimOk">Mulai Pengiriman</button>
    </div>
  </div>
</div>

<!-- Modal konfirmasi Tiba (langsung dari daftar Surat Jalan) -->
<div class="modal-overlay" id="modalTiba" style="display:none;">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="modalTibaTitle">
    <h3 class="modal-title" id="modalTibaTitle">Konfirmasi Barang Tiba</h3>
    <p class="modal-msg">Lengkapi tanggal dan jam kedatangan barang.</p>
    <form method="post" action="?page=surat_jalan_konfirmasi" id="formTiba">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="tibaId" value="">
      <input type="hidden" name="redirect" value="surat_jalan">
      <div class="form-grid" style="margin-top:8px;">
        <div class="form-group">
          <label>Tanggal Tiba</label>
          <input type="date" name="tanggal_tiba" required>
        </div>
        <div class="form-group">
          <label>Jam Masuk</label>
          <input type="time" name="jam_masuk" required>
        </div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="tutupModalTiba()">Batal</button>
        <button type="submit" class="btn btn-primary">Konfirmasi Tiba</button>
      </div>
    </form>
  </div>
</div>
<script>
  var _formKirimTarget = null;
  function bukaModalKirim(formId) {
    _formKirimTarget = formId;
    document.getElementById('modalKirim').style.display = 'flex';
  }
  function tutupModalKirim() {
    document.getElementById('modalKirim').style.display = 'none';
    _formKirimTarget = null;
  }
  document.getElementById('modalKirimOk').addEventListener('click', function () {
    if (_formKirimTarget) {
      document.getElementById(_formKirimTarget).submit();
    }
  });
  document.getElementById('modalKirim').addEventListener('click', function (e) {
    if (e.target === this) tutupModalKirim();
  });

  // Modal Konfirmasi Tiba
  function bukaModalTiba(id) {
    document.getElementById('tibaId').value = id;
    document.getElementById('modalTiba').style.display = 'flex';
  }
  function tutupModalTiba() {
    document.getElementById('modalTiba').style.display = 'none';
  }
  document.getElementById('modalTiba').addEventListener('click', function (e) {
    if (e.target === this) tutupModalTiba();
  });
</script>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
