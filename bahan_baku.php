<?php

require_once "config/koneksi.php";
require_once "config/session.php";

requireRole(['admin', 'staff']);

/* =========================================================
   FUNGSI BANTUAN
========================================================= */

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('rupiah')) {
    function rupiah($angka)
    {
        return 'Rp' . number_format((float)$angka, 0, ',', '.');
    }
}

$namaUser = $_SESSION['full_name']
    ?? $_SESSION['username']
    ?? 'Admin ERP';
$roleUser = $_SESSION['role']
    ?? 'Administrator';
$avatarName = urlencode($namaUser);
$userId = $_SESSION['user_id']
    ?? $_SESSION['id']
    ?? null;

/* =========================================================
   TABEL BAHAN BAKU (dibuat otomatis, tidak mengubah tabel lama)
========================================================= */

$conn->query("
    CREATE TABLE IF NOT EXISTS bahan_baku (
        id INT AUTO_INCREMENT PRIMARY KEY,
        kategori CHAR(1) NOT NULL,
        no_urut INT NOT NULL,
        nama VARCHAR(200) NOT NULL,
        volume INT NOT NULL DEFAULT 0,
        satuan VARCHAR(50) NOT NULL,
        harga_satuan INT NOT NULL DEFAULT 0,
        stok INT NOT NULL DEFAULT 0,
        stok_minimum INT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS mutasi_bahan_baku (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bahan_baku_id INT NOT NULL,
        user_id INT NULL,
        tipe VARCHAR(20) NOT NULL,
        jumlah INT NOT NULL DEFAULT 0,
        stok_sebelum INT NOT NULL DEFAULT 0,
        stok_sesudah INT NOT NULL DEFAULT 0,
        keterangan VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_mbb_bahan (bahan_baku_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* Data awal sesuai RAB: [kategori, uraian, volume, satuan, harga satuan] */
$seed = [
    ['C', 'Bubuk kopi TUKU curah', 10, 'kg', 272000],
    ['C', 'Bubuk kopi americano', 5, 'kg', 150000],
    ['C', 'Bubuk Kopi palm sugar', 5, 'kg', 150000],
    ['C', 'Bubuk kopi vanilla latte', 5, 'kg', 95000],
    ['C', 'Bubuk kopi butterscotch', 5, 'kg', 65000],
    ['C', 'Bubuk kopi pandan', 5, 'kg', 65000],
    ['C', 'Bubuk kopi hazelnut', 5, 'kg', 18000],
    ['C', 'Bubuk kopi caramel', 5, 'kg', 15000],
    ['C', 'Bubuk kopi salted caramel', 5, 'kg', 18000],
    ['C', 'Bubuk Pure matcha', 5, 'kg', 30000],
    ['C', 'Bubuk pure chocolate', 5, 'kg', 65000],
    ['C', 'Krimer', 10, 'kg', 45000],
    ['C', 'Air mineral/air galon untuk produksi', 2, 'galon', 8000],
    ['C', 'Susu UHT/full cream', 20, 'liter', 22000],
    ['C', 'Susu kental manis', 5, 'kaleng', 15000],
    ['C', 'Whipped cream', 5, 'kg', 35000],
    ['C', 'Simple syrup/perisa gula', 8, 'liter', 12000],
    ['D', 'Botol plastic 200ml', 200, 'pcs', 450],
    ['D', 'Sedotan', 200, 'pcs', 100],
    ['D', 'Plastik kemasan/tas kecil', 1, 'pack', 12000],
    ['D', 'Stiker logo/label produk', 200, 'pcs', 250],
    ['D', 'Segel cup', 2, 'roll', 15000],
    ['D', 'Tisu', 5, 'pak', 8000],
    ['D', 'Kertas nota/label pesanan', 2, 'pak', 10000],
    ['D', 'Lakban dan perlengkapan packing', 1, 'paket', 15000],
];

$cek = $conn->query("SELECT COUNT(*) AS total FROM bahan_baku");
$jumlahData = $cek ? (int)$cek->fetch_assoc()['total'] : 0;

if ($jumlahData === 0) {

    $noUrut = ['C' => 0, 'D' => 0];

    $stmtSeed = $conn->prepare("
        INSERT INTO bahan_baku
        (kategori, no_urut, nama, volume, satuan, harga_satuan, stok, stok_minimum)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($seed as $row) {
        $kat = $row[0];
        $noUrut[$kat]++;
        $no  = $noUrut[$kat];
        $stokAwal = (int)$row[2];
        $stokMin  = max(1, (int)ceil($row[2] * 0.2));

        $stmtSeed->bind_param(
            "sisisiii",
            $kat,
            $no,
            $row[1],
            $row[2],
            $row[3],
            $row[4],
            $stokAwal,
            $stokMin
        );
        $stmtSeed->execute();
    }

    $stmtSeed->close();
}

/* =========================================================
   PROSES MUTASI STOK / TAMBAH STOK
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mutasi') {

    $bahanId    = (int)($_POST['bahan_id'] ?? 0);
    $tipe       = trim($_POST['tipe'] ?? '');
    $jumlah     = (int)($_POST['jumlah'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');

    $allowedTypes = ['Masuk', 'Keluar', 'Penyesuaian'];

    if ($bahanId <= 0) {
        header("Location: bahan_baku.php?error=" . urlencode("Bahan baku wajib dipilih."));
        exit;
    }

    if (!in_array($tipe, $allowedTypes, true)) {
        header("Location: bahan_baku.php?error=" . urlencode("Tipe mutasi tidak valid."));
        exit;
    }

    if ($jumlah < 0) {
        header("Location: bahan_baku.php?error=" . urlencode("Jumlah stok tidak valid."));
        exit;
    }

    try {

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT id, nama, stok
            FROM bahan_baku
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->bind_param("i", $bahanId);
        $stmt->execute();
        $res = $stmt->get_result();

        if (!$res || $res->num_rows === 0) {
            throw new Exception("Bahan baku tidak ditemukan.");
        }

        $bahan = $res->fetch_assoc();
        $stmt->close();

        $stokSebelum = (int)$bahan['stok'];

        if ($tipe === 'Masuk') {
            $stokSesudah  = $stokSebelum + $jumlah;
            $jumlahMutasi = $jumlah;
        } elseif ($tipe === 'Keluar') {
            if ($jumlah > $stokSebelum) {
                throw new Exception("Stok tidak mencukupi. Stok tersedia: " . $stokSebelum);
            }
            $stokSesudah  = $stokSebelum - $jumlah;
            $jumlahMutasi = $jumlah;
        } else {
            $stokSesudah  = $jumlah;
            $jumlahMutasi = abs($stokSesudah - $stokSebelum);
        }

        $stmt = $conn->prepare("UPDATE bahan_baku SET stok = ? WHERE id = ?");
        $stmt->bind_param("ii", $stokSesudah, $bahanId);
        $stmt->execute();
        $stmt->close();

        if ($keterangan === '') {
            if ($tipe === 'Masuk') {
                $keterangan = 'Penambahan stok';
            } elseif ($tipe === 'Keluar') {
                $keterangan = 'Pengeluaran stok';
            } else {
                $keterangan = 'Penyesuaian stok';
            }
        }

        if ($tipe === 'Penyesuaian') {
            $keterangan .= " dari " . $stokSebelum . " menjadi " . $stokSesudah;
        }

        $uid = $userId !== null ? (int)$userId : null;

        $stmt = $conn->prepare("
            INSERT INTO mutasi_bahan_baku
            (bahan_baku_id, user_id, tipe, jumlah, stok_sebelum, stok_sesudah, keterangan)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "iisiiis",
            $bahanId,
            $uid,
            $tipe,
            $jumlahMutasi,
            $stokSebelum,
            $stokSesudah,
            $keterangan
        );
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        header("Location: bahan_baku.php?success=" . urlencode("Mutasi stok berhasil disimpan."));
        exit;
    } catch (Throwable $ex) {

        try {
            $conn->rollback();
        } catch (Throwable $ignore) {
        }

        header("Location: bahan_baku.php?error=" . urlencode($ex->getMessage()));
        exit;
    }
}

/* =========================================================
   PESAN SUKSES / ERROR
========================================================= */

$successMessage = $_GET['success'] ?? '';
$errorMessage   = $_GET['error'] ?? '';

/* =========================================================
   AMBIL DATA
========================================================= */

$bahanList = ['C' => [], 'D' => []];
$allBahan  = [];

$res = $conn->query("
    SELECT *
    FROM bahan_baku
    ORDER BY kategori ASC, no_urut ASC
");

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $bahanList[$row['kategori']][] = $row;
        $allBahan[] = $row;
    }
}

$totalJenis  = count($allBahan);
$totalNilai  = 0;
$stokMenipis = 0;
$stokHabis   = 0;

foreach ($allBahan as $b) {
    $totalNilai += (int)$b['volume'] * (int)$b['harga_satuan'];

    if ((int)$b['stok'] <= 0) {
        $stokHabis++;
    } elseif ((int)$b['stok'] <= (int)$b['stok_minimum']) {
        $stokMenipis++;
    }
}

$riwayat = [];

$res = $conn->query("
    SELECT m.*, b.nama, b.satuan
    FROM mutasi_bahan_baku m
    JOIN bahan_baku b ON b.id = m.bahan_baku_id
    ORDER BY m.id DESC
    LIMIT 10
");

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $riwayat[] = $row;
    }
}

$sections = [
    'C' => [
        'judul' => 'RAB Bahan Baku Awal',
        'sub'   => 'Bahan Baku Awal',
        'total' => 'TOTAL BAHAN BAKU AWAL',
    ],
    'D' => [
        'judul' => 'RAB Kemasan dan Kebutuhan Penyajian',
        'sub'   => 'Kemasan dan Penyajian',
        'total' => 'TOTAL KEMASAN DAN PENYAJIAN',
    ],
];

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Bahan Baku - Toku Coffee ERP
    </title>


    <!-- GOOGLE FONT -->

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com">

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@100;300;400;500;600&display=swap"
        rel="stylesheet">


    <!-- FONT AWESOME -->

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">


    <style>
        /* =====================================================
           ROOT
        ===================================================== */

        :root {

            --main-color: #443;

            --border-radius:
                95% 4% 97% 5% / 4% 94% 3% 95%;

            --border-radius-hover:
                4% 95% 6% 95% / 95% 4% 92% 5%;

            --border:
                .2rem solid var(--main-color);

            --border-hover:
                .2rem dashed var(--main-color);

            --bg:
                #faf9f5;

            --white:
                #fff;

            --green:
                #527853;

            --orange:
                #c68b3c;

            --red:
                #a94442;

            --blue:
                #557a95;

            --gray:
                #888;

        }


        /* =====================================================
           RESET
        ===================================================== */

        * {

            font-family:
                'Poppins',
                sans-serif;

            margin: 0;

            padding: 0;

            box-sizing: border-box;

            outline: none;

            border: none;

            text-decoration: none;

            transition:
                all .2s linear;

        }


        html {

            font-size: 62.5%;

            overflow-x: hidden;

            scroll-behavior: smooth;

        }


        body {

            background:
                var(--bg);

            color:
                var(--main-color);

        }


        button,
        input,
        select,
        textarea {

            font: inherit;

        }


        /* =====================================================
           SIDEBAR
        ===================================================== */

        .sidebar {

            position: fixed;

            top: 0;

            left: 0;

            width: 26rem;

            height: 100vh;

            background:
                #fff;

            border-right:
                .1rem solid #eee;

            padding:
                2.5rem 1.5rem;

            z-index: 1000;

            overflow-y: auto;

            transition:
                left .35s ease,
                transform .35s ease;

        }


        .logo {

            display: block;

            text-align: center;

            color:
                var(--main-color);

            font-size: 2.6rem;

            font-weight: 600;

            margin-bottom: 3rem;

        }


        .logo:hover {

            transform:
                scale(1.03);

        }


        .logo i {

            margin-right:
                .5rem;

        }


        .menu-title {

            font-size:
                1.1rem;

            color:
                #aaa;

            padding:
                0 1.5rem;

            margin-bottom:
                1rem;

            text-transform:
                uppercase;

        }


        .sidebar a {

            display:
                flex;

            align-items:
                center;

            gap:
                1.3rem;

            padding:
                1.3rem 1.5rem;

            margin-bottom:
                .7rem;

            color:
                var(--main-color);

            font-size:
                1.5rem;

            border-radius:
                var(--border-radius);

            position:
                relative;

        }


        .sidebar a i {

            width:
                2rem;

            font-size:
                1.7rem;

            text-align:
                center;

        }


        .sidebar a:hover i {

            transform:
                translateX(.3rem) scale(1.08);

        }


        .sidebar a:hover,
        .sidebar a.active {

            background:
                #f3f0e8;

            border:
                var(--border);

            transform:
                translateX(.3rem);

        }


        /* =====================================================
           MAIN
        ===================================================== */

        .main {

            margin-left:
                26rem;

            min-height:
                100vh;

        }


        /* =====================================================
           TOPBAR
        ===================================================== */

        .topbar {

            height:
                8rem;

            background:
                #fff;

            display:
                flex;

            align-items:
                center;

            justify-content:
                space-between;

            padding:
                0 4rem;

            box-shadow:
                0 .3rem 1rem rgba(0, 0, 0, .05);

            position:
                sticky;

            top:
                0;

            z-index:
                900;

        }


        .topbar-left {

            display:
                flex;

            align-items:
                center;

            gap:
                1.5rem;

        }


        .page-title h2 {

            font-size:
                2.4rem;

            animation:
                fadeDown .5s ease;

        }


        .page-title p {

            font-size:
                1.3rem;

            color:
                #999;

        }


        #menu-btn {

            display:
                none;

            font-size:
                2.5rem;

            cursor:
                pointer;

        }


        #menu-btn:hover {

            transform:
                rotate(5deg) scale(1.1);

        }


        .topbar-right {

            display:
                flex;

            align-items:
                center;

            gap:
                2rem;

        }


        /* =====================================================
           NOTIFICATION
        ===================================================== */

        .notification {

            position:
                relative;

            font-size:
                2rem;

            cursor:
                pointer;

        }


        .notification:hover i {

            transform:
                rotate(-12deg) scale(1.08);

        }


        .notification span {

            position:
                absolute;

            top:
                -1rem;

            right:
                -1rem;

            min-width:
                1.8rem;

            height:
                1.8rem;

            padding:
                0 .4rem;

            display:
                flex;

            align-items:
                center;

            justify-content:
                center;

            border-radius:
                50%;

            background:
                var(--red);

            color:
                #fff;

            font-size:
                1rem;

            animation:
                pulse 2s infinite;

        }


        /* =====================================================
           PROFILE
        ===================================================== */

        .profile {

            display:
                flex;

            align-items:
                center;

            gap:
                1rem;

        }


        .profile img {

            width:
                4rem;

            height:
                4rem;

            border-radius:
                50%;

            border:
                .2rem solid var(--main-color);

        }


        .profile:hover img {

            transform:
                scale(1.08) rotate(3deg);

        }


        .profile h4 {

            font-size:
                1.4rem;

        }


        .profile p {

            font-size:
                1.1rem;

            color:
                #999;

        }


        /* =====================================================
           CONTENT
        ===================================================== */

        .content {

            padding:
                3rem 4rem;

            animation:
                fadeUp .5s ease;

        }


        /* =====================================================
           PAGE ACTION
        ===================================================== */

        .page-actions {

            display:
                flex;

            justify-content:
                space-between;

            align-items:
                center;

            gap:
                1rem;

            margin-bottom:
                2rem;

        }


        .page-description {

            font-size:
                1.3rem;

            color:
                #888;

        }


        .action-group {

            display:
                flex;

            gap:
                1rem;

        }


        .btn {

            display:
                inline-flex;

            align-items:
                center;

            justify-content:
                center;

            gap:
                .7rem;

            padding:
                1rem 1.7rem;

            border:
                var(--border);

            border-radius:
                var(--border-radius);

            color:
                var(--main-color);

            background:
                none;

            cursor:
                pointer;

            font-size:
                1.3rem;

        }


        .btn:hover {

            border:
                var(--border-hover);

            border-radius:
                var(--border-radius-hover);

            background:
                #f7f4ec;

            transform:
                translateY(-.2rem);

        }


        .btn-primary {

            background:
                var(--main-color);

            color:
                #fff;

        }


        .btn-primary:hover {

            background:
                #5b5b43;

            color:
                #fff;

        }


        /* =====================================================
           ALERT
        ===================================================== */

        .alert {

            display:
                flex;

            align-items:
                center;

            gap:
                1rem;

            padding:
                1.4rem 1.7rem;

            margin-bottom:
                2rem;

            background:
                #fff;

            border:
                .15rem solid;

            border-radius:
                var(--border-radius);

            font-size:
                1.2rem;

            animation:
                fadeUp .5s ease;

        }


        .alert.success {

            color:
                var(--green);

            border-color:
                var(--green);

            background:
                #f4faf4;

        }


        .alert.error {

            color:
                var(--red);

            border-color:
                var(--red);

            background:
                #fff4f3;

        }


        .alert i {

            font-size:
                1.7rem;

        }


        /* =====================================================
           STATISTICS
        ===================================================== */

        .stats {

            display:
                grid;

            grid-template-columns:
                repeat(4, 1fr);

            gap:
                1.8rem;

            margin-bottom:
                3rem;

        }


        .stat {

            background:
                #fff;

            padding:
                2rem;

            border:
                var(--border);

            border-radius:
                var(--border-radius);

            display:
                flex;

            align-items:
                center;

            gap:
                1.5rem;

            animation:
                cardAppear .6s ease both;

        }


        .stat:nth-child(1) {

            animation-delay:
                .05s;

        }


        .stat:nth-child(2) {

            animation-delay:
                .10s;

        }


        .stat:nth-child(3) {

            animation-delay:
                .15s;

        }


        .stat:nth-child(4) {

            animation-delay:
                .20s;

        }


        .stat:hover {

            border:
                var(--border-hover);

            border-radius:
                var(--border-radius-hover);

            transform:
                translateY(-.5rem);

            box-shadow:
                0 1rem 2rem rgba(68, 68, 51, .08);

        }


        .stat-icon {

            width:
                5rem;

            height:
                5rem;

            flex:
                0 0 5rem;

            display:
                flex;

            align-items:
                center;

            justify-content:
                center;

            border:
                .15rem solid var(--main-color);

            border-radius:
                45% 55% 60% 40%;

            font-size:
                2rem;

        }


        .stat:hover .stat-icon {

            transform:
                rotate(-5deg) scale(1.08);

        }


        .stat h3 {

            font-size:
                2.1rem;

            line-height:
                1.3;

        }


        .stat p {

            font-size:
                1.2rem;

            color:
                #888;

        }


        .stat small {

            display:
                block;

            color:
                var(--green);

            font-size:
                1rem;

            margin-top:
                .4rem;

        }


        .stat.warning small {

            color:
                var(--orange);

        }


        .stat.danger small {

            color:
                var(--red);

        }


        /* =====================================================
           PANEL
        ===================================================== */

        .panel {

            background:
                #fff;

            border:
                var(--border);

            border-radius:
                var(--border-radius);

            padding:
                2.5rem;

            transition:
                border-radius .25s ease,
                border .25s ease,
                transform .25s ease,
                box-shadow .25s ease;

        }


        .panel:hover {

            border:
                var(--border-hover);

            border-radius:
                var(--border-radius-hover);

        }


        .panel-header {

            display:
                flex;

            align-items:
                center;

            justify-content:
                space-between;

            gap:
                1rem;

            margin-bottom:
                2rem;

        }


        .panel-header h2 {

            font-size:
                1.9rem;

        }


        .panel-header p {

            font-size:
                1.1rem;

            color:
                #999;

            margin-top:
                .3rem;

        }


        /* =====================================================
           TOOLBAR
        ===================================================== */

        .toolbar {

            display:
                grid;

            grid-template-columns:
                1.5fr 1fr 1fr auto;

            gap:
                1rem;

            margin-bottom:
                2rem;

        }


        .input-group {

            position:
                relative;

        }


        .input-group i {

            position:
                absolute;

            left:
                1.3rem;

            top:
                50%;

            transform:
                translateY(-50%);

            color:
                #999;

            font-size:
                1.3rem;

        }


        .input-control {

            width:
                100%;

            padding:
                1.2rem 1.3rem;

            border:
                .1rem solid #ddd;

            border-radius:
                1rem;

            color:
                var(--main-color);

            background:
                #fff;

            font-size:
                1.2rem;

        }


        .input-group .input-control {

            padding-left:
                3.8rem;

        }


        .input-control:focus {

            border-color:
                var(--main-color);

            box-shadow:
                0 0 0 .3rem rgba(68, 68, 51, .06);

        }


        .toolbar .btn {

            white-space:
                nowrap;

        }


        /* =====================================================
           TABLE
        ===================================================== */

        .table-wrapper {

            width:
                100%;

            overflow-x:
                auto;

        }


        table {

            width:
                100%;

            min-width:
                100rem;

            border-collapse:
                collapse;

        }


        thead tr {

            border-bottom:
                .2rem solid var(--main-color);

        }


        th {

            text-align:
                left;

            padding:
                1.5rem 1rem;

            font-size:
                1.2rem;

            color:
                var(--main-color);

            white-space:
                nowrap;

        }


        td {

            padding:
                1.5rem 1rem;

            border-bottom:
                .1rem solid #eee;

            font-size:
                1.2rem;

            vertical-align:
                middle;

        }


        tbody tr {

            transition:
                transform .2s ease,
                background .2s ease;

            animation:
                rowAppear .4s ease both;

        }


        tbody tr:hover {

            background:
                #faf8f1;

            transform:
                translateX(.3rem);

        }


        .product-cell {

            display:
                flex;

            align-items:
                center;

            gap:
                1rem;

            min-width:
                22rem;

        }


        .product-icon {

            width:
                4.5rem;

            height:
                4.5rem;

            flex:
                0 0 4.5rem;

            display:
                flex;

            align-items:
                center;

            justify-content:
                center;

            background:
                #f4f1e8;

            border:
                .1rem solid #ddd;

            border-radius:
                var(--border-radius);

            font-size:
                1.7rem;

            overflow:
                hidden;

        }


        .product-icon img {

            width:
                100%;

            height:
                100%;

            object-fit:
                cover;

            border-radius:
                inherit;

        }


        .product-cell:hover .product-icon {

            border:
                .15rem solid var(--main-color);

            transform:
                rotate(-4deg) scale(1.05);

        }


        .product-info {

            min-width:
                0;

        }


        .product-info strong {

            display:
                block;

            font-size:
                1.3rem;

            white-space:
                nowrap;

            overflow:
                hidden;

            text-overflow:
                ellipsis;

            max-width:
                25rem;

        }


        .product-info span {

            display:
                block;

            font-size:
                1rem;

            color:
                #999;

            margin-top:
                .2rem;

        }


        .sku {

            font-size:
                1.1rem;

            font-weight:
                600;

            color:
                var(--main-color);

        }


        .warehouse {

            display:
                inline-flex;

            align-items:
                center;

            gap:
                .5rem;

            padding:
                .5rem .8rem;

            background:
                #f5f3ed;

            border:
                .1rem solid #ddd;

            border-radius:
                1rem;

            font-size:
                1rem;

        }


        /* =====================================================
           STOCK
        ===================================================== */

        .stock-info {

            min-width:
                12rem;

        }


        .stock-number {

            display:
                flex;

            align-items:
                baseline;

            gap:
                .4rem;

            margin-bottom:
                .7rem;

        }


        .stock-number strong {

            font-size:
                1.5rem;

        }


        .stock-number span {

            font-size:
                1rem;

            color:
                #999;

        }


        .stock-bar {

            width:
                100%;

            height:
                .5rem;

            background:
                #eee;

            border-radius:
                1rem;

            overflow:
                hidden;

        }


        .stock-progress {

            height:
                100%;

            border-radius:
                1rem;

            background:
                var(--green);

        }


        .stock-progress.low {

            background:
                var(--orange);

        }


        .stock-progress.empty {

            background:
                var(--red);

        }


        .minimum {

            display:
                block;

            font-size:
                .9rem;

            color:
                #999;

            margin-top:
                .4rem;

        }


        /* =====================================================
           STATUS
        ===================================================== */

        .status {

            display:
                inline-flex;

            align-items:
                center;

            gap:
                .5rem;

            padding:
                .5rem 1rem;

            border:
                .1rem solid currentColor;

            border-radius:
                var(--border-radius);

            font-size:
                1rem;

            white-space:
                nowrap;

        }


        .status.aman {

            color:
                var(--green);

            background:
                #f0f7f0;

        }


        .status.menipis {

            color:
                var(--orange);

            background:
                #fff7e9;

        }


        .status.habis {

            color:
                var(--red);

            background:
                #fff0ef;

        }


        /* =====================================================
           VALUE
        ===================================================== */

        .stock-value strong {

            font-size:
                1.3rem;

        }


        .stock-value span {

            display:
                block;

            font-size:
                1rem;

            color:
                #999;

            margin-top:
                .2rem;

        }


        /* =====================================================
           LOGOUT
        ===================================================== */

        .sidebar .logout-menu {

            color:
                var(--red);

        }


        .sidebar .logout-menu i {

            color:
                var(--red);

        }


        .sidebar .logout-menu:hover {

            background:
                #fff0ef;

            border:
                var(--border);

            transform:
                translateX(.3rem);

        }


        .sidebar .logout-menu:hover i {

            transform:
                translateX(.3rem) scale(1.08);

        }


        /* =====================================================
           ACTION
        ===================================================== */

        .action-btn {

            width:
                3.5rem;

            height:
                3.5rem;

            display:
                inline-flex;

            align-items:
                center;

            justify-content:
                center;

            border:
                .1rem solid #ddd;

            border-radius:
                40% 60% 55% 45%;

            background:
                #fff;

            color:
                var(--main-color);

            cursor:
                pointer;

            margin-right:
                .3rem;

        }


        .action-btn:hover {

            border:
                var(--border);

            transform:
                translateY(-.2rem) rotate(-3deg);

            background:
                #f7f4ec;

        }


        /* =====================================================
           PAGINATION
        ===================================================== */

        .table-footer {

            display:
                flex;

            align-items:
                center;

            justify-content:
                space-between;

            gap:
                1rem;

            margin-top:
                2rem;

        }


        .result-info {

            font-size:
                1.1rem;

            color:
                #888;

        }


        .pagination {

            display:
                flex;

            gap:
                .5rem;

        }


        .page-btn {

            min-width:
                3.5rem;

            height:
                3.5rem;

            padding:
                0 .8rem;

            display:
                inline-flex;

            align-items:
                center;

            justify-content:
                center;

            border:
                .1rem solid #ddd;

            background:
                #fff;

            color:
                var(--main-color);

            border-radius:
                35% 65% 55% 45%;

            cursor:
                pointer;

            font-size:
                1.1rem;

        }


        .page-btn:hover,
        .page-btn.active {

            background:
                var(--main-color);

            color:
                #fff;

            border-color:
                var(--main-color);

        }


        .page-btn:disabled {

            opacity:
                .4;

            cursor:
                not-allowed;

        }


        /* =====================================================
           EMPTY
        ===================================================== */

        .empty {

            text-align:
                center;

            padding:
                4rem 1rem;

            color:
                #999;

            font-size:
                1.2rem;

        }


        .empty i {

            display:
                block;

            font-size:
                3.5rem;

            margin-bottom:
                1rem;

        }


        /* =====================================================
           MODAL
        ===================================================== */

        .modal {

            position:
                fixed;

            inset:
                0;

            background:
                rgba(68, 68, 51, .45);

            backdrop-filter:
                blur(.4rem);

            display:
                flex;

            align-items:
                center;

            justify-content:
                center;

            padding:
                2rem;

            z-index:
                2000;

            opacity:
                0;

            visibility:
                hidden;

            transition:
                opacity .25s ease,
                visibility .25s ease;

        }


        .modal.active {

            opacity:
                1;

            visibility:
                visible;

        }


        .modal-box {

            width:
                min(55rem, 100%);

            max-height:
                90vh;

            overflow-y:
                auto;

            background:
                #fff;

            border:
                var(--border);

            border-radius:
                var(--border-radius);

            padding:
                2.5rem;

            transform:
                translateY(2rem) scale(.96);

            transition:
                transform .3s ease;

        }


        .modal.active .modal-box {

            transform:
                translateY(0) scale(1);

        }


        .modal-header {

            display:
                flex;

            align-items:
                center;

            justify-content:
                space-between;

            margin-bottom:
                2rem;

        }


        .modal-header h2 {

            font-size:
                2rem;

        }


        .close-modal {

            width:
                3.5rem;

            height:
                3.5rem;

            border:
                .1rem solid #ddd;

            border-radius:
                50%;

            background:
                #fff;

            color:
                var(--main-color);

            cursor:
                pointer;

        }


        .close-modal:hover {

            transform:
                rotate(90deg);

            background:
                #f5f2e9;

        }


        .form-grid {

            display:
                grid;

            grid-template-columns:
                1fr 1fr;

            gap:
                1.5rem;

        }


        .form-group {

            display:
                flex;

            flex-direction:
                column;

            gap:
                .7rem;

        }


        .form-group.full {

            grid-column:
                1 / -1;

        }


        .form-group label {

            font-size:
                1.2rem;

            font-weight:
                500;

        }


        .form-group label span {

            color:
                var(--red);

        }


        .form-control {

            width:
                100%;

            padding:
                1.2rem 1.3rem;

            border:
                .1rem solid #ddd;

            border-radius:
                1rem;

            background:
                #fff;

            color:
                var(--main-color);

            font-size:
                1.2rem;

        }


        .form-control:focus {

            border-color:
                var(--main-color);

            box-shadow:
                0 0 0 .3rem rgba(68, 68, 51, .06);

        }


        textarea.form-control {

            min-height:
                9rem;

            resize:
                vertical;

        }


        .form-note {

            padding:
                1rem 1.2rem;

            background:
                #f8f6ef;

            border:
                .1rem dashed #cfc8b6;

            border-radius:
                1rem;

            font-size:
                1rem;

            color:
                #777;

            margin-top:
                1.5rem;

        }


        .modal-footer {

            display:
                flex;

            justify-content:
                flex-end;

            gap:
                1rem;

            margin-top:
                2rem;

        }


        /* =====================================================
           ANIMATION
        ===================================================== */

        @keyframes fadeUp {

            from {

                opacity:
                    0;

                transform:
                    translateY(1.5rem);

            }

            to {

                opacity:
                    1;

                transform:
                    translateY(0);

            }

        }


        @keyframes fadeDown {

            from {

                opacity:
                    0;

                transform:
                    translateY(-1rem);

            }

            to {

                opacity:
                    1;

                transform:
                    translateY(0);

            }

        }


        @keyframes cardAppear {

            from {

                opacity:
                    0;

                transform:
                    translateY(1.5rem);

            }

            to {

                opacity:
                    1;

                transform:
                    translateY(0);

            }

        }


        @keyframes rowAppear {

            from {

                opacity:
                    0;

                transform:
                    translateY(.7rem);

            }

            to {

                opacity:
                    1;

                transform:
                    translateY(0);

            }

        }


        @keyframes pulse {

            0% {

                transform:
                    scale(1);

            }

            50% {

                transform:
                    scale(1.15);

            }

            100% {

                transform:
                    scale(1);

            }

        }


        /* =====================================================
           RESPONSIVE 1200
        ===================================================== */

        @media (max-width: 1200px) {

            .stats {

                grid-template-columns:
                    repeat(2, 1fr);

            }


            .toolbar {

                grid-template-columns:
                    1fr 1fr;

            }

        }


        /* =====================================================
           RESPONSIVE 900
        ===================================================== */

        @media (max-width: 900px) {

            .sidebar {

                left:
                    -27rem;

                box-shadow:
                    .5rem 0 2rem rgba(0, 0, 0, .08);

            }


            .sidebar.active {

                left:
                    0;

            }


            .main {

                margin-left:
                    0;

            }


            #menu-btn {

                display:
                    block;

            }


            .content {

                padding:
                    2rem;

            }


            .topbar {

                padding:
                    0 2rem;

            }


            .profile-info {

                display:
                    none;

            }


            .page-actions {

                align-items:
                    flex-start;

                flex-direction:
                    column;

            }


            .action-group {

                width:
                    100%;

            }


            .action-group .btn {

                flex:
                    1;

            }

        }


        /* =====================================================
           RESPONSIVE 600
        ===================================================== */

        @media (max-width: 600px) {

            html {

                font-size:
                    50%;

            }


            .stats {

                grid-template-columns:
                    1fr;

            }


            .toolbar {

                grid-template-columns:
                    1fr;

            }


            .panel {

                padding:
                    1.5rem;

            }


            .content {

                padding:
                    1.5rem;

            }


            .table-footer {

                align-items:
                    flex-start;

                flex-direction:
                    column;

            }


            .pagination {

                width:
                    100%;

                justify-content:
                    center;

            }


            .form-grid {

                grid-template-columns:
                    1fr;

            }


            .form-group.full {

                grid-column:
                    auto;

            }


            .modal {

                padding:
                    1rem;

            }


            .modal-box {

                padding:
                    1.7rem;

            }


            .modal-footer {

                flex-direction:
                    column;

            }


            .modal-footer .btn {

                width:
                    100%;

            }


            .page-title h2 {

                font-size:
                    2rem;

            }


            .page-title p {

                display:
                    none;

            }

        }


        /* =====================================================
           REDUCED MOTION
        ===================================================== */

        @media (prefers-reduced-motion: reduce) {

            *,
            *::before,
            *::after {

                animation-duration:
                    .01ms !important;

                animation-iteration-count:
                    1 !important;

                transition-duration:
                    .01ms !important;

                scroll-behavior:
                    auto !important;

            }

        }


        /* =====================================================
           PRINT
        ===================================================== */

        @media print {

            .sidebar,
            .topbar,
            .page-actions,
            .toolbar,
            .action-column,
            .pagination,
            .table-footer {

                display:
                    none !important;

            }


            .main {

                margin-left:
                    0;

            }


            .content {

                padding:
                    0;

            }


            .panel {

                border:
                    .1rem solid #333;

                border-radius:
                    0;

            }

        }

        /* =====================================================
           BAHAN BAKU (tambahan khusus halaman Bahan Baku)
        ===================================================== */
        .bb-heading {
            font-size: 2rem;
            color: var(--main-color);
            margin: 3rem 0 .4rem;
        }

        .bb-sub {
            font-size: 1.3rem;
            font-weight: 600;
            color: var(--main-color);
            margin-bottom: 1rem;
        }

        .bb-table {
            min-width: 90rem;
        }

        .bb-table thead {
            background: var(--main-color);
        }

        .bb-table thead tr {
            border-bottom: none;
        }

        .bb-table thead th {
            color: #fff;
            text-align: center;
        }

        .bb-table td.num,
        .bb-table th.num {
            text-align: right;
            white-space: nowrap;
        }

        .bb-table td.center {
            text-align: center;
        }

        .bb-table tfoot td {
            background: var(--main-color);
            color: #fff;
            font-weight: 600;
            font-size: 1.2rem;
            padding: 1.2rem 1rem;
            text-align: right;
        }

        .bb-stok {
            display: inline-block;
            padding: .3rem 1rem;
            border-radius: 2rem;
            font-size: 1.1rem;
            font-weight: 600;
            background: #eaf7ef;
            color: #1e8e4f;
            white-space: nowrap;
        }

        .bb-stok.low {
            background: #fff7e9;
            color: #d98a00;
        }

        .bb-stok.out {
            background: #fff0ef;
            color: #d93025;
        }

        .bb-hist td.tipe-masuk {
            color: #1e8e4f;
            font-weight: 600;
        }

        .bb-hist td.tipe-keluar {
            color: #d93025;
            font-weight: 600;
        }

        .bb-hist td.tipe-penyesuaian {
            color: #d98a00;
            font-weight: 600;
        }

        @media print {
            .bb-hist-panel {
                display: none !important;
            }
        }
    </style>

<body>


    <!-- =========================================================
         SIDEBAR
    ========================================================= -->

    <aside
        class="sidebar"
        id="sidebar">


        <!-- LOGO -->

        <a
            href="dashboar.php"
            class="logo">

            <i class="fas fa-mug-hot"></i>

            TOKU COFFEE

        </a>


        <!-- MENU UTAMA -->

        <div class="menu-title">

            Menu Utama

        </div>


        <a href="dashboar.php">

            <i class="fas fa-chart-pie"></i>

            Dashboard

        </a>


        <a href="orders.php">

            <i class="fas fa-shopping-bag"></i>

            Pesanan

        </a>


        <a href="produk/products.php">

            <i class="fas fa-box"></i>

            Produk

        </a>
        <a
            href="bahan_baku.php"
            class="active">

            <i class="fas fa-boxes-packing"></i>

            Bahan Baku

        </a>

        <a href="customers.php">

            <i class="fas fa-users"></i>

            Pelanggan

        </a>
        <a href="sales.php">
            <i class="fas fa-truck-fast"></i>
            Pengiriman
        </a>
        <a href="returns.php">
            <i class="fas fa-rotate-left"></i>
            Retur &amp; Penukaran
        </a>

        <!-- MANAJEMEN -->

        <div
            class="menu-title"
            style="margin-top:2rem;">

            Manajemen

        </div>


        <a
            href="inventory.php">

            <i class="fas fa-warehouse"></i>

            Inventory

        </a>


        <a href="suppliers.php">

            <i class="fas fa-truck"></i>

            Supplier

        </a>


        <a href="finance.php">

            <i class="fas fa-wallet"></i>

            Keuangan

        </a>





        <a href="reports.php">

            <i class="fas fa-file-lines"></i>

            Laporan

        </a>
        <a href="laporan_keuangan.php">
            <i class="fas fa-scale-balanced"></i>
            Laporan Keuangan
        </a>
        <a href="crm.php">
            <i class="fas fa-address-book"></i>
            CRM
        </a>
        <a href="analitik.php">
            <i class="fas fa-chart-line"></i>
            Analitik
        </a>
        <a href="blog_admin.php">
            <i class="fas fa-newspaper"></i>
            Blog
        </a>


        <!-- SISTEM -->

        <div
            class="menu-title"
            style="margin-top:2rem;">

            Sistem

        </div>


        <a href="settings.php">

            <i class="fas fa-gear"></i>

            Pengaturan

        </a>


        <!-- AKUN -->

        <div
            class="menu-title"
            style="margin-top:2rem;">

            Akun

        </div>


        <a
            href="../REKAYASA_E_BISNIS/login/logout.php"
            class="logout-menu"
            onclick="return confirm('Apakah Anda yakin ingin keluar dari sistem?');">

            <i class="fas fa-right-from-bracket"></i>

            Logout

        </a>


    </aside>


    <main class="main">

        <header class="topbar">

            <div class="topbar-left">

                <i
                    class="fas fa-bars"
                    id="menu-btn">
                </i>

                <div class="page-title">

                    <h2>
                        Bahan Baku
                    </h2>

                    <p>
                        Kelola bahan baku dan kemasan Toku Coffee ERP
                    </p>

                </div>

            </div>

            <div class="topbar-right">

                <div class="profile">

                    <img
                        src="https://ui-avatars.com/api/?name=<?= e($avatarName) ?>&background=443&color=fff"
                        alt="Profile">

                    <div class="profile-info">

                        <h4>
                            <?= e($namaUser) ?>
                        </h4>

                        <p>
                            <?= e(ucfirst($roleUser)) ?>
                        </p>

                    </div>

                </div>

            </div>

        </header>


        <section class="content">

            <?php if ($successMessage): ?>
                <div class="alert success">
                    <i class="fas fa-circle-check"></i>
                    <span><?= e($successMessage) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage): ?>
                <div class="alert error">
                    <i class="fas fa-circle-exclamation"></i>
                    <span><?= e($errorMessage) ?></span>
                </div>
            <?php endif; ?>


            <!-- PAGE ACTION -->

            <div class="page-actions">

                <div class="page-description">
                    <strong><?= number_format($totalJenis) ?></strong>
                    bahan baku terdaftar
                </div>

                <div class="action-group">

                    <button
                        type="button"
                        class="btn"
                        onclick="openMutationModal()">
                        <i class="fas fa-arrows-rotate"></i>
                        Mutasi Stok
                    </button>

                    <button
                        type="button"
                        class="btn btn-primary"
                        onclick="openAddStockModal()">
                        <i class="fas fa-plus"></i>
                        Tambah Stok
                    </button>

                    <button
                        type="button"
                        class="btn"
                        onclick="window.print()">
                        <i class="fas fa-print"></i>
                        Cetak
                    </button>

                </div>

            </div>


            <!-- STATISTIK -->

            <div class="stats">

                <div class="stat">
                    <div class="stat-icon">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                    <div>
                        <h3><?= number_format($totalJenis) ?></h3>
                        <p>Jenis Bahan Baku</p>
                        <small>
                            <i class="fas fa-box"></i>
                            Bahan baku dan kemasan
                        </small>
                    </div>
                </div>

                <div class="stat">
                    <div class="stat-icon">
                        <i class="fas fa-sack-dollar"></i>
                    </div>
                    <div>
                        <h3><?= rupiah($totalNilai) ?></h3>
                        <p>Total Anggaran</p>
                        <small>
                            <i class="fas fa-database"></i>
                            Sesuai RAB
                        </small>
                    </div>
                </div>

                <div class="stat">
                    <div class="stat-icon">
                        <i class="fas fa-triangle-exclamation"></i>
                    </div>
                    <div>
                        <h3><?= number_format($stokMenipis) ?></h3>
                        <p>Stok Menipis</p>
                        <small>
                            <i class="fas fa-arrow-down"></i>
                            Perlu restock
                        </small>
                    </div>
                </div>

                <div class="stat">
                    <div class="stat-icon">
                        <i class="fas fa-circle-xmark"></i>
                    </div>
                    <div>
                        <h3><?= number_format($stokHabis) ?></h3>
                        <p>Bahan Habis</p>
                        <small>
                            <i class="fas fa-ban"></i>
                            Segera pengadaan
                        </small>
                    </div>
                </div>

            </div>


            <!-- TABEL C DAN D -->

            <?php foreach ($sections as $kode => $sec): ?>

                <?php
                $subtotal = 0;
                foreach ($bahanList[$kode] as $b) {
                    $subtotal += (int)$b['volume'] * (int)$b['harga_satuan'];
                }
                ?>

                <section class="panel">

                    <h3 class="bb-heading"><?= e($sec['judul']) ?></h3>
                    <div class="bb-sub"><?= e($sec['sub']) ?></div>

                    <div class="table-wrapper">
                        <table class="bb-table">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Uraian Kebutuhan</th>
                                    <th>Volume</th>
                                    <th>Satuan</th>
                                    <th>Harga Satuan</th>
                                    <th>Jumlah</th>
                                    <th>Stok Saat Ini</th>
                                    <th class="action-column">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bahanList[$kode] as $b): ?>
                                    <?php
                                    $stok = (int)$b['stok'];
                                    $kelas = '';
                                    if ($stok <= 0) {
                                        $kelas = 'out';
                                    } elseif ($stok <= (int)$b['stok_minimum']) {
                                        $kelas = 'low';
                                    }
                                    ?>
                                    <tr>
                                        <td class="center"><?= (int)$b['no_urut'] ?></td>
                                        <td><?= e($b['nama']) ?></td>
                                        <td class="center"><?= number_format((int)$b['volume'], 0, ',', '.') ?></td>
                                        <td class="center"><?= e($b['satuan']) ?></td>
                                        <td class="num"><?= rupiah($b['harga_satuan']) ?></td>
                                        <td class="num"><?= rupiah((int)$b['volume'] * (int)$b['harga_satuan']) ?></td>
                                        <td class="center">
                                            <span class="bb-stok <?= $kelas ?>">
                                                <?= number_format($stok, 0, ',', '.') ?> <?= e($b['satuan']) ?>
                                            </span>
                                        </td>
                                        <td class="action-column center">
                                            <button
                                                type="button"
                                                class="action-btn"
                                                title="Mutasi Stok"
                                                onclick="openRowMutation(<?= (int)$b['id'] ?>)">
                                                <i class="fas fa-arrows-rotate"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="5"><?= e($sec['total']) ?></td>
                                    <td><?= rupiah($subtotal) ?></td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                </section>

            <?php endforeach; ?>


            <!-- RIWAYAT MUTASI -->

            <section class="panel bb-hist-panel">

                <div class="panel-header">
                    <div>
                        <h2>Riwayat Mutasi Stok</h2>
                        <p>10 mutasi terakhir bahan baku</p>
                    </div>
                </div>

                <div class="table-wrapper">
                    <table class="bb-table bb-hist" style="min-width:80rem">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Bahan Baku</th>
                                <th>Tipe</th>
                                <th>Jumlah</th>
                                <th>Stok</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($riwayat)): ?>
                                <tr>
                                    <td colspan="6" class="center">Belum ada mutasi stok.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($riwayat as $r): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
                                        <td><?= e($r['nama']) ?></td>
                                        <td class="center tipe-<?= e(strtolower($r['tipe'])) ?>"><?= e($r['tipe']) ?></td>
                                        <td class="center"><?= number_format((int)$r['jumlah'], 0, ',', '.') ?> <?= e($r['satuan']) ?></td>
                                        <td class="center"><?= (int)$r['stok_sebelum'] ?> &rarr; <?= (int)$r['stok_sesudah'] ?></td>
                                        <td><?= e($r['keterangan']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </section>

        </section>

    </main>


    <!-- MODAL MUTASI STOK -->

    <div
        class="modal"
        id="mutationModal">

        <div class="modal-box">

            <div class="modal-header">

                <h2>
                    <i class="fas fa-arrows-rotate"></i>
                    Mutasi Stok
                </h2>

                <button
                    type="button"
                    class="close-modal"
                    onclick="closeMutationModal()">
                    <i class="fas fa-xmark"></i>
                </button>

            </div>

            <form
                method="POST"
                action="bahan_baku.php"
                id="mutationForm">

                <input
                    type="hidden"
                    name="action"
                    value="mutasi">

                <div class="form-grid">

                    <div class="form-group full">
                        <label>
                            Bahan Baku
                            <span>*</span>
                        </label>
                        <select
                            name="bahan_id"
                            id="bahan_id"
                            class="form-control"
                            required>
                            <option value="">
                                Pilih bahan baku
                            </option>
                            <?php foreach ($sections as $kode => $sec): ?>
                                <optgroup label="<?= e($sec['sub']) ?>">
                                    <?php foreach ($bahanList[$kode] as $b): ?>
                                        <option value="<?= (int)$b['id'] ?>">
                                            <?= e($b['nama']) ?>
                                            (stok <?= (int)$b['stok'] ?> <?= e($b['satuan']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label>
                            Tipe Mutasi
                            <span>*</span>
                        </label>
                        <select
                            name="tipe"
                            id="tipe"
                            class="form-control"
                            required>
                            <option value="Masuk">
                                Stok Masuk
                            </option>
                            <option value="Keluar">
                                Stok Keluar
                            </option>
                            <option value="Penyesuaian">
                                Penyesuaian
                            </option>
                        </select>
                    </div>

                    <div class="form-group full">
                        <label id="jumlahLabel">
                            Jumlah Stok
                            <span>*</span>
                        </label>
                        <input
                            type="number"
                            name="jumlah"
                            id="jumlah"
                            class="form-control"
                            min="0"
                            value="1"
                            required>
                    </div>

                    <div class="form-group full">
                        <label>
                            Keterangan
                        </label>
                        <textarea
                            name="keterangan"
                            class="form-control"
                            placeholder="Contoh: Restock dari supplier..."></textarea>
                    </div>

                </div>

                <div class="form-note">
                    <i class="fas fa-circle-info"></i>
                    Untuk <strong>Penyesuaian</strong>,
                    angka yang dimasukkan dianggap sebagai
                    jumlah stok akhir yang diinginkan.
                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn"
                        onclick="closeMutationModal()">
                        Batal
                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Simpan Mutasi
                    </button>

                </div>

            </form>

        </div>

    </div>


    <script>
        /* =========================================================
   MOBILE SIDEBAR
========================================================= */

        const menuBtn =
            document.getElementById('menu-btn');

        const sidebar =
            document.getElementById('sidebar');


        if (menuBtn && sidebar) {

            menuBtn.addEventListener(
                'click',
                function() {

                    sidebar.classList.toggle(
                        'active'
                    );

                    this.classList.toggle(
                        'fa-bars'
                    );

                    this.classList.toggle(
                        'fa-xmark'
                    );

                }
            );

        }


        /* =========================================================
           CLOSE SIDEBAR MENU
        ========================================================= */

        document
            .querySelectorAll('.sidebar a')
            .forEach(function(link) {

                link.addEventListener(
                    'click',
                    function() {

                        if (
                            window.innerWidth <= 900
                        ) {

                            sidebar.classList.remove(
                                'active'
                            );

                            menuBtn.classList.remove(
                                'fa-xmark'
                            );

                            menuBtn.classList.add(
                                'fa-bars'
                            );

                        }

                    }
                );

            });


        /* =========================================================
           CLOSE SIDEBAR OUTSIDE
        ========================================================= */

        document.addEventListener(
            'click',
            function(event) {

                if (
                    window.innerWidth > 900
                ) {
                    return;
                }


                if (
                    sidebar.classList.contains(
                        'active'
                    ) &&
                    !sidebar.contains(
                        event.target
                    ) &&
                    !menuBtn.contains(
                        event.target
                    )
                ) {

                    sidebar.classList.remove(
                        'active'
                    );

                    menuBtn.classList.remove(
                        'fa-xmark'
                    );

                    menuBtn.classList.add(
                        'fa-bars'
                    );

                }

            }
        );



        /* =========================================================
           MODAL MUTASI STOK
        ========================================================= */
        const mutationModal = document.getElementById('mutationModal');
        const mutationForm = document.getElementById('mutationForm');
        const tipeSelect = document.getElementById('tipe');
        const jumlahLabel = document.getElementById('jumlahLabel');

        function updateJumlahLabel() {
            if (tipeSelect.value === 'Penyesuaian') {
                jumlahLabel.innerHTML = 'Stok Akhir <span>*</span>';
            } else {
                jumlahLabel.innerHTML = 'Jumlah Stok <span>*</span>';
            }
        }

        function openMutationModal() {
            mutationForm.reset();
            tipeSelect.value = 'Masuk';
            document.getElementById('jumlah').value = 1;
            mutationModal.classList.add('active');
            document.body.style.overflow = 'hidden';
            updateJumlahLabel();
        }

        function openAddStockModal() {
            openMutationModal();
            tipeSelect.value = 'Masuk';
            updateJumlahLabel();
        }

        function openRowMutation(bahanId) {
            openMutationModal();
            document.getElementById('bahan_id').value = bahanId;
            tipeSelect.value = 'Masuk';
            updateJumlahLabel();
            document.getElementById('jumlah').focus();
        }

        function closeMutationModal() {
            mutationModal.classList.remove('active');
            document.body.style.overflow = '';
        }

        mutationModal.addEventListener('click', function(event) {
            if (event.target === mutationModal) {
                closeMutationModal();
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeMutationModal();
            }
        });

        tipeSelect.addEventListener('change', updateJumlahLabel);
        updateJumlahLabel();

        /* =========================================================
           AUTO HIDE ALERT
        ========================================================= */
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-.5rem)';
                setTimeout(function() {
                    alert.remove();
                }, 250);
            });
        }, 5000);
    </script>

</body>

</html>
