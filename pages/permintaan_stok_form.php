<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$page = 'stok_gbk';
$pageTitle = 'Buat Permintaan Stok';

$stokAktual = list_stok_aktual($pdo);
$stokHabis = array_filter($stokAktual, fn($s) => (int)$s['jumlah_pack'] > 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Ambil dari dropdown stok aktual (robust, tidak bergantung JS)
    $stokKey = trim($_POST['stok_key'] ?? '');
    $jenis = $pelabuhan = '';
    if ($stokKey !== '' && strpos($stokKey, '|') !== false) {
        [$jenis, $pelabuhan] = explode('|', $stokKey, 2);
    }
    // fallback jika hidden terisi manual
    if ($jenis === '') { $jenis = trim($_POST['jenis_pack'] ?? ''); }
    if ($pelabuhan === '') { $pelabuhan = trim($_POST['pelabuhan'] ?? ''); }
    $jumlah = (int)($_POST['jumlah_request'] ?? 0);
    $res = buat_permintaan($pdo, [
        'jenis_pack' => $jenis,
        'pelabuhan' => $pelabuhan,
        'jumlah_request' => $jumlah,
    ]);
    if ($res['ok']) {
        flash_set($res['msg'], 'success', 'Permintaan Berhasil');
        redirect('stok_gbk');
    } else {
        flash_set($res['msg'], 'danger', 'Gagal Menyimpan');
    }
}

require_once __DIR__ . '/../includes/layout/header.php';
?>
<div class="content">
  <div class="panel-head">
    <h2>Buat Permintaan Stok</h2>
  </div>

  <?php /* Flash notifikasi (sukses/error) sudah ditampilkan sebagai modal popup oleh header.php */ ?>

  <form method="post" class="form-card">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="form-group">
        <label>Stok Aktual (Jenis Pack &amp; Pelabuhan) <span class="req">*</span></label>
        <?php if (empty($stokHabis)): ?>
          <div class="alert alert-warning">Belum ada stok aktual tersedia. Silakan tambah via "Kelola Stok Aktual" di halaman Stok GBJ.</div>
        <?php else: ?>
        <select name="stok_key" id="stok_key" class="form-control" required onchange="syncStokAktual()">
          <option value="">-- Pilih stok aktual --</option>
          <?php foreach ($stokHabis as $s): ?>
            <?php $key = $s['jenis_pack'] . '|' . $s['pelabuhan']; ?>
            <option value="<?= e($key) ?>" data-jenis="<?= e($s['jenis_pack']) ?>" data-pelabuhan="<?= e($s['pelabuhan']) ?>" data-jumlah="<?= (int)$s['jumlah_pack'] ?>" <?= (($_POST['stok_key'] ?? '') === $key) ? 'selected' : '' ?>>
              <?= e($s['jenis_pack']) ?> | <?= e($s['pelabuhan']) ?> | Tersedia: <?= (int)$s['jumlah_pack'] ?> pack
            </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="jenis_pack" id="jenis_pack" value="<?= e($_POST['jenis_pack'] ?? '') ?>">
        <input type="hidden" name="pelabuhan" id="pelabuhan" value="<?= e($_POST['pelabuhan'] ?? '') ?>">
        <?php endif; ?>
      </div>
      <div class="form-group">
        <label>Jumlah Permintaan <span class="req">*</span></label>
        <input type="number" min="1" name="jumlah_request" id="jumlah_request" class="form-control" value="<?= e($_POST['jumlah_request'] ?? '') ?>" required>
        <small class="muted" id="info_sisa"></small>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary" <?= empty($stokHabis) ? 'disabled' : '' ?>>Simpan Permintaan</button>
      <a href="?page=stok_gbk" class="btn btn-ghost">Batal</a>
    </div>
  </form>
</div>

<script>
function syncStokAktual() {
  var sel = document.getElementById('stok_key');
  var opt = sel.options[sel.selectedIndex];
  var jp = opt.getAttribute('data-jenis') || '';
  var pl = opt.getAttribute('data-pelabuhan') || '';
  var jml = parseInt(opt.getAttribute('data-jumlah') || '0', 10);
  document.getElementById('jenis_pack').value = jp;
  document.getElementById('pelabuhan').value = pl;
  var info = document.getElementById('info_sisa');
  if (jp) {
    info.textContent = 'Stok tersedia: ' + jml + ' pack untuk ' + jp + ' | ' + pl;
  } else {
    info.textContent = '';
  }
}
document.addEventListener('DOMContentLoaded', syncStokAktual);
</script>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
