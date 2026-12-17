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

if (empty($_SESSION['user_id'])) {
    header("Location: ../login/login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

if ($role !== 'customer') {
    header("Location: ../login/login.php?error=akses_ditolak");
    exit;
}

/* =========================================================
   HELPER
========================================================= */

if (!function_exists('rupiah')) {
    function rupiah($angka)
    {
        return 'Rp ' . number_format((float)$angka, 0, ',', '.');
    }
}

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/* =========================================================
   GENERATOR INVOICE
========================================================= */

if (!function_exists('generateInvoiceUnik')) {
    function generateInvoiceUnik($conn)
    {
        do {
            $invoice = 'TOKU-' . date('YmdHis') . '-' .
                strtoupper(bin2hex(random_bytes(8)));

            $stmt = $conn->prepare("
                SELECT id
                FROM pesanan
                WHERE invoice = ?
                LIMIT 1
            ");

            if (!$stmt) {
                throw new Exception(
                    'Gagal memeriksa invoice: ' . $conn->error
                );
            }

            $stmt->bind_param("s", $invoice);
            $stmt->execute();

            $result = $stmt->get_result();
            $exists = $result->num_rows > 0;

            $stmt->close();
        } while ($exists);

        return $invoice;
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

$nama = trim($checkout['nama'] ?? '');
$email = trim($checkout['email'] ?? '');
$telepon = trim($checkout['telepon'] ?? '');
$kota = trim($checkout['kota'] ?? '');
$alamat = trim($checkout['alamat'] ?? '');

$tipePesanan = trim($checkout['tipe_pesanan'] ?? 'Delivery');

if (!in_array($tipePesanan, ['Delivery', 'Take Away'], true)) {
    $tipePesanan = 'Delivery';
}

$metodePembayaran = trim(
    $checkout['metode_pembayaran'] ?? 'QRIS'
);

$kodePromo = strtoupper(trim($checkout['kode_promo'] ?? ''));
$namaPromo = trim($checkout['nama_promo'] ?? '');

$diskonPromo = (float)($checkout['diskon_promo'] ?? 0);

/* =========================================================
   ONGKIR
========================================================= */

if ($tipePesanan === 'Delivery') {
    $ongkir = (float)($checkout['ongkir'] ?? 10000);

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
    header("Location: keranjang.php?error=keranjang_kosong");
    exit;
}

/* =========================================================
   AMBIL ID PRODUK
========================================================= */

$idProdukList = [];

foreach ($_SESSION['keranjang'] as $item) {
    $id = (int)($item['id'] ?? 0);
    $qty = (int)($item['qty'] ?? 0);

    if ($id > 0 && $qty > 0) {
        $idProdukList[] = $id;
    }
}

$idProdukList = array_values(array_unique($idProdukList));

if (empty($idProdukList)) {
    header("Location: keranjang.php?error=produk_tidak_valid");
    exit;
}

/* =========================================================
   AMBIL PRODUK DARI DATABASE
========================================================= */

$produkCheckout = [];
$dataProdukDB = [];

$subtotal = 0;
$totalItem = 0;

$placeholders = implode(',', array_fill(0, count($idProdukList), '?'));
$types = str_repeat('i', count($idProdukList));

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
    LEFT JOIN kategori k ON k.id = p.kategori_id
    WHERE p.id IN ($placeholders)
      AND p.status = 'aktif'
";

$stmtProduk = $conn->prepare($sqlProduk);

if (!$stmtProduk) {
    die("Gagal mengambil produk: " . e($conn->error));
}

$stmtProduk->bind_param($types, ...$idProdukList);
$stmtProduk->execute();

$resultProduk = $stmtProduk->get_result();

while ($row = $resultProduk->fetch_assoc()) {
    $dataProdukDB[(int)$row['id']] = $row;
}

$stmtProduk->close();

/* =========================================================
   GABUNG PRODUK DAN KERANJANG
========================================================= */

foreach ($_SESSION['keranjang'] as $item) {

    $id = (int)($item['id'] ?? 0);
    $qty = (int)($item['qty'] ?? 0);

    if (
        $id <= 0 ||
        $qty <= 0 ||
        !isset($dataProdukDB[$id])
    ) {
        continue;
    }

    $produk = $dataProdukDB[$id];

    $harga = (float)($produk['harga'] ?? 0);
    $jumlah = $harga * $qty;

    /* -----------------------------------------
       NORMALISASI GAMBAR PRODUK
    ----------------------------------------- */

    $gambar = trim((string)($produk['gambar'] ?? ''));

    if ($gambar === '') {
        $gambar = '../upload/toku-americano.png';
    } elseif (preg_match('/^https?:\/\//i', $gambar)) {
        // URL gambar eksternal, gunakan apa adanya.
    } elseif (strpos($gambar, '../') === 0) {
        // Path relatif yang sudah benar.
    } elseif (strpos($gambar, 'upload/') === 0) {
        $gambar = '../' . $gambar;
    } else {
        $gambar = '../upload/' . basename($gambar);
    }

    /* -----------------------------------------
       KATEGORI PRODUK
    ----------------------------------------- */

    $kategoriDB = strtolower(
        trim($produk['nama_kategori'] ?? '')
    );

    if ($kategoriDB === 'kopi') {
        $kategori = 'Kopi';
    } elseif (
        in_array(
            $kategoriDB,
            ['minuman', 'non coffee', 'non-kopi', 'non kopi'],
            true
        )
    ) {
        $kategori = 'Non-Kopi';
    } else {
        $kategori = $produk['nama_kategori'] ?? 'Umum';
    }

    $produkCheckout[] = [
        'id' => $id,
        'nama_produk' => $produk['nama_produk'],
        'harga' => $harga,
        'qty' => $qty,
        'jumlah' => $jumlah,
        'gambar' => $gambar,
        'kategori' => $kategori
    ];

    $subtotal += $jumlah;
    $totalItem += $qty;
}

if (empty($produkCheckout)) {
    header("Location: keranjang.php?error=produk_tidak_valid");
    exit;
}

/* =========================================================
   HITUNG TOTAL
========================================================= */

$diskonPromo = min(max(0, $diskonPromo), $subtotal);

$totalSetelahDiskon = max(0, $subtotal - $diskonPromo);

$totalBayar = (float)round($totalSetelahDiskon + $ongkir);

/* =========================================================
   INVOICE
========================================================= */

$invoice = trim($checkout['invoice'] ?? '');

if ($invoice !== '') {

    $stmtCekInvoice = $conn->prepare("
        SELECT id, user_id, status_pembayaran
        FROM pesanan
        WHERE invoice = ?
        LIMIT 1
    ");

    if (!$stmtCekInvoice) {
        die("Gagal memeriksa invoice: " . e($conn->error));
    }

    $stmtCekInvoice->bind_param("s", $invoice);
    $stmtCekInvoice->execute();

    $pesananLama = $stmtCekInvoice->get_result()->fetch_assoc();

    $stmtCekInvoice->close();

    if ($pesananLama) {

        $pemilikPesanan = (int)$pesananLama['user_id'];
        $statusLama = strtolower(
            trim($pesananLama['status_pembayaran'] ?? '')
        );

        if ($pemilikPesanan === $userId) {

            if (in_array($statusLama, ['menunggu', 'pending'], true)) {

                $_SESSION['midtrans_pending'] = [
                    'invoice' => $invoice,
                    'pesanan_id' => (int)$pesananLama['id']
                ];

                header(
                    "Location: menunggu-pembayaran.php?invoice=" .
                        urlencode($invoice)
                );
                exit;
            }

            if ($statusLama === 'lunas') {

                header(
                    "Location: detail-pesanan.php?id=" .
                        (int)$pesananLama['id'] .
                        "&payment=success"
                );
                exit;
            }
        }

        $invoice = generateInvoiceUnik($conn);
    }
} else {
    $invoice = generateInvoiceUnik($conn);
}

$_SESSION['checkout']['invoice'] = $invoice;

/* =========================================================
   CEK TRANSAKSI PENDING
========================================================= */

$pendingSession = $_SESSION['midtrans_pending'] ?? [];

$isPendingPayment = (
    !empty($pendingSession['invoice']) &&
    hash_equals((string)$pendingSession['invoice'], $invoice)
);

$paymentData = [];
$statusPembayaranSaatIni = '';
$pesananIdPending = 0;

if ($isPendingPayment) {

    $stmtPending = $conn->prepare("
        SELECT
            id,
            total,
            metode_pembayaran,
            payment_id,
            qris_string,
            midtrans_transaction_id,
            midtrans_transaction_status,
            status_pembayaran
        FROM pesanan
        WHERE invoice = ?
          AND user_id = ?
        LIMIT 1
    ");

    if (!$stmtPending) {
        die("Gagal mengambil transaksi: " . e($conn->error));
    }

    $stmtPending->bind_param("si", $invoice, $userId);
    $stmtPending->execute();

    $dataPending = $stmtPending->get_result()->fetch_assoc();

    $stmtPending->close();

    if ($dataPending) {

        $pesananIdPending = (int)$dataPending['id'];
        $totalBayar = (float)$dataPending['total'];

        $metodePembayaran = trim(
            (string)$dataPending['metode_pembayaran']
        );

        $paymentData = json_decode(
            (string)($dataPending['qris_string'] ?? ''),
            true
        ) ?: [];

        $paymentData['payment_id'] = (string)(
            $dataPending['payment_id'] ?? ''
        );

        $paymentData['transaction_id'] = (string)(
            $dataPending['midtrans_transaction_id'] ?? ''
        );

        $paymentData['transaction_status'] = (string)(
            $dataPending['midtrans_transaction_status'] ?? ''
        );

        $statusPembayaranSaatIni = trim(
            (string)($dataPending['status_pembayaran'] ?? 'Menunggu')
        );
    } else {

        $isPendingPayment = false;
        unset($_SESSION['midtrans_pending']);
    }

    if (
        $isPendingPayment &&
        strtolower($statusPembayaranSaatIni) === 'lunas'
    ) {

        $_SESSION['keranjang'] = [];

        unset(
            $_SESSION['checkout'],
            $_SESSION['promo_code'],
            $_SESSION['promo_name'],
            $_SESSION['promo_discount'],
            $_SESSION['midtrans_pending']
        );

        header(
            "Location: detail-pesanan.php?id=" .
                $pesananIdPending .
                "&payment=success"
        );
        exit;
    }
}

/* =========================================================
   PROSES PEMBAYARAN
========================================================= */

$errorPembayaran = '';

if (
    !$isPendingPayment &&
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'konfirmasi_pembayaran'
) {

    $metodePembayaran = trim(
        $_POST['metode_pembayaran'] ?? $metodePembayaran
    );

    $metodeValid = ['QRIS', 'Transfer Bank', 'E-Wallet'];

    $bankDipilih = strtolower(
        trim($_POST['bank'] ?? 'bca')
    );

    $bankValid = ['bca', 'bni', 'bri', 'permata', 'cimb'];

    if (!in_array($bankDipilih, $bankValid, true)) {
        $bankDipilih = 'bca';
    }

    if (!in_array($metodePembayaran, $metodeValid, true)) {

        $errorPembayaran = 'Silakan pilih metode pembayaran.';
    } else {

        try {

            $conn->begin_transaction();

            /* -------------------------------------
               CEK STOK
            ------------------------------------- */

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

                $produkId = (int)$produk['id'];
                $jumlahProduk = (int)$produk['qty'];

                $stmtCekStok->bind_param("i", $produkId);
                $stmtCekStok->execute();

                $dataStok = $stmtCekStok->get_result()->fetch_assoc();

                if (!$dataStok) {
                    throw new Exception(
                        'Produk ' . $produk['nama_produk'] .
                            ' tidak tersedia.'
                    );
                }

                if ((int)$dataStok['stok'] < $jumlahProduk) {
                    throw new Exception(
                        'Stok ' . $produk['nama_produk'] .
                            ' tidak mencukupi.'
                    );
                }
            }

            $stmtCekStok->close();

            /* -------------------------------------
               INSERT PESANAN
            ------------------------------------- */

            $sqlPesanan = "
                INSERT INTO pesanan
                (
                    user_id,
                    invoice,
                    total,
                    metode_pembayaran,
                    tipe_pesanan,
                    kota,
                    alamat_pengiriman,
                    ongkir,
                    status,
                    status_pembayaran
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu', 'Menunggu')
            ";

            $stmtPesanan = $conn->prepare($sqlPesanan);

            if (!$stmtPesanan) {
                throw new Exception(
                    'Gagal menyiapkan pesanan: ' . $conn->error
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
                    'Gagal menyimpan pesanan: ' . $stmtPesanan->error
                );
            }

            $pesananId = (int)$conn->insert_id;
            $stmtPesanan->close();

            /* -------------------------------------
               INSERT PEMBAYARAN
            ------------------------------------- */

            $stmtPembayaran = $conn->prepare("
                INSERT INTO pembayaran
                (
                    pesanan_id,
                    metode_pembayaran,
                    jumlah,
                    status
                )
                VALUES (?, ?, ?, 'Menunggu')
            ");

            if (!$stmtPembayaran) {
                throw new Exception(
                    'Gagal menyiapkan pembayaran: ' . $conn->error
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
                    'Gagal menyimpan pembayaran: ' . $stmtPembayaran->error
                );
            }

            $stmtPembayaran->close();

            /* -------------------------------------
               INSERT DETAIL PESANAN
            ------------------------------------- */

            $stmtDetail = $conn->prepare("
                INSERT INTO detail_pesanan
                (
                    pesanan_id,
                    produk_id,
                    jumlah,
                    harga,
                    subtotal
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            if (!$stmtDetail) {
                throw new Exception(
                    'Gagal menyiapkan detail pesanan: ' . $conn->error
                );
            }

            foreach ($produkCheckout as $produk) {

                $produkId = (int)$produk['id'];
                $jumlahProduk = (int)$produk['qty'];
                $hargaProduk = (float)$produk['harga'];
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
                        'Gagal menyimpan detail: ' . $stmtDetail->error
                    );
                }
            }

            $stmtDetail->close();

            /* -------------------------------------
               KURANGI STOK
            ------------------------------------- */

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

                $produkId = (int)$produk['id'];
                $jumlahProduk = (int)$produk['qty'];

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

            /* -------------------------------------
               INVENTORY
            ------------------------------------- */

            if (function_exists('ftInventoryKeluar')) {
                ftInventoryKeluar($conn, $pesananId);
            }

            /* -------------------------------------
               MIDTRANS CORE API
            ------------------------------------- */

            $grossAmount = (int)round($totalBayar);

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

            if ($metodePembayaran === 'QRIS') {

                $paramsMidtrans['payment_type'] = 'qris';
                $paramsMidtrans['qris'] = [
                    'acquirer' => 'gopay'
                ];
            } elseif ($metodePembayaran === 'Transfer Bank') {

                if ($bankDipilih === 'permata') {

                    $paramsMidtrans['payment_type'] = 'permata';
                } else {

                    $paramsMidtrans['payment_type'] = 'bank_transfer';

                    $paramsMidtrans['bank_transfer'] = [
                        'bank' => $bankDipilih
                    ];
                }
            } else {

                // E-Wallet yang digunakan pada konfigurasi ini adalah GoPay.
                $paramsMidtrans['payment_type'] = 'gopay';
            }

            $chargeRaw = \Midtrans\CoreApi::charge($paramsMidtrans);

            $charge = json_decode(
                json_encode($chargeRaw),
                true
            );

            if (
                !is_array($charge) ||
                empty($charge['transaction_id'])
            ) {
                throw new Exception(
                    'Midtrans tidak mengembalikan detail transaksi yang valid.'
                );
            }

            $transactionId = (string)$charge['transaction_id'];

            $transactionStatus = (string)(
                $charge['transaction_status'] ?? 'pending'
            );

            $paymentId = '';

            $paymentMeta = [
                'payment_type' => $charge['payment_type'] ?? '',
                'transaction_id' => $transactionId,
                'transaction_status' => $transactionStatus,
                'bank' => $bankDipilih,
                'qr_url' => '',
                'deeplink_url' => '',
                'va_number' => '',
                'bill_key' => '',
                'biller_code' => ''
            ];

            foreach (($charge['actions'] ?? []) as $action) {

                $actionName = $action['name'] ?? '';

                if ($actionName === 'generate-qr-code') {
                    $paymentMeta['qr_url'] = (string)($action['url'] ?? '');
                }

                if ($actionName === 'deeplink-redirect') {
                    $paymentMeta['deeplink_url'] = (string)($action['url'] ?? '');
                }
            }

            if (!empty($charge['va_numbers'][0]['va_number'])) {

                $paymentId = (string)$charge['va_numbers'][0]['va_number'];
            } elseif (!empty($charge['permata_va_number'])) {

                $paymentId = (string)$charge['permata_va_number'];
            }

            $paymentMeta['va_number'] = $paymentId;
            $paymentMeta['bill_key'] = (string)($charge['bill_key'] ?? '');
            $paymentMeta['biller_code'] = (string)($charge['biller_code'] ?? '');

            $paymentMetaJson = json_encode(
                $paymentMeta,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );

            /* -------------------------------------
               UPDATE DATA MIDTRANS
            ------------------------------------- */

            $stmtCore = $conn->prepare("
                UPDATE pesanan
                SET
                    payment_id = ?,
                    qris_string = ?,
                    midtrans_transaction_id = ?,
                    midtrans_transaction_status = ?
                WHERE id = ?
            ");

            if (!$stmtCore) {
                throw new Exception(
                    'Gagal menyiapkan detail pembayaran: ' . $conn->error
                );
            }

            $stmtCore->bind_param(
                "ssssi",
                $paymentId,
                $paymentMetaJson,
                $transactionId,
                $transactionStatus,
                $pesananId
            );

            if (!$stmtCore->execute()) {
                throw new Exception(
                    'Gagal menyimpan detail pembayaran: ' . $stmtCore->error
                );
            }

            $stmtCore->close();

            /* -------------------------------------
               COMMIT
            ------------------------------------- */

            $conn->commit();


            if (function_exists('createNotification')) {
                try {
                    createNotification(
                        $conn,
                        'Pesanan Baru Masuk',
                        'Pesanan baru dari ' . $nama . ' dengan invoice ' . $invoice,
                        'order',
                        'fa-shopping-bag',
                        'orders.php'
                    );
                } catch (Throwable $notificationError) {
                    error_log(
                        'Notifikasi pesanan Midtrans: ' .
                            $notificationError->getMessage()
                    );
                }
            }

            $_SESSION['midtrans_pending'] = [
                'invoice' => $invoice,
                'pesanan_id' => $pesananId
            ];

            $_SESSION['midtrans_pending'] = [
                'invoice' => $invoice,
                'pesanan_id' => $pesananId
            ];

            header(
                "Location: menunggu-pembayaran.php?invoice=" .
                    urlencode($invoice)
            );
            exit;
        } catch (Throwable $e) {

            $conn->rollback();

            $errorPembayaran = $e->getMessage();
        }
    }
}

/* =========================================================
   URL GAMBAR AMAN
========================================================= */

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pembayaran - Toku Coffee</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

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

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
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
            font-size: 19px;
            font-weight: 600;
        }

        .payment-card h2 i {
            color: var(--primary);
        }

        /* PEMBAYARAN */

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
            font-size: 20px;
        }

        .qris-box>p {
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
            font-size: 14px;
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
        }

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
            text-decoration: none;
            cursor: pointer;
        }

        .btn-confirm:hover {
            background: var(--primary-dark);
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
        }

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

        /* RINGKASAN PRODUK */

        .order-items {
            display: flex;
            flex-direction: column;
            width: 100%;
            margin-bottom: 20px;
        }

        .order-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            width: 100%;
            padding: 15px 0;
            border-bottom: 1px solid #f0f1ed;
        }

        .order-item:first-child {
            padding-top: 0;
        }

        .order-item-left {
            display: flex;
            align-items: center;
            gap: 13px;
            flex: 1;
            min-width: 0;
        }

        .order-item-image {
            width: 68px;
            height: 68px;
            flex-shrink: 0;
            overflow: hidden;
            border-radius: 12px;
            background: #f1f2ed;
        }

        .order-item-image img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
        }

        .order-item-info {
            flex: 1;
            min-width: 0;
        }

        .order-item-info strong {
            display: block;
            color: var(--text);
            font-size: 12px;
            font-weight: 600;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .order-item-info span {
            display: block;
            margin-top: 5px;
            color: var(--muted);
            font-size: 10px;
            line-height: 1.6;
        }

        .order-item-price {
            flex-shrink: 0;
            color: var(--primary);
            font-size: 12px;
            font-weight: 700;
            text-align: right;
            overflow-wrap: anywhere;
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

        /* TOTAL */

        .summary {
            width: 100%;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid var(--border);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 9px 0;
            font-size: 12px;
        }

        .summary-row span:first-child {
            color: var(--muted);
        }

        .summary-row strong {
            color: var(--text);
            font-weight: 600;
            text-align: right;
        }

        .discount {
            color: var(--primary) !important;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 12px;
            padding-top: 17px;
            border-top: 1px dashed #dfe3db;
        }

        .total-row span {
            font-size: 14px;
            font-weight: 600;
        }

        .total-row strong {
            color: var(--primary);
            font-size: 21px;
            font-weight: 700;
            text-align: right;
            overflow-wrap: anywhere;
        }

        /* RESPONSIVE */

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

        @media (max-width: 600px) {
            .payment-page {
                padding: 30px 13px;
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

            .order-item {
                gap: 9px;
                padding: 13px 0;
            }

            .order-item-left {
                gap: 10px;
            }

            .order-item-image {
                width: 55px;
                height: 55px;
            }

            .order-item-info strong {
                font-size: 11px;
            }

            .order-item-info span {
                font-size: 9px;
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

            .qris-code {
                padding: 15px 11px;
            }
        }

        @media (max-width: 360px) {
            .payment-page {
                padding-right: 9px;
                padding-left: 9px;
            }

            .payment-card {
                padding: 15px 12px;
            }

            .order-item-image {
                width: 46px;
                height: 46px;
            }

            .order-item-left {
                gap: 8px;
            }

            .order-item-price {
                font-size: 10px;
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

                <!-- PEMBAYARAN -->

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

                    <?php if ($isPendingPayment): ?>

                        <div class="qris-box">

                            <div class="qris-icon">
                                <i class="fas fa-shield-halved"></i>
                            </div>

                            <h3>Instruksi Pembayaran</h3>

                            <p>
                                Invoice <strong><?= e($invoice) ?></strong>
                            </p>

                            <div class="qris-nominal">
                                <small>Total yang harus dibayar</small>
                                <h2><?= rupiah($totalBayar) ?></h2>
                                <span>
                                    Status: <?= e($statusPembayaranSaatIni ?: 'Menunggu') ?>
                                </span>
                            </div>

                        </div>

                        <?php if (strtolower($statusPembayaranSaatIni) === 'menunggu'): ?>

                            <?php if (in_array($metodePembayaran, ['QRIS', 'E-Wallet'], true)): ?>

                                <?php if (!empty($paymentData['qr_url'])): ?>

                                    <div class="qris-code">

                                        <h4>
                                            <?= $metodePembayaran === 'QRIS'
                                                ? 'SCAN QRIS UNTUK MEMBAYAR'
                                                : 'SCAN QR GOPAY UNTUK MEMBAYAR' ?>
                                        </h4>

                                        <img
                                            class="qris-image"
                                            src="<?= e($paymentData['qr_url']) ?>"
                                            alt="Kode QR pembayaran"
                                            referrerpolicy="no-referrer">

                                        <p style="font-size:11px;color:#758173">
                                            Buka aplikasi pembayaran, pilih Scan QR,
                                            lalu pindai kode di atas.
                                        </p>

                                    </div>

                                <?php else: ?>

                                    <div class="error-box">
                                        Kode QR belum tersedia dari Midtrans.
                                        Hubungi admin dengan invoice <?= e($invoice) ?>.
                                    </div>

                                <?php endif; ?>

                                <?php if (
                                    $metodePembayaran === 'E-Wallet' &&
                                    !empty($paymentData['deeplink_url'])
                                ): ?>

                                    <a
                                        class="btn-confirm"
                                        href="<?= e($paymentData['deeplink_url']) ?>">

                                        <i class="fas fa-wallet"></i>
                                        Buka GoPay

                                    </a>

                                <?php endif; ?>

                            <?php elseif ($metodePembayaran === 'Transfer Bank'): ?>

                                <div class="qris-code">

                                    <h4>
                                        VIRTUAL ACCOUNT
                                        <?= e(strtoupper($paymentData['bank'] ?? 'BANK')) ?>
                                    </h4>

                                    <?php if (!empty($paymentData['va_number'])): ?>

                                        <div class="qris-nominal">

                                            <small>Nomor Virtual Account</small>

                                            <h2 id="va-number">
                                                <?= e($paymentData['va_number']) ?>
                                            </h2>

                                        </div>

                                        <button
                                            type="button"
                                            class="btn-confirm"
                                            onclick="copyVA()">

                                            <i class="fas fa-copy"></i>
                                            Salin Nomor VA

                                        </button>

                                    <?php elseif (!empty($paymentData['bill_key'])): ?>

                                        <div class="detail-row">
                                            <span>Kode Perusahaan</span>
                                            <strong>
                                                <?= e($paymentData['biller_code'] ?? '') ?>
                                            </strong>
                                        </div>

                                        <div class="detail-row">
                                            <span>Bill Key</span>
                                            <strong id="va-number">
                                                <?= e($paymentData['bill_key']) ?>
                                            </strong>
                                        </div>

                                        <button
                                            type="button"
                                            class="btn-confirm"
                                            onclick="copyVA()">

                                            <i class="fas fa-copy"></i>
                                            Salin Bill Key

                                        </button>

                                    <?php else: ?>

                                        <div class="error-box">
                                            Nomor pembayaran belum tersedia.
                                            Hubungi admin dengan invoice <?= e($invoice) ?>.
                                        </div>

                                    <?php endif; ?>

                                    <p style="font-size:11px;color:#758173;margin-top:14px">
                                        Selesaikan pembayaran melalui mobile banking
                                        atau ATM sesuai instruksi bank.
                                    </p>

                                </div>

                            <?php endif; ?>

                            <div class="payment-info">
                                <i class="fas fa-clock"></i>
                                <span>
                                    Pembayaran menunggu konfirmasi otomatis dari Midtrans.
                                    Jangan melakukan pembayaran dua kali.
                                </span>
                            </div>

                        <?php elseif (
                            in_array(
                                strtolower($statusPembayaranSaatIni),
                                ['gagal', 'kedaluwarsa', 'expire'],
                                true
                            )
                        ): ?>

                            <div class="error-box">
                                <i class="fas fa-circle-exclamation"></i>
                                Pembayaran berstatus
                                <?= e($statusPembayaranSaatIni) ?>.
                                Hubungi admin dengan invoice <?= e($invoice) ?>.
                            </div>

                        <?php endif; ?>

                    <?php else: ?>

                        <div class="qris-box">

                            <div class="qris-icon">
                                <i class="fas fa-shield-alt"></i>
                            </div>

                            <h3>Pembayaran Aman dengan Midtrans</h3>

                            <p>
                                Selesaikan pembayaran langsung pada halaman Toku Coffee.
                                Tidak ada popup pembayaran eksternal.
                            </p>

                            <div class="qris-code">

                                <h4>KATEGORI PEMBAYARAN DIPILIH</h4>

                                <div style="
                                display:flex;
                                justify-content:center;
                                align-items:center;
                                gap:10px;
                                margin:18px 0;
                                font-size:15px;
                                font-weight:600;
                                color:var(--primary-dark);
                            ">

                                    <?php if ($metodePembayaran === 'QRIS'): ?>
                                        <i class="fas fa-qrcode"></i> QRIS
                                    <?php elseif ($metodePembayaran === 'Transfer Bank'): ?>
                                        <i class="fas fa-building-columns"></i> Transfer Bank
                                    <?php else: ?>
                                        <i class="fas fa-wallet"></i> E-Wallet
                                    <?php endif; ?>

                                </div>

                                <div class="qris-nominal">
                                    <small>Total Pembayaran</small>
                                    <h2><?= rupiah($totalBayar) ?></h2>
                                    <span>Invoice: <?= e($invoice) ?></span>
                                </div>

                            </div>

                        </div>

                        <div class="payment-info">
                            <i class="fas fa-circle-info"></i>
                            <span>
                                Kamu memilih kategori
                                <strong><?= e($metodePembayaran) ?></strong>.
                                Instruksi pembayaran akan dibuat sesuai kategori yang kamu pilih.
                            </span>
                        </div>

                        <form method="POST" action="">

                            <input
                                type="hidden"
                                name="action"
                                value="konfirmasi_pembayaran">

                            <input
                                type="hidden"
                                name="metode_pembayaran"
                                value="<?= e($metodePembayaran) ?>">

                            <?php if ($metodePembayaran === 'Transfer Bank'): ?>

                                <div style="text-align:left;margin:14px 0">

                                    <label
                                        for="bank"
                                        style="
                                        display:block;
                                        margin-bottom:7px;
                                        font-size:12px;
                                        font-weight:600;
                                    ">

                                        Pilih Bank

                                    </label>

                                    <select
                                        name="bank"
                                        id="bank"
                                        required
                                        style="
                                        width:100%;
                                        padding:12px;
                                        border:1px solid var(--border);
                                        border-radius:10px;
                                        background:#fff;
                                    ">

                                        <option value="bca">BCA Virtual Account</option>
                                        <option value="bni">BNI Virtual Account</option>
                                        <option value="bri">BRI Virtual Account</option>
                                        <option value="permata">Permata Virtual Account</option>
                                        <option value="cimb">CIMB Virtual Account</option>

                                    </select>

                                </div>

                            <?php endif; ?>

                            <button type="submit" class="btn-confirm">
                                <i class="fas fa-lock"></i>
                                Lanjutkan Pembayaran
                            </button>

                        </form>

                        <a href="checkout.php" class="btn-back">
                            <i class="fas fa-arrow-left"></i>
                            Kembali ke Checkout
                        </a>

                    <?php endif; ?>

                </div>

                <!-- RINGKASAN PESANAN -->

                <div class="payment-card">

                    <h2>
                        <i class="fas fa-receipt"></i>
                        Ringkasan Pesanan
                    </h2>

                    <div class="order-items">

                        <?php foreach ($produkCheckout as $produk): ?>

                            <div class="order-item">

                                <div class="order-item-left">

                                    <div class="order-item-image">

                                        <img
                                            src="<?= e($produk['gambar']) ?>"
                                            alt="<?= e($produk['nama_produk']) ?>"
                                            loading="lazy"
                                            onerror="this.onerror=null;this.src='../upload/toku-americano.png';">

                                    </div>

                                    <div class="order-item-info">

                                        <strong>
                                            <?= e($produk['nama_produk']) ?>
                                        </strong>

                                        <span>
                                            <?= rupiah($produk['harga']) ?>
                                            × <?= (int)$produk['qty'] ?> item
                                        </span>

                                    </div>

                                </div>

                                <div class="order-item-price">
                                    <?= rupiah($produk['jumlah']) ?>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- DETAIL PENGIRIMAN -->

                    <div class="detail-section">

                        <div class="detail-section-title">
                            <i class="fas fa-clipboard-list"></i>
                            Rincian Pengiriman
                        </div>

                        <div class="detail-row">
                            <span>Tipe Pesanan</span>
                            <span>
                                <?php if ($tipePesanan === 'Delivery'): ?>
                                    <i class="fas fa-motorcycle"></i>
                                    Delivery
                                <?php else: ?>
                                    <i class="fas fa-store"></i>
                                    Take Away
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="detail-row">
                            <span>Nama</span>
                            <span><?= e($nama) ?></span>
                        </div>

                        <div class="detail-row">
                            <span>Telepon</span>
                            <span><?= e($telepon) ?></span>
                        </div>

                        <?php if ($tipePesanan === 'Delivery'): ?>

                            <div class="detail-row">
                                <span>Kota</span>
                                <span><?= e($kota) ?></span>
                            </div>

                            <div class="detail-row">
                                <span>Alamat</span>
                                <span><?= e($alamat) ?></span>
                            </div>

                        <?php else: ?>

                            <div class="detail-row">
                                <span>Lokasi Pickup</span>
                                <span>Toku Coffee</span>
                            </div>

                        <?php endif; ?>

                        <div class="detail-row">
                            <span>Pembayaran</span>
                            <span><?= e($metodePembayaran) ?></span>
                        </div>

                    </div>

                    <!-- TOTAL PESANAN -->

                    <div class="summary">

                        <div class="summary-row">
                            <span>Subtotal</span>
                            <strong><?= rupiah($subtotal) ?></strong>
                        </div>

                        <?php if ($diskonPromo > 0): ?>

                            <div class="summary-row">
                                <span>Diskon Promo</span>
                                <strong class="discount">
                                    - <?= rupiah($diskonPromo) ?>
                                </strong>
                            </div>

                        <?php endif; ?>

                        <div class="summary-row">
                            <span>Ongkir</span>

                            <strong class="<?= $ongkir > 0 ? '' : 'discount' ?>">
                                <?= $ongkir > 0 ? rupiah($ongkir) : 'Gratis' ?>
                            </strong>
                        </div>

                        <div class="total-row">
                            <span>Total Pembayaran</span>
                            <strong><?= rupiah($totalBayar) ?></strong>
                        </div>

                    </div>

                </div>

            </div>

        </div>
    </section>

    <script>
        function copyVA() {
            const el = document.getElementById('va-number');

            if (!el) return;

            const value = el.textContent.trim();

            if (navigator.clipboard && window.isSecureContext) {

                navigator.clipboard.writeText(value).then(() => {
                    alert('Nomor pembayaran berhasil disalin.');
                });

            } else {

                const input = document.createElement('textarea');

                input.value = value;
                document.body.appendChild(input);

                input.select();
                document.execCommand('copy');

                input.remove();

                alert('Nomor pembayaran berhasil disalin.');
            }
        }

        <?php if (
            $isPendingPayment &&
            strtolower($statusPembayaranSaatIni) === 'menunggu'
        ): ?>

            setInterval(function() {
                window.location.reload();
            }, 20000);

        <?php endif; ?>
    </script>

</body>

</html>
