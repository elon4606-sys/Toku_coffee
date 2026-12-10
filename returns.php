<?php

require_once __DIR__ . '/admin_layout.php';

$STATUS = ['Diajukan', 'Ditinjau', 'Disetujui', 'Ditolak', 'Selesai'];
$ALUR = [
    'Diajukan' => ['Ditinjau', 'Disetujui', 'Ditolak'],
    'Ditinjau' => ['Disetujui', 'Ditolak'],
    'Disetujui' => ['Selesai'],
    'Ditolak' => [],
    'Selesai' => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!admCsrfCek()) {
        admFlashSet('err', 'Sesi formulir tidak valid. Muat ulang halaman.');
        header('Location: returns.php');
        exit;
    }

    $returId = (int) ($_POST['retur_id'] ?? 0);
    $statusBaru = (string) ($_POST['status'] ?? '');
    $catatan = trim((string) ($_POST['catatan_admin'] ?? ''));
    $nominalInput = (float) str_replace(',', '.', (string) ($_POST['nominal_refund'] ?? '0'));

    $stmt = $conn->prepare("
        SELECT r.*, (SELECT COALESCE(SUM(rd.jumlah * rd.harga), 0) FROM retur_detail rd WHERE rd.retur_id = r.id) AS nilai_item
        FROM retur_pesanan r WHERE r.id = ? LIMIT 1
    ");
    $stmt->bind_param('i', $returId);
    $stmt->execute();
    $retur = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $galat = '';
    if (!$retur) {
        $galat = 'Data retur tidak ditemukan.';
    } elseif (!in_array($statusBaru, $ALUR[$retur['status']] ?? [], true)) {
        $galat = 'Perubahan status dari "' . $retur['status'] . '" ke "' . $statusBaru . '" tidak diizinkan.';
    } elseif ($statusBaru === 'Ditolak' && mb_strlen($catatan) < 5) {
        $galat = 'Isi alasan penolakan pada catatan untuk pelanggan.';
    } elseif ($retur['jenis'] === 'Pengembalian' && ($nominalInput < 0 || $nominalInput > (float) $retur['nilai_item'] + 0.001)) {
        $galat = 'Nominal refund tidak boleh melebihi nilai item (' . admRp($retur['nilai_item']) . ').';
    }

    if ($galat !== '') {
        admFlashSet('err', $galat);
        header('Location: returns.php');
        exit;
    }

    $nominal = $retur['jenis'] === 'Pengembalian' ? $nominalInput : 0;
    $adminId = (int) ($_SESSION['user_id'] ?? 0);

    $stmt = $conn->prepare("
        UPDATE retur_pesanan
        SET status = ?, catatan_admin = ?, nominal_refund = ?, diproses_oleh = ?
        WHERE id = ?
    ");
    $stmt->bind_param('ssdii', $statusBaru, $catatan, $nominal, $adminId, $returId);
    $stmt->execute();
    $stmt->close();

    $pesanPelanggan = [
        'Ditinjau' => 'sedang ditinjau oleh tim kami.',
        'Disetujui' => 'telah disetujui.',
        'Ditolak' => 'tidak dapat kami setujui. Lihat catatan dari kami.',
        'Selesai' => 'telah selesai diproses.',
    ];
    ftNotifPelanggan(
        $conn,
        $retur['user_id'],
        'Pengajuan ' . $retur['jenis'] . ' ' . $statusBaru,
        'Pengajuan ' . $retur['nomor_retur'] . ' ' . ($pesanPelanggan[$statusBaru] ?? 'diperbarui.'),
        'pelanggan/retur.php'
    );

    ftSyncJurnal($conn);

    admFlashSet('ok', 'Status ' . $retur['nomor_retur'] . ' diperbarui menjadi ' . $statusBaru . '.');
    header('Location: returns.php');
    exit;
}

/* =========================================================
   FILTER & DATA
========================================================= */
$fStatus = (string) ($_GET['status'] ?? '');
$fJenis = (string) ($_GET['jenis'] ?? '');
$fCari = trim((string) ($_GET['q'] ?? ''));
$halaman = max(1, (int) ($_GET['page'] ?? 1));
$perHalaman = 15;

$where = '1=1';
$types = '';
$vals = [];
if (in_array($fStatus, $STATUS, true)) {
    $where .= ' AND r.status = ?';
    $types .= 's';
    $vals[] = $fStatus;
}
if (in_array($fJenis, ['Pengembalian', 'Penukaran'], true)) {
    $where .= ' AND r.jenis = ?';
    $types .= 's';
    $vals[] = $fJenis;
}
if ($fCari !== '') {
    $where .= ' AND (r.nomor_retur LIKE ? OR p.invoice LIKE ? OR u.full_name LIKE ? OR u.username LIKE ?)';
    $types .= 'ssss';
    $like = '%' . $fCari . '%';
    array_push($vals, $like, $like, $like, $like);
}

$from = "
    FROM retur_pesanan r
    INNER JOIN users u ON u.id = r.user_id
    INNER JOIN pesanan p ON p.id = r.pesanan_id
    WHERE {$where}
";

$stmt = $conn->prepare("SELECT COUNT(*) c {$from}");
if ($types !== '') {
    $stmt->bind_param($types, ...$vals);
}
$stmt->execute();
$totalBaris = (int) $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$totalHalaman = max(1, (int) ceil($totalBaris / $perHalaman));
$halaman = min($halaman, $totalHalaman);
$offset = ($halaman - 1) * $perHalaman;

$stmt = $conn->prepare("
    SELECT r.*, COALESCE(NULLIF(u.full_name, ''), u.username) AS nama_pelanggan,
           u.phone, u.email, p.invoice, p.total AS total_pesanan,
           (SELECT COALESCE(SUM(rd.jumlah * rd.harga), 0) FROM retur_detail rd WHERE rd.retur_id = r.id) AS nilai_item,
           (SELECT GROUP_CONCAT(CONCAT(pr.nama_produk, ' x', rd.jumlah) SEPARATOR ', ')
              FROM retur_detail rd INNER JOIN produk pr ON pr.id = rd.produk_id
             WHERE rd.retur_id = r.id) AS item_ringkas
    {$from}
    ORDER BY r.created_at DESC, r.id DESC
    LIMIT {$perHalaman} OFFSET {$offset}
");
if ($types !== '') {
    $stmt->bind_param($types, ...$vals);
}
$stmt->execute();
$daftar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Detail item untuk modal */
$itemMap = [];
if ($daftar) {
    $ids = implode(',', array_map('intval', array_column($daftar, 'id')));
    $res = $conn->query("
        SELECT rd.retur_id, rd.jumlah, rd.harga, pr.nama_produk
        FROM retur_detail rd INNER JOIN produk pr ON pr.id = rd.produk_id
        WHERE rd.retur_id IN ({$ids})
    ");
    while ($res && ($r = $res->fetch_assoc())) {
        $itemMap[$r['retur_id']][] = $r;
    }
}

/* Statistik */
$st = $conn->query("
    SELECT COUNT(*) total,
           SUM(status = 'Diajukan') diajukan,
           SUM(status IN ('Ditinjau', 'Disetujui')) berjalan,
           COALESCE(SUM(CASE WHEN status = 'Selesai' AND jenis = 'Pengembalian' THEN nominal_refund END), 0) refund
    FROM retur_pesanan
")->fetch_assoc();

$flash = admFlashGet();

function returUrl($p)
{
    $q = array_filter($p, function ($v) {
        return $v !== '' && $v !== null;
    });
    return 'returns.php' . ($q ? '?' . http_build_query($q) : '');
}

admStart('Retur & Penukaran', 'Kelola pengajuan pengembalian dan penukaran pelanggan', 'returns.php');
?>

<?php if ($flash) { ?>
    <div class="ad-alert <?= $flash[0] ?>"><?= admE($flash[1]) ?></div>
<?php } ?>

<div class="stats">
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-rotate-left"></i></div>
        <div>
            <h3><?= (int) $st['total'] ?></h3>
            <p>Total Pengajuan</p>
            <small><i class="fas fa-list"></i> Semua status</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
        <div>
            <h3><?= (int) $st['diajukan'] ?></h3>
            <p>Menunggu Tinjauan</p>
            <small><i class="fas fa-bell"></i> Perlu ditindaklanjuti</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-spinner"></i></div>
        <div>
            <h3><?= (int) $st['berjalan'] ?></h3>
            <p>Sedang Diproses</p>
            <small><i class="fas fa-gears"></i> Ditinjau / disetujui</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-money-bill-transfer"></i></div>
        <div>
            <h3><?= admRp($st['refund']) ?></h3>
            <p>Total Refund Selesai</p>
            <small><i class="fas fa-scale-balanced"></i> Tercatat di keuangan</small>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h2>Daftar Retur &amp; Penukaran</h2>
    </div>

    <div class="ad-toolbar">
        <form method="get">
            <input class="ad-input" type="text" name="q" value="<?= admE($fCari) ?>" placeholder="Cari no. retur / invoice / pelanggan">
            <select class="ad-select" name="status">
                <option value="">Semua status</option>
                <?php foreach ($STATUS as $s) { ?>
                    <option value="<?= $s ?>" <?= $fStatus === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php } ?>
            </select>
            <select class="ad-select" name="jenis">
                <option value="">Semua jenis</option>
                <option value="Pengembalian" <?= $fJenis === 'Pengembalian' ? 'selected' : '' ?>>Pengembalian</option>
                <option value="Penukaran" <?= $fJenis === 'Penukaran' ? 'selected' : '' ?>>Penukaran</option>
            </select>
            <button class="btn" type="submit"><i class="fas fa-filter"></i> Filter</button>
            <?php if ($fStatus !== '' || $fJenis !== '' || $fCari !== '') { ?>
                <a class="ad-btn-sm" href="returns.php">Reset</a>
            <?php } ?>
        </form>
    </div>

    <?php if (!$daftar) { ?>
        <div class="empty">
            <i class="fas fa-rotate-left"></i>
            <h3>Belum ada pengajuan</h3>
            <p>Pengajuan retur dari pelanggan akan muncul di sini.</p>
        </div>
    <?php } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead>
                    <tr>
                        <th>No. Retur</th>
                        <th>Tanggal</th>
                        <th>Pelanggan</th>
                        <th>Invoice</th>
                        <th>Jenis</th>
                        <th>Item</th>
                        <th class="num">Refund</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $r) { ?>
                        <tr>
                            <td><b><?= admE($r['nomor_retur']) ?></b></td>
                            <td><?= admTgl($r['created_at']) ?></td>
                            <td class="wrap-s"><?= admE($r['nama_pelanggan']) ?></td>
                            <td class="wrap-s"><?= admE($r['invoice']) ?></td>
                            <td class="wrap-s"><?= admE($r['jenis']) ?></td>
                            <td class="wrap"><?= admE($r['item_ringkas']) ?></td>
                            <td class="num"><?= $r['jenis'] === 'Pengembalian' ? admRp($r['nominal_refund']) : '-' ?></td>
                            <td><span class="ad-badge <?= strtolower($r['status']) ?>"><?= admE($r['status']) ?></span></td>
                            <td>
                                <button class="ad-btn-sm" type="button" onclick="adModal('retur-<?= (int) $r['id'] ?>')">
                                    <i class="fas fa-eye"></i> Detail
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalHalaman > 1) { ?>
            <div class="ad-toolbar" style="justify-content:center;margin-top:2rem;">
                <?php for ($i = 1; $i <= $totalHalaman; $i++) { ?>
                    <a class="<?= $i === $halaman ? 'btn' : 'ad-btn-sm' ?>"
                        href="<?= returUrl(['q' => $fCari, 'status' => $fStatus, 'jenis' => $fJenis, 'page' => $i > 1 ? $i : '']) ?>"><?= $i ?></a>
                <?php } ?>
            </div>
        <?php } ?>
    <?php } ?>
</div>

<?php foreach ($daftar as $r) {
    $opsi = $ALUR[$r['status']] ?? [];
?>
    <div class="ad-modal" id="retur-<?= (int) $r['id'] ?>">
        <div class="ad-modal-box">
            <div class="ad-modal-head">
                <h2><?= admE($r['nomor_retur']) ?></h2>
                <button class="ad-modal-close" type="button" onclick="adModal('retur-<?= (int) $r['id'] ?>', false)">&times;</button>
            </div>

            <dl class="ad-kv">
                <dt>Status</dt>
                <dd><span class="ad-badge <?= strtolower($r['status']) ?>"><?= admE($r['status']) ?></span></dd>
                <dt>Pelanggan</dt>
                <dd><?= admE($r['nama_pelanggan']) ?><?= $r['phone'] ? ' &middot; ' . admE($r['phone']) : '' ?></dd>
                <dt>Pesanan</dt>
                <dd><?= admE($r['invoice']) ?> (<?= admRp($r['total_pesanan']) ?>)</dd>
                <dt>Jenis</dt>
                <dd><?= admE($r['jenis']) ?></dd>
                <dt>Alasan</dt>
                <dd><?= admE($r['alasan']) ?></dd>
                <dt>Keterangan</dt>
                <dd><?= $r['keterangan'] ? nl2br(admE($r['keterangan'])) : '-' ?></dd>
                <dt>Diajukan</dt>
                <dd><?= admTgl($r['created_at'], true) ?></dd>
            </dl>

            <div class="table-wrapper" style="margin-bottom:2rem;">
                <table class="ad-table">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th class="num">Harga</th>
                            <th class="num">Jumlah</th>
                            <th class="num">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($itemMap[$r['id']] ?? [] as $it) { ?>
                            <tr>
                                <td><?= admE($it['nama_produk']) ?></td>
                                <td class="num"><?= admRp($it['harga']) ?></td>
                                <td class="num"><?= (int) $it['jumlah'] ?></td>
                                <td class="num"><?= admRp($it['harga'] * $it['jumlah']) ?></td>
                            </tr>
                        <?php } ?>
                        <tr>
                            <td colspan="3" class="num"><b>Nilai item</b></td>
                            <td class="num"><b><?= admRp($r['nilai_item']) ?></b></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <?php if ($opsi) { ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
                    <input type="hidden" name="retur_id" value="<?= (int) $r['id'] ?>">

                    <div class="ad-field">
                        <label>Ubah Status</label>
                        <select class="ad-select" name="status" required>
                            <?php foreach ($opsi as $o) { ?>
                                <option value="<?= $o ?>"><?= $o ?></option>
                            <?php } ?>
                        </select>
                    </div>

                    <?php if ($r['jenis'] === 'Pengembalian') { ?>
                        <div class="ad-field">
                            <label>Nominal Refund (Rp)</label>
                            <input class="ad-input" type="number" name="nominal_refund" min="0" step="1"
                                max="<?= (int) $r['nilai_item'] ?>"
                                value="<?= (int) ($r['nominal_refund'] > 0 ? $r['nominal_refund'] : $r['nilai_item']) ?>">
                            <div class="ad-hint">Maksimal sebesar nilai item. Refund tercatat sebagai pengeluaran saat status Selesai.</div>
                        </div>
                    <?php } ?>

                    <div class="ad-field">
                        <label>Catatan untuk Pelanggan</label>
                        <textarea class="ad-textarea" name="catatan_admin" placeholder="Wajib diisi bila menolak pengajuan."><?= admE($r['catatan_admin']) ?></textarea>
                    </div>

                    <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Simpan Perubahan</button>
                </form>
            <?php } else { ?>
                <dl class="ad-kv">
                    <dt>Catatan</dt>
                    <dd><?= $r['catatan_admin'] ? nl2br(admE($r['catatan_admin'])) : '-' ?></dd>
                    <?php if ($r['jenis'] === 'Pengembalian') { ?>
                        <dt>Refund</dt>
                        <dd><?= admRp($r['nominal_refund']) ?></dd>
                    <?php } ?>
                </dl>
                <p class="ad-hint">Pengajuan berstatus <?= admE($r['status']) ?> sudah final dan tidak dapat diubah.</p>
            <?php } ?>
        </div>
    </div>
<?php } ?>

<?php admEnd(); ?>
