<?php

/**
 * Laporan Keuangan: pendapatan, pengeluaran, dan laba/rugi sederhana.
 * Data berasal dari jurnal_keuangan yang disinkronkan otomatis dari pesanan,
 * pembelian supplier, dan refund retur (lihat config/fitur_tambahan.php).
 * Pengeluaran/pemasukan lain (gaji, sewa, listrik, dll) dapat dicatat manual.
 */

require_once __DIR__ . '/admin_layout.php';

ftSyncJurnal($conn);

$KATEGORI_MANUAL = [
    'Gaji Karyawan', 'Sewa Tempat', 'Listrik & Air', 'Operasional',
    'Marketing', 'Perawatan Alat', 'Lain-lain',
];

/* =========================================================
   AKSI MANUAL
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $kembali = 'laporan_keuangan.php?' . http_build_query([
        'dari' => $_POST['dari'] ?? '',
        'sampai' => $_POST['sampai'] ?? '',
    ]);

    if (!admCsrfCek()) {
        admFlashSet('err', 'Sesi formulir tidak valid. Muat ulang halaman.');
        header('Location: ' . $kembali);
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $tgl = (string) ($_POST['tanggal'] ?? '');
        $tipe = ($_POST['tipe'] ?? '') === 'Pemasukan' ? 'Pemasukan' : 'Pengeluaran';
        $kategori = trim((string) ($_POST['kategori'] ?? ''));
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
        $jumlah = (float) ($_POST['jumlah'] ?? 0);
        $d = DateTime::createFromFormat('Y-m-d', $tgl);

        if (!$d || $d->format('Y-m-d') !== $tgl) {
            admFlashSet('err', 'Tanggal tidak valid.');
        } elseif ($kategori === '' || mb_strlen($kategori) > 60) {
            admFlashSet('err', 'Kategori wajib diisi (maksimal 60 karakter).');
        } elseif ($jumlah <= 0) {
            admFlashSet('err', 'Jumlah harus lebih dari 0.');
        } else {
            $adminId = (int) ($_SESSION['user_id'] ?? 0);
            $stmt = $conn->prepare("
                INSERT INTO jurnal_keuangan (tanggal, tipe, kategori, deskripsi, jumlah, sumber, dibuat_oleh)
                VALUES (?, ?, ?, ?, ?, 'manual', ?)
            ");
            $stmt->bind_param('ssssdi', $tgl, $tipe, $kategori, $deskripsi, $jumlah, $adminId);
            $stmt->execute();
            $stmt->close();
            admFlashSet('ok', 'Catatan ' . strtolower($tipe) . ' berhasil ditambahkan.');
        }
    } elseif ($aksi === 'hapus') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM jurnal_keuangan WHERE id = ? AND sumber = 'manual'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $dihapus = $stmt->affected_rows > 0;
        $stmt->close();
        admFlashSet($dihapus ? 'ok' : 'err', $dihapus ? 'Catatan dihapus.' : 'Hanya catatan manual yang dapat dihapus.');
    }

    header('Location: ' . $kembali);
    exit;
}

/* =========================================================
   PERIODE
========================================================= */
function tglValid($t)
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $t);
    return $d && $d->format('Y-m-d') === $t;
}

$dari = tglValid($_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-01');
$sampai = tglValid($_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');
if ($dari > $sampai) {
    list($dari, $sampai) = [$sampai, $dari];
}

$preset = [
    'Bulan ini' => [date('Y-m-01'), date('Y-m-d')],
    'Bulan lalu' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    '30 hari' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    'Tahun ini' => [date('Y-01-01'), date('Y-m-d')],
    'Semua' => ['2000-01-01', date('Y-m-d')],
];

/* =========================================================
   EKSPOR CSV
========================================================= */
if (($_GET['export'] ?? '') === 'csv') {
    $stmt = $conn->prepare("
        SELECT tanggal, tipe, kategori, deskripsi, jumlah, sumber
        FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal, id
    ");
    $stmt->bind_param('ss', $dari, $sampai);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-keuangan-' . $dari . '_' . $sampai . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Tanggal', 'Tipe', 'Kategori', 'Deskripsi', 'Jumlah', 'Sumber']);
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['tanggal'], $r['tipe'], $r['kategori'], $r['deskripsi'], $r['jumlah'], $r['sumber']]);
    }
    fclose($out);
    exit;
}

/* =========================================================
   DATA LAPORAN
========================================================= */
$stmt = $conn->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN tipe = 'Pemasukan' THEN jumlah END), 0) AS masuk,
        COALESCE(SUM(CASE WHEN tipe = 'Pengeluaran' THEN jumlah END), 0) AS keluar,
        COALESCE(SUM(CASE WHEN ref_type = 'pesanan' THEN 1 END), 0) AS trx
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?
");
$stmt->bind_param('ss', $dari, $sampai);
$stmt->execute();
$tot = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pendapatan = (float) $tot['masuk'];
$pengeluaran = (float) $tot['keluar'];
$laba = $pendapatan - $pengeluaran;
$margin = $pendapatan > 0 ? ($laba / $pendapatan) * 100 : 0;

/* Rincian per kategori */
$stmt = $conn->prepare("
    SELECT tipe, kategori, COUNT(*) n, SUM(jumlah) total
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?
    GROUP BY tipe, kategori ORDER BY tipe, total DESC
");
$stmt->bind_param('ss', $dari, $sampai);
$stmt->execute();
$kat = ['Pemasukan' => [], 'Pengeluaran' => []];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $kat[$r['tipe']][] = $r;
}
$stmt->close();

/* Grafik: harian bila <= 31 hari, selain itu bulanan */
$hari = (int) ((strtotime($sampai) - strtotime($dari)) / 86400) + 1;
$fmtGroup = $hari <= 31 ? '%Y-%m-%d' : '%Y-%m';
$stmt = $conn->prepare("
    SELECT DATE_FORMAT(tanggal, '{$fmtGroup}') AS k,
           SUM(CASE WHEN tipe = 'Pemasukan' THEN jumlah ELSE 0 END) AS masuk,
           SUM(CASE WHEN tipe = 'Pengeluaran' THEN jumlah ELSE 0 END) AS keluar
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?
    GROUP BY k ORDER BY k
");
$stmt->bind_param('ss', $dari, $sampai);
$stmt->execute();
$seri = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$maksSeri = 1;
foreach ($seri as $s) {
    $maksSeri = max($maksSeri, (float) $s['masuk'], (float) $s['keluar']);
}

/* Rekap harian */
$stmt = $conn->prepare("
    SELECT tanggal,
           SUM(CASE WHEN ref_type = 'pesanan' THEN 1 ELSE 0 END) AS trx,
           SUM(CASE WHEN tipe = 'Pemasukan' THEN jumlah ELSE 0 END) AS masuk,
           SUM(CASE WHEN tipe = 'Pengeluaran' THEN jumlah ELSE 0 END) AS keluar
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?
    GROUP BY tanggal ORDER BY tanggal DESC LIMIT 60
");
$stmt->bind_param('ss', $dari, $sampai);
$stmt->execute();
$rekap = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Daftar pengeluaran */
$stmt = $conn->prepare("
    SELECT id, tanggal, kategori, deskripsi, jumlah, sumber
    FROM jurnal_keuangan WHERE tipe = 'Pengeluaran' AND tanggal BETWEEN ? AND ?
    ORDER BY tanggal DESC, id DESC LIMIT 100
");
$stmt->bind_param('ss', $dari, $sampai);
$stmt->execute();
$daftarKeluar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Pesanan menunggu (belum diakui sebagai pendapatan) */
$stmt = $conn->prepare("
    SELECT COUNT(*) n, COALESCE(SUM(total), 0) t FROM pesanan
    WHERE status = 'Menunggu' AND DATE(tanggal_pesanan) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $dari, $sampai);
$stmt->execute();
$menunggu = $stmt->get_result()->fetch_assoc();
$stmt->close();

$flash = admFlashGet();

admStart('Laporan Keuangan', 'Pendapatan, pengeluaran, dan laba/rugi Toku Coffee', 'laporan_keuangan.php');
?>

<?php if ($flash) { ?>
    <div class="ad-alert <?= $flash[0] ?>"><?= admE($flash[1]) ?></div>
<?php } ?>

<div class="panel">
    <div class="ad-toolbar" style="margin-bottom:0;">
        <form method="get">
            <label style="font-size:1.3rem;">Dari</label>
            <input class="ad-input" type="date" name="dari" value="<?= admE($dari) ?>" style="min-width:auto;">
            <label style="font-size:1.3rem;">Sampai</label>
            <input class="ad-input" type="date" name="sampai" value="<?= admE($sampai) ?>" style="min-width:auto;">
            <button class="btn" type="submit"><i class="fas fa-filter"></i> Terapkan</button>
        </form>
        <?php foreach ($preset as $nama => $p) { ?>
            <a class="ad-btn-sm" href="?dari=<?= $p[0] ?>&sampai=<?= $p[1] ?>"><?= $nama ?></a>
        <?php } ?>
        <a class="ad-btn-sm" href="?dari=<?= $dari ?>&sampai=<?= $sampai ?>&export=csv"><i class="fas fa-file-csv"></i> Ekspor CSV</a>
    </div>
</div>

<div class="stats">
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
        <div>
            <h3><?= admRp($pendapatan) ?></h3>
            <p>Total Pendapatan</p>
            <small><i class="fas fa-receipt"></i> <?= (int) $tot['trx'] ?> transaksi penjualan</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-cart-flatbed"></i></div>
        <div>
            <h3><?= admRp($pengeluaran) ?></h3>
            <p>Total Pengeluaran</p>
            <small><i class="fas fa-arrow-trend-down"></i> Bahan, refund, operasional</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-scale-balanced"></i></div>
        <div>
            <h3 class="<?= $laba >= 0 ? 'pos' : 'neg' ?>"><?= ($laba < 0 ? '-' : '') . admRp(abs($laba)) ?></h3>
            <p><?= $laba >= 0 ? 'Laba Bersih' : 'Rugi Bersih' ?></p>
            <small><i class="fas fa-percent"></i> Margin <?= number_format($margin, 1, ',', '.') ?>%</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
        <div>
            <h3><?= admRp($menunggu['t']) ?></h3>
            <p>Belum Diakui</p>
            <small><i class="fas fa-clock"></i> <?= (int) $menunggu['n'] ?> pesanan menunggu</small>
        </div>
    </div>
</div>

<div class="ad-grid-2">

    <!-- ================= LABA RUGI ================= -->
    <div class="panel">
        <div class="panel-header"><h2>Laporan Laba / Rugi</h2></div>
        <div class="table-wrapper">
            <table class="ad-table">
                <tbody>
                    <tr><td colspan="2"><b>Pendapatan</b></td></tr>
                    <?php foreach ($kat['Pemasukan'] as $k) { ?>
                        <tr><td>&nbsp;&nbsp;<?= admE($k['kategori']) ?></td><td class="num"><?= admRp($k['total']) ?></td></tr>
                    <?php } ?>
                    <?php if (!$kat['Pemasukan']) { ?>
                        <tr><td>&nbsp;&nbsp;<i>Belum ada pendapatan</i></td><td class="num">-</td></tr>
                    <?php } ?>
                    <tr><td><b>Total Pendapatan</b></td><td class="num"><b><?= admRp($pendapatan) ?></b></td></tr>

                    <tr><td colspan="2" style="padding-top:2rem;"><b>Pengeluaran</b></td></tr>
                    <?php foreach ($kat['Pengeluaran'] as $k) { ?>
                        <tr><td>&nbsp;&nbsp;<?= admE($k['kategori']) ?></td><td class="num"><?= admRp($k['total']) ?></td></tr>
                    <?php } ?>
                    <?php if (!$kat['Pengeluaran']) { ?>
                        <tr><td>&nbsp;&nbsp;<i>Belum ada pengeluaran</i></td><td class="num">-</td></tr>
                    <?php } ?>
                    <tr><td><b>Total Pengeluaran</b></td><td class="num"><b><?= admRp($pengeluaran) ?></b></td></tr>

                    <tr>
                        <td style="padding-top:2rem;"><b><?= $laba >= 0 ? 'LABA BERSIH' : 'RUGI BERSIH' ?></b></td>
                        <td class="num <?= $laba >= 0 ? 'pos' : 'neg' ?>" style="padding-top:2rem;">
                            <b><?= ($laba < 0 ? '-' : '') . admRp(abs($laba)) ?></b>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="ad-hint" style="margin-top:1.5rem;">
            Pendapatan diakui saat pesanan berstatus Diproses, Dikirim, atau Selesai. Pembelian bahan diakui saat
            pembelian supplier berstatus Diterima. Refund diakui saat retur Selesai.
        </p>
    </div>

    <!-- ================= GRAFIK ================= -->
    <div class="panel">
        <div class="panel-header"><h2>Pendapatan vs Pengeluaran (<?= $hari <= 31 ? 'harian' : 'bulanan' ?>)</h2></div>
        <?php if (!$seri) { ?>
            <div class="empty"><i class="fas fa-chart-column"></i><h3>Belum ada data</h3><p>Tidak ada transaksi pada periode ini.</p></div>
        <?php } else { ?>
            <div class="ad-legend">
                <span><i style="background:var(--green);"></i>Pendapatan</span>
                <span><i style="background:var(--orange);"></i>Pengeluaran</span>
            </div>
            <div style="overflow-x:auto;">
                <div class="ad-bars" style="min-width:<?= max(30, count($seri) * 7) ?>rem;">
                    <?php foreach ($seri as $s) {
                        $hm = max(1, round(((float) $s['masuk'] / $maksSeri) * 100));
                        $hk = max(1, round(((float) $s['keluar'] / $maksSeri) * 100));
                        $lbl = $hari <= 31 ? date('d/m', strtotime($s['k'])) : date('M y', strtotime($s['k'] . '-01'));
                        ?>
                        <div class="col" title="<?= admE($lbl) ?>: masuk <?= admRp($s['masuk']) ?>, keluar <?= admRp($s['keluar']) ?>">
                            <div style="display:flex;align-items:flex-end;gap:.3rem;height:calc(100% - 2rem);width:100%;justify-content:center;">
                                <div class="bar green" style="height:<?= $hm ?>%;"></div>
                                <div class="bar" style="height:<?= $hk ?>%;"></div>
                            </div>
                            <div class="lbl"><?= admE($lbl) ?></div>
                        </div>
                    <?php } ?>
                </div>
            </div>
        <?php } ?>
    </div>
</div>

<!-- ================= REKAP HARIAN ================= -->
<div class="panel">
    <div class="panel-header"><h2>Rekapitulasi Harian</h2></div>
    <?php if (!$rekap) { ?>
        <div class="empty"><i class="fas fa-calendar-day"></i><h3>Belum ada data</h3><p>Tidak ada transaksi pada periode ini.</p></div>
    <?php } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead>
                    <tr><th>Tanggal</th><th class="num">Transaksi</th><th class="num">Pendapatan</th><th class="num">Pengeluaran</th><th class="num">Laba / Rugi</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rekap as $r) {
                        $l = (float) $r['masuk'] - (float) $r['keluar'];
                        ?>
                        <tr>
                            <td><?= admTgl($r['tanggal']) ?></td>
                            <td class="num"><?= (int) $r['trx'] ?></td>
                            <td class="num"><?= admRp($r['masuk']) ?></td>
                            <td class="num"><?= admRp($r['keluar']) ?></td>
                            <td class="num <?= $l >= 0 ? 'pos' : 'neg' ?>"><?= ($l < 0 ? '-' : '') . admRp(abs($l)) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<!-- ================= PENGELUARAN ================= -->
<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Catat Pengeluaran / Pemasukan Lain</h2></div>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
            <input type="hidden" name="aksi" value="tambah">
            <input type="hidden" name="dari" value="<?= admE($dari) ?>">
            <input type="hidden" name="sampai" value="<?= admE($sampai) ?>">

            <div class="ad-field">
                <label>Tipe</label>
                <select class="ad-select" name="tipe">
                    <option value="Pengeluaran">Pengeluaran</option>
                    <option value="Pemasukan">Pemasukan</option>
                </select>
            </div>
            <div class="ad-field">
                <label>Tanggal</label>
                <input class="ad-input" type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="ad-field">
                <label>Kategori</label>
                <input class="ad-input" type="text" name="kategori" list="kategoriManual" maxlength="60" required placeholder="Contoh: Listrik & Air">
                <datalist id="kategoriManual">
                    <?php foreach ($KATEGORI_MANUAL as $k) { ?>
                        <option value="<?= admE($k) ?>">
                    <?php } ?>
                </datalist>
            </div>
            <div class="ad-field">
                <label>Jumlah (Rp)</label>
                <input class="ad-input" type="number" name="jumlah" min="1" step="1" required>
            </div>
            <div class="ad-field">
                <label>Deskripsi</label>
                <input class="ad-input" type="text" name="deskripsi" maxlength="255" placeholder="Keterangan singkat">
            </div>
            <button class="btn" type="submit"><i class="fas fa-plus"></i> Simpan Catatan</button>
        </form>
    </div>

    <div class="panel">
        <div class="panel-header"><h2>Laporan Pengeluaran</h2></div>
        <?php if (!$kat['Pengeluaran']) { ?>
            <div class="empty"><i class="fas fa-cart-flatbed"></i><h3>Belum ada pengeluaran</h3><p>Pengeluaran bahan, refund, dan biaya operasional tampil di sini.</p></div>
        <?php } else {
            foreach ($kat['Pengeluaran'] as $k) {
                $pct = $pengeluaran > 0 ? ($k['total'] / $pengeluaran) * 100 : 0;
                ?>
                <div class="ad-hbar">
                    <div class="top"><span><?= admE($k['kategori']) ?> <small style="color:var(--gray);">(<?= (int) $k['n'] ?>x)</small></span>
                        <b><?= admRp($k['total']) ?></b></div>
                    <div class="track"><div class="fill" style="width:<?= round($pct) ?>%;"></div></div>
                </div>
            <?php }
        } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Rincian Pengeluaran</h2></div>
    <?php if (!$daftarKeluar) { ?>
        <div class="empty"><i class="fas fa-list"></i><h3>Belum ada rincian</h3><p>Tidak ada pengeluaran pada periode ini.</p></div>
    <?php } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>Tanggal</th><th>Kategori</th><th>Deskripsi</th><th>Sumber</th><th class="num">Jumlah</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($daftarKeluar as $r) { ?>
                        <tr>
                            <td><?= admTgl($r['tanggal']) ?></td>
                            <td><?= admE($r['kategori']) ?></td>
                            <td class="wrap"><?= admE($r['deskripsi']) ?></td>
                            <td><span class="ad-badge <?= $r['sumber'] === 'manual' ? 'draft' : 'aktif' ?>"><?= $r['sumber'] === 'manual' ? 'Manual' : 'Otomatis' ?></span></td>
                            <td class="num"><?= admRp($r['jumlah']) ?></td>
                            <td>
                                <?php if ($r['sumber'] === 'manual') { ?>
                                    <form method="post" onsubmit="return confirm('Hapus catatan ini?');">
                                        <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                        <input type="hidden" name="dari" value="<?= admE($dari) ?>">
                                        <input type="hidden" name="sampai" value="<?= admE($sampai) ?>">
                                        <button class="ad-btn-sm danger" type="submit"><i class="fas fa-trash"></i></button>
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

<?php admEnd(); ?>
