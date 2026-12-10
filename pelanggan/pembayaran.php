<?php

require_once "../config/koneksi.php";
require_once "../config/session.php";
require_once "../config/midtrans.php";

if (file_exists("../config/notifikasi.php")) {
    require_once "../config/notifikasi.php";
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   CEK LOGIN
========================================================= */

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login/login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role   = $_SESSION['role'] ?? '';

if ($role !== 'customer') {
    header("Location: ../login/login.php?error=akses_ditolak");
    exit;
}
// AMBIL DATA CHECKOUT
$dataCheckout = $_SESSION['checkout'] ?? [];

// NOMINAL PEMBAYARAN
$nominalQRIS = (float)($dataCheckout['total'] ?? 0);
/* =========================================================
   HELPER
========================================================= */

if (!function_exists('rupiah')) {
    function rupiah($angka)
    {
        return 'Rp ' . number_format(
            (float) $angka,
            0,
            ',',
            '.'
        );
    }
}

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

/* =========================================================
   CEK SESSION CHECKOUT
========================================================= */

if (
    !isset($_SESSION['checkout']) ||
    !is_array($_SESSION['checkout'])
) {
    header("Location: checkout.php");
    exit;
}

$checkout = $_SESSION['checkout'];

/* =========================================================
   DATA CHECKOUT
========================================================= */

$nama = trim(
    $checkout['nama'] ?? ''
);

$email = trim(
    $checkout['email'] ?? ''
);

$telepon = trim(
    $checkout['telepon'] ?? ''
);

$kota = trim(
    $checkout['kota'] ?? ''
);

$alamat = trim(
    $checkout['alamat'] ?? ''
);

/* =========================================================
   TIPE PESANAN
========================================================= */

$tipePesanan = trim(
    $checkout['tipe_pesanan'] ?? 'Delivery'
);

if (
    $tipePesanan !== 'Delivery' &&
    $tipePesanan !== 'Take Away'
) {
    $tipePesanan = 'Delivery';
}

/* =========================================================
   METODE PEMBAYARAN
========================================================= */

$metodePembayaran = trim(
    $checkout['metode_pembayaran'] ?? 'QRIS'
);

/* =========================================================
   PROMO
========================================================= */

$kodePromo = strtoupper(
    trim(
        $checkout['kode_promo'] ?? ''
    )
);

$namaPromo = trim(
    $checkout['nama_promo'] ?? ''
);

$diskonPromo = (float) (
    $checkout['diskon_promo'] ?? 0
);

/* =========================================================
   ONGKIR
========================================================= */

if ($tipePesanan === 'Delivery') {

    $ongkir = (float) (
        $checkout['ongkir'] ?? 10000
    );

    if ($ongkir <= 0) {
        $ongkir = 10000;
    }
} else {

    $ongkir = 0;
}

/* =========================================================
   KERANJANG
========================================================= */

if (
    !isset($_SESSION['keranjang']) ||
    !is_array($_SESSION['keranjang']) ||
    empty($_SESSION['keranjang'])
) {
    header(
        "Location: keranjang.php?error=keranjang_kosong"
    );
    exit;
}

/* =========================================================
   AMBIL PRODUK
========================================================= */

$idProdukList = [];

foreach (
    $_SESSION['keranjang'] as $item
) {

    $id = (int) (
        $item['id'] ?? 0
    );

    $qty = (int) (
        $item['qty'] ?? 0
    );

    if (
        $id > 0 &&
        $qty > 0
    ) {
        $idProdukList[] = $id;
    }
}

$idProdukList = array_values(
    array_unique($idProdukList)
);

if (empty($idProdukList)) {

    header(
        "Location: keranjang.php?error=produk_tidak_valid"
    );

    exit;
}

/* =========================================================
   QUERY PRODUK
========================================================= */

$produkCheckout = [];

$subtotal = 0;

$totalItem = 0;

$placeholders = implode(
    ',',
    array_fill(
        0,
        count($idProdukList),
        '?'
    )
);

$types = str_repeat(
    'i',
    count($idProdukList)
);

$sqlProduk = "
    SELECT
        p.id,
        p.nama_produk,
        p.harga,
        p.stok,
        p.gambar,
        p.deskripsi,
        p.status,
        k.nama_kategori
    FROM produk p
    LEFT JOIN kategori k
        ON k.id = p.kategori_id
    WHERE p.id IN ($placeholders)
      AND p.status = 'aktif'
";

$stmtProduk = $conn->prepare(
    $sqlProduk
);

if (!$stmtProduk) {
    die("Gagal mengambil produk: " .
        e($conn->error));
}

$stmtProduk->bind_param(
    $types,
    ...$idProdukList
);

$stmtProduk->execute();

$resultProduk = $stmtProduk->get_result();

$dataProdukDB = [];

if ($resultProduk) {

    while (
        $row = $resultProduk->fetch_assoc()
    ) {

        $dataProdukDB[(int) $row['id']] = $row;
    }
}

$stmtProduk->close();

/* =========================================================
   GABUNG PRODUK DENGAN KERANJANG
========================================================= */

foreach (
    $_SESSION['keranjang'] as $item
) {

    $id = (int) (
        $item['id'] ?? 0
    );

    $qty = (int) (
        $item['qty'] ?? 0
    );

    if (
        $id <= 0 ||
        $qty <= 0 ||
        !isset($dataProdukDB[$id])
    ) {
        continue;
    }

    $produk = $dataProdukDB[$id];

    $harga = (float) (
        $produk['harga'] ?? 0
    );

    $jumlah = $harga * $qty;

    /* =====================================================
       GAMBAR
    ===================================================== */

    $gambar = trim(
        $produk['gambar'] ?? ''
    );

    if ($gambar !== '') {

        if (
            preg_match(
                '/^https?:\/\//i',
                $gambar
            )
        ) {

            // URL

        } elseif (
            strpos(
                $gambar,
                '../upload/'
            ) === 0
        ) {

            // Sudah benar

        } elseif (
            strpos(
                $gambar,
                'upload/'
            ) === 0
        ) {

            $gambar =
                '../' . $gambar;
        } else {

            $gambar =
                '../upload/' .
                basename($gambar);
        }
    } else {

        $gambar =
            '../upload/toku-americano.png';
    }

    /* =====================================================
       KATEGORI
    ===================================================== */

    $kategoriDB = strtolower(
        trim(
            $produk['nama_kategori']
                ?? ''
        )
    );

    if ($kategoriDB === 'kopi') {

        $kategori = 'Kopi';
    } elseif (
        $kategoriDB === 'minuman' ||
        $kategoriDB === 'non coffee' ||
        $kategoriDB === 'non-kopi' ||
        $kategoriDB === 'non kopi'
    ) {

        $kategori = 'Non-Kopi';
    } else {

        $kategori =
            $produk['nama_kategori']
            ?? 'Umum';
    }

    $produkCheckout[] = [

        'id' =>
        $id,

        'nama_produk' =>
        $produk['nama_produk'],

        'harga' =>
        $harga,

        'qty' =>
        $qty,

        'jumlah' =>
        $jumlah,

        'gambar' =>
        $gambar,

        'kategori' =>
        $kategori
    ];

    $subtotal += $jumlah;

    $totalItem += $qty;
}

/* =========================================================
   VALIDASI PRODUK
========================================================= */

if (empty($produkCheckout)) {

    $_SESSION['keranjang'] = [];

    header(
        "Location: keranjang.php?error=produk_tidak_valid"
    );

    exit;
}

/* =========================================================
   BATASI DISKON
========================================================= */

$diskonPromo = min(
    max(
        0,
        $diskonPromo
    ),
    $subtotal
);


$totalSetelahDiskon =
    max(
        0,
        $subtotal - $diskonPromo
    );

$totalBayar =
    $totalSetelahDiskon + $ongkir;
$totalBayar = (float) round($totalBayar);


$invoice = trim(
    $checkout['invoice'] ?? ''
);

if ($invoice === '') {

    $invoice =
        'TOKU-' .
        date('YmdHis') .
        '-' .
        strtoupper(
            substr(
                bin2hex(
                    random_bytes(3)
                ),
                0,
                6
            )
        );
}

/* =========================================================
   ERROR
========================================================= */

$errorPembayaran = '';


if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (
        $_POST['action'] ?? ''
    ) === 'konfirmasi_pembayaran'
) {

    $metodePembayaran =
        trim(
            $_POST['metode_pembayaran']
                ?? $metodePembayaran
        );

    $metodeValid = [
        'QRIS',
        'Transfer Bank',
        'E-Wallet'
    ];

    if (
        !in_array(
            $metodePembayaran,
            $metodeValid,
            true
        )
    ) {

        $errorPembayaran =
            'Silakan pilih metode pembayaran.';
    } else {

        try {

            $conn->begin_transaction();

            $stmtCekStok = $conn->prepare("
                SELECT stok
                FROM produk
                WHERE id = ?
                AND status = 'aktif'
                FOR UPDATE
            ");

            if (!$stmtCekStok) {
                throw new Exception('Gagal memeriksa stok produk.');
            }

            foreach ($produkCheckout as $produk) {

                $produkId = (int) $produk['id'];
                $jumlahProduk = (int) $produk['qty'];

                $stmtCekStok->bind_param("i", $produkId);
                $stmtCekStok->execute();

                $resultStok = $stmtCekStok->get_result();
                $dataStok = $resultStok->fetch_assoc();

                if (!$dataStok) {
                    throw new Exception(
                        'Produk ' . $produk['nama_produk'] . ' tidak tersedia.'
                    );
                }

                if ((int) $dataStok['stok'] < $jumlahProduk) {
                    throw new Exception(
                        'Stok ' . $produk['nama_produk'] .
                            ' tidak mencukupi. Stok tersedia: ' .
                            (int) $dataStok['stok']
                    );
                }
            }

            $stmtCekStok->close();

            $sqlPesanan = "
               INSERT INTO pesanan
                (user_id, invoice, total, metode_pembayaran, tipe_pesanan, kota, alamat_pengiriman, ongkir, status, status_pembayaran)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu', 'Menunggu')
            ";

            $stmtPesanan =
                $conn->prepare(
                    $sqlPesanan
                );

            if (!$stmtPesanan) {

                throw new Exception(
                    'Gagal menyiapkan pesanan: ' .
                        $conn->error
                );
            }

            $stmtPesanan->bind_param(
                "isdssssd",
                $userId,
                $invoice,
                $totalBayar,
                $metodePembayaran,
                $tipePesanan,
                $kota,
                $alamat,
                $ongkir
            );

            if (!$stmtPesanan->execute()) {
                throw new Exception(
                    'Gagal menyimpan pesanan: ' .
                        $stmtPesanan->error
                );
            }



            $pesananId = (int) $conn->insert_id;

            $stmtPesanan->close();


            $sqlPembayaran = "
    INSERT INTO pembayaran
    (
        pesanan_id,
        metode_pembayaran,
        jumlah,
        status
    )
    VALUES (?, ?, ?, 'Menunggu')
";

            $stmtPembayaran = $conn->prepare($sqlPembayaran);

            if (!$stmtPembayaran) {
                throw new Exception(
                    'Gagal menyiapkan data pembayaran: ' .
                        $conn->error
                );
            }

            $stmtPembayaran->bind_param(
                "isd",
                $pesananId,
                $metodePembayaran,
                $totalBayar
            );

            if (!$stmtPembayaran->execute()) {
                throw new Exception(
                    'Gagal menyimpan data pembayaran: ' .
                        $stmtPembayaran->error
                );
            }

            $stmtPembayaran->close();

            $sqlDetail = "
    INSERT INTO detail_pesanan
    (
        pesanan_id,
        produk_id,
        jumlah,
        harga,
        subtotal
    )
    VALUES (?, ?, ?, ?, ?)
";

            $stmtDetail = $conn->prepare($sqlDetail);

            if (!$stmtDetail) {
                throw new Exception(
                    'Gagal menyiapkan detail pesanan: ' .
                        $conn->error
                );
            }

            foreach ($produkCheckout as $produk) {

                $produkId = (int) $produk['id'];
                $jumlahProduk = (int) $produk['qty'];
                $hargaProduk = (float) $produk['harga'];

                $subtotalProduk = $hargaProduk * $jumlahProduk;

                $stmtDetail->bind_param(
                    "iiidd",
                    $pesananId,
                    $produkId,
                    $jumlahProduk,
                    $hargaProduk,
                    $subtotalProduk
                );

                if (!$stmtDetail->execute()) {
                    throw new Exception(
                        'Gagal menyimpan detail pesanan: ' .
                            $stmtDetail->error
                    );
                }
            }

            $stmtDetail->close();

            $stmtKurangiStok = $conn->prepare("
    UPDATE produk
    SET stok = stok - ?
    WHERE id = ?
      AND stok >= ?
");

            if (!$stmtKurangiStok) {
                throw new Exception('Gagal menyiapkan pengurangan stok.');
            }

            foreach ($produkCheckout as $produk) {

                $produkId = (int) $produk['id'];
                $jumlahProduk = (int) $produk['qty'];

                $stmtKurangiStok->bind_param(
                    "iii",
                    $jumlahProduk,
                    $produkId,
                    $jumlahProduk
                );

                if (!$stmtKurangiStok->execute()) {
                    throw new Exception('Gagal mengurangi stok produk.');
                }

                if ($stmtKurangiStok->affected_rows !== 1) {
                    throw new Exception(
                        'Stok ' . $produk['nama_produk'] .
                            ' tidak mencukupi.'
                    );
                }
            }

            $stmtKurangiStok->close();

            /* Integrasi inventaris: sinkronkan tabel inventory & mutasi_stok */
            if (function_exists('ftInventoryKeluar')) {
                ftInventoryKeluar($conn, $pesananId);
            }

            $grossAmount = (int) round($totalBayar);

            if ($grossAmount <= 0) {
                throw new Exception('Total pembayaran tidak valid.');
            }

            $paramsMidtrans = [

                'transaction_details' => [
                    'order_id' => $invoice,
                    'gross_amount' => $grossAmount
                ],

                'customer_details' => [
                    'first_name' => $nama,
                    'email' => $email,
                    'phone' => $telepon
                ]
            ];

            $snapResponse = \Midtrans\Snap::createTransaction(
                $paramsMidtrans
            );

            $snapToken = $snapResponse->token ?? '';
            $snapRedirectUrl = $snapResponse->redirect_url ?? '';

            if (
                empty($snapToken) ||
                empty($snapRedirectUrl)
            ) {
                throw new Exception(
                    'Midtrans gagal membuat halaman pembayaran.'
                );
            }

            $stmtSnap = $conn->prepare("
    UPDATE pesanan
    SET snap_token = ?,
        snap_redirect_url = ?
    WHERE id = ?
");

            if (!$stmtSnap) {
                throw new Exception(
                    'Gagal menyiapkan penyimpanan token Midtrans.'
                );
            }

            $stmtSnap->bind_param(
                "ssi",
                $snapToken,
                $snapRedirectUrl,
                $pesananId
            );

            if (!$stmtSnap->execute()) {
                throw new Exception(
                    'Gagal menyimpan token pembayaran.'
                );
            }

            $stmtSnap->close();


            $conn->commit();

            $_SESSION['keranjang'] = [];


            unset(
                $_SESSION['checkout']
            );

            unset(
                $_SESSION['promo_code'],
                $_SESSION['promo_name'],
                $_SESSION['promo_discount']
            );
            header("Location: " . $snapRedirectUrl);
            exit;
        } catch (Throwable $e) {

            $conn->rollback();

            $errorPembayaran =
                $e->getMessage();
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Pembayaran - Toku Coffee
    </title>

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com">

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --primary: #527853;
            --primary-dark: #3e6040;
            --accent: #c68b3c;
            --background: #f6f7f3;
            --surface: #ffffff;
            --text: #292d29;
            --muted: #858b83;
            --border: #e8ebe5;
            --success-bg: #edf6ed;
            --shadow: 0 8px 30px rgba(35, 55, 35, .06);
        }

        * {
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            -webkit-font-smoothing: antialiased;
        }

        .payment-page {
            width: 100%;
            min-height: 100vh;
            padding: 110px 24px 55px;
        }

        .payment-container {
            width: 100%;
            max-width: 1120px;
            margin: 0 auto;
        }

        .payment-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(340px, .85fr);
            gap: 24px;
            align-items: start;
        }

        .payment-card {
            min-width: 0;
            padding: 28px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: var(--shadow);
        }

        .payment-card h2 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 24px;
            color: var(--text);
            font-size: 19px;
            font-weight: 600;
        }

        .payment-card h2 i {
            color: var(--primary);
            font-size: 17px;
        }

        /* QRIS */

        .qris-box {
            text-align: center;
        }

        .qris-icon {
            width: 64px;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            border-radius: 18px;
            background: #edf3eb;
            color: var(--primary);
            font-size: 26px;
        }

        .qris-box h3 {
            margin: 0 0 7px;
            color: var(--text);
            font-size: 20px;
            font-weight: 600;
        }

        .qris-box>p {
            max-width: 390px;
            margin: 0 auto 20px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
        }

        .qris-code {
            margin-top: 20px;
            padding: 22px;
            background: #fcfcfa;
            border: 1px solid var(--border);
            border-radius: 14px;
        }

        .qris-code h4 {
            margin: 0 0 16px;
            color: var(--text);
            font-size: 14px;
            font-weight: 600;
            letter-spacing: .5px;
        }

        .qris-nominal {
            padding: 18px 12px;
            background: var(--success-bg);
            border: 1px solid #dcebd9;
            border-radius: 11px;
        }

        .qris-nominal small {
            display: block;
            color: #6d806c;
            font-size: 11px;
        }

        .qris-nominal h2 {
            display: block;
            margin: 7px 0;
            color: var(--primary-dark);
            font-size: clamp(22px, 4vw, 29px);
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .qris-nominal span {
            color: #758475;
            font-size: 10px;
        }

        .qris-image {
            display: block;
            width: 100%;
            max-width: 220px;
            height: auto;
            margin: 20px auto 5px;
            border-radius: 8px;
        }

        #qris-dynamic {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 240px;
            margin: 18px auto;
            padding: 10px;
        }

        #qris-dynamic img,
        #qris-dynamic canvas {
            display: block;
            max-width: 100%;
            height: auto;
            border-radius: 8px;
        }

        /* INFO */

        .payment-info {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            margin-top: 20px;
            padding: 15px;
            background: #fff9ee;
            border: 1px solid #f1e5cb;
            border-radius: 11px;
            color: #806a3e;
            font-size: 11px;
            line-height: 1.8;
        }

        .payment-info i {
            margin-top: 3px;
            font-size: 14px;
        }

        /* BUTTON */

        .btn-confirm {
            width: 100%;
            min-height: 49px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 9px;
            margin-top: 18px;
            padding: 13px 18px;
            border: none;
            border-radius: 10px;
            background: var(--primary);
            color: white;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: background .2s ease, transform .2s ease;
        }

        .btn-confirm:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
        }

        .btn-confirm:active {
            transform: scale(.99);
        }

        .btn-back {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            margin-top: 17px;
            color: #737a71;
            font-size: 12px;
            text-decoration: none;
            transition: color .2s ease;
        }

        .btn-back:hover {
            color: var(--primary);
        }

        /* ORDER ITEMS */

        .order-items {
            margin-bottom: 20px;
        }

        .order-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 0;
            border-bottom: 1px solid #f0f1ed;
        }

        .order-item:first-child {
            padding-top: 0;
        }

        .order-item-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .order-item-image {
            width: 55px;
            height: 55px;
            flex-shrink: 0;
            overflow: hidden;
            border-radius: 10px;
            background: #f1f2ed;
        }

        .order-item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .order-item-info {
            min-width: 0;
        }

        .order-item-info strong {
            display: block;
            color: var(--text);
            font-size: 12px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .order-item-info span {
            display: block;
            margin-top: 5px;
            color: var(--muted);
            font-size: 10px;
        }

        .order-item-price {
            flex-shrink: 0;
            color: var(--text);
            font-size: 12px;
            font-weight: 600;
        }

        /* DETAIL */

        .detail-section {
            margin-top: 20px;
            padding-top: 19px;
            border-top: 1px solid var(--border);
        }

        .detail-section-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 13px;
            color: var(--text);
            font-size: 13px;
            font-weight: 600;
        }

        .detail-section-title i {
            color: var(--primary);
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            padding: 8px 0;
            font-size: 11px;
        }

        .detail-row span:first-child {
            flex-shrink: 0;
            color: var(--muted);
        }

        .detail-row span:last-child {
            max-width: 65%;
            color: #414741;
            font-weight: 500;
            text-align: right;
            overflow-wrap: anywhere;
        }

        /* SUMMARY */

        .summary {
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid var(--border);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            font-size: 12px;
        }

        .summary-row span:first-child {
            color: var(--muted);
        }

        .summary-row strong {
            color: var(--text);
            font-weight: 600;
        }

        .discount {
            color: var(--primary) !important;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-top: 12px;
            padding-top: 17px;
            border-top: 1px dashed #dfe3db;
        }

        .total-row span {
            color: var(--text);
            font-size: 14px;
            font-weight: 600;
        }

        .total-row strong {
            color: var(--primary);
            font-size: 21px;
            font-weight: 700;
            overflow-wrap: anywhere;
            text-align: right;
        }

        /* ERROR */

        .error-box {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            margin-bottom: 16px;
            padding: 13px;
            background: #fff1f1;
            border: 1px solid #f0cccc;
            border-radius: 10px;
            color: #a94442;
            font-size: 11px;
            line-height: 1.6;
        }

        /* DELIVERY */

        .delivery-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 9px;
            border-radius: 6px;
            background: #f0f3ec;
            color: var(--primary-dark);
            font-size: 10px;
        }

        /* TABLET */

        @media (max-width: 900px) {
            .payment-page {
                padding: 100px 20px 40px;
            }

            .payment-grid {
                grid-template-columns: 1fr;
                max-width: 680px;
                margin: 0 auto;
            }

            .payment-card {
                padding: 25px;
            }
        }

        /* MOBILE */

        @media (max-width: 600px) {
            .payment-page {
                padding: 30px 13px 30px;
            }

            .payment-grid {
                gap: 15px;
            }

            .payment-card {
                padding: 19px 15px;
                border-radius: 13px;
            }

            .payment-card h2 {
                margin-bottom: 19px;
                font-size: 16px;
            }

            .qris-icon {
                width: 56px;
                height: 56px;
                font-size: 23px;
            }

            .qris-box h3 {
                font-size: 18px;
            }

            .qris-code {
                padding: 15px 11px;
            }

            .qris-nominal {
                padding: 15px 8px;
            }

            #qris-dynamic {
                min-height: 210px;
                padding: 5px;
            }

            #qris-dynamic img,
            #qris-dynamic canvas {
                width: 200px;
                max-width: 100%;
            }

            .order-item-image {
                width: 48px;
                height: 48px;
            }

            .order-item-info strong {
                font-size: 11px;
            }

            .order-item-price {
                font-size: 11px;
            }

            .detail-row {
                gap: 10px;
                font-size: 10px;
            }

            .detail-row span:last-child {
                max-width: 62%;
            }

            .total-row strong {
                font-size: 18px;
            }

            .btn-confirm {
                min-height: 48px;
                font-size: 12px;
            }
        }

        /* SMALL MOBILE */

        @media (max-width: 360px) {
            .payment-page {
                padding-right: 9px;
                padding-left: 9px;
            }

            .payment-card {
                padding: 15px 12px;
            }

            .order-item {
                gap: 7px;
            }

            .order-item-left {
                gap: 8px;
            }

            .order-item-image {
                width: 42px;
                height: 42px;
            }

            .total-row strong {
                font-size: 16px;
            }
        }
    </style>

</head>

<body>

    <section class="payment-page">

        <div class="payment-container">

            <div class="payment-grid">

                <!-- =================================================
                 BAGIAN PEMBAYARAN
            ================================================== -->

                <div class="payment-card">

                    <h2>
                        <i class="fas fa-credit-card"></i>
                        Pembayaran
                    </h2>

                    <?php if ($errorPembayaran !== ''): ?>

                        <div class="error-box">

                            <i class="fas fa-circle-exclamation"></i>

                            <?= e($errorPembayaran) ?>

                        </div>

                    <?php endif; ?>


                    <div class="qris-box">

                        <div class="qris-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>

                        <h3>Pembayaran Aman dengan Midtrans</h3>

                        <p>
                            Pembayaran pesanan Toku Coffee diproses melalui
                            Midtrans. Kamu dapat memilih metode pembayaran
                            yang tersedia pada halaman pembayaran berikutnya.
                        </p>

                        <div class="qris-code">

                            <h4>METODE PEMBAYARAN</h4>

                            <div style="
            display:flex;
            justify-content:center;
            flex-wrap:wrap;
            gap:12px;
            margin:18px 0;
        ">

                                <span><i class="fas fa-qrcode"></i> QRIS</span>
                                <span><i class="fas fa-building-columns"></i> Transfer Bank</span>
                                <span><i class="fas fa-wallet"></i> E-Wallet</span>

                            </div>

                            <div class="qris-nominal">

                                <small>Total Pembayaran</small>

                                <h2>
                                    Rp <?= number_format(
                                            $totalBayar,
                                            0,
                                            ',',
                                            '.'
                                        ) ?>
                                </h2>

                                <span>
                                    Nominal pembayaran akan dikonfirmasi oleh Midtrans.
                                </span>

                            </div>

                        </div>

                    </div>

                    <?php if ($metodePembayaran === 'Transfer Bank'): ?>

                        <div class="qris-box">

                            <div class="qris-icon">

                                <i class="fas fa-building-columns"></i>

                            </div>

                            <h3>
                                Transfer Bank
                            </h3>

                            <p>
                                Silakan transfer sesuai total
                                pembayaran pesanan.
                            </p>

                            <div class="qris-code">

                                <h4>
                                    Rekening Toku Coffee
                                </h4>

                                <span>
                                    Bank BCA
                                </span>

                                <strong
                                    style="
                                    display:block;
                                    font-size:1.5rem;
                                    margin-top:.6rem;
                                    color:#443;
                                ">

                                    1234567890

                                </strong>

                                <span>
                                    a.n. Toku Coffee
                                </span>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- E-WALLET -->

                    <?php if ($metodePembayaran === 'E-Wallet'): ?>

                        <div class="qris-box">

                            <div class="qris-icon">

                                <i class="fas fa-wallet"></i>

                            </div>

                            <h3>
                                E-Wallet
                            </h3>

                            <p>
                                Silakan lakukan pembayaran
                                menggunakan E-Wallet.
                            </p>

                            <div class="qris-code">

                                <h4>
                                    E-Wallet Toku Coffee
                                </h4>

                                <span>
                                    GoPay / OVO / DANA
                                </span>

                                <strong
                                    style="
                                    display:block;
                                    font-size:1.5rem;
                                    margin-top:.6rem;
                                    color:#443;
                                ">

                                    0812-3456-7890

                                </strong>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- INFO -->

                    <div class="payment-info">

                        <i class="fas fa-circle-info"></i>

                        <span>

                            Klik tombol
                            <strong>
                                Lanjutkan Pembayaran
                            </strong>
                            untuk membuka halaman pembayaran aman dari Midtrans.

                        </span>

                    </div>


                    <!-- FORM -->

                    <form
                        method="POST"
                        action="">

                        <input
                            type="hidden"
                            name="action"
                            value="konfirmasi_pembayaran">

                        <input
                            type="hidden"
                            name="metode_pembayaran"
                            value="<?= e($metodePembayaran) ?>">

                        <button
                            type="submit"
                            class="btn-confirm">
                            <i class="fas fa-lock"></i>
                            Lanjutkan Pembayaran
                        </button>

                    </form>


                    <a
                        href="checkout.php"
                        class="btn-back">

                        <i class="fas fa-arrow-left"></i>

                        Kembali Ke Checkout

                    </a>

                </div>


                <!-- =================================================
                 RINCIAN PESANAN
            ================================================== -->

                <div class="payment-card">

                    <h2>
                        Ringkasan Pesanan
                    </h2>


                    <!-- PRODUK -->

                    <div class="order-items">

                        <?php foreach (
                            $produkCheckout
                            as $produk
                        ): ?>

                            <div class="order-item">

                                <div class="order-item-left">

                                    <div class="order-item-image">

                                        <img
                                            src="../upload/<?= e(basename($produk['gambar'])) ?>"
                                            alt="<?= e($produk['nama_produk']) ?>"
                                            onerror="this.onerror=null; this.src='../upload/toku-americano.png';">

                                    </div>


                                    <div class="order-item-info">

                                        <strong>
                                            <?= e(
                                                $produk['nama_produk']
                                            ) ?>
                                            ×
                                            <?= (int)$produk['qty'] ?>
                                        </strong>

                                        <span>
                                            <?= rupiah(
                                                $produk['harga']
                                            ) ?>
                                            / item
                                        </span>

                                    </div>

                                </div>


                                <div class="order-item-price">

                                    <?= rupiah(
                                        $produk['jumlah']
                                    ) ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>


                    <!-- =================================================
                     DETAIL PESANAN
                ================================================== -->

                    <div class="detail-section">

                        <div class="detail-section-title">

                            <i class="fas fa-clipboard-list"></i>

                            Rincian Pengiriman

                        </div>


                        <div class="detail-row">

                            <span>
                                Tipe Pesanan
                            </span>

                            <span>

                                <?php if (
                                    $tipePesanan === 'Delivery'
                                ): ?>

                                    <i class="fas fa-motorcycle"></i>
                                    Delivery

                                <?php else: ?>

                                    <i class="fas fa-store"></i>
                                    Take Away

                                <?php endif; ?>

                            </span>

                        </div>


                        <div class="detail-row">

                            <span>
                                Nama
                            </span>

                            <span>
                                <?= e($nama) ?>
                            </span>

                        </div>


                        <div class="detail-row">

                            <span>
                                Telepon
                            </span>

                            <span>
                                <?= e($telepon) ?>
                            </span>

                        </div>


                        <?php if ($tipePesanan === 'Delivery'): ?>

                            <div class="detail-row">

                                <span>
                                    Kota
                                </span>

                                <span>
                                    <?= e($kota) ?>
                                </span>

                            </div>


                            <div class="detail-row">

                                <span>
                                    Alamat
                                </span>

                                <span>
                                    <?= e($alamat) ?>
                                </span>

                            </div>

                        <?php else: ?>

                            <div class="detail-row">

                                <span>
                                    Lokasi Pickup
                                </span>

                                <span>
                                    Toku Coffee
                                </span>

                            </div>

                        <?php endif; ?>


                        <div class="detail-row">

                            <span>
                                Pembayaran
                            </span>

                            <span>
                                <?= e($metodePembayaran) ?>
                            </span>

                        </div>

                    </div>


                    <!-- =================================================
                     SUMMARY
                ================================================== -->

                    <div class="summary">

                        <div class="summary-row">

                            <span>
                                Subtotal
                            </span>

                            <strong>
                                <?= rupiah($subtotal) ?>
                            </strong>

                        </div>


                        <?php if ($diskonPromo > 0): ?>

                            <div class="summary-row">

                                <span>
                                    Diskon
                                </span>

                                <strong class="discount">

                                    - <?= rupiah(
                                            $diskonPromo
                                        ) ?>

                                </strong>

                            </div>

                        <?php endif; ?>


                        <div class="summary-row">

                            <span>
                                Ongkir
                            </span>

                            <strong
                                class="<?= $ongkir > 0
                                            ? ''
                                            : 'discount' ?>">

                                <?php if ($ongkir > 0): ?>

                                    <?= rupiah($ongkir) ?>

                                <?php else: ?>

                                    Gratis

                                <?php endif; ?>

                            </strong>

                        </div>


                        <div class="total-row">

                            <span>
                                Total
                            </span>

                            <strong>
                                <?= rupiah($totalBayar) ?>
                            </strong>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</body>

</html>
