<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/stok.php';

require_login();
$page = 'surat_jalan';
$pageTitle = 'Buat Surat Jalan';

// Ambil permintaan yang dipilih (1 permintaan -> 1 SJ)
$permintaan = null;
if (isset($_GET['permintaan'])) {
    $stmt = $pdo->prepare('SELECT * FROM permintaan_stok WHERE id = ?');
    $stmt->execute([(int) $_GET['permintaan']]);
    $permintaan = $stmt->fetch();

    // Validasi: 1 SI hanya boleh memiliki 1 Surat Jalan.
    // Jika permintaan ini sudah punya SJ, tolak akses form (cegah duplikat via URL).
    if ($permintaan) {
        $c = $pdo->prepare('SELECT COUNT(*) FROM surat_jalan WHERE permintaan_id = ?');
        $c->execute([$permintaan['id']]);
        if ((int) $c->fetchColumn() > 0) {
            flash_set('Permintaan ini (SI ' . $permintaan['si'] . ') sudah memiliki Surat Jalan.', 'danger');
            redirect('stok_gbk');
        }
        // Validasi: permintaan yang stoknya belum mencukupi TIDAK boleh diproses.
        if (($permintaan['status'] ?? '') === 'Menunggu Stok') {
            flash_set('Permintaan ini (SI ' . $permintaan['si'] . ') berstatus Menunggu Stok. Stok belum mencukupi untuk diproses.', 'danger');
            redirect('stok_gbk');
        }
    }
}

$edit = null;
if (isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM surat_jalan WHERE id = ?');
    $stmt->execute([(int) $_GET['id']]);
    $edit = $stmt->fetch();
}
$title = $edit ? 'Edit Surat Jalan' : 'Buat Surat Jalan';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $permintaanId = (int) ($_POST['permintaan_id'] ?? 0);
    $jenis   = trim($_POST['jenis_pack'] ?? '');
    $pelabuhan = trim($_POST['pelabuhan'] ?? '');
    $jumlah   = (int) ($_POST['jumlah_pack'] ?? 0);

    $data = [
        'id'          => (int) ($_POST['id'] ?? 0),
        'permintaan_id' => $permintaanId,
        'no_surat'    => trim($_POST['no_surat'] ?? ''),
        'no_mobil'    => trim($_POST['no_mobil'] ?? ''),
        'no_vendor'   => trim($_POST['no_vendor'] ?? ''),
        'pelabuhan'   => $_POST['pelabuhan'] ?? '',
        'tanggal_surat'          => $_POST['tanggal_surat'] ?? '',
        'tanggal_perkiraan_tiba' => $_POST['tanggal_perkiraan_tiba'] ?? '',
        // Status awal Surat Jalan BARU selalu "Menunggu Pengiriman".
        // Tidak diambil dari input user (tidak ada field status di form).
        // Untuk EDIT, pertahankan status yang sudah ada (jangan diubah otomatis).
        'status'      => $edit ? ($edit['status'] ?? 'Menunggu Pengiriman') : 'Menunggu Pengiriman',
    ];

    if ($jumlah <= 0) {
        flash_set('Jumlah pack harus lebih dari 0.', 'danger');
    } else {
        // SI diambil dari permintaan (sudah diinput admin & tersimpan permanen)
        $si = $permintaan['si'] ?? '';
        if (!$si) {
            flash_set('Permintaan ini belum memiliki SI. Buat ulang permintaan dengan SI.', 'danger');
        } else {
            $data['items'] = [['si' => $si, 'jenis_pack' => $jenis, 'jumlah_pack' => $jumlah]];
            $res = simpan_surat_jalan($pdo, $data);
            if ($res['ok']) {
                flash_set($res['msg'], 'success', $edit ? 'Surat Jalan Diperbarui' : 'Surat Jalan Berhasil');
                redirect('surat_jalan');
            } else {
                flash_set($res['msg'], 'danger', 'Gagal Menyimpan');
            }
        }
    }
}

// Ambil data untuk prefill form
$prefillJenis = $permintaan['jenis_pack'] ?? ($edit ? '' : '');
$prefillJumlah = $permintaan['jumlah_request'] ?? ($edit ? total_pack_sj($pdo, (int)$edit['id']) : '');
// pelabuhan TIDAK di-prefill dari permintaan (permintaan tidak punya pelabuhan);
// diisi admin saat Buat Surat Jalan.

require_once __DIR__ . '/../includes/layout/header.php';
?>
<div class="content">
  <div class="panel-head">
    <h2><?= e($title) ?></h2>
  </div>

  <?php /* Flash notifikasi sudah ditampilkan sebagai modal popup oleh header.php */ ?>

  <form method="post" class="form-card">
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= e($edit['id']) ?>"><?php endif; ?>
    <?php if ($permintaan): ?><input type="hidden" name="permintaan_id" value="<?= e($permintaan['id']) ?>"><?php endif; ?>

    <div class="form-grid">
      <div class="form-group">
        <label>No Surat</label>
        <input type="text" name="no_surat" value="<?= e($edit['no_surat'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label>No Mobil</label>
        <input type="text" name="no_mobil" value="<?= e($edit['no_mobil'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>No Vendor</label>
        <input type="text" name="no_vendor" value="<?= e($edit['no_vendor'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Pelabuhan <span class="req">*</span></label>
        <input type="text" name="pelabuhan" value="<?= e($edit ? $edit['pelabuhan'] : '') ?>" required placeholder="diisi saat Buat Surat Jalan">
      </div>
      <div class="form-group">
        <label>Jenis Pack</label>
        <input type="text" name="jenis_pack" value="<?= e($edit ? $edit['si'] : $prefillJenis) ?>" <?= $permintaan ? 'readonly' : 'required' ?>>
      </div>
      <div class="form-group">
        <label>Jumlah Pack (dari Permintaan)</label>
        <input type="number" name="jumlah_pack" min="1" value="<?= e($prefillJumlah) ?>" <?= $permintaan ? 'readonly' : 'required' ?>>
      </div>
      <div class="form-group">
        <label>SI (otomatis dari Permintaan)</label>
        <input type="text" name="si_display" value="<?= e($permintaan['si'] ?? '') ?>" readonly>
      </div>
      <div class="form-group">
        <label>Tanggal Surat</label>
        <input type="date" name="tanggal_surat" value="<?= e($edit['tanggal_surat'] ?? '') ?>">
      </div>
    </div>

    <?php if ($permintaan): ?>
      <div class="alert alert-info">Surat Jalan dibuat dari Permintaan <b><?= e($permintaan['si']) ?></b> (<?= e($permintaan['jenis_pack']) ?>, <?= e($permintaan['jumlah_request']) ?> pack). Stok aktual sudah dikurangi saat permintaan dibuat. SI otomatis: <b><?= e($permintaan['si']) ?></b>. Isi Pelabuhan di bawah ini.</div>
    <?php endif; ?>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Simpan</button>
      <a href="<?= $permintaan && !$edit ? '?page=stok_gbk' : '?page=surat_jalan' ?>" class="btn btn-ghost">Batal</a>
    </div>
  </form>
</div>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
