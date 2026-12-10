<?php

require_once __DIR__ . '/report_lib.php';

list($dari, $sampai) = rpPeriode();

$aktivitas = rpQ($conn, "
    SELECT u.id, COALESCE(NULLIF(u.full_name, ''), u.username) AS nama, u.email,
           COUNT(p.id) AS n, COALESCE(SUM(p.total), 0) AS belanja, MAX(p.tanggal_pesanan) AS terakhir
    FROM users u
    INNER JOIN pesanan p ON p.user_id = u.id
    WHERE u.role = 'customer' AND p.status <> 'Dibatalkan' AND DATE(p.tanggal_pesanan) BETWEEN ? AND ?
    GROUP BY u.id ORDER BY belanja DESC LIMIT 100", [$dari, $sampai]);

if (($_GET['export'] ?? '') === 'csv') {
    $rows = [];
    foreach ($aktivitas as $r) {
        $rows[] = [$r['nama'], $r['email'], $r['n'], $r['belanja'], $r['terakhir']];
    }
    rpCsv('laporan-pelanggan-' . $dari . '_' . $sampai . '.csv', ['Pelanggan', 'Email', 'Jumlah Pesanan', 'Total Belanja', 'Order Terakhir'], $rows);
}

$tot = rpOne($conn, "
    SELECT COUNT(*) AS total,
           COUNT(CASE WHEN status = 'active' THEN 1 END) AS aktif,
           COUNT(CASE WHEN DATE(created_at) BETWEEN ? AND ? THEN 1 END) AS baru
    FROM users WHERE role = 'customer'", [$dari, $sampai]);
$bertransaksi = count($aktivitas);
$totalBelanja = 0;
foreach ($aktivitas as $a) {
    $totalBelanja += (float) $a['belanja'];
}

$perStatus = rpQ($conn, "SELECT status, COUNT(*) n FROM users WHERE role = 'customer' GROUP BY status ORDER BY n DESC");
$baru = rpQ($conn, "
    SELECT COALESCE(NULLIF(full_name, ''), username) AS nama, email, created_at
    FROM users WHERE role = 'customer' AND DATE(created_at) BETWEEN ? AND ?
    ORDER BY created_at DESC LIMIT 50", [$dari, $sampai]);

admStart('Laporan Pelanggan', 'Jumlah pelanggan, status akun, dan aktivitas customer', 'reports.php');
rpToolbar($dari, $sampai);
?>

<div class="stats">
    <?php
    rpStat('fa-users', (int) $tot['total'], 'Total Pelanggan', '<i class="fas fa-user-check"></i> ' . (int) $tot['aktif'] . ' akun aktif');
    rpStat('fa-user-plus', (int) $tot['baru'], 'Pelanggan Baru', '<i class="fas fa-calendar"></i> Mendaftar pada periode ini');
    rpStat('fa-cart-shopping', $bertransaksi, 'Pelanggan Bertransaksi', '<i class="fas fa-receipt"></i> Pada periode ini');
    rpStat('fa-wallet', admRp($totalBelanja), 'Total Belanja', '<i class="fas fa-ban"></i> Tidak termasuk dibatalkan');
    ?>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header">
            <h2>Status Akun</h2>
        </div>
        <?php if (!$perStatus) {
            rpKosong('fa-users', 'Belum ada pelanggan', 'Data pelanggan belum tersedia.');
        } else {
            $items = [];
            foreach ($perStatus as $s) {
                $items[] = [ucfirst($s['status']), $s['n'], (int) $s['n'] . ' akun'];
            }
            rpHbar($items, 'green');
        } ?>
        <p class="ad-hint no-print">Level membership dan riwayat interaksi ada di halaman <a href="crm.php" style="color:var(--orange);">CRM</a>.</p>
    </div>
    <div class="panel">
        <div class="panel-header">
            <h2>Pelanggan Baru</h2>
        </div>
        <?php if (!$baru) {
            rpKosong('fa-user-plus', 'Belum ada pendaftar', 'Tidak ada pelanggan baru pada periode ini.');
        } else { ?>
            <div class="table-wrapper" style="max-height:34rem;overflow-y:auto;">
                <table class="ad-table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Bergabung</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($baru as $b) { ?>
                            <tr>
                                <td><?= admE($b['nama']) ?></td>
                                <td><?= admE($b['email']) ?></td>
                                <td><?= admTgl($b['created_at']) ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h2>Aktivitas Belanja Pelanggan</h2>
    </div>
    <?php if (!$aktivitas) {
        rpKosong('fa-cart-shopping', 'Belum ada transaksi', 'Tidak ada pelanggan yang bertransaksi pada periode ini.');
    } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Pelanggan</th>
                        <th>Email</th>
                        <th class="num">Pesanan</th>
                        <th class="num">Total Belanja</th>
                        <th>Order Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($aktivitas as $i => $a) { ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><b><?= admE($a['nama']) ?></b></td>
                            <td><?= admE($a['email']) ?></td>
                            <td class="num"><?= (int) $a['n'] ?></td>
                            <td class="num"><?= admRp($a['belanja']) ?></td>
                            <td><?= admTgl($a['terakhir']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<?php admEnd(); ?>
