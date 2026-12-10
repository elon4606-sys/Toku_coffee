<?php


require_once __DIR__ . '/report_lib.php';

list($dari, $sampai) = rpPeriode();

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach (rpQ($conn, "
        SELECT b.nomor_pembelian, b.tanggal_pembelian, COALESCE(s.nama_supplier, '-') AS supplier, b.status, b.total
        FROM pembelian b LEFT JOIN supplier s ON s.id = b.supplier_id
        WHERE b.tanggal_pembelian BETWEEN ? AND ? ORDER BY b.tanggal_pembelian, b.id", [$dari, $sampai]) as $r) {
        $rows[] = [$r['nomor_pembelian'], $r['tanggal_pembelian'], $r['supplier'], $r['status'], $r['total']];
    }
    rpCsv('laporan-pembelian-' . $dari . '_' . $sampai . '.csv', ['No. Pembelian', 'Tanggal', 'Supplier', 'Status', 'Total'], $rows);
}

$tot = rpOne($conn, "
    SELECT COUNT(CASE WHEN status <> 'Dibatalkan' THEN 1 END) AS n,
           COALESCE(SUM(CASE WHEN status <> 'Dibatalkan' THEN total END), 0) AS nilai,
           COALESCE(SUM(CASE WHEN status = 'Diterima' THEN total END), 0) AS diterima,
           COUNT(CASE WHEN status IN ('Draft', 'Dipesan') THEN 1 END) AS proses,
           COUNT(DISTINCT CASE WHEN status <> 'Dibatalkan' THEN supplier_id END) AS supplier
    FROM pembelian WHERE tanggal_pembelian BETWEEN ? AND ?", [$dari, $sampai]);

$perStatus = rpQ($conn, "SELECT status, COUNT(*) n, COALESCE(SUM(total), 0) t FROM pembelian
                         WHERE tanggal_pembelian BETWEEN ? AND ? GROUP BY status ORDER BY n DESC", [$dari, $sampai]);
$perSupplier = rpQ($conn, "
    SELECT COALESCE(s.nama_supplier, '-') AS nama, COUNT(*) n, COALESCE(SUM(b.total), 0) t
    FROM pembelian b LEFT JOIN supplier s ON s.id = b.supplier_id
    WHERE b.status <> 'Dibatalkan' AND b.tanggal_pembelian BETWEEN ? AND ?
    GROUP BY b.supplier_id, s.nama_supplier ORDER BY t DESC LIMIT 10", [$dari, $sampai]);
$barang = rpQ($conn, "
    SELECT pr.nama_produk, SUM(d.jumlah) qty, SUM(d.subtotal) nilai
    FROM detail_pembelian d
    INNER JOIN pembelian b ON b.id = d.pembelian_id
    INNER JOIN produk pr ON pr.id = d.produk_id
    WHERE b.status <> 'Dibatalkan' AND b.tanggal_pembelian BETWEEN ? AND ?
    GROUP BY d.produk_id, pr.nama_produk ORDER BY nilai DESC LIMIT 10", [$dari, $sampai]);
$daftar = rpQ($conn, "
    SELECT b.nomor_pembelian, b.tanggal_pembelian, COALESCE(s.nama_supplier, '-') AS supplier, b.status, b.total
    FROM pembelian b LEFT JOIN supplier s ON s.id = b.supplier_id
    WHERE b.tanggal_pembelian BETWEEN ? AND ? ORDER BY b.tanggal_pembelian DESC, b.id DESC LIMIT 200", [$dari, $sampai]);

admStart('Laporan Pembelian', 'Transaksi pembelian, supplier, dan pengadaan barang', 'reports.php');
rpToolbar($dari, $sampai);
?>

<div class="stats">
    <?php
    rpStat('fa-basket-shopping', admRp($tot['nilai']), 'Nilai Pembelian', '<i class="fas fa-ban"></i> Tidak termasuk dibatalkan');
    rpStat('fa-file-invoice', (int) $tot['n'], 'Transaksi Pembelian', '<i class="fas fa-hourglass-half"></i> ' . (int) $tot['proses'] . ' belum diterima');
    rpStat('fa-box-open', admRp($tot['diterima']), 'Sudah Diterima', '<i class="fas fa-circle-check"></i> Tercatat sebagai pengeluaran');
    rpStat('fa-truck', (int) $tot['supplier'], 'Supplier Bertransaksi', '<i class="fas fa-handshake"></i> Pada periode ini');
    ?>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Pembelian per Supplier</h2></div>
        <?php if (!$perSupplier) {
            rpKosong('fa-truck', 'Belum ada pembelian', 'Tidak ada pembelian pada periode ini.');
        } else {
            $items = [];
            foreach ($perSupplier as $s) {
                $items[] = [$s['nama'], $s['t'], admRp($s['t']) . ' &middot; ' . (int) $s['n'] . 'x'];
            }
            rpHbar($items);
        } ?>
    </div>
    <div class="panel">
        <div class="panel-header"><h2>Barang Paling Banyak Dibeli</h2></div>
        <?php if (!$barang) {
            rpKosong('fa-boxes-stacked', 'Belum ada data', 'Belum ada barang yang dibeli pada periode ini.');
        } else {
            $items = [];
            foreach ($barang as $b) {
                $items[] = [$b['nama_produk'], $b['nilai'], (int) $b['qty'] . ' unit &middot; ' . admRp($b['nilai'])];
            }
            rpHbar($items, 'green');
        } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Ringkasan per Status</h2></div>
    <?php if (!$perStatus) {
        rpKosong('fa-list', 'Belum ada data', 'Tidak ada pembelian pada periode ini.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>Status</th><th class="num">Transaksi</th><th class="num">Nilai</th></tr></thead>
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
    <div class="panel-header"><h2>Daftar Pembelian</h2></div>
    <?php if (!$daftar) {
        rpKosong('fa-file-invoice', 'Belum ada pembelian', 'Pembelian dari supplier akan tampil di sini.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>No. Pembelian</th><th>Tanggal</th><th>Supplier</th><th>Status</th><th class="num">Total</th></tr></thead>
                <tbody>
                    <?php foreach ($daftar as $r) { ?>
                        <tr>
                            <td><b><?= admE($r['nomor_pembelian']) ?></b></td>
                            <td><?= admTgl($r['tanggal_pembelian']) ?></td>
                            <td><?= admE($r['supplier']) ?></td>
                            <td><?= admE($r['status']) ?></td>
                            <td class="num"><?= admRp($r['total']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<?php admEnd(); ?>
