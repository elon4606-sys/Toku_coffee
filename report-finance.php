<?php



require_once __DIR__ . '/report_lib.php';

ftSyncJurnal($conn);
list($dari, $sampai) = rpPeriode();

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach (rpQ($conn, "SELECT tanggal, tipe, kategori, deskripsi, jumlah, sumber FROM jurnal_keuangan
                         WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal, id", [$dari, $sampai]) as $r) {
        $rows[] = [$r['tanggal'], $r['tipe'], $r['kategori'], $r['deskripsi'], $r['jumlah'], $r['sumber']];
    }
    rpCsv('laporan-keuangan-' . $dari . '_' . $sampai . '.csv', ['Tanggal', 'Tipe', 'Kategori', 'Deskripsi', 'Jumlah', 'Sumber'], $rows);
}

$tot = rpOne($conn, "
    SELECT COALESCE(SUM(CASE WHEN tipe = 'Pemasukan' THEN jumlah END), 0) AS masuk,
           COALESCE(SUM(CASE WHEN tipe = 'Pengeluaran' THEN jumlah END), 0) AS keluar,
           COALESCE(SUM(CASE WHEN ref_type = 'pesanan' THEN 1 END), 0) AS trx
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?", [$dari, $sampai]);
$masuk = (float) $tot['masuk'];
$keluar = (float) $tot['keluar'];
$laba = $masuk - $keluar;
$margin = $masuk > 0 ? ($laba / $masuk) * 100 : 0;

$kategori = rpQ($conn, "
    SELECT tipe, kategori, COUNT(*) n, SUM(jumlah) total
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?
    GROUP BY tipe, kategori ORDER BY tipe, total DESC", [$dari, $sampai]);

$hari = (int) ((strtotime($sampai) - strtotime($dari)) / 86400) + 1;
$fmt = $hari <= 31 ? '%Y-%m-%d' : '%Y-%m';
$periode = rpQ($conn, "
    SELECT DATE_FORMAT(tanggal, '{$fmt}') AS k,
           SUM(CASE WHEN tipe = 'Pemasukan' THEN jumlah ELSE 0 END) AS masuk,
           SUM(CASE WHEN tipe = 'Pengeluaran' THEN jumlah ELSE 0 END) AS keluar
    FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?
    GROUP BY k ORDER BY k", [$dari, $sampai]);
$maks = 1;
foreach ($periode as $p) {
    $maks = max($maks, (float) $p['masuk'], (float) $p['keluar']);
}

$menunggu = rpOne($conn, "SELECT COUNT(*) n, COALESCE(SUM(total), 0) t FROM pesanan
                          WHERE status = 'Menunggu' AND DATE(tanggal_pesanan) BETWEEN ? AND ?", [$dari, $sampai]);

admStart('Laporan Keuangan', 'Ringkasan pemasukan, pengeluaran, dan performa keuangan', 'reports.php');
rpToolbar($dari, $sampai);
?>

<div class="stats">
    <?php
    rpStat('fa-money-bill-wave', admRp($masuk), 'Total Pendapatan', '<i class="fas fa-receipt"></i> ' . (int) $tot['trx'] . ' transaksi penjualan');
    rpStat('fa-cart-flatbed', admRp($keluar), 'Total Pengeluaran', '<i class="fas fa-arrow-trend-down"></i> Bahan, refund, operasional');
    rpStat('fa-scale-balanced', '<span class="' . ($laba >= 0 ? 'pos' : 'neg') . '">' . ($laba < 0 ? '-' : '') . admRp(abs($laba)) . '</span>',
        $laba >= 0 ? 'Laba Bersih' : 'Rugi Bersih', '<i class="fas fa-percent"></i> Margin ' . number_format($margin, 1, ',', '.') . '%');
    rpStat('fa-hourglass-half', admRp($menunggu['t']), 'Belum Diakui', '<i class="fas fa-clock"></i> ' . (int) $menunggu['n'] . ' pesanan menunggu');
    ?>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header"><h2>Laba / Rugi per Kategori</h2></div>
        <?php if (!$kategori) {
            rpKosong('fa-scale-balanced', 'Belum ada transaksi', 'Tidak ada data keuangan pada periode ini.');
        } else { ?>
            <div class="table-wrapper">
                <table class="ad-table">
                    <thead><tr><th>Tipe</th><th>Kategori</th><th class="num">Transaksi</th><th class="num">Jumlah</th></tr></thead>
                    <tbody>
                        <?php foreach ($kategori as $k) { ?>
                            <tr>
                                <td><span class="ad-badge <?= strtolower($k['tipe']) ?>"><?= admE($k['tipe']) ?></span></td>
                                <td><?= admE($k['kategori']) ?></td>
                                <td class="num"><?= (int) $k['n'] ?></td>
                                <td class="num"><?= admRp($k['total']) ?></td>
                            </tr>
                        <?php } ?>
                        <tr>
                            <td colspan="3"><b><?= $laba >= 0 ? 'LABA BERSIH' : 'RUGI BERSIH' ?></b></td>
                            <td class="num <?= $laba >= 0 ? 'pos' : 'neg' ?>"><b><?= ($laba < 0 ? '-' : '') . admRp(abs($laba)) ?></b></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>

    <div class="panel">
        <div class="panel-header"><h2>Pendapatan vs Pengeluaran (<?= $hari <= 31 ? 'harian' : 'bulanan' ?>)</h2></div>
        <?php if (!$periode) {
            rpKosong('fa-chart-column', 'Belum ada data', 'Tidak ada transaksi pada periode ini.');
        } else { ?>
            <div class="ad-legend">
                <span><i style="background:var(--green);"></i>Pendapatan</span>
                <span><i style="background:var(--orange);"></i>Pengeluaran</span>
            </div>
            <div style="overflow-x:auto;">
                <div class="ad-bars" style="min-width:<?= max(30, count($periode) * 7) ?>rem;">
                    <?php foreach ($periode as $p) {
                        $hm = max(1, round(((float) $p['masuk'] / $maks) * 100));
                        $hk = max(1, round(((float) $p['keluar'] / $maks) * 100));
                        $lbl = $hari <= 31 ? date('d/m', strtotime($p['k'])) : date('M y', strtotime($p['k'] . '-01'));
                        ?>
                        <div class="col" title="<?= admE($lbl) ?>: masuk <?= admRp($p['masuk']) ?>, keluar <?= admRp($p['keluar']) ?>">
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

<div class="panel no-print">
    <div class="panel-header"><h2>Perlu Mencatat Biaya Operasional?</h2></div>
    <p style="font-size:1.4rem;line-height:1.8;margin-bottom:1.6rem;">
        Pendapatan, pembelian bahan, dan refund tercatat otomatis. Untuk gaji, sewa, listrik, dan biaya lain,
        catat manual di laporan keuangan lengkap.
    </p>
    <a class="btn" href="laporan_keuangan.php?dari=<?= admE($dari) ?>&sampai=<?= admE($sampai) ?>"><i class="fas fa-scale-balanced"></i> Buka Laporan Keuangan Lengkap</a>
</div>

<?php admEnd(); ?>
