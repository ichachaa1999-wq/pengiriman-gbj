<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$page = 'stok_gbj';

$edit = null;
if (isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM stok_gbj WHERE id = ?');
    $stmt->execute([(int) $_GET['id']]);
    $edit = $stmt->fetch();
}

// proses simpan (hanya field yang ada di DB: si, jumlah_pack, jenis_pack, pelabuhan)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $si          = trim($_POST['si'] ?? '');
    $jumlah_pack = (int) ($_POST['jumlah_pack'] ?? 0);
    $jenis_pack  = trim($_POST['jenis_pack'] ?? '');
    $pelabuhan   = trim($_POST['pelabuhan'] ?? '');
    $id          = (int) ($_POST['id'] ?? 0);

    if ($si === '' || $jumlah_pack <= 0) {
        flash_set('SI dan Jumlah Pack wajib diisi dengan benar.', 'danger', 'Gagal Menyimpan');
    } else {
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE stok_gbj SET si=?, jumlah_pack=?, jenis_pack=?, pelabuhan=? WHERE id=?');
            $stmt->execute([$si, $jumlah_pack, $jenis_pack, $pelabuhan, $id]);
            flash_set('Data Stok GBJ diperbarui.', 'success', 'Stok Berhasil Diperbarui');
        } else {
            $stmt = $pdo->prepare('INSERT INTO stok_gbj (si, jumlah_pack, jenis_pack, pelabuhan, status_proses) VALUES (?,?,?,?,?)');
            $stmt->execute([$si, $jumlah_pack, $jenis_pack, $pelabuhan, 'Proses']);
            flash_set('Data Stok GBJ ditambahkan. Status otomatis: Proses.', 'success', 'Stok Berhasil');
        }
        redirect('stok_gbj');
    }
}
$title = $edit ? 'Edit Stok GBJ' : 'Tambah Stok GBJ';
require_once __DIR__ . '/../includes/layout/header.php';
?>
<div class="content">
  <h1><?= e($title) ?></h1>
  <?php /* Flash notifikasi sudah ditampilkan sebagai modal popup oleh header.php */ ?>

  <form method="post" class="form-card">
    <?= csrf_field() ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= e($edit['id']) ?>"><?php endif; ?>

    <label>SI (identitas lot)</label>
    <input type="text" name="si" value="<?= e($edit['si'] ?? '') ?>" required>

    <label>Jumlah Pack</label>
    <input type="number" name="jumlah_pack" min="1" value="<?= e($edit['jumlah_pack'] ?? '') ?>" required>

    <label>Jenis Pack</label>
    <input type="text" name="jenis_pack" value="<?= e($edit['jenis_pack'] ?? '') ?>" placeholder="cth: PKT">

    <label>Pelabuhan</label>
    <input type="text" name="pelabuhan" value="<?= e($edit['pelabuhan'] ?? '') ?>" placeholder="cth: Padang">

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Simpan</button>
      <a href="?page=stok_gbj" class="btn btn-ghost">Batal</a>
    </div>
    <p class="hint">Status Proses dihitung otomatis oleh sistem, tidak diisi manual.</p>
  </form>
</div>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
