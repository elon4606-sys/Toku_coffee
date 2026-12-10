<?php

require_once __DIR__ . '/admin_layout.php';

if (!function_exists('rpTglOk')) {

    function rpTglOk($t)
    {
        $d = DateTime::createFromFormat('Y-m-d', (string) $t);
        return $d && $d->format('Y-m-d') === $t;
    }

    function rpPeriode()
    {
        $dari = rpTglOk($_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-01');
        $sampai = rpTglOk($_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');
        if ($dari > $sampai) {
            list($dari, $sampai) = [$sampai, $dari];
        }
        return [$dari, $sampai];
    }


    function rpQ($conn, $sql, $params = [])
    {
        $stmt = $conn->prepare($sql);
        if ($params) {
            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    function rpOne($conn, $sql, $params = [])
    {
        $r = rpQ($conn, $sql, $params);
        return $r ? $r[0] : [];
    }


    function rpToolbar($dari, $sampai, $adaPeriode = true, $adaCsv = true)
    {
        $preset = [
            'Bulan ini' => [date('Y-m-01'), date('Y-m-d')],
            'Bulan lalu' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
            '30 hari' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
            'Tahun ini' => [date('Y-01-01'), date('Y-m-d')],
            'Semua' => ['2000-01-01', date('Y-m-d')],
        ];
?>
        <div class="panel no-print">
            <div class="ad-toolbar" style="margin-bottom:0;">
                <a class="ad-btn-sm" href="reports.php"><i class="fas fa-arrow-left"></i> Semua Laporan</a>
                <?php if ($adaPeriode) { ?>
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
                <?php } ?>
                <?php if ($adaCsv) { ?>
                    <a class="ad-btn-sm" href="?dari=<?= admE($dari) ?>&sampai=<?= admE($sampai) ?>&export=csv"><i class="fas fa-file-csv"></i> Ekspor CSV</a>
                <?php } ?>
                <button class="ad-btn-sm" type="button" onclick="window.print()"><i class="fas fa-print"></i> Cetak</button>
            </div>
        </div>
    <?php
    }

    function rpCsv($nama, $header, $rows)
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nama . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header);
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        fclose($out);
        exit;
    }

    function rpStat($icon, $nilai, $label, $kecil)
    {
    ?>
        <div class="stat">
            <div class="stat-icon"><i class="fas <?= $icon ?>"></i></div>
            <div>
                <h3><?= $nilai ?></h3>
                <p><?= admE($label) ?></p>
                <small><?= $kecil ?></small>
            </div>
        </div>
<?php
    }

    function rpKosong($ikon, $judul, $teks)
    {
        echo '<div class="empty"><i class="fas ' . $ikon . '"></i><h3>' . admE($judul) . '</h3><p>' . admE($teks) . '</p></div>';
    }

    function rpHbar($items, $warna = '')
    {
        $maks = 0;
        foreach ($items as $it) {
            $maks = max($maks, (float) $it[1]);
        }
        foreach ($items as $it) {
            $pct = $maks > 0 ? ((float) $it[1] / $maks) * 100 : 0;
            echo '<div class="ad-hbar"><div class="top"><span>' . admE($it[0]) . '</span><b>' . $it[2]
                . '</b></div><div class="track"><div class="fill ' . $warna . '" style="width:' . round($pct) . '%;"></div></div></div>';
        }
    }
}
