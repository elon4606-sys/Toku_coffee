<?php


require_once __DIR__ . '/admin_layout.php';

function tglOk($t)
{
    $d = DateTime::createFromFormat('Y-m-d', (string) $t);
    return $d && $d->format('Y-m-d') === $t;
}

$dari = tglOk($_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-d', strtotime('-29 days'));
$sampai = tglOk($_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');
if ($dari > $sampai) {
    list($dari, $sampai) = [$sampai, $dari];
}
$hari = (int) ((strtotime($sampai) - strtotime($dari)) / 86400) + 1;

$preset = [
    '7 hari' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
    '30 hari' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    '90 hari' => [date('Y-m-d', strtotime('-89 days')), date('Y-m-d')],
    'Tahun ini' => [date('Y-01-01'), date('Y-m-d')],
    'Semua' => ['2000-01-01', date('Y-m-d')],
];

function q1($conn, $sql, $dari, $sampai)
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $dari, $sampai);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/* ---- Pengunjung ---- */
$kunj = q1($conn, "
    SELECT COUNT(*) AS views, COUNT(DISTINCT CONCAT(tanggal, visitor_hash)) AS unik
    FROM pengunjung_log WHERE tanggal BETWEEN ? AND ?
", $dari, $sampai)[0];

$pengunjungHarian = q1($conn, "
    SELECT tanggal, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS unik
    FROM pengunjung_log WHERE tanggal BETWEEN ? AND ?
    GROUP BY tanggal ORDER BY tanggal
", $dari, $sampai);

$perangkat = q1($conn, "
    SELECT perangkat, COUNT(DISTINCT CONCAT(tanggal, visitor_hash)) AS unik
    FROM pengunjung_log WHERE tanggal BETWEEN ? AND ?
    GROUP BY perangkat ORDER BY unik DESC
", $dari, $sampai);

$halamanPopuler = q1($conn, "
    SELECT halaman, COUNT(*) AS views
    FROM pengunjung_log WHERE tanggal BETWEEN ? AND ?
    GROUP BY halaman ORDER BY views DESC LIMIT 8
", $dari, $sampai);

$namaHalaman = [
    'index.php' => 'Beranda & Menu',
    'produk.php' => 'Katalog Produk',
    'keranjang.php' => 'Keranjang',
    'checkout.php' => 'Checkout',
    'pembayaran.php' => 'Pembayaran',
    'akun-pelanggan.php' => 'Akun Pelanggan',
    'faq.php' => 'FAQ',
    'blog.php' => 'Blog',
    'wishlist.php' => 'Wishlist',
    'retur.php' => 'Retur & Penukaran',
    'delivery-cod.php' => 'Delivery & COD',
    'syarat-ketentuan.php' => 'Syarat & Ketentuan',
    'kebijakan-privasi.php' => 'Kebijakan Privasi',
    'tracking.php' => 'Lacak Pesanan',
    'sales-promo.php' => 'Promo',
    'login.php' => 'Halaman Login',
    'register.php' => 'Halaman Daftar',
];

/* ---- Penjualan (pesanan non-batal, sama dengan definisi pada halaman lama) ---- */
$jual = q1($conn, "
    SELECT COUNT(*) AS trx, COALESCE(SUM(total), 0) AS omzet
    FROM pesanan WHERE status <> 'Dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?
", $dari, $sampai)[0];

$tren = q1($conn, "
    SELECT DATE(tanggal_pesanan) AS tgl, COUNT(*) AS trx, SUM(total) AS omzet
    FROM pesanan WHERE status <> 'Dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?
    GROUP BY DATE(tanggal_pesanan) ORDER BY tgl
", $dari, $sampai);
$maksTren = 1;
foreach ($tren as $t) {
    $maksTren = max($maksTren, (float) $t['omzet']);
}

$terlaris = q1($conn, "
    SELECT pr.nama_produk, SUM(d.jumlah) AS qty, SUM(d.jumlah * d.harga) AS omzet
    FROM detail_pesanan d
    INNER JOIN pesanan p ON p.id = d.pesanan_id
    INNER JOIN produk pr ON pr.id = d.produk_id
    WHERE p.status <> 'Dibatalkan' AND DATE(p.tanggal_pesanan) BETWEEN ? AND ?
    GROUP BY d.produk_id, pr.nama_produk ORDER BY qty DESC, omzet DESC LIMIT 10
", $dari, $sampai);
$maksQty = 1;
foreach ($terlaris as $t) {
    $maksQty = max($maksQty, (int) $t['qty']);
}

$perMetode = q1($conn, "
    SELECT metode_pembayaran AS k, COUNT(*) AS n
    FROM pesanan WHERE status <> 'Dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?
    GROUP BY metode_pembayaran ORDER BY n DESC
", $dari, $sampai);
$perTipe = q1($conn, "
    SELECT tipe_pesanan AS k, COUNT(*) AS n
    FROM pesanan WHERE status <> 'Dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?
    GROUP BY tipe_pesanan ORDER BY n DESC
", $dari, $sampai);

$rataTransaksi = (int) $jual['trx'] > 0 ? (float) $jual['omzet'] / (int) $jual['trx'] : 0;
$konversi = (int) $kunj['unik'] > 0 ? ((int) $jual['trx'] / (int) $kunj['unik']) * 100 : null;

function barisHbar($items, $total, $warna = '')
{
    if (!$items) {
        echo '<p class="ad-hint">Belum ada data pada periode ini.</p>';
        return;
    }
    foreach ($items as $it) {
        $pct = $total > 0 ? ($it['n'] / $total) * 100 : 0;
        echo '<div class="ad-hbar"><div class="top"><span>' . admE($it['k']) . '</span><b>' . (int) $it['n']
            . ' (' . round($pct) . '%)</b></div><div class="track"><div class="fill ' . $warna
            . '" style="width:' . round($pct) . '%;"></div></div></div>';
    }
}

admStart('Analitik & Statistik', 'Pengunjung, tren penjualan, dan produk terlaris', 'analitik.php');
?>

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
    </div>
</div>

<div class="stats">
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-eye"></i></div>
        <div><h3><?= number_format($kunj['unik'], 0, ',', '.') ?></h3><p>Pengunjung Unik</p>
            <small><i class="fas fa-file"></i> <?= number_format($kunj['views'], 0, ',', '.') ?> tampilan halaman</small></div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-receipt"></i></div>
        <div><h3><?= (int) $jual['trx'] ?></h3><p>Transaksi</p>
            <small><i class="fas fa-money-bill-wave"></i> <?= admRp($jual['omzet']) ?></small></div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-basket-shopping"></i></div>
        <div><h3><?= admRp($rataTransaksi) ?></h3><p>Rata-rata Transaksi</p>
            <small><i class="fas fa-chart-simple"></i> Per pesanan</small></div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-bullseye"></i></div>
        <div><h3><?= $konversi === null ? '-' : number_format($konversi, 1, ',', '.') . '%' ?></h3><p>Rasio Konversi</p>
            <small><i class="fas fa-circle-info"></i> Transaksi / pengunjung unik</small></div>
    </div>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Tren Penjualan</h2></div>
        <?php if (!$tren) { ?>
            <div class="empty"><i class="fas fa-chart-column"></i><h3>Belum ada penjualan</h3><p>Tidak ada transaksi pada periode ini.</p></div>
        <?php } else { ?>
            <div style="overflow-x:auto;">
                <div class="ad-bars" style="min-width:<?= max(30, count($tren) * 5) ?>rem;">
                    <?php foreach ($tren as $t) {
                        $h = max(2, round(((float) $t['omzet'] / $maksTren) * 100));
                        ?>
                        <div class="col" title="<?= date('d/m/Y', strtotime($t['tgl'])) ?>: <?= admRp($t['omzet']) ?> (<?= (int) $t['trx'] ?> transaksi)">
                            <div style="display:flex;align-items:flex-end;height:calc(100% - 2rem);width:100%;justify-content:center;">
                                <div class="bar green" style="height:<?= $h ?>%;"></div>
                            </div>
                            <div class="lbl"><?= date('d/m', strtotime($t['tgl'])) ?></div>
                        </div>
                    <?php } ?>
                </div>
            </div>
            <p class="ad-hint">Penjualan tidak termasuk pesanan yang dibatalkan.</p>
        <?php } ?>
    </div>

    <div class="panel">
        <div class="panel-header"><h2>Produk Terlaris (Top Selling)</h2></div>
        <?php if (!$terlaris) { ?>
            <div class="empty"><i class="fas fa-mug-hot"></i><h3>Belum ada data</h3><p>Belum ada produk terjual pada periode ini.</p></div>
        <?php } else {
            foreach ($terlaris as $i => $t) {
                $pct = ($t['qty'] / $maksQty) * 100;
                ?>
                <div class="ad-hbar">
                    <div class="top"><span><b><?= $i + 1 ?>.</b> <?= admE($t['nama_produk']) ?></span>
                        <b><?= (int) $t['qty'] ?> terjual &middot; <?= admRp($t['omzet']) ?></b></div>
                    <div class="track"><div class="fill" style="width:<?= round($pct) ?>%;"></div></div>
                </div>
            <?php }
        } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Laporan Pengunjung</h2></div>
    <?php if (!$pengunjungHarian) { ?>
        <div class="empty"><i class="fas fa-eye-slash"></i><h3>Belum ada data kunjungan</h3>
            <p>Kunjungan ke halaman pelanggan dicatat otomatis mulai sekarang.</p></div>
    <?php } else { ?>
        <div class="ad-grid-2" style="margin-bottom:0;">
            <div>
                <div class="table-wrapper" style="max-height:34rem;overflow-y:auto;">
                    <table class="ad-table">
                        <thead><tr><th>Tanggal</th><th class="num">Pengunjung Unik</th><th class="num">Tampilan Halaman</th></tr></thead>
                        <tbody>
                            <?php foreach (array_reverse($pengunjungHarian) as $p) { ?>
                                <tr>
                                    <td><?= admTgl($p['tanggal']) ?></td>
                                    <td class="num"><?= (int) $p['unik'] ?></td>
                                    <td class="num"><?= (int) $p['views'] ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div>
                <h3 style="font-size:1.5rem;margin-bottom:1.2rem;">Perangkat</h3>
                <?php
                $totPerangkat = array_sum(array_column($perangkat, 'unik'));
                $tmp = [];
                foreach ($perangkat as $p) {
                    $tmp[] = ['k' => $p['perangkat'], 'n' => $p['unik']];
                }
                barisHbar($tmp, $totPerangkat, 'blue');
                ?>
                <h3 style="font-size:1.5rem;margin:2rem 0 1.2rem;">Halaman Terpopuler</h3>
                <?php
                $totViews = array_sum(array_column($halamanPopuler, 'views'));
                $tmp = [];
                foreach ($halamanPopuler as $h) {
                    $tmp[] = ['k' => $namaHalaman[$h['halaman']] ?? $h['halaman'], 'n' => $h['views']];
                }
                barisHbar($tmp, max(1, (int) $kunj['views']));
                ?>
            </div>
        </div>
    <?php } ?>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Metode Pembayaran</h2></div>
        <?php barisHbar($perMetode, (int) $jual['trx'], 'green'); ?>
    </div>
    <div class="panel">
        <div class="panel-header"><h2>Tipe Pesanan</h2></div>
        <?php barisHbar($perTipe, (int) $jual['trx']); ?>
    </div>
</div>

<?php admEnd(); ?>
