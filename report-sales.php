<?php


require_once __DIR__ . '/report_lib.php';

list($dari, $sampai) = rpPeriode();

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach (rpQ($conn, "
        SELECT p.invoice, p.tanggal_pesanan, COALESCE(NULLIF(u.full_name, ''), u.username, '-') AS nama,
               p.tipe_pesanan, p.metode_pembayaran, p.status, p.ongkir, p.total
        FROM pesanan p LEFT JOIN users u ON u.id = p.user_id
        WHERE DATE(p.tanggal_pesanan) BETWEEN ? AND ? ORDER BY p.tanggal_pesanan, p.id", [$dari, $sampai]) as $r) {
        $rows[] = [$r['invoice'], $r['tanggal_pesanan'], $r['nama'], $r['tipe_pesanan'], $r['metode_pembayaran'], $r['status'], $r['ongkir'], $r['total']];
    }
    rpCsv('laporan-penjualan-' . $dari . '_' . $sampai . '.csv',
        ['Invoice', 'Tanggal', 'Pelanggan', 'Tipe', 'Metode Bayar', 'Status', 'Ongkir', 'Total'], $rows);
}

$tot = rpOne($conn, "
    SELECT COUNT(CASE WHEN status <> 'Dibatalkan' THEN 1 END) AS trx,
           COALESCE(SUM(CASE WHEN status <> 'Dibatalkan' THEN total END), 0) AS omzet,
           COALESCE(SUM(CASE WHEN status <> 'Dibatalkan' THEN ongkir END), 0) AS ongkir,
           COUNT(CASE WHEN status = 'Dibatalkan' THEN 1 END) AS batal
    FROM pesanan WHERE DATE(tanggal_pesanan) BETWEEN ? AND ?", [$dari, $sampai]);
$trx = (int) $tot['trx'];
$omzet = (float) $tot['omzet'];
$rata = $trx > 0 ? $omzet / $trx : 0;

$perStatus = rpQ($conn, "SELECT status, COUNT(*) n, COALESCE(SUM(total), 0) t FROM pesanan
                         WHERE DATE(tanggal_pesanan) BETWEEN ? AND ? GROUP BY status ORDER BY n DESC", [$dari, $sampai]);
$harian = rpQ($conn, "SELECT DATE(tanggal_pesanan) AS tgl, COUNT(*) trx, SUM(total) omzet FROM pesanan
                      WHERE status <> 'Dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?
                      GROUP BY DATE(tanggal_pesanan) ORDER BY tgl", [$dari, $sampai]);
$maks = 1;
foreach ($harian as $h) {
    $maks = max($maks, (float) $h['omzet']);
}
$produk = rpQ($conn, "
    SELECT pr.nama_produk, SUM(d.jumlah) qty, SUM(d.jumlah * d.harga) omzet
    FROM detail_pesanan d
    INNER JOIN pesanan p ON p.id = d.pesanan_id
    INNER JOIN produk pr ON pr.id = d.produk_id
    WHERE p.status <> 'Dibatalkan' AND DATE(p.tanggal_pesanan) BETWEEN ? AND ?
    GROUP BY d.produk_id, pr.nama_produk ORDER BY qty DESC, omzet DESC LIMIT 10", [$dari, $sampai]);
$perMetode = rpQ($conn, "SELECT metode_pembayaran k, COUNT(*) n FROM pesanan WHERE status <> 'Dibatalkan'
                         AND DATE(tanggal_pesanan) BETWEEN ? AND ? GROUP BY metode_pembayaran ORDER BY n DESC", [$dari, $sampai]);
$daftar = rpQ($conn, "
    SELECT p.invoice, p.tanggal_pesanan, COALESCE(NULLIF(u.full_name, ''), u.username, '-') AS nama,
           p.tipe_pesanan, p.metode_pembayaran, p.status, p.total
    FROM pesanan p LEFT JOIN users u ON u.id = p.user_id
    WHERE DATE(p.tanggal_pesanan) BETWEEN ? AND ? ORDER BY p.tanggal_pesanan DESC, p.id DESC LIMIT 200", [$dari, $sampai]);

admStart('Laporan Penjualan', 'Omzet, transaksi, dan performa penjualan Toku Coffee', 'reports.php');
rpToolbar($dari, $sampai);
?>

<div class="stats">
    <?php
    rpStat('fa-money-bill-wave', admRp($omzet), 'Total Omzet', '<i class="fas fa-ban"></i> Tidak termasuk dibatalkan');
    rpStat('fa-receipt', $trx, 'Transaksi', '<i class="fas fa-xmark"></i> ' . (int) $tot['batal'] . ' dibatalkan');
    rpStat('fa-basket-shopping', admRp($rata), 'Rata-rata Transaksi', '<i class="fas fa-chart-simple"></i> Per pesanan');
    rpStat('fa-motorcycle', admRp($tot['ongkir']), 'Total Ongkir', '<i class="fas fa-truck-fast"></i> Termasuk dalam omzet');
    ?>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Tren Penjualan Harian</h2></div>
        <?php if (!$harian) {
            rpKosong('fa-chart-column', 'Belum ada penjualan', 'Tidak ada transaksi pada periode ini.');
        } else { ?>
            <div style="overflow-x:auto;">
                <div class="ad-bars" style="min-width:<?= max(30, count($harian) * 5) ?>rem;">
                    <?php foreach ($harian as $h) {
                        $t = max(2, round(((float) $h['omzet'] / $maks) * 100)); ?>
                        <div class="col" title="<?= date('d/m/Y', strtotime($h['tgl'])) ?>: <?= admRp($h['omzet']) ?> (<?= (int) $h['trx'] ?> transaksi)">
                            <div style="display:flex;align-items:flex-end;height:calc(100% - 2rem);width:100%;justify-content:center;">
                                <div class="bar green" style="height:<?= $t ?>%;"></div>
                            </div>
                            <div class="lbl"><?= date('d/m', strtotime($h['tgl'])) ?></div>
                        </div>
                    <?php } ?>
                </div>
            </div>
        <?php } ?>
    </div>

    <div class="panel">
        <div class="panel-header"><h2>Produk Terlaris</h2></div>
        <?php if (!$produk) {
            rpKosong('fa-mug-hot', 'Belum ada data', 'Belum ada produk terjual pada periode ini.');
        } else {
            $items = [];
            foreach ($produk as $i => $p) {
                $items[] = [($i + 1) . '. ' . $p['nama_produk'], $p['qty'], (int) $p['qty'] . ' terjual &middot; ' . admRp($p['omzet'])];
            }
            rpHbar($items);
        } ?>
    </div>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Ringkasan per Status</h2></div>
        <?php if (!$perStatus) {
            rpKosong('fa-list', 'Belum ada data', 'Tidak ada pesanan pada periode ini.');
        } else { ?>
            <div class="table-wrapper">
                <table class="ad-table">
                    <thead><tr><th>Status</th><th class="num">Pesanan</th><th class="num">Nilai</th></tr></thead>
                    <tbody>
                        <?php foreach ($perStatus as $s) { ?>
                            <tr><td><?= admE($s['status']) ?></td><td class="num"><?= (int) $s['n'] ?></td><td class="num"><?= admRp($s['t']) ?></td></tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
    <div class="panel">
        <div class="panel-header"><h2>Metode Pembayaran</h2></div>
        <?php if (!$perMetode) {
            rpKosong('fa-credit-card', 'Belum ada data', 'Tidak ada transaksi pada periode ini.');
        } else {
            $items = [];
            foreach ($perMetode as $m) {
                $items[] = [$m['k'] !== '' ? $m['k'] : '-', $m['n'], (int) $m['n'] . ' pesanan'];
            }
            rpHbar($items, 'green');
        } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Daftar Pesanan</h2></div>
    <?php if (!$daftar) {
        rpKosong('fa-receipt', 'Belum ada pesanan', 'Tidak ada pesanan pada periode ini.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>Invoice</th><th>Tanggal</th><th>Pelanggan</th><th>Tipe</th><th>Pembayaran</th><th>Status</th><th class="num">Total</th></tr></thead>
                <tbody>
                    <?php foreach ($daftar as $r) { ?>
                        <tr>
                            <td><b><?= admE($r['invoice']) ?></b></td>
                            <td><?= admTgl($r['tanggal_pesanan'], true) ?></td>
                            <td><?= admE($r['nama']) ?></td>
                            <td><?= admE($r['tipe_pesanan']) ?></td>
                            <td><?= admE($r['metode_pembayaran']) ?></td>
                            <td><?= admE($r['status']) ?></td>
                            <td class="num"><?= admRp($r['total']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if (count($daftar) >= 200) { ?>
            <p class="ad-hint">Menampilkan 200 pesanan terbaru. Gunakan Ekspor CSV untuk seluruh data.</p>
        <?php } ?>
    <?php } ?>
</div>

<?php admEnd(); ?>
