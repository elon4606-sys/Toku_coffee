<?php


require_once __DIR__ . '/report_lib.php';

list($dari, $sampai) = rpPeriode();

/* Stok total per produk: jumlah inventory semua gudang (cadangan: produk.stok) */
$SQL_PRODUK = "
    SELECT p.id, p.nama_produk, COALESCE(k.nama_kategori, '-') AS kategori, p.satuan, p.harga_beli, p.stok_minimum,
           COALESCE((SELECT SUM(i.stok) FROM inventory i WHERE i.produk_id = p.id), p.stok) AS stok_total
    FROM produk p LEFT JOIN kategori k ON k.id = p.kategori_id
    WHERE p.status = 'aktif' ORDER BY p.nama_produk";
$produk = rpQ($conn, $SQL_PRODUK);

function invStatus($stok, $min)
{
    if ((int) $stok <= 0) {
        return ['Habis', 'ditolak'];
    }
    if ($min > 0 && (int) $stok <= (int) $min) {
        return ['Menipis', 'diajukan'];
    }
    return ['Aman', 'disetujui'];
}

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach ($produk as $p) {
        $st = invStatus($p['stok_total'], $p['stok_minimum']);
        $rows[] = [$p['nama_produk'], $p['kategori'], $p['stok_total'], $p['satuan'], $p['stok_minimum'], $st[0], $p['harga_beli'], $p['stok_total'] * $p['harga_beli']];
    }
    rpCsv('laporan-inventory-' . date('Y-m-d') . '.csv', ['Produk', 'Kategori', 'Stok', 'Satuan', 'Stok Minimum', 'Status', 'Harga Beli', 'Nilai Persediaan'], $rows);
}

$totalUnit = 0;
$nilai = 0;
$menipis = 0;
$habis = 0;
foreach ($produk as $p) {
    $totalUnit += (int) $p['stok_total'];
    $nilai += (int) $p['stok_total'] * (float) $p['harga_beli'];
    $st = invStatus($p['stok_total'], $p['stok_minimum']);
    if ($st[0] === 'Habis') {
        $habis++;
    } elseif ($st[0] === 'Menipis') {
        $menipis++;
    }
}

$gudang = rpQ($conn, "
    SELECT g.nama_gudang, COUNT(DISTINCT i.produk_id) AS jml_produk, COALESCE(SUM(i.stok), 0) AS unit
    FROM gudang g LEFT JOIN inventory i ON i.gudang_id = g.id
    GROUP BY g.id, g.nama_gudang ORDER BY g.nama_gudang");

$mutasiRingkas = rpQ($conn, "
    SELECT tipe, COUNT(*) n, COALESCE(SUM(jumlah), 0) unit
    FROM mutasi_stok WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY tipe ORDER BY n DESC", [$dari, $sampai]);
$mutasi = rpQ($conn, "
    SELECT m.created_at, pr.nama_produk, COALESCE(g.nama_gudang, '-') AS gudang, m.tipe, m.jumlah,
           m.stok_sebelum, m.stok_sesudah, m.keterangan
    FROM mutasi_stok m
    INNER JOIN produk pr ON pr.id = m.produk_id
    LEFT JOIN gudang g ON g.id = m.gudang_id
    WHERE DATE(m.created_at) BETWEEN ? AND ? ORDER BY m.created_at DESC, m.id DESC LIMIT 100", [$dari, $sampai]);

admStart('Laporan Inventory', 'Stok, stok minimum, barang masuk, dan barang keluar', 'reports.php');
rpToolbar($dari, $sampai);
?>

<div class="stats">
    <?php
    rpStat('fa-boxes-stacked', count($produk), 'Produk Aktif', '<i class="fas fa-cubes"></i> ' . number_format($totalUnit, 0, ',', '.') . ' unit tersedia');
    rpStat('fa-sack-dollar', admRp($nilai), 'Nilai Persediaan', '<i class="fas fa-tag"></i> Berdasarkan harga beli');
    rpStat('fa-triangle-exclamation', $menipis, 'Stok Menipis', '<i class="fas fa-bell"></i> Di bawah / sama dengan minimum');
    rpStat('fa-circle-xmark', $habis, 'Stok Habis', '<i class="fas fa-ban"></i> Perlu segera diisi');
    ?>
</div>

<div class="panel">
    <div class="panel-header"><h2>Stok Saat Ini</h2></div>
    <?php if (!$produk) {
        rpKosong('fa-boxes-stacked', 'Belum ada produk', 'Tambahkan produk aktif untuk melihat stok.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>Produk</th><th>Kategori</th><th class="num">Stok</th><th class="num">Minimum</th><th>Status</th><th class="num">Nilai Persediaan</th></tr></thead>
                <tbody>
                    <?php foreach ($produk as $p) {
                        $st = invStatus($p['stok_total'], $p['stok_minimum']); ?>
                        <tr>
                            <td><b><?= admE($p['nama_produk']) ?></b></td>
                            <td><?= admE($p['kategori']) ?></td>
                            <td class="num"><?= (int) $p['stok_total'] ?> <?= admE($p['satuan']) ?></td>
                            <td class="num"><?= (int) $p['stok_minimum'] ?></td>
                            <td><span class="ad-badge <?= $st[1] ?>"><?= $st[0] ?></span></td>
                            <td class="num"><?= admRp((int) $p['stok_total'] * (float) $p['harga_beli']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Stok per Gudang</h2></div>
        <?php if (!$gudang) {
            rpKosong('fa-warehouse', 'Belum ada gudang', 'Data gudang belum tersedia.');
        } else {
            $items = [];
            foreach ($gudang as $g) {
                $items[] = [$g['nama_gudang'], $g['unit'], (int) $g['unit'] . ' unit &middot; ' . (int) $g['jml_produk'] . ' produk'];
            }
            rpHbar($items, 'blue');
        } ?>
    </div>
    <div class="panel">
        <div class="panel-header"><h2>Ringkasan Mutasi Stok</h2></div>
        <?php if (!$mutasiRingkas) {
            rpKosong('fa-right-left', 'Belum ada mutasi', 'Tidak ada mutasi stok pada periode ini.');
        } else { ?>
            <div class="table-wrapper">
                <table class="ad-table">
                    <thead><tr><th>Tipe</th><th class="num">Kejadian</th><th class="num">Total Unit</th></tr></thead>
                    <tbody>
                        <?php foreach ($mutasiRingkas as $m) { ?>
                            <tr><td><?= admE($m['tipe']) ?></td><td class="num"><?= (int) $m['n'] ?></td><td class="num"><?= (int) $m['unit'] ?></td></tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Riwayat Mutasi Stok</h2></div>
    <?php if (!$mutasi) {
        rpKosong('fa-clock-rotate-left', 'Belum ada riwayat', 'Tidak ada mutasi stok pada periode ini.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>Waktu</th><th>Produk</th><th>Gudang</th><th>Tipe</th><th class="num">Jumlah</th><th class="num">Sebelum</th><th class="num">Sesudah</th><th>Keterangan</th></tr></thead>
                <tbody>
                    <?php foreach ($mutasi as $m) { ?>
                        <tr>
                            <td><?= admTgl($m['created_at'], true) ?></td>
                            <td><?= admE($m['nama_produk']) ?></td>
                            <td><?= admE($m['gudang']) ?></td>
                            <td><?= admE($m['tipe']) ?></td>
                            <td class="num"><?= (int) $m['jumlah'] ?></td>
                            <td class="num"><?= (int) $m['stok_sebelum'] ?></td>
                            <td class="num"><?= (int) $m['stok_sesudah'] ?></td>
                            <td class="wrap"><?= admE($m['keterangan']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if (count($mutasi) >= 100) { ?>
            <p class="ad-hint">Menampilkan 100 mutasi terbaru pada periode ini.</p>
        <?php } ?>
    <?php } ?>
</div>

<?php admEnd(); ?>
