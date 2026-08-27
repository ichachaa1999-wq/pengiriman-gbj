<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$pageTitle = 'Stok GBJ';
$act = $_GET['act'] ?? 'list';

/* ---------------- BAGIAN: HAPUS (SOFT) STOK AKTUAL ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'hapus_stok') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $res = hapus_stok_aktual($pdo, $id);
    flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Data Berhasil Dihapus' : 'Gagal Menghapus');
    redirect('stok_gbk');
}

/* ---------------- LOAD DATA EDIT STOK (untuk tampilan form Edit) ---------------- */
$editStok = null;
if ($act === 'edit_stok' && isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM stok_aktual WHERE id = ?');
    $stmt->execute([(int) $_GET['id']]);
    $editStok = $stmt->fetch();
}

/* ---------------- BAGIAN: TAMBAH STOK AKTUAL (jenis pack BARU SAJA) ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'save_stok_tambah') {
    csrf_check();
    $jenis  = trim($_POST['jenis_pack'] ?? '');
    $jumlah = (int) ($_POST['jumlah_pack'] ?? 0);
    // TAMBAH STOK khusus jenis pack BARU (menolak duplikat -> arahkan ke Tambah Jumlah Stok).
    $res = tambah_jenis_pack_baru($pdo, $jenis, $jumlah);
    flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Stok Berhasil' : 'Gagal Menyimpan');
    redirect('stok_gbk');
}

/* ---------------- BAGIAN: TAMBAH JUMLAH STOK (pengganti Edit) ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'save_stok_tambah_jumlah') {
    csrf_check();
    $editId = (int) ($_POST['edit_id'] ?? 0);
    $jumlah = (int) ($_POST['jumlah_penambahan'] ?? 0);
    // TAMBAH JUMLAH: stok_lama + jumlah_penambahan = stok_baru (tidak ganggu permintaan/SJ).
    $res = tambah_jumlah_stok($pdo, $editId, $jumlah);
    flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Stok Berhasil Ditambah' : 'Gagal Menyimpan');
    redirect('stok_gbk');
}

/* ---------------- BAGIAN: BUAT PERMINTAAN ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'save_permintaan') {
    csrf_check();
    $si = strtoupper(trim($_POST['si'] ?? ''));
    $stokKey = trim($_POST['stok_key'] ?? '');
    $jenis = trim($_POST['jenis_pack'] ?? '');
    if ($jenis === '' && $stokKey !== '') {
        // fallback: ambil bagian pertama sebelum '|' (konsisten dgn permintaan_stok_form)
        $jenis = explode('|', $stokKey, 2)[0];
    }
    $jumlah = (int) ($_POST['jumlah_request'] ?? 0);
    $res = buat_permintaan($pdo, [
        'si' => $si,
        'jenis_pack' => $jenis,
        'jumlah_request' => $jumlah,
    ]);
    flash_set($res['msg'], $res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Permintaan Berhasil' : 'Gagal Menyimpan');
    redirect('stok_gbk');
}

/* ---------------- DATA TAMPIL ---------------- */
// Sinkronisasi status permintaan berdasarkan stok terkini (Menunggu Stok <-> Menunggu SJ)
sync_status_permintaan($pdo);
$stokAktual = list_stok_aktual($pdo);
// Permintaan boleh dibuat untuk jenis pack mana pun (termasuk stok 0 / minus),
// sehingga dropdown memakai SELURUH stok aktual.
$stokUntukPermintaan = $stokAktual;
$permintaan = list_permintaan($pdo);

require_once __DIR__ . '/../includes/layout/header.php';
?>

<?php if ($act === 'tambah_stok' || $act === 'edit_stok'): ?>
  <!-- FORM TAMBAH JUMLAH STOK (pengganti Edit) / TAMBAH STOK (jenis baru) -->
  <div class="content">
    <div class="panel-head"><h2><?= $editStok ? 'Tambah Jumlah Stok' : 'Tambah Stok' ?></h2></div>
    <?php if (flash_has()): ?><div class="alert alert-<?= flash_type() ?>"><?= flash_msg() ?></div><?php endif; ?>
    <form method="post" class="form-card">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="<?= $editStok ? 'save_stok_tambah_jumlah' : 'save_stok_tambah' ?>">
      <?php if ($editStok): ?><input type="hidden" name="edit_id" value="<?= e($editStok['id']) ?>"><?php endif; ?>
      <div class="form-grid">
        <?php if ($editStok): ?>
          <div class="form-group">
            <label>Jenis Pack <span class="req">*</span></label>
            <input type="text" name="jenis_pack" value="<?= e($editStok['jenis_pack']) ?>" readonly required>
          </div>
          <div class="form-group">
            <label>Stok Saat Ini</label>
            <div class="info-box"><?= (int)$editStok['jumlah_pack'] ?> Pack</div>
          </div>
          <div class="form-group">
            <label>Jumlah Penambahan <span class="req">*</span></label>
            <input type="number" min="1" name="jumlah_penambahan" id="jumlah_penambahan" value="" required oninput="previewTambah()">
            <small class="hint">Stok akan <b>ditambahkan</b> ke saldo jenis pack ini. Stok baru = stok lama + jumlah penambahan.</small>
            <div class="info-box" id="info_tambah" style="margin-top:6px;"></div>
          </div>
        <?php else: ?>
          <div class="form-group">
            <label>Nama Jenis Pack Baru <span class="req">*</span></label>
            <input type="text" name="jenis_pack" id="jenis_pack_baru" placeholder="mis. PackA03" required>
            <small class="hint">Khusus jenis pack <b>baru</b>. Jika jenis pack sudah ada, gunakan \"Tambah Jumlah Stok\" dari kolom Aksi.</small>
          </div>
          <div class="form-group">
            <label>Jumlah Stok Awal <span class="req">*</span></label>
            <input type="number" min="0" name="jumlah_pack" id="jumlah_masuk" value="" required>
          </div>
        <?php endif; ?>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="?page=stok_gbk" class="btn btn-ghost">Batal</a>
      </div>
    </form>
    <?php if ($editStok): ?>
    <script>
      function previewTambah(){
        var lama = <?= (int)($editStok['jumlah_pack'] ?? 0) ?>;
        var jml = parseInt(document.getElementById('jumlah_penambahan').value||'0',10);
        if (isNaN(jml) || jml < 0) jml = 0;
        var baru = lama + jml;
        var box = document.getElementById('info_tambah');
        box.style.display='block';
        box.textContent = 'Stok lama: '+lama+' Pack  +  Penambahan: '+jml+' Pack  =  Stok baru: '+baru+' Pack';
      }
      document.addEventListener('DOMContentLoaded', previewTambah);
    </script>
    <?php endif; ?>
  </div>

<?php elseif ($act === 'buat_permintaan'): ?>
  <!-- FORM BUAT PERMINTAAN (pilih dari stok aktual) -->
  <div class="content">
    <div class="panel-head"><h2>Buat Permintaan</h2></div>
    <?php if (flash_has()): ?><div class="alert alert-<?= flash_type() ?>"><?= flash_msg() ?></div><?php endif; ?>
    <form method="post" class="form-card">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="save_permintaan">
      <div class="form-grid">
        <div class="form-group">
          <label>SI <span class="req">*</span></label>
          <input type="text" name="si" id="si" class="form-control" placeholder="mis. SI001" required>
        </div>
        <div class="form-group">
          <label>Stok <span class="req">*</span></label>
          <?php if (empty($stokUntukPermintaan)): ?>
            <div class="alert alert-warning">Belum ada stok aktual tersedia. Tambah dulu via "Tambah Stok" di atas.</div>
          <?php else: ?>
          <select name="stok_key" id="stok_key" class="form-control" required onchange="syncStok()">
            <option value="">-- Pilih stok aktual --</option>
            <?php foreach ($stokUntukPermintaan as $s):
              $key = $s['jenis_pack']; ?>
              <option value="<?= e($key) ?>" data-jumlah="<?= (int)$s['jumlah_pack'] ?>">
                <?= e($s['jenis_pack']) ?> (stok <?= (int)$s['jumlah_pack'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <input type="hidden" name="jenis_pack" id="jenis_pack">
          <?php endif; ?>
        </div>
        <div class="form-group">
          <label>Stok Tersedia</label>
          <div class="info-box" id="info_tersedia">- Pack</div>
        </div>
        <div class="form-group">
          <label>Jumlah Permintaan <span class="req">*</span></label>
          <input type="number" min="1" name="jumlah_request" id="jumlah_request" class="form-control" required oninput="syncStok()">
        </div>
        <div class="form-group">
          <label>Sisa Setelah Permintaan</label>
          <div class="info-box" id="info_sisa">- Pack</div>
          <small class="hint" id="hint_selisih" style="display:none; color:#dc2626;">Permintaan melebihi stok. Selisih negatif menunjukkan kekurangan stok.</small>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Simpan Permintaan</button>
        <a href="?page=stok_gbk" class="btn btn-ghost">Batal</a>
      </div>
    </form>
  </div>
  <script>
  function syncStok(){
    var sel=document.getElementById('stok_key');
    if(!sel) return;
    var opt=sel.options[sel.selectedIndex];
    var jml=parseInt(opt.getAttribute('data-jumlah')||'0',10);
    var jp=opt.value||'';  // ambil VALUE option (= jenis_pack murni), BUKAN teks
    document.getElementById('jenis_pack').value=jp;
    var req=parseInt(document.getElementById('jumlah_request').value||'0',10);
    if(isNaN(req)) req=0;
    document.getElementById('info_tersedia').textContent=jml+' Pack';
    var sisa=jml-req;
    var box=document.getElementById('info_sisa');
    box.textContent=(isNaN(sisa)?'-':sisa)+' Pack';
    // selisih negatif -> merah sebagai tanda kekurangan
    box.style.color = (sisa < 0) ? '#dc2626' : '';
    var hint=document.getElementById('hint_selisih');
    if(hint) hint.style.display = (sisa < 0) ? 'block' : 'none';
  }
  document.addEventListener('DOMContentLoaded',syncStok);
  </script>

<?php else: ?>
  <!-- LIST: BAGIAN 1 STOK AKTUAL + BAGIAN 2 PERMINTAAN -->
  <section class="panel">
    <?php if (flash_has()): ?><div class="alert alert-<?= flash_type() ?>"><?= flash_msg() ?></div><?php endif; ?>

    <!-- BAGIAN 1: STOK AKTUAL -->
    <h3 class="sub-head"><i class="fa-solid fa-boxes-packing"></i> Stok Aktual</h3>
    <div class="aksi-bar">
      <a class="btn btn-primary btn-sm" href="?page=stok_gbk&act=tambah_stok"><i class="fa-solid fa-plus"></i> Tambah Stok</a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>No.</th><th>Jenis Pack</th><th>Jumlah Stok</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php if (empty($stokAktual)): ?>
            <tr><td colspan="4" class="empty">Belum ada stok aktual. Klik "Tambah Stok".</td></tr>
          <?php else: $no = 1; foreach ($stokAktual as $s):
            $dipakai  = ((int) ($s['sudah_dipakai'] ?? 0) > 0); ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= e($s['jenis_pack']) ?></td>
              <td><?= (int)$s['jumlah_pack'] ?> Pack</td>
              <td>
                <a class="btn btn-sm btn-ghost" href="?page=stok_gbk&act=edit_stok&id=<?= $s['id'] ?>"><i class="fa-solid fa-plus"></i> Tambah Jumlah Stok</a>
                <?php if (!$dipakai): ?>
                  <form method="post" style="display:inline" onsubmit="return konfirmasiHapusStok(this);">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="hapus_stok">
                    <input type="hidden" name="id" value="<?= $s['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash"></i> Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <!-- BAGIAN 2: PERMINTAAN STOK GBJ -->
    <h3 class="sub-head mt-section"><i class="fa-solid fa-clipboard-list"></i> Permintaan Stok GBJ</h3>
    <div class="aksi-bar">
      <a class="btn btn-primary btn-sm" href="?page=stok_gbk&act=buat_permintaan"><i class="fa-solid fa-plus"></i> Buat Permintaan</a>
    </div>
    <div class="table-wrap">
      <table class="table tbl-permintaan">
        <thead><tr><th>No.</th><th>SI</th><th>Jenis Pack</th><th>Jumlah Permintaan</th><th>Sisa Stok</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php if (empty($permintaan)): ?>
            <tr><td colspan="7" class="empty">Belum ada permintaan stok.</td></tr>
          <?php else: $no = 1;
                  $stokMap = [];
                  foreach ($stokAktual as $sa) { $stokMap[$sa['jenis_pack']] = (int)$sa['jumlah_pack']; }
                  foreach ($permintaan as $p):
            $si = $p['si'] ?? '-'; ?>
            <tr>
              <td class="num"><?= $no++ ?></td>
              <td><?= e($si) ?></td>
              <td><?= e($p['jenis_pack']) ?></td>
              <td><?= (int)$p['jumlah_request'] ?> Pack</td>
              <td>
                <?php if ($p['status'] === 'Menunggu Stok'):
                        $stokSekarang = (int) ($stokMap[$p['jenis_pack']] ?? 0);
                        $kurang = (int)$p['jumlah_request'] - $stokSekarang; ?>
                  <span class="badge badge-warning" title="Stok belum mencukupi">Kurang <?= $kurang ?> Pack</span>
                <?php else: ?>
                  <?= (int)$p['sisa_stok_aktual'] ?> Pack
                <?php endif; ?>
              </td>
              <td><span class="badge badge-<?= $p['status'] === 'Menunggu Stok' ? 'warning' : ($p['status'] === 'Menunggu SJ' ? 'info' : 'ok') ?>"><?= e($p['status']) ?></span></td>
              <td>
                <?php if ($p['status'] === 'Menunggu SJ'): ?>
                  <a class="btn btn-sm btn-primary" href="?page=surat_jalan_form&permintaan=<?= $p['id'] ?>"><i class="fa-solid fa-truck-fast"></i> Buat SJ</a>
                <?php elseif ($p['status'] === 'Menunggu Stok'): ?>
                  <span class="badge badge-warning" title="Stok belum mencukupi, tombol Buat SJ akan muncul setelah stok tersedia">Menunggu Stok</span>
                <?php else: ?>
                  <span class="badge badge-ok">Sudah SJ</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<script>
function konfirmasiHapusStok(form) {
    showConfirm({
        title: 'Hapus Data',
        msg: 'Apakah Anda yakin ingin menghapus data ini?',
        confirmLabel: 'Hapus',
        cancelLabel: 'Batal',
        onConfirm: function () { form.submit(); }
    });
    return false;
}
</script>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
