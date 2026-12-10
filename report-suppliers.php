<?php


require_once __DIR__ . '/report_lib.php';

list($dari, $sampai) = rpPeriode();

$supplier = rpQ($conn, "
    SELECT s.id, s.nama_supplier, s.kontak, s.email, s.status,
           COUNT(CASE WHEN b.status <> 'Dibatalkan' AND b.tanggal_pembelian BETWEEN ? AND ? THEN 1 END) AS n,
           COALESCE(SUM(CASE WHEN b.status <> 'Dibatalkan' AND b.tanggal_pembelian BETWEEN ? AND ? THEN b.total END), 0) AS nilai,
           MAX(b.tanggal_pembelian) AS terakhir
    FROM supplier s LEFT JOIN pembelian b ON b.supplier_id = s.id
    GROUP BY s.id ORDER BY nilai DESC, s.nama_supplier", [$dari, $sampai, $dari, $sampai]);

/* Kebutuhan pengadaan: produk dengan stok total <= stok minimum */
$butuh = rpQ($conn, "
    SELECT x.* FROM (
        SELECT p.id, p.nama_produk, p.satuan, p.stok_minimum,
               COALESCE((SELECT SUM(i.stok) FROM inventory i WHERE i.produk_id = p.id), p.stok) AS stok_total,
               (SELECT COALESCE(s2.nama_supplier, '-')
                  FROM detail_pembelian d2
                  INNER JOIN pembelian b2 ON b2.id = d2.pembelian_id
                  LEFT JOIN supplier s2 ON s2.id = b2.supplier_id
                 WHERE d2.produk_id = p.id AND b2.status <> 'Dibatalkan'
                 ORDER BY b2.tanggal_pembelian DESC, b2.id DESC LIMIT 1) AS supplier_terakhir
        FROM produk p WHERE p.status = 'aktif'
    ) x WHERE x.stok_total <= x.stok_minimum AND x.stok_minimum > 0
    ORDER BY (x.stok_total - x.stok_minimum) ASC, x.nama_produk");

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach ($supplier as $r) {
        $rows[] = [$r['nama_supplier'], $r['kontak'], $r['email'], $r['status'], $r['n'], $r['nilai'], $r['terakhir']];
    }
    rpCsv('laporan-supplier-' . $dari . '_' . $sampai . '.csv', ['Supplier', 'Kontak', 'Email', 'Status', 'Pembelian', 'Nilai', 'Pembelian Terakhir'], $rows);
}

$totalSupplier = count($supplier);
$aktif = 0;
$bertransaksi = 0;
$nilaiTotal = 0;
foreach ($supplier as $s) {
    if ($s['status'] === 'aktif') {
        $aktif++;
    }
    if ((int) $s['n'] > 0) {
        $bertransaksi++;
    }
    $nilaiTotal += (float) $s['nilai'];
}

admStart('Laporan Supplier', 'Informasi supplier, pembelian, dan kebutuhan pengadaan', 'reports.php');
rpToolbar($dari, $sampai);
?>

<div class="stats">
    <?php
    rpStat('fa-truck', $totalSupplier, 'Total Supplier', '<i class="fas fa-circle-check"></i> ' . $aktif . ' aktif');
    rpStat('fa-handshake', $bertransaksi, 'Supplier Bertransaksi', '<i class="fas fa-calendar"></i> Pada periode ini');
    rpStat('fa-basket-shopping', admRp($nilaiTotal), 'Nilai Pembelian', '<i class="fas fa-ban"></i> Tidak termasuk dibatalkan');
    rpStat('fa-triangle-exclamation', count($butuh), 'Perlu Pengadaan', '<i class="fas fa-boxes-stacked"></i> Stok di bawah minimum');
    ?>
</div>

<div class="panel">
    <div class="panel-header">
        <h2>Kebutuhan Pengadaan</h2>
    </div>
    <?php if (!$butuh) {
        rpKosong('fa-circle-check', 'Semua stok aman', 'Tidak ada produk dengan stok di bawah batas minimum.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="num">Stok</th>
                        <th class="num">Minimum</th>
                        <th class="num">Saran Pesan</th>
                        <th>Supplier Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($butuh as $b) {
                        $saran = max(1, ((int) $b['stok_minimum'] * 2) - (int) $b['stok_total']); ?>
                        <tr>
                            <td><b><?= admE($b['nama_produk']) ?></b></td>
                            <td class="num <?= (int) $b['stok_total'] <= 0 ? 'neg' : '' ?>"><?= (int) $b['stok_total'] ?> <?= admE($b['satuan']) ?></td>
                            <td class="num"><?= (int) $b['stok_minimum'] ?></td>
                            <td class="num"><?= $saran ?> <?= admE($b['satuan']) ?></td>
                            <td><?= $b['supplier_terakhir'] !== null ? admE($b['supplier_terakhir']) : '<span class="ad-hint">belum pernah dibeli</span>' ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="ad-hint">Saran pesan = dua kali stok minimum dikurangi stok saat ini (perkiraan, sesuaikan kebutuhan).</p>
    <?php } ?>
</div>

<div class="panel">
    <div class="panel-header">
        <h2>Daftar Supplier</h2>
    </div>
    <?php if (!$supplier) {
        rpKosong('fa-truck', 'Belum ada supplier', 'Tambahkan supplier di menu Supplier.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead>
                    <tr>
                        <th>Supplier</th>
                        <th>Kontak</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th class="num">Pembelian</th>
                        <th class="num">Nilai</th>
                        <th>Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($supplier as $s) { ?>
                        <tr>
                            <td><b><?= admE($s['nama_supplier']) ?></b></td>
                            <td><?= admE($s['kontak']) ?></td>
                            <td><?= admE($s['email']) ?></td>
                            <td><span class="ad-badge <?= $s['status'] === 'aktif' ? 'aktif' : 'draft' ?>"><?= admE(ucfirst($s['status'])) ?></span></td>
                            <td class="num"><?= (int) $s['n'] ?></td>
                            <td class="num"><?= admRp($s['nilai']) ?></td>
                            <td><?= $s['terakhir'] ? admTgl($s['terakhir']) : '-' ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<?php admEnd(); ?>
