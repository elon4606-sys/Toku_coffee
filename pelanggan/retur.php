<?php

/**
 * Retur & Penukaran - sisi pelanggan.
 * Pelanggan mengajukan retur/penukaran untuk pesanan berstatus Selesai
 * (maksimal 7 hari sejak selesai). Admin memproses di returns.php.
 */

require_once __DIR__ . '/partials/layout.php';

$user = tkWajibLogin();
$userId = $user['id'];

const RETUR_BATAS_HARI = 7;

$alasanList = [
    'Pesanan salah racik / tidak sesuai',
    'Minuman tumpah atau bocor saat pengiriman',
    'Kemasan rusak atau tidak layak',
    'Rasa atau kualitas tidak sesuai',
    'Item pesanan kurang',
    'Lainnya',
];

if (empty($_SESSION['tk_csrf'])) {
    $_SESSION['tk_csrf'] = bin2hex(random_bytes(16));
}

/** Pesanan Selesai milik pelanggan yang masih dalam batas waktu retur. */
function returPesananLayak($conn, $userId, $pesananId = 0)
{
    $sql = "
        SELECT id, invoice, total, tipe_pesanan, updated_at, tanggal_pesanan
        FROM pesanan
        WHERE user_id = ? AND status = 'Selesai'
          AND updated_at >= (NOW() - INTERVAL " . RETUR_BATAS_HARI . " DAY)
    ";
    if ($pesananId > 0) {
        $sql .= ' AND id = ?';
    }
    $sql .= ' ORDER BY updated_at DESC';

    $stmt = $conn->prepare($sql);
    if ($pesananId > 0) {
        $stmt->bind_param('ii', $userId, $pesananId);
    } else {
        $stmt->bind_param('i', $userId);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Item pesanan beserta sisa jumlah yang masih boleh diretur. */
function returItemTersedia($conn, $pesananId)
{
    $stmt = $conn->prepare("
        SELECT d.produk_id, d.jumlah, d.harga, p.nama_produk,
               COALESCE((
                   SELECT SUM(rd.jumlah)
                   FROM retur_detail rd
                   INNER JOIN retur_pesanan r ON r.id = rd.retur_id
                   WHERE r.pesanan_id = d.pesanan_id AND rd.produk_id = d.produk_id
                     AND r.status <> 'Ditolak'
               ), 0) AS sudah_diretur
        FROM detail_pesanan d
        INNER JOIN produk p ON p.id = d.produk_id
        WHERE d.pesanan_id = ?
    ");
    $stmt->bind_param('i', $pesananId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $r['sisa'] = max(0, (int) $r['jumlah'] - (int) $r['sudah_diretur']);
    }
    unset($r);
    return $rows;
}

/* =========================================================
   AKSI
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['tk_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $_SESSION['tk_flash'] = ['err', 'Sesi formulir tidak valid. Silakan coba lagi.'];
        header('Location: retur.php');
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';

    /* ---- Batalkan pengajuan (hanya saat masih Diajukan) ---- */
    if ($aksi === 'batal') {
        $returId = (int) ($_POST['retur_id'] ?? 0);
        $stmt = $conn->prepare("SELECT id FROM retur_pesanan WHERE id = ? AND user_id = ? AND status = 'Diajukan'");
        $stmt->bind_param('ii', $returId, $userId);
        $stmt->execute();
        $ada = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($ada) {
            $conn->query("DELETE FROM retur_detail WHERE retur_id = " . (int) $returId);
            $conn->query("DELETE FROM retur_pesanan WHERE id = " . (int) $returId);
            $_SESSION['tk_flash'] = ['ok', 'Pengajuan berhasil dibatalkan.'];
        } else {
            $_SESSION['tk_flash'] = ['err', 'Pengajuan tidak bisa dibatalkan karena sudah diproses.'];
        }
        header('Location: retur.php');
        exit;
    }

    /* ---- Ajukan retur / penukaran ---- */
    if ($aksi === 'ajukan') {
        $pesananId = (int) ($_POST['pesanan_id'] ?? 0);
        $jenis = ($_POST['jenis'] ?? '') === 'Penukaran' ? 'Penukaran' : 'Pengembalian';
        $alasan = trim((string) ($_POST['alasan'] ?? ''));
        $keterangan = trim((string) ($_POST['keterangan'] ?? ''));
        $qtyInput = isset($_POST['qty']) && is_array($_POST['qty']) ? $_POST['qty'] : [];

        $galat = '';
        $pesanan = returPesananLayak($conn, $userId, $pesananId);
        if (!$pesanan) {
            $galat = 'Pesanan tidak ditemukan atau sudah melewati batas ' . RETUR_BATAS_HARI . ' hari.';
        } elseif (!in_array($alasan, $alasanList, true)) {
            $galat = 'Pilih alasan retur.';
        } elseif ($alasan === 'Lainnya' && mb_strlen($keterangan) < 10) {
            $galat = 'Untuk alasan "Lainnya", jelaskan masalahnya minimal 10 karakter.';
        } elseif (mb_strlen($keterangan) > 1000) {
            $galat = 'Keterangan terlalu panjang (maksimal 1000 karakter).';
        }

        $dipilih = [];
        $nominal = 0;
        if ($galat === '') {
            foreach (returItemTersedia($conn, $pesananId) as $it) {
                $q = (int) ($qtyInput[$it['produk_id']] ?? 0);
                if ($q <= 0) {
                    continue;
                }
                if ($q > $it['sisa']) {
                    $galat = 'Jumlah ' . $it['nama_produk'] . ' melebihi sisa yang bisa diretur (' . $it['sisa'] . ').';
                    break;
                }
                $dipilih[] = ['produk_id' => (int) $it['produk_id'], 'jumlah' => $q, 'harga' => (float) $it['harga']];
                $nominal += $q * (float) $it['harga'];
            }
            if ($galat === '' && !$dipilih) {
                $galat = 'Pilih minimal satu item dan isi jumlahnya.';
            }
        }

        if ($galat !== '') {
            $_SESSION['tk_flash'] = ['err', $galat];
            header('Location: retur.php?pesanan=' . $pesananId);
            exit;
        }

        if ($jenis === 'Penukaran') {
            $nominal = 0;
        }

        try {
            $conn->begin_transaction();

            $nomor = 'RTR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $stmt = $conn->prepare("
                INSERT INTO retur_pesanan
                    (nomor_retur, pesanan_id, user_id, jenis, alasan, keterangan, nominal_refund)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('siisssd', $nomor, $pesananId, $userId, $jenis, $alasan, $keterangan, $nominal);
            $stmt->execute();
            $returId = (int) $conn->insert_id;
            $stmt->close();

            $stmt = $conn->prepare("INSERT INTO retur_detail (retur_id, produk_id, jumlah, harga) VALUES (?, ?, ?, ?)");
            foreach ($dipilih as $d) {
                $stmt->bind_param('iiid', $returId, $d['produk_id'], $d['jumlah'], $d['harga']);
                $stmt->execute();
            }
            $stmt->close();

            $conn->commit();

            ftNotifAdmin(
                $conn,
                'Pengajuan ' . $jenis . ' Baru',
                $user['nama'] . ' mengajukan ' . strtolower($jenis) . ' (' . $nomor . ').',
                'returns.php'
            );

            $_SESSION['tk_flash'] = ['ok', 'Pengajuan ' . $nomor . ' berhasil dikirim. Kami akan meninjaunya secepatnya.'];
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('retur.php: ' . $e->getMessage());
            $_SESSION['tk_flash'] = ['err', 'Pengajuan gagal disimpan. Silakan coba lagi.'];
        }

        header('Location: retur.php');
        exit;
    }

    header('Location: retur.php');
    exit;
}

$flash = $_SESSION['tk_flash'] ?? null;
unset($_SESSION['tk_flash']);

/* =========================================================
   DATA TAMPILAN
========================================================= */
$pesananDipilih = (int) ($_GET['pesanan'] ?? 0);
$layak = returPesananLayak($conn, $userId);
$formPesanan = null;
$formItems = [];
if ($pesananDipilih > 0) {
    $cek = returPesananLayak($conn, $userId, $pesananDipilih);
    if ($cek) {
        $formPesanan = $cek[0];
        $formItems = returItemTersedia($conn, $pesananDipilih);
    }
}

$stmt = $conn->prepare("
    SELECT r.id, r.nomor_retur, r.jenis, r.alasan, r.keterangan, r.status, r.catatan_admin,
           r.nominal_refund, r.created_at, p.invoice,
           (SELECT GROUP_CONCAT(CONCAT(pr.nama_produk, ' x', rd.jumlah) SEPARATOR ', ')
              FROM retur_detail rd INNER JOIN produk pr ON pr.id = rd.produk_id
             WHERE rd.retur_id = r.id) AS item_ringkas
    FROM retur_pesanan r
    INNER JOIN pesanan p ON p.id = r.pesanan_id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC, r.id DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$riwayat = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

tkStart('Retur & Penukaran', '', 'Ajukan pengembalian atau penukaran untuk pesanan Toku Coffee yang bermasalah.');
?>

<section class="tk-page">
    <div class="tk-wrap">

        <div class="tk-heading">
            <span class="label"><i class="fas fa-rotate-left"></i> Layanan Purna Jual</span>
            <h1>Retur &amp; <span>Penukaran</span></h1>
            <p>Pesananmu bermasalah? Ajukan pengembalian atau penukaran maksimal <?= RETUR_BATAS_HARI ?> hari setelah pesanan selesai.</p>
        </div>

        <?php if ($flash) { ?>
            <div class="tk-alert <?= $flash[0] ?>"><?= tkE($flash[1]) ?></div>
        <?php } ?>

        <!-- ================= FORM PENGAJUAN ================= -->
        <div class="tk-card">
            <h2><i class="fas fa-pen-to-square" style="color:#a87942;"></i> Ajukan Retur / Penukaran</h2>

            <?php if (!$layak) { ?>
                <p>Belum ada pesanan yang memenuhi syarat. Retur hanya bisa diajukan untuk pesanan berstatus
                    <b>Selesai</b> dalam <?= RETUR_BATAS_HARI ?> hari terakhir.</p>
            <?php } elseif (!$formPesanan) { ?>
                <p style="margin-bottom:1.6rem;">Pilih pesanan yang ingin diajukan:</p>
                <div class="tk-table-wrap">
                    <table class="tk-table">
                        <thead>
                            <tr><th>Invoice</th><th>Selesai</th><th>Tipe</th><th>Total</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($layak as $p) { ?>
                                <tr>
                                    <td><b><?= tkE($p['invoice']) ?></b></td>
                                    <td><?= tkTanggal($p['updated_at']) ?></td>
                                    <td><?= tkE($p['tipe_pesanan']) ?></td>
                                    <td><?= tkRupiah($p['total']) ?></td>
                                    <td><a class="tk-btn sm" href="retur.php?pesanan=<?= (int) $p['id'] ?>">Pilih</a></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } else { ?>
                <p style="margin-bottom:1.8rem;">Pesanan <b><?= tkE($formPesanan['invoice']) ?></b>
                    &middot; <a href="retur.php" style="color:#a87942;">ganti pesanan</a></p>

                <form method="post" class="tk-form">
                    <input type="hidden" name="csrf" value="<?= tkE($_SESSION['tk_csrf']) ?>">
                    <input type="hidden" name="aksi" value="ajukan">
                    <input type="hidden" name="pesanan_id" value="<?= (int) $formPesanan['id'] ?>">

                    <div class="field">
                        <label>Jenis Pengajuan</label>
                        <select name="jenis">
                            <option value="Pengembalian">Pengembalian dana</option>
                            <option value="Penukaran">Penukaran produk</option>
                        </select>
                    </div>

                    <div class="field">
                        <label>Item yang Bermasalah</label>
                        <div class="tk-table-wrap">
                            <table class="tk-table">
                                <thead>
                                    <tr><th>Produk</th><th>Dibeli</th><th>Bisa diretur</th><th style="width:11rem;">Jumlah</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($formItems as $it) { ?>
                                        <tr>
                                            <td><?= tkE($it['nama_produk']) ?></td>
                                            <td><?= (int) $it['jumlah'] ?></td>
                                            <td><?= (int) $it['sisa'] ?></td>
                                            <td>
                                                <?php if ($it['sisa'] > 0) { ?>
                                                    <input type="number" name="qty[<?= (int) $it['produk_id'] ?>]"
                                                        min="0" max="<?= (int) $it['sisa'] ?>" value="0">
                                                <?php } else { ?>
                                                    <span style="color:#999;">-</span>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="hint">Isi jumlah lebih dari 0 untuk item yang ingin diajukan.</div>
                    </div>

                    <div class="field">
                        <label>Alasan</label>
                        <select name="alasan" required>
                            <option value="">-- Pilih alasan --</option>
                            <?php foreach ($alasanList as $a) { ?>
                                <option value="<?= tkE($a) ?>"><?= tkE($a) ?></option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="field">
                        <label>Keterangan Tambahan</label>
                        <textarea name="keterangan" maxlength="1000" placeholder="Ceritakan masalahnya secara singkat..."></textarea>
                    </div>

                    <button class="tk-btn" type="submit"><i class="fas fa-paper-plane"></i> Kirim Pengajuan</button>
                </form>
            <?php } ?>
        </div>

        <!-- ================= RIWAYAT ================= -->
        <div class="tk-card">
            <h2><i class="fas fa-clock-rotate-left" style="color:#a87942;"></i> Pengajuan Saya</h2>

            <?php if (!$riwayat) { ?>
                <p>Kamu belum pernah mengajukan retur atau penukaran.</p>
            <?php } else { ?>
                <div class="tk-table-wrap">
                    <table class="tk-table">
                        <thead>
                            <tr><th>No. Retur</th><th>Pesanan</th><th>Jenis</th><th>Item</th><th>Status</th><th>Catatan Toku</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($riwayat as $r) { ?>
                                <tr>
                                    <td><b><?= tkE($r['nomor_retur']) ?></b><br><small><?= tkTanggal($r['created_at']) ?></small></td>
                                    <td><?= tkE($r['invoice']) ?></td>
                                    <td><?= tkE($r['jenis']) ?>
                                        <?php if ($r['jenis'] === 'Pengembalian' && $r['nominal_refund'] > 0) { ?>
                                            <br><small><?= tkRupiah($r['nominal_refund']) ?></small>
                                        <?php } ?>
                                    </td>
                                    <td><?= tkE($r['item_ringkas']) ?><br><small><?= tkE($r['alasan']) ?></small></td>
                                    <td><span class="tk-badge <?= strtolower($r['status']) ?>"><?= tkE($r['status']) ?></span></td>
                                    <td><?= $r['catatan_admin'] ? tkE($r['catatan_admin']) : '-' ?></td>
                                    <td>
                                        <?php if ($r['status'] === 'Diajukan') { ?>
                                            <form method="post" onsubmit="return confirm('Batalkan pengajuan ini?');">
                                                <input type="hidden" name="csrf" value="<?= tkE($_SESSION['tk_csrf']) ?>">
                                                <input type="hidden" name="aksi" value="batal">
                                                <input type="hidden" name="retur_id" value="<?= (int) $r['id'] ?>">
                                                <button class="tk-btn danger sm" type="submit">Batalkan</button>
                                            </form>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>

        <div class="tk-card">
            <h2>Alur Pengajuan</h2>
            <ul>
                <li><b>Diajukan</b> - pengajuanmu sudah kami terima.</li>
                <li><b>Ditinjau</b> - tim kami memeriksa pengajuan dan alasannya.</li>
                <li><b>Disetujui</b> atau <b>Ditolak</b> - kamu akan menerima notifikasi beserta catatan dari kami.</li>
                <li><b>Selesai</b> - dana dikembalikan atau produk pengganti telah diproses.</li>
            </ul>
            <p style="margin-top:1rem;">Baca juga <a href="syarat-ketentuan.php#k11" style="color:#a87942;">ketentuan retur</a>.</p>
        </div>

    </div>
</section>

<?php tkEnd(); ?>
