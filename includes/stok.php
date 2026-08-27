<?php
/**
 * includes/stok.php
 * Logika bisnis INTEGRASI Stok GBJ <-> Surat Jalan <-> Stok Pelabuhan.
 * Relasi MURNI via kolom `si`.
 *
 * MODEL BARU (multi-SI Surat Jalan):
 *  - Sumber otoritatif SI pada Surat Jalan = tabel detail_surat_jalan.
 *  - Perhitungan stok & FIFO wajib menggunakan detail_surat_jalan.si.
 *  - surat_jalan.si hanya kompatibilitas (diisi SI pertama alokasi), TIDAK dipakai hitung.
 */

/* ============================================================
 * Helpers per-SI
 * ============================================================ */

/**
 * Total pack yang SUDAH dialokasikan (dikirim) untuk satu SI,
 * dihitung dari detail_surat_jalan (otoritatif).
 * $excludeSjId: abaikan alokasi milik SJ tertentu (dipakai saat EDIT).
 */
function total_dialokasikan_si(PDO $pdo, string $si, int $excludeSjId = 0): int
{
    if ($excludeSjId > 0) {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(d.jumlah_pack),0)
             FROM detail_surat_jalan d
             JOIN surat_jalan sj ON sj.id = d.surat_jalan_id
             WHERE d.si = ? AND sj.id <> ?'
        );
        $stmt->execute([$si, $excludeSjId]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(d.jumlah_pack),0)
             FROM detail_surat_jalan d
             JOIN surat_jalan sj ON sj.id = d.surat_jalan_id
             WHERE d.si = ?'
        );
        $stmt->execute([$si]);
    }
    return (int) $stmt->fetchColumn();
}

/**
 * Sisa stok tersedia untuk satu SI = jumlah_pack awal - total dialokasikan.
 */
function sisa_stok_si(PDO $pdo, string $si): int
{
    // Sumber utama stok sekarang stok_aktual; untuk kompatibilitas,
    // sisa dihitung dari detail SJ yang belum tiba.
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(d.jumlah_pack),0)
         FROM detail_surat_jalan d
         JOIN surat_jalan sj ON sj.id = d.surat_jalan_id
         WHERE d.si = ? AND sj.pelabuhan_sudah_masuk = 0'
    );
    $stmt->execute([$si]);
    return (int) $stmt->fetchColumn();
}

/**
 * Total pack dari detail SJ yang SUDAH tiba (pelabuhan_sudah_masuk=1) untuk satu SI.
 * Dipakai untuk tahap 2 (status Selesai).
 */
function total_tiba_si(PDO $pdo, string $si): int
{
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(d.jumlah_pack),0)
         FROM detail_surat_jalan d
         JOIN surat_jalan sj ON sj.id = d.surat_jalan_id
         WHERE d.si = ? AND sj.pelabuhan_sudah_masuk = 1'
    );
    $stmt->execute([$si]);
    return (int) $stmt->fetchColumn();
}

/* ============================================================
 * STATUS STOK GBJ (4 status)
 * ============================================================ */

/**
 * Hitung ulang status_proses untuk satu SI berdasarkan:
 *   total_dialokasikan = SUM detail SJ untuk si ini
 *   total_tiba         = SUM detail SJ yang sudah pelabuhan_sudah_masuk=1
 * Aturan:
 *   total_dialokasikan = 0                         -> Belum Dikirim
 *   0 < total_dialokasikan < jumlah_pack           -> Sebagian Diproses
 *   total_dialokasikan >= jumlah_pack & belum semua tiba -> Dalam Perjalanan
 *   seluruh dialokasi sudah tiba                   -> Selesai
 */
function hitung_ulang_stok(PDO $pdo, string $si): ?array
{
    $stmt = $pdo->prepare('SELECT id, jumlah_pack FROM stok_gbj WHERE si = ?');
    $stmt->execute([$si]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $jumlah = (int) $row['jumlah_pack'];
    $total  = total_dialokasikan_si($pdo, $si);
    $tiba   = total_tiba_si($pdo, $si);

    if ($total <= 0) {
        $status = 'Belum Dikirim';
    } elseif ($total < $jumlah) {
        $status = 'Sebagian Diproses';
    } elseif ($tiba >= $total) {
        // semua yang dialokasikan sudah tiba
        $status = 'Selesai';
    } else {
        $status = 'Dalam Perjalanan';
    }

    $upd = $pdo->prepare('UPDATE stok_gbj SET status_proses = ? WHERE si = ?');
    $upd->execute([$status, $si]);

    return [
        'si'              => $si,
        'jumlah_pack'     => $jumlah,
        'dialokasikan'    => $total,
        'tiba'            => $tiba,
        'sisa_stok'       => $jumlah - $total,
        'status_proses'   => $status,
    ];
}

/**
 * Hitung ulang status semua SI (aman dipanggil dari dashboard).
 */
function hitung_ulang_semua(PDO $pdo): void
{
    $sis = $pdo->query('SELECT si FROM stok_gbj')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($sis as $si) {
        hitung_ulang_stok($pdo, $si);
    }
}

function info_stok(PDO $pdo, string $si): ?array
{
    // Sumber identitas SI utama sekarang permintaan_stok (SI diinput admin).
    $stmt = $pdo->prepare('SELECT si, jenis_pack, pelabuhan FROM permintaan_stok WHERE si = ?');
    $stmt->execute([$si]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }
    // fallback kompatibilitas SJ lama
    $stmt = $pdo->prepare('SELECT si, jenis_pack, pelabuhan, status_proses FROM stok_gbk WHERE si = ?');
    $stmt->execute([$si]);
    return $stmt->fetch() ?: null;
}

/* ============================================================
 * SIMPAN SURAT JALAN (multi-SI via detail)
 * ============================================================ */

/**
 * $data harus berisi:
 *   no_surat, no_mobil, no_vendor, pelabuhan,
 *   tanggal_surat, tanggal_perkiraan_tiba, status,
 *   items => [ ['si'=>..., 'jumlah_pack'=>...], ... ]  (hasil alokasi)
 * $id (opsional) untuk edit.
 */
function simpan_surat_jalan(PDO $pdo, array $data): array
{
    $id       = (int) ($data['id'] ?? 0);
    $no_surat = trim((string) ($data['no_surat'] ?? ''));
    $items    = $data['items'] ?? [];

    if ($no_surat === '') {
        return ['ok' => false, 'msg' => 'No Surat wajib diisi.', 'id' => 0];
    }
    if (empty($items)) {
        return ['ok' => false, 'msg' => 'Tidak ada alokasi SI. Permintaan mungkin melebihi stok.', 'id' => 0];
    }

    // Validasi: 1 permintaan (1 SI) hanya boleh memiliki 1 Surat Jalan.
    // Berlaku untuk SJ baru ($id == 0). Edit SJ tetap diizinkan.
    if ($id === 0 && !empty($data['permintaan_id'])) {
        $pid = (int) $data['permintaan_id'];
        $c = $pdo->prepare('SELECT COUNT(*) FROM surat_jalan WHERE permintaan_id = ?');
        $c->execute([$pid]);
        if ((int) $c->fetchColumn() > 0) {
            return ['ok' => false, 'msg' => 'Permintaan ini sudah memiliki Surat Jalan. 1 SI hanya boleh 1 Surat Jalan.', 'id' => 0];
        }
    }

    $ts  = ($data['tanggal_surat'] ?? '') !== '' ? $data['tanggal_surat'] : null;
    $tpt = ($data['tanggal_perkiraan_tiba'] ?? '') !== '' ? $data['tanggal_perkiraan_tiba'] : null;

    // Validasi: SI harus ada di permintaan_stok (stok sudah dikurangi saat permintaan,
    // SJ tidak mengurangi stok lagi). Tidak cek sisa stok di sini.
    foreach ($items as $it) {
        $si          = trim((string) ($it['si'] ?? ''));
        $jumlah      = (int) ($it['jumlah_pack'] ?? 0);
        if ($si === '' || $jumlah <= 0) {
            return ['ok' => false, 'msg' => 'Ada SI/jumlah tidak valid pada alokasi.', 'id' => 0];
        }
        $cek = $pdo->prepare('SELECT id FROM permintaan_stok WHERE si = ?');
        $cek->execute([$si]);
        if (!$cek->fetch() && $id === 0) {
            // untuk SJ baru, SI wajib berasal dari permintaan
            return ['ok' => false, 'msg' => "SI $si tidak ditemukan di data Permintaan Stok.", 'id' => 0];
        }
    }

    try {
        $pdo->beginTransaction();

        if ($id > 0) {
            // EDIT: hapus detail lama, update header
            $stmt = $pdo->prepare('UPDATE surat_jalan SET si=?, no_surat=?, no_mobil=?, no_vendor=?, pelabuhan=?, tanggal_surat=?, tanggal_perkiraan_tiba=?, status=? WHERE id=?');
            $stmt->execute([
                $items[0]['si'], $no_surat,
                $data['no_mobil'] ?? '', $data['no_vendor'] ?? '',
                $data['pelabuhan'] ?? '', $ts, $tpt,
                $data['status'] ?? 'Menunggu Pengiriman', $id,
            ]);
            $del = $pdo->prepare('DELETE FROM detail_surat_jalan WHERE surat_jalan_id = ?');
            $del->execute([$id]);
            $newId = $id;
        } else {
            $pid = isset($data['permintaan_id']) ? (int) $data['permintaan_id'] : null;
            // Ambil SI dari permintaan_stok (otomatis diteruskan, tidak generate)
            $siFromPermintaan = null;
            if ($pid > 0) {
                $sp = $pdo->prepare('SELECT si, jenis_pack, pelabuhan FROM permintaan_stok WHERE id = ?');
                $sp->execute([$pid]);
                $pr = $sp->fetch();
                if ($pr) {
                    $siFromPermintaan = $pr['si'];
                    // prefill item si dari permintaan jika item tidak menyertakan si
                    if (empty($items[0]['si']) && $siFromPermintaan) {
                        $items[0]['si'] = $siFromPermintaan;
                    }
                }
            }
            $siHeader = $items[0]['si'] ?? $siFromPermintaan ?? '';
            $stmt = $pdo->prepare('INSERT INTO surat_jalan (si, no_surat, no_mobil, no_vendor, pelabuhan, tanggal_surat, tanggal_perkiraan_tiba, status, permintaan_id) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $siHeader, $no_surat,
                $data['no_mobil'] ?? '', $data['no_vendor'] ?? '',
                $data['pelabuhan'] ?? '', $ts, $tpt,
                $data['status'] ?? 'Menunggu Pengiriman', $pid,
            ]);
            $newId = (int) $pdo->lastInsertId();
            if ($pid > 0) {
                $pdo->prepare("UPDATE permintaan_stok SET status='Sudah SJ', permintaan_status='Diproses' WHERE id=?")->execute([$pid]);
            }
        }

        $ins = $pdo->prepare('INSERT INTO detail_surat_jalan (surat_jalan_id, si, jenis_pack, jumlah_pack) VALUES (?,?,?,?)');
        foreach ($items as $it) {
            $jns = $it['jenis_pack'] ?? null;
            if (empty($jns) && $pid > 0) {
                $jp = $pdo->prepare('SELECT jenis_pack FROM permintaan_stok WHERE id = ?');
                $jp->execute([$pid]);
                $jns = $jp->fetchColumn();
            }
            $ins->execute([$newId, $it['si'], $jns, (int) $it['jumlah_pack']]);
        }

        // hitung ulang status tiap SI yang terlibat
        foreach ($items as $it) {
            hitung_ulang_stok($pdo, $it['si']);
        }

        $pdo->commit();
        return ['ok' => true, 'msg' => 'Surat jalan berhasil disimpan.', 'id' => $newId];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'Gagal menyimpan: ' . $e->getMessage(), 'id' => 0];
    }
}

/* ============================================================
 * HAPUS SURAT JALAN
 * ============================================================ */

function hapus_surat_jalan(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT si, pelabuhan_sudah_masuk FROM surat_jalan WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'msg' => 'Surat jalan tidak ditemukan.'];
    }

    // Kumpulkan SI terlibat SEBELUM hapus (untuk hitung ulang)
    $stmtSi = $pdo->prepare('SELECT DISTINCT si FROM detail_surat_jalan WHERE surat_jalan_id = ?');
    $stmtSi->execute([$id]);
    $sis = $stmtSi->fetchAll(PDO::FETCH_COLUMN);

    try {
        $pdo->beginTransaction();

        if ((int) $row['pelabuhan_sudah_masuk'] === 1) {
            // SJ sudah tiba -> rollback stok pelabuhan terkait dulu (poin 20)
            $delSp = $pdo->prepare('DELETE FROM stok_pelabuhan WHERE no_surat = ?');
            $delSp->execute([$row['no_surat']]);
        }

        $del = $pdo->prepare('DELETE FROM surat_jalan WHERE id = ?');
        $del->execute([$id]);

        foreach ($sis as $si) {
            hitung_ulang_stok($pdo, $si);
        }

        $pdo->commit();
        return ['ok' => true, 'msg' => 'Surat jalan dihapus. Stok dihitung ulang.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'Gagal hapus: ' . $e->getMessage()];
    }
}

/* ============================================================
 * KONFIRMASI TIBA
 * ============================================================ */

function konfirmasi_tiba(PDO $pdo, int $id, string $tanggal_tiba, string $jam_masuk, string $status): array
{
    $stmt = $pdo->prepare('SELECT * FROM surat_jalan WHERE id = ?');
    $stmt->execute([$id]);
    $sj = $stmt->fetch();
    if (!$sj) {
        return ['ok' => false, 'msg' => 'Surat jalan tidak ditemukan.'];
    }
    if ((int) $sj['pelabuhan_sudah_masuk'] === 1) {
        return ['ok' => false, 'msg' => 'Surat Jalan ini sudah dikonfirmasi tiba.'];
    }

    // Kumpulkan detail SI (otoritatif)
    $stmtD = $pdo->prepare('SELECT si, jumlah_pack FROM detail_surat_jalan WHERE surat_jalan_id = ?');
    $stmtD->execute([$id]);
    $details = $stmtD->fetchAll();

    $info = info_stok($pdo, $sj['si']);
    if (!$info && !empty($details)) {
        // fallback jika si header tidak ada, ambil dari detail pertama
        $info = info_stok($pdo, $details[0]['si']);
    }

    try {
        $pdo->beginTransaction();

        $upd = $pdo->prepare('UPDATE surat_jalan SET pelabuhan_sudah_masuk = 1 WHERE id = ?');
        $upd->execute([$id]);

        // Tentukan status otomatis berdasarkan tanggal tiba vs tanggal perkiraan tiba.
        // Pakai fungsi otoritatif hitung_status_sj():
        //   tanggal_tiba <= tanggal_perkiraan_tiba -> "Tiba"
        //   tanggal_tiba >  tanggal_perkiraan_tiba -> "Tiba Terlambat"
        $sj['tanggal_tiba'] = $tanggal_tiba; // sudah diisi (konfirmasi tiba)
        $statusTiba = hitung_status_sj($sj);
        $pdo->prepare('UPDATE surat_jalan SET status = ? WHERE id = ?')
            ->execute([$statusTiba, $id]);

        $ins = $pdo->prepare('INSERT INTO stok_pelabuhan (si, no_surat, jumlah_pack, jenis_pack, pelabuhan, tanggal_tiba, jam_masuk) VALUES (?,?,?,?,?,?,?)');
        foreach ($details as $d) {
            $infD = info_stok($pdo, $d['si']);
            $ins->execute([
                $d['si'],
                $sj['no_surat'],
                (int) $d['jumlah_pack'],
                $infD['jenis_pack'] ?? null,
                $sj['pelabuhan'] ?? $infD['pelabuhan'] ?? null,
                $tanggal_tiba !== '' ? $tanggal_tiba : null,
                $jam_masuk !== '' ? $jam_masuk : null,
            ]);
        }

        // hitung ulang status tiap SI (wajib, agar Selesai kehitung)
        foreach ($details as $d) {
            hitung_ulang_stok($pdo, $d['si']);
        }

        $pdo->commit();
        return ['ok' => true, 'msg' => 'Barang dikonfirmasi tiba. Data masuk Stok Pelabuhan.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'Gagal konfirmasi: ' . $e->getMessage()];
    }
}

/* ============================================================
 * STATUS SURAT JALAN (tahapan pengiriman)
 * ============================================================ */

/**
 * Aksi "Kirim" -> ubah status menjadi "Dalam Perjalanan".
 * Hanya untuk SJ yang belum dikirim (status "Menunggu Pengiriman")
 * dan belum dikonfirmasi tiba.
 */
function kirim_surat_jalan(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT id, status, pelabuhan_sudah_masuk FROM surat_jalan WHERE id = ?');
    $stmt->execute([$id]);
    $sj = $stmt->fetch();
    if (!$sj) {
        return ['ok' => false, 'msg' => 'Surat jalan tidak ditemukan.'];
    }
    if ((int) $sj['pelabuhan_sudah_masuk'] === 1) {
        return ['ok' => false, 'msg' => 'Surat Jalan ini sudah tiba, tidak dapat diubah ke Dalam Perjalanan.'];
    }
    try {
        $pdo->prepare('UPDATE surat_jalan SET status = ? WHERE id = ?')
            ->execute(['Dalam Perjalanan', $id]);
        return ['ok' => true, 'msg' => 'Barang dikirim. Status: Dalam Perjalanan.'];
    } catch (PDOException $e) {
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

/**
 * Fungsi otoritatif penentuan status Surat Jalan (sumber utama backend).
 * Aturan:
 *  - Jika tanggal_tiba IS NULL (belum tiba):
 *      * hari ini >  tanggal_perkiraan_tiba  -> "Terlambat"
 *      * hari ini <= tanggal_perkiraan_tiba  -> pertahankan "Menunggu Pengiriman"
 *        (admin belum klik Mulai Pengiriman); jika sudah "Dalam Perjalanan" biarkan tetap.
 *  - Jika tanggal_tiba sudah diisi (sudah tiba):
 *      * tanggal_tiba <= tanggal_perkiraan_tiba -> "Tiba"
 *      * tanggal_tiba >  tanggal_perkiraan_tiba -> "Tiba Terlambat"
 * Tidak mengubah tanggal yang tersimpan, tidak mengubah data lain.
 *
 * @param array  $sj    Row surat_jalan (harus berisi tanggal_tiba, tanggal_perkiraan_tiba, pelabuhan_sudah_masuk, status)
 * @param string|null $today Format Y-m-d (default hari ini)
 * @return string
 */
function hitung_status_sj(array $sj, ?string $today = null): string
{
    $tpt  = ($sj['tanggal_perkiraan_tiba'] ?? '') !== '' ? (string) $sj['tanggal_perkiraan_tiba'] : null;
    $tiba = ($sj['tanggal_tiba'] ?? '') !== '' && ($sj['tanggal_tiba'] ?? '') !== '0000-00-00'
        ? (string) $sj['tanggal_tiba']
        : null;
    $today = $today ?? date('Y-m-d');
    $curStatus = (string) ($sj['status'] ?? '');

    if ($tiba !== null) {
        // Sudah dikonfirmasi tiba
        if ($tpt === null || $tiba <= $tpt) {
            return 'Tiba';
        }
        return 'Tiba Terlambat';
    }

    // Belum tiba
    // "Terlambat" HANYA kalau ada jadwal (tanggal_perkiraan_tiba) DAN sudah lewat.
    if ($tpt !== null && $today > $tpt) {
        return 'Terlambat';
    }
    // Tanpa jadwal perkiraan tiba (field dihapus dari form), status hanya mengikuti
    // aksi admin: "Menunggu Pengiriman" (belum dikirim) atau "Dalam Perjalanan" (sudah dikirim).
    // Status "Terlambat" sisa data lama tanpa jadwal dikembalikan ke salah satu di atas.
    if ($curStatus === 'Dalam Perjalanan') {
        return 'Dalam Perjalanan';
    }
    return 'Menunggu Pengiriman';
}

/**
 * Sinkronkan status Surat Jalan sesuai kondisi (mirip hitung_ulang_stok).
 * Memakai fungsi otoritatif hitung_status_sj().
 * Tidak mengubah SI, jumlah pack, stok aktual, atau tanggal.
 */
function sinkron_status_sj(PDO $pdo, int $id, ?string $today = null): void
{
    $stmt = $pdo->prepare('SELECT * FROM surat_jalan WHERE id = ?');
    $stmt->execute([$id]);
    $sj = $stmt->fetch();
    if (!$sj) {
        return;
    }
    // Jika sudah dikonfirmasi tiba (pelabuhan_sudah_masuk = 1), status sudah FINAL
    // (Tiba / Tiba Terlambat). JANGAN hitung ulang & jangan menimpa, agar status
    // tidak kembali ke "Dalam Perjalanan" secara tidak sengaja.
    if ((int) ($sj['pelabuhan_sudah_masuk'] ?? 0) === 1) {
        return;
    }
    // tanggal_tiba tersimpan di stok_pelabuhan (bukan di surat_jalan),
    // ambil yang terbaru untuk SJ ini.
    $tibaStmt = $pdo->prepare('SELECT tanggal_tiba FROM stok_pelabuhan WHERE no_surat = ? ORDER BY id DESC LIMIT 1');
    $tibaStmt->execute([$sj['no_surat']]);
    $tibaRow = $tibaStmt->fetch();
    if ($tibaRow && !empty($tibaRow['tanggal_tiba'])) {
        $sj['tanggal_tiba'] = $tibaRow['tanggal_tiba'];
    }
    $status = hitung_status_sj($sj, $today);
    $pdo->prepare('UPDATE surat_jalan SET status = ? WHERE id = ?')
        ->execute([$status, $id]);
}

function sinkron_semua_status_sj(PDO $pdo): void
{
    $ids = $pdo->query('SELECT id FROM surat_jalan')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        sinkron_status_sj($pdo, (int) $id);
    }
}

/* ============================================================
 * Ambil detail SJ (otoritatif)
 * ============================================================ */

function detail_sj(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT d.si, d.jenis_pack, d.jumlah_pack FROM detail_surat_jalan d WHERE d.surat_jalan_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetchAll();
}

/**
 * Total jumlah pack SJ dari detail (otoritatif).
 */
function total_pack_sj(PDO $pdo, int $id): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah_pack),0) FROM detail_surat_jalan WHERE surat_jalan_id = ?');
    $stmt->execute([$id]);
    return (int) $stmt->fetchColumn();
}

/* ============================================================
 * STOK AKTUAL & PERMINTAAN STOK (alur pembimbing)
 * ============================================================ */

function ambil_stok_aktual(PDO $pdo, string $jenis): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM stok_aktual WHERE jenis_pack = ?');
    $stmt->execute([$jenis]);
    return $stmt->fetch() ?: null;
}

function list_stok_aktual(PDO $pdo): array
{
    return $pdo->query('
        SELECT s.*,
          (SELECT COUNT(*) FROM permintaan_stok p WHERE p.jenis_pack = s.jenis_pack) AS sudah_dipakai
        FROM stok_aktual s
        ORDER BY s.jenis_pack
    ')->fetchAll();
}

/**
 * Hapus Stok Aktual (DELETE PERMANEN).
 * Aturan: hanya boleh dihapus jika jenis_pack BELUM pernah digunakan dalam
 * Permintaan Stok/SI, BELUM pernah memiliki Surat Jalan, dan BELUM pernah
 * melakukan pengiriman (Stok Pelabuhan). Jika sudah dipakai -> TOLAK agar
 * relasi Permintaan -> SI -> Surat Jalan -> Stok Pelabuhan tidak rusak.
 * Tidak menggunakan soft delete (deleted_at/is_active) lagi.
 */
function hapus_stok_aktual(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT id, jenis_pack FROM stok_aktual WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'msg' => 'Data stok tidak ditemukan.'];
    }
    $jenis = $row['jenis_pack'];

    // 1) Permintaan Stok / SI
    $cek = $pdo->prepare('SELECT COUNT(*) FROM permintaan_stok WHERE jenis_pack = ?');
    $cek->execute([$jenis]);
    if ((int) $cek->fetchColumn() > 0) {
        return [
            'ok'  => false,
            'msg' => 'Stok tidak dapat dihapus karena jenis pack ' . $jenis . ' sudah digunakan dalam Permintaan Stok (SI).',
        ];
    }
    // 2) Surat Jalan (via detail_surat_jalan)
    $cek = $pdo->prepare('SELECT COUNT(*) FROM detail_surat_jalan d JOIN surat_jalan s ON s.id = d.surat_jalan_id WHERE d.jenis_pack = ?');
    $cek->execute([$jenis]);
    if ((int) $cek->fetchColumn() > 0) {
        return [
            'ok'  => false,
            'msg' => 'Stok tidak dapat dihapus karena jenis pack ' . $jenis . ' sudah memiliki Surat Jalan.',
        ];
    }
    // 3) Pengiriman (Stok Pelabuhan)
    $cek = $pdo->prepare('SELECT COUNT(*) FROM stok_pelabuhan WHERE jenis_pack = ?');
    $cek->execute([$jenis]);
    if ((int) $cek->fetchColumn() > 0) {
        return [
            'ok'  => false,
            'msg' => 'Stok tidak dapat dihapus karena jenis pack ' . $jenis . ' sudah melakukan pengiriman (Stok Pelabuhan).',
        ];
    }

    // Aman dihapus: stok belum punya transaksi. Hapus juga riwayat stok masuk
    // terkait (riwayat ini murni catatan stok masuk, belum ada pengiriman).
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM riwayat_stok_masuk WHERE stok_aktual_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM stok_aktual WHERE id = ?')->execute([$id]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Stok aktual ' . $jenis . ' dihapus permanen.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}
/**
 * Tambah JUMLAH stok pada jenis pack yang SUDAH ADA (pengganti aksi Edit).
 * Input adalah JUMLAH PENAMBAHAN, bukan jumlah akhir.
 *   stok_baru = stok_lama + jumlah_penambahan
 * Aman: hanya menambah saldo, TIDAK mengurangi/mengganggu permintaan_stok,
 * surat_jalan, stok_pelabuhan, atau riwayat lain. Boleh untuk stok lama = 0.
 * Mencatat riwayat_stok_masuk (pencatatan aktivitas stok baru).
 */
function tambah_jumlah_stok(PDO $pdo, int $id, int $jumlahPenambahan): array
{
    if ($jumlahPenambahan <= 0) {
        return ['ok' => false, 'msg' => 'Jumlah penambahan harus lebih dari 0.'];
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id, jenis_pack, jumlah_pack FROM stok_aktual WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Data stok tidak ditemukan.'];
        }
        $jenis   = $row['jenis_pack'];
        $lama    = (int) $row['jumlah_pack'];
        $baru    = $lama + $jumlahPenambahan;
        $pdo->prepare('UPDATE stok_aktual SET jumlah_pack = ? WHERE id = ?')
            ->execute([$baru, $id]);
        // catat riwayat stok masuk (aktivitas penambahan)
        $pdo->prepare('INSERT INTO riwayat_stok_masuk (stok_aktual_id, jenis_pack, jumlah_masuk) VALUES (?,?,?)')
            ->execute([$id, $jenis, $jumlahPenambahan]);
        $pdo->commit();
        // setelah stok berubah, evaluasi ulang status permintaan yang menunggu stok
        sync_status_permintaan($pdo);
        return [
            'ok'    => true,
            'msg'   => "Stok $jenis ditambah: $lama + $jumlahPenambahan = $baru Pack.",
            'lama'  => $lama,
            'baru'  => $baru,
            'tambah'=> $jumlahPenambahan,
        ];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

/**
 * Tambah jenis pack BARU (khusus tombol "Tambah Stok").
 * Menolak jika jenis_pack SUDAH ADA -> admin harus pakai "Tambah Jumlah Stok".
 * Mencatat riwayat_stok_masuk.
 */
function tambah_jenis_pack_baru(PDO $pdo, string $jenis, int $jumlah): array
{
    $jenis = trim((string) $jenis);
    if ($jenis === '' || $jumlah < 0) {
        return ['ok' => false, 'msg' => 'Jenis pack dan jumlah wajib diisi.'];
    }
    try {
        $pdo->beginTransaction();
        $existing = ambil_stok_aktual($pdo, $jenis);
        if ($existing) {
            $pdo->rollBack();
            return [
                'ok'  => false,
                'msg' => "Jenis pack '$jenis' sudah ada. Gunakan \"Tambah Jumlah Stok\" dari kolom Aksi untuk menambah saldo.",
            ];
        }
        $pdo->prepare('INSERT INTO stok_aktual (jenis_pack, pelabuhan, jumlah_pack) VALUES (?,?,?)')
            ->execute([$jenis, '', $jumlah]);
        $stokId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO riwayat_stok_masuk (stok_aktual_id, jenis_pack, jumlah_masuk) VALUES (?,?,?)')
            ->execute([$stokId, $jenis, $jumlah]);
        $pdo->commit();
        // stok baru tersedia -> evaluasi ulang status permintaan yang menunggu stok
        sync_status_permintaan($pdo);
        return ['ok' => true, 'msg' => "Jenis pack baru '$jenis' ditambahkan sebesar $jumlah Pack."];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

function simpan_stok_aktual(PDO $pdo, array $data): array
{
    $jenis = trim((string) ($data['jenis_pack'] ?? ''));
    $jumlah = (int) ($data['jumlah_pack'] ?? 0);
    if ($jenis === '' || $jumlah < 0) {
        return ['ok' => false, 'msg' => 'Jenis pack dan jumlah wajib diisi.'];
    }
    try {
        $pdo->beginTransaction();
        $existing = ambil_stok_aktual($pdo, $jenis);
        if ($existing) {
            // jenis_pack sudah ada -> TAMBAH ke saldo yang ada (bukan baris baru)
            $pdo->prepare('UPDATE stok_aktual SET jumlah_pack = jumlah_pack + ? WHERE id = ?')
                ->execute([$jumlah, $existing['id']]);
            $stokId = $existing['id'];
        } else {
            // jenis_pack belum ada -> baris stok baru
            // kolom pelabuhan dipertahankan sebagai legacy, diisi kosong
            $pdo->prepare('INSERT INTO stok_aktual (jenis_pack, pelabuhan, jumlah_pack) VALUES (?,?,?)')
                ->execute([$jenis, '', $jumlah]);
            $stokId = (int) $pdo->lastInsertId();
        }
        // log riwayat stok masuk per kejadian (saldo tetap di satu baris)
        $pdo->prepare('INSERT INTO riwayat_stok_masuk (stok_aktual_id, jenis_pack, jumlah_masuk) VALUES (?,?,?)')
            ->execute([$stokId, $jenis, $jumlah]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Stok aktual tersimpan (ditambahkan ke saldo).'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

/**
 * Edit/SET saldo stok aktual (dipakai form Edit Stok, bukan penambahan).
 * Edit tidak boleh membuat stok lebih kecil dari total yang sudah dialokasikan
 * dalam Permintaan Stok (berdasarkan jenis_pack yang sama).
 */
function set_stok_aktual(PDO $pdo, int $id, int $jumlah): array
{
    if ($jumlah < 0) {
        return ['ok' => false, 'msg' => 'Jumlah tidak boleh negatif.'];
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT jenis_pack FROM stok_aktual WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Data stok tidak ditemukan.'];
        }
        $jenis = $row['jenis_pack'];
        // total yang sudah dialokasikan/digunakan oleh Permintaan Stok per jenis_pack
        $allocStmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah_request),0) FROM permintaan_stok WHERE jenis_pack = ?');
        $allocStmt->execute([$jenis]);
        $allocated = (int) $allocStmt->fetchColumn();
        if ($jumlah < $allocated) {
            $pdo->rollBack();
            return [
                'ok'  => false,
                'msg' => 'Stok tidak dapat diubah menjadi jumlah tersebut karena sebagian stok sudah digunakan dalam permintaan.',
            ];
        }
        $pdo->prepare('UPDATE stok_aktual SET jumlah_pack = ? WHERE id = ?')
            ->execute([$jumlah, $id]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Saldo stok aktual diperbarui.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

function list_permintaan(PDO $pdo, bool $hanyaBelumSj = false): array
{
    $sql = 'SELECT * FROM permintaan_stok';
    if ($hanyaBelumSj) {
        $sql .= " WHERE status = 'Menunggu SJ'";
    }
    $sql .= ' ORDER BY id DESC';
    return $pdo->query($sql)->fetchAll();
}

function buat_permintaan(PDO $pdo, array $data): array
{
    $si      = strtoupper(trim((string) ($data['si'] ?? '')));
    $jenis   = trim((string) ($data['jenis_pack'] ?? ''));
    $req     = (int) ($data['jumlah_request'] ?? 0);
    if ($si === '' || $jenis === '' || $req <= 0) {
        return ['ok' => false, 'msg' => 'SI, jenis pack, dan jumlah permintaan wajib diisi.'];
    }
    // SI harus unik (diinput admin, 1 SI = 1 permintaan = 1 SJ)
    $cek = $pdo->prepare('SELECT id FROM permintaan_stok WHERE si = ?');
    $cek->execute([$si]);
    if ($cek->fetch()) {
        return ['ok' => false, 'msg' => "SI $si sudah digunakan pada permintaan lain."];
    }
    try {
        $pdo->beginTransaction();
        $akt = ambil_stok_aktual($pdo, $jenis);
        if (!$akt) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => "Stok aktual untuk $jenis belum tersedia."];
        }
        $stokLama = (int) $akt['jumlah_pack'];
        if ($req <= $stokLama) {
            // STOK CUKUP: kurangi stok langsung, status Menunggu SJ
            $stokBaru = $stokLama - $req;
            $pdo->prepare('UPDATE stok_aktual SET jumlah_pack = ? WHERE id = ?')
                ->execute([$stokBaru, $akt['id']]);
            $sisa = $stokBaru; // sudah mengambil stok (penanda: tidak NULL)
            $status = 'Menunggu SJ';
            $pesan = "Permintaan $si berhasil dibuat. Stok $jenis: $stokLama - $req = $stokBaru Pack. Status: Menunggu SJ.";
        } else {
            // STOK KURANG: jangan kurangi, jangan stok negatif. Status Menunggu Stok.
            $kekurangan = $req - $stokLama;
            $sisa = -1; // penanda: belum mengambil stok (bukan NULL karena kolom NOT NULL)
            $status = 'Menunggu Stok';
            $pesan = "Permintaan $si berhasil dibuat, tetapi stok $jenis kurang $kekurangan Pack (tersedia $stokLama, diminta $req). Status: Menunggu Stok.";
        }
        $pdo->prepare('INSERT INTO permintaan_stok (si, jenis_pack, pelabuhan, jumlah_request, sisa_stok_aktual, status, permintaan_status) VALUES (?,?,?,?,?,?,?)')
            ->execute([$si, $jenis, '', $req, $sisa, $status, 'Belum Diproses']);
        $pdo->commit();
        return ['ok' => true, 'msg' => $pesan, 'status' => $status];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['ok' => false, 'msg' => 'Gagal: ' . $e->getMessage()];
    }
}

/**
 * Sinkronisasi status permintaan berdasarkan ketersediaan stok aktual.
 * - Menunggu Stok + stok sudah cukup + BELUM pernah ambil stok (sisa_stok_aktual = -1)
 *   -> kurangi stok SEKALI, set sisa, ubah ke "Menunggu SJ".
 * - Menunggu SJ + stok menyusut dari sisa tersimpan + SUDAH pernah ambil stok (sisa >= 0)
 *   -> kembalikan stok ke sisa tersimpan, set sisa=-1, ubah ke "Menunggu Stok".
 * Guard sisa_stok_aktual mencegah pengurangan stok berulang saat refresh/dashboard/sync dipanggil lagi.
 * Tidak mengubah data/histori lain, tidak membuat SI/SJ otomatis.
 */
function sync_status_permintaan(PDO $pdo): void
{
    // 1) Promosikan Menunggu Stok -> Menunggu SJ (hanya yang belum pernah ambil stok: sisa = -1)
    $rows = $pdo->query("SELECT id, jenis_pack, jumlah_request, sisa_stok_aktual FROM permintaan_stok WHERE status = 'Menunggu Stok' AND sisa_stok_aktual = -1")->fetchAll();
    foreach ($rows as $r) {
        $akt = ambil_stok_aktual($pdo, $r['jenis_pack']);
        $stok = $akt ? (int) $akt['jumlah_pack'] : 0;
        if ($stok >= (int) $r['jumlah_request']) {
            // ambil stok SEKALI
            $stokBaru = $stok - (int) $r['jumlah_request'];
            $pdo->prepare('UPDATE stok_aktual SET jumlah_pack = ? WHERE id = ?')
                ->execute([$stokBaru, $akt['id']]);
            $pdo->prepare("UPDATE permintaan_stok SET status='Menunggu SJ', sisa_stok_aktual=? WHERE id=?")
                ->execute([$stokBaru, $r['id']]);
        }
    }
    // 2) Demosi Menunggu SJ -> Menunggu Stok HANYA kalau stok aktual menyusut
    //    dari sisa tersimpan (sisa_stok_aktual). Jangan bandingkan dengan req,
    //    karena sisa = stok SETELAH ambil (stok rendah itu wajar, bukan menyusut).
    $rows2 = $pdo->query("SELECT id, jenis_pack, jumlah_request AS req, sisa_stok_aktual FROM permintaan_stok WHERE status = 'Menunggu SJ' AND sisa_stok_aktual >= 0")->fetchAll();
    foreach ($rows2 as $r) {
        $akt = ambil_stok_aktual($pdo, $r['jenis_pack']);
        $stok = $akt ? (int) $akt['jumlah_pack'] : 0;
        $sisaTersimpan = (int) $r['sisa_stok_aktual'];
        // stok menyusut bila stok sekarang < sisa tersimpan (berarti sebagian stok terpakai elsewhere)
        if ($stok < $sisaTersimpan) {
            // kembalikan selisih yang hilang agar konsisten (stok kembali ke sisaTersimpan)
            $stokKembali = $sisaTersimpan;
            if ($akt) {
                $pdo->prepare('UPDATE stok_aktual SET jumlah_pack = ? WHERE id = ?')
                    ->execute([$stokKembali, $akt['id']]);
            }
            $pdo->prepare("UPDATE permintaan_stok SET status='Menunggu Stok', sisa_stok_aktual=-1 WHERE id=?")
                ->execute([$r['id']]);
        }
    }
}

