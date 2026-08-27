<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$page = 'stok_pelabuhan';
$pageTitle = 'Stok Pelabuhan';

$rows = $pdo->query('
    SELECT si, no_surat, jumlah_pack, jenis_pack, pelabuhan, tanggal_tiba, jam_masuk
    FROM stok_pelabuhan ORDER BY id DESC
')->fetchAll();

require_once __DIR__ . '/../includes/layout/header.php';
?>
<div class="content">
  <section class="panel">
    <h2 class="sub-head text-center">Daftar Stok Pelabuhan</h2>
    <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>No.</th>
          <th>SI</th>
          <th>No Surat</th>
          <th>Jumlah Pack</th>
          <th>Jenis Pack</th>
          <th>Pelabuhan</th>
          <th>Tanggal Tiba</th>
          <th>Jam Masuk</th>
        </tr>
      </thead>
      <tbody>
        <?php $no = 1; foreach ($rows as $r): ?>
        <tr>
          <td class="num"><?= $no++ ?></td>
          <td><?= e($r['si']) ?></td>
          <td><?= e($r['no_surat']) ?></td>
          <td><?= e($r['jumlah_pack']) ?></td>
          <td><?= e($r['jenis_pack']) ?></td>
          <td><?= e($r['pelabuhan']) ?></td>
          <td><?= fmt_date($r['tanggal_tiba']) ?></td>
          <td><?= e($r['jam_masuk']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </section>
</div>
<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
