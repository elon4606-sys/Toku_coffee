<?php

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/midtrans.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   AUTENTIKASI PELANGGAN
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

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function validPaymentUrl($url)
{
    $url = trim((string) $url);

    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');

    return in_array($scheme, ['http', 'https'], true) ? $url : '';
}

/* =========================================================
   STATUS PEMBAYARAN
========================================================= */

$statusLunas = ['settlement', 'capture', 'success', 'paid', 'lunas', 'dibayar'];

$statusGagal = [
    'deny',
    'cancel',
    'cancelled',
    'canceled',
    'expire',
    'expired',
    'failure',
    'failed',
    'gagal',
    'dibatalkan',
    'kedaluwarsa'
];

function cekStatusPembayaran($pesanan, $statusLunas, $statusGagal)
{
    $daftarStatus = [
        strtolower(trim($pesanan['midtrans_transaction_status'] ?? '')),
        strtolower(trim($pesanan['status_pembayaran'] ?? '')),
        strtolower(trim($pesanan['pembayaran_status'] ?? ''))
    ];

    foreach ($daftarStatus as $status) {
        if (in_array($status, $statusLunas, true)) {
            return ['status' => $status, 'paid' => true, 'failed' => false];
        }
    }

    foreach ($daftarStatus as $status) {
        if (in_array($status, $statusGagal, true)) {
            return ['status' => $status, 'paid' => false, 'failed' => true];
        }
    }

    foreach ($daftarStatus as $status) {
        if ($status !== '') {
            return ['status' => $status, 'paid' => false, 'failed' => false];
        }
    }

    return ['status' => 'pending', 'paid' => false, 'failed' => false];
}

/* =========================================================
   HELPER MIDTRANS: DETEKSI BANK & BUAT TRANSAKSI
========================================================= */

function deteksiBank($pesanan, $metode)
{
    $sumber = strtolower(($pesanan['bank'] ?? '') . ' ' . $metode);

    foreach (['bca', 'bni', 'bri', 'cimb', 'permata', 'mandiri'] as $b) {
        if (preg_match('/\b' . $b . '\b/', $sumber)) {
            return $b;
        }
    }

    return 'bca'; // default sandbox
}

function buatTransaksiMidtrans($pesanan, $metode, $total)
{
    $invoice = (string) $pesanan['invoice'];

    $isQRIS = stripos($metode, 'QRIS') !== false;
    $isEwallet = stripos($metode, 'E-Wallet') !== false;
    $isTransferBank = (
        stripos($metode, 'Transfer Bank') !== false
        || preg_match('/\bVA\b/i', $metode)
    );

    $nama = $_SESSION['nama'] ?? $_SESSION['username'] ?? 'Pelanggan';
    $email = $_SESSION['email'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = 'pelanggan@example.com';
    }

    $params = [
        'transaction_details' => [
            'order_id' => $invoice, 
            'gross_amount' => (int) round($total),
        ],
        'customer_details' => [
            'first_name' => (string) $nama,
            'email' => $email,
        ],
        'custom_expiry' => [
            'expiry_duration' => 60,
            'unit' => 'minute',
        ],
    ];

    if ($isQRIS) {

        $params['payment_type'] = 'qris';
        $params['qris'] = ['acquirer' => 'gopay'];
    } elseif ($isTransferBank) {

        $bank = deteksiBank($pesanan, $metode);

        if ($bank === 'mandiri') {
            $params['payment_type'] = 'echannel';
            $params['echannel'] = [
                'bill_info1' => 'Pembayaran:',
                'bill_info2' => 'Toku Coffee',
            ];
        } elseif ($bank === 'permata') {
            $params['payment_type'] = 'permata';
        } else {
            $params['payment_type'] = 'bank_transfer';
            $params['bank_transfer'] = ['bank' => $bank];
        }
    } elseif ($isEwallet) {

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $baseUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
            . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

        $params['payment_type'] = 'gopay';
        $params['gopay'] = [
            'enable_callback' => true,
            'callback_url' => $baseUrl . '/menunggu-pembayaran.php?invoice=' . urlencode($invoice),
        ];
    } else {
        return null; // metode tidak dikenal
    }

    return \Midtrans\CoreApi::charge($params);
}

/* =========================================================
   AMBIL INVOICE
========================================================= */

$invoice = trim($_GET['invoice'] ?? '');

if ($invoice === '') {
    $invoice = trim(
        $_SESSION['pesanan_terakhir']['invoice']
            ?? $_SESSION['midtrans_pending']['invoice']
            ?? $_SESSION['qris_payment']['invoice']
            ?? ''
    );
}

if ($invoice === '') {
    header("Location: akun-pelanggan.php");
    exit;
}

/* =========================================================
   AMBIL PESANAN
========================================================= */

function ambilPesanan($conn, $invoice, $userId)
{
    $sql = "
        SELECT
            p.*,
            pay.id AS pembayaran_id,
            pay.metode_pembayaran AS pembayaran_metode,
            pay.jumlah AS pembayaran_jumlah,
            pay.status AS pembayaran_status,
            pay.tanggal_pembayaran,
            pay.bukti_pembayaran

        FROM pesanan p

        LEFT JOIN pembayaran pay
            ON pay.pesanan_id = p.id

        WHERE p.invoice = ?
          AND p.user_id = ?

        ORDER BY pay.id DESC
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception('Gagal mengambil pesanan: ' . $conn->error);
    }

    $stmt->bind_param("si", $invoice, $userId);
    $stmt->execute();

    $pesanan = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $pesanan ?: null;
}

/* =========================================================
   LOAD DATA PESANAN
========================================================= */

try {
    $pesanan = ambilPesanan($conn, $invoice, $userId);
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan ketika mengambil data pembayaran.');
}

if (!$pesanan) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan atau bukan milik akun Anda.');
}

$pesananId = (int) $pesanan['id'];

/* =========================================================
   AJAX STATUS CHECK
   (sekarang juga menanyakan status langsung ke Midtrans)
========================================================= */

if (isset($_GET['ajax']) && $_GET['ajax'] === 'status') {

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    try {
        $cek = cekStatusPembayaran($pesanan, $statusLunas, $statusGagal);

        if (!$cek['paid'] && !$cek['failed']) {
            sinkronStatusMidtrans($conn, $pesananId, $invoice);
        }

        $dataTerbaru = ambilPesanan($conn, $invoice, $userId);

        if (!$dataTerbaru) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan.']);
            exit;
        }

        $statusTerbaru = cekStatusPembayaran($dataTerbaru, $statusLunas, $statusGagal);

        echo json_encode([
            'success' => true,
            'status' => $statusTerbaru['status'],
            'paid' => $statusTerbaru['paid'],
            'failed' => $statusTerbaru['failed']
        ]);
    } catch (Throwable $e) {
        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode(['success' => false, 'message' => 'Gagal memeriksa status pembayaran.']);
    }

    exit;
}

/* =========================================================
   DATA PESANAN & METODE
========================================================= */

$total = (float) (
    $pesanan['pembayaran_jumlah']
    ?? $pesanan['total']
    ?? 0
);

$metode = trim(
    $pesanan['pembayaran_metode']
        ?? $pesanan['metode_pembayaran']
        ?? 'Belum ditentukan'
);

$isQRIS = stripos($metode, 'QRIS') !== false;

$isTransferBank = (
    stripos($metode, 'Transfer Bank') !== false
    || preg_match('/\bVA\b/i', $metode)
);

$isEwallet = stripos($metode, 'E-Wallet') !== false;

/* =========================================================
   BUAT TRANSAKSI MIDTRANS (SEKALI SAJA) + SINKRON STATUS
========================================================= */

$errorMidtrans = '';
$statusData = cekStatusPembayaran($pesanan, $statusLunas, $statusGagal);

if (!$statusData['paid'] && !$statusData['failed']) {

    // 1. Charge ke Midtrans jika data pembayaran belum ada
    if (trim((string) ($pesanan['qris_string'] ?? '')) === '') {

        try {
            $res = buatTransaksiMidtrans($pesanan, $metode, $total);

            if ($res === null) {
                $errorMidtrans = 'Metode pembayaran belum didukung.';
            } else {
                $json = json_encode($res);
                $trxStatus = strtolower((string) ($res->transaction_status ?? 'pending'));

                $stmt = $conn->prepare("
                    UPDATE pesanan
                    SET qris_string = ?, midtrans_transaction_status = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("ssi", $json, $trxStatus, $pesananId);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $ex) {
            error_log('Midtrans charge gagal: ' . $ex->getMessage());
            $errorMidtrans = 'Gagal membuat transaksi pembayaran. Silakan coba muat ulang halaman atau hubungi admin.';
        }
    }

    // 2. Tanya status terbaru ke Midtrans
    sinkronStatusMidtrans($conn, $pesananId, $invoice);

    // 3. Muat ulang data pesanan
    $pesanan = ambilPesanan($conn, $invoice, $userId) ?: $pesanan;
    $statusData = cekStatusPembayaran($pesanan, $statusLunas, $statusGagal);
}

$isPaid = $statusData['paid'];
$isFailed = $statusData['failed'];
$statusNormal = $statusData['status'];
if ($isPaid) {
    $_SESSION['keranjang'] = [];
}


$qrisString = trim((string) ($pesanan['qris_string'] ?? ''));

$paymentData = [];

if ($qrisString !== '') {
    $decoded = json_decode($qrisString, true);

    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $paymentData = $decoded;
    }
}

/* =========================================================
   DATA VIRTUAL ACCOUNT
========================================================= */

$vaNumber = trim((string) (
    $paymentData['va_number']
    ?? $pesanan['va_number']
    ?? $pesanan['nomor_va']
    ?? $pesanan['permata_va_number']
    ?? ''
));

$billKey = trim((string) ($paymentData['bill_key'] ?? $pesanan['bill_key'] ?? ''));

$billerCode = trim((string) ($paymentData['biller_code'] ?? $pesanan['biller_code'] ?? ''));

$bank = trim((string) ($paymentData['bank'] ?? $pesanan['bank'] ?? ''));

/* =========================================================
   FALLBACK FORMAT RESPONS MIDTRANS ASLI
========================================================= */

// VA bank biasa: va_numbers
if (
    $vaNumber === '' &&
    !empty($paymentData['va_numbers']) &&
    is_array($paymentData['va_numbers'])
) {
    $vaNumber = trim((string) ($paymentData['va_numbers'][0]['va_number'] ?? ''));
    $bank = trim((string) ($paymentData['va_numbers'][0]['bank'] ?? $bank));
}

// Permata VA
if ($vaNumber === '') {
    $vaNumber = trim((string) ($paymentData['permata_va_number'] ?? ''));

    if ($vaNumber !== '' && $bank === '') {
        $bank = 'permata';
    }
}

// Mandiri Bill Payment
if ($billKey === '') {
    $billKey = trim((string) ($paymentData['bill_key'] ?? ''));
}

if ($billerCode === '') {
    $billerCode = trim((string) ($paymentData['biller_code'] ?? ''));
}

if ($billKey !== '' && $bank === '') {
    $bank = 'mandiri';
}

/* =========================================================
   PAYMENT ID FALLBACK
========================================================= */

if ($vaNumber === '' && $billKey === '') {
    $paymentId = trim((string) ($pesanan['payment_id'] ?? ''));

    if ($paymentId !== '') {
        if ($billerCode !== '') {
            $billKey = $paymentId;
        } elseif (stripos($metode, 'Transfer Bank') !== false) {
            $vaNumber = $paymentId;
        }
    }
}

/* =========================================================
   QRIS DAN E-WALLET
========================================================= */

$qrImageUrl = validPaymentUrl(
    $paymentData['qr_url']
        ?? $paymentData['qr_code_url']
        ?? ''
);

$qrPayload = trim((string) (
    $paymentData['qr_string']
    ?? $paymentData['qr_payload']
    ?? $paymentData['payload']
    ?? ''
));

$deeplinkUrl = validPaymentUrl($paymentData['deeplink_url'] ?? '');

// Fallback membaca actions respons Core API.
if (isset($paymentData['actions']) && is_array($paymentData['actions'])) {

    foreach ($paymentData['actions'] as $action) {

        $actionName = strtolower(trim($action['name'] ?? ''));
        $actionUrl = validPaymentUrl($action['url'] ?? '');

        if ($actionName === 'generate-qr-code' && $qrImageUrl === '') {
            $qrImageUrl = $actionUrl;
        }

        if ($actionName === 'deeplink-redirect' && $deeplinkUrl === '') {
            $deeplinkUrl = $actionUrl;
        }
    }
}

// Untuk QRIS, utamakan qr_string (dirender di browser) bila tersedia.
if ($isQRIS && $qrPayload !== '') {
    $qrImageUrl = '';
}

/* =========================================================
   STATUS TAMPILAN
========================================================= */

if ($isPaid) {
    $statusLabel = 'Pembayaran Berhasil';
    $statusClass = 'success';
    $statusIcon = 'fa-circle-check';
} elseif ($isFailed) {
    $statusLabel = 'Pembayaran Tidak Berhasil';
    $statusClass = 'failed';
    $statusIcon = 'fa-circle-xmark';
} else {
    $statusLabel = 'Menunggu Pembayaran';
    $statusClass = 'pending';
    $statusIcon = 'fa-clock';
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Menunggu Pembayaran - Toku Coffee</title>

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --primary: #527853;
            --primary-dark: #3e6040;
            --primary-light: #edf4eb;
            --accent: #c68b3c;
            --background: #f5f7f2;
            --white: #fff;
            --text: #29332a;
            --muted: #899187;
            --border: #e8ece5;
            --success: #27834a;
            --danger: #d64d4d;
            --warning: #c68b3c;
            --shadow: 0 12px 35px rgba(35, 55, 35, .07);
        }

        * {
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--background);
            color: var(--text);
        }

        button,
        a {
            -webkit-tap-highlight-color: transparent;
        }

        .page {
            width: 100%;
            min-height: 100vh;
            padding: 40px 18px;
        }

        .container {
            width: 100%;
            max-width: 780px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 24px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--primary);
            font-size: 18px;
            font-weight: 800;
            letter-spacing: .5px;
        }

        .brand-icon {
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            color: white;
            background: var(--primary);
            border-radius: 12px;
        }

        .secure {
            color: var(--muted);
            font-size: 11px;
        }

        .main-card {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 20px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .hero {
            padding: 35px 22px 28px;
            text-align: center;
            border-bottom: 1px solid var(--border);
        }

        .status-icon {
            width: 82px;
            height: 82px;
            display: grid;
            place-items: center;
            margin: 0 auto 17px;
            border-radius: 50%;
            font-size: 35px;
        }

        .status-icon.pending {
            color: var(--warning);
            background: #fff5e6;
        }

        .status-icon.success {
            color: var(--success);
            background: #eaf7ed;
        }

        .status-icon.failed {
            color: var(--danger);
            background: #fff0f0;
        }

        .hero h1 {
            margin: 0 0 9px;
            font-size: clamp(19px, 4vw, 24px);
        }

        .hero p {
            max-width: 480px;
            margin: auto;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
        }

        .content {
            padding: 27px;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0 0 16px;
            font-size: 15px;
        }

        .order-box {
            padding: 19px;
            background: #f8faf6;
            border: 1px solid var(--border);
            border-radius: 14px;
        }

        .invoice-label {
            color: var(--muted);
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 1px;
        }

        .invoice {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-top: 8px;
            font-size: 13px;
            font-weight: 700;
        }

        .invoice span {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .copy-btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            flex-shrink: 0;
            min-height: 35px;
            padding: 8px 12px;
            color: var(--primary);
            background: white;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 11px;
            cursor: pointer;
        }

        .copy-btn:hover {
            color: white;
            background: var(--primary);
        }

        .amount {
            margin-top: 20px;
            padding-top: 17px;
            border-top: 1px dashed #dce3d8;
        }

        .amount small {
            color: var(--muted);
            font-size: 11px;
        }

        .amount h2 {
            margin: 5px 0 0;
            color: var(--primary);
            font-size: clamp(23px, 5vw, 29px);
            overflow-wrap: anywhere;
        }

        .details {
            margin-top: 22px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid var(--border);
            font-size: 12px;
        }

        .detail-row:last-child {
            border-bottom: 0;
        }

        .detail-row>span:first-child {
            color: var(--muted);
        }

        .detail-row strong {
            max-width: 65%;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 11px;
            border-radius: 30px;
            font-size: 10px;
        }

        .status-badge.pending {
            color: #a56c1c;
            background: #fff3dd;
        }

        .status-badge.success {
            color: var(--success);
            background: #e8f6eb;
        }

        .status-badge.failed {
            color: var(--danger);
            background: #fff0f0;
        }

        .instruction {
            margin-top: 24px;
            padding: 21px;
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
        }

        .instruction h3 {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0 0 14px;
            font-size: 14px;
        }

        .instruction p {
            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
            overflow-wrap: anywhere;
        }

        .qris-area {
            text-align: center;
        }

        .qris-area h3 {
            justify-content: center;
        }

        .qris-image {
            display: block;
            width: 230px;
            max-width: 100%;
            height: auto;
            margin: 18px auto;
            padding: 10px;
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        #qrcode {
            width: fit-content;
            max-width: 100%;
            margin: 18px auto;
            padding: 10px;
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        #qrcode img,
        #qrcode canvas {
            display: block;
            max-width: 100%;
            height: auto;
        }

        .payment-value {
            margin-top: 14px;
            padding: 17px;
            background: #f6f8f3;
            border-radius: 11px;
            text-align: center;
            overflow-wrap: anywhere;
        }

        .payment-value small {
            display: block;
            color: var(--muted);
            font-size: 10px;
            line-height: 1.7;
        }

        .payment-value strong {
            display: block;
            margin: 8px 0;
            color: var(--primary);
            font-size: clamp(17px, 4vw, 22px);
            overflow-wrap: anywhere;
        }

        .steps {
            padding: 0;
            margin: 20px 0 0;
            list-style: none;
        }

        .steps li {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            margin-bottom: 13px;
            font-size: 12px;
            line-height: 1.7;
        }

        .step-number {
            width: 25px;
            height: 25px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            color: white;
            background: var(--primary);
            border-radius: 50%;
            font-size: 10px;
            font-weight: 700;
        }

        .waiting-note {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-top: 20px;
            padding: 14px;
            color: #846126;
            background: #fff8e9;
            border-radius: 10px;
            font-size: 11px;
            line-height: 1.7;
        }

        .waiting-note i {
            flex-shrink: 0;
            margin-top: 3px;
        }

        .error-note {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-top: 20px;
            padding: 14px;
            color: #a63a3a;
            background: #fff0f0;
            border-radius: 10px;
            font-size: 11px;
            line-height: 1.7;
        }

        .error-note i {
            flex-shrink: 0;
            margin-top: 3px;
        }

        .sandbox-note {
            margin-top: 14px;
            padding: 14px;
            color: #3e6040;
            background: var(--primary-light);
            border-radius: 10px;
            font-size: 11px;
            line-height: 1.7;
            text-align: center;
        }

        .actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 24px;
        }

        .btn {
            width: 100%;
            min-height: 46px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 9px;
            padding: 12px 16px;
            border: 0;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-primary {
            color: white;
            background: var(--primary);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
        }

        .btn-secondary {
            color: var(--primary);
            background: var(--primary-light);
        }

        .btn:disabled {
            opacity: .6;
            cursor: wait;
        }

        .footer {
            margin-top: 23px;
            color: var(--muted);
            font-size: 10px;
            line-height: 1.8;
            text-align: center;
        }

        @media(max-width: 600px) {
            .page {
                padding: 20px 12px;
            }

            .header {
                margin-bottom: 17px;
            }

            .brand {
                font-size: 14px;
            }

            .brand-icon {
                width: 36px;
                height: 36px;
            }

            .secure {
                font-size: 9px;
            }

            .hero {
                padding: 26px 15px 22px;
            }

            .status-icon {
                width: 70px;
                height: 70px;
                font-size: 29px;
            }

            .hero p {
                font-size: 11px;
            }

            .content {
                padding: 18px 14px;
            }

            .order-box {
                padding: 14px;
            }

            .invoice {
                font-size: 11px;
            }

            .amount h2 {
                font-size: 23px;
            }

            .detail-row {
                font-size: 11px;
            }

            .instruction {
                padding: 15px;
            }

            .qris-image {
                width: 210px;
            }
        }

        @media(max-width: 380px) {
            .page {
                padding: 14px 9px;
            }

            .content {
                padding: 15px 11px;
            }

            .brand {
                font-size: 12px;
            }

            .secure {
                font-size: 8px;
            }

            .invoice {
                font-size: 10px;
            }

            .copy-btn {
                padding: 7px 9px;
                font-size: 10px;
            }

            .amount h2 {
                font-size: 20px;
            }

            .instruction {
                padding: 12px;
            }
        }
    </style>

</head>

<body>

    <div class="page">

        <div class="container">

            <header class="header">

                <div class="brand">
                    <div class="brand-icon">
                        <i class="fa-solid fa-mug-hot"></i>
                    </div>
                    TO'KU COFFEE
                </div>

                <div class="secure">
                    <i class="fa-solid fa-shield-halved"></i>
                    Secure Payment
                </div>

            </header>

            <main class="main-card">

                <!-- STATUS -->

                <section class="hero">

                    <div class="status-icon <?= e($statusClass) ?>" id="statusIcon">
                        <i class="fa-solid <?= e($statusIcon) ?>"></i>
                    </div>

                    <h1 id="statusTitle">
                        <?= e($statusLabel) ?>
                    </h1>

                    <p id="statusDescription">

                        <?php if ($isPaid): ?>

                            Pembayaran kamu sudah berhasil dikonfirmasi.
                            Terima kasih telah memesan di Toku Coffee!

                        <?php elseif ($isFailed): ?>

                            Pembayaran belum berhasil.
                            Silakan periksa transaksi atau hubungi admin.

                        <?php else: ?>

                            Pesanan kamu sudah tersimpan.
                            Silakan selesaikan pembayaran sesuai instruksi berikut.

                        <?php endif; ?>

                    </p>

                </section>

                <div class="content">

                    <!-- RINGKASAN -->

                    <h2 class="section-title">
                        <i class="fa-solid fa-receipt"></i>
                        Ringkasan Pembayaran
                    </h2>

                    <div class="order-box">

                        <div class="invoice-label">
                            NOMOR INVOICE
                        </div>

                        <div class="invoice">

                            <span id="invoiceText">
                                <?= e($pesanan['invoice']) ?>
                            </span>

                            <button
                                type="button"
                                class="copy-btn"
                                onclick="copyText(document.getElementById('invoiceText').textContent.trim())">

                                <i class="fa-regular fa-copy"></i>
                                Salin

                            </button>

                        </div>

                        <div class="amount">

                            <small>Total pembayaran</small>

                            <h2><?= rupiah($total) ?></h2>

                        </div>

                    </div>

                    <!-- DETAIL -->

                    <div class="details">

                        <div class="detail-row">
                            <span>Metode Pembayaran</span>
                            <strong><?= e($metode) ?></strong>
                        </div>

                        <div class="detail-row">
                            <span>Nomor Pesanan</span>
                            <strong>#<?= $pesananId ?></strong>
                        </div>

                        <div class="detail-row">
                            <span>Status Pembayaran</span>

                            <strong>
                                <span class="status-badge <?= e($statusClass) ?>" id="statusBadge">
                                    <i class="fa-solid <?= e($statusIcon) ?>"></i>
                                    <?= e($statusLabel) ?>
                                </span>
                            </strong>
                        </div>

                    </div>

                    <!-- INSTRUKSI PEMBAYARAN -->

                    <?php if (!$isPaid && !$isFailed): ?>

                        <?php if ($errorMidtrans !== ''): ?>

                            <div class="error-note">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                <div><?= e($errorMidtrans) ?></div>
                            </div>

                        <?php endif; ?>

                        <section class="instruction">

                            <?php if ($isQRIS): ?>

                                <div class="qris-area">

                                    <h3>
                                        <i class="fa-solid fa-qrcode"></i>
                                        Scan QRIS untuk Membayar
                                    </h3>

                                    <p>
                                        Buka aplikasi pembayaran yang mendukung QRIS,
                                        lalu scan kode pembayaran berikut.
                                    </p>

                                    <?php if ($qrImageUrl !== ''): ?>

                                        <img
                                            src="<?= e($qrImageUrl) ?>"
                                            alt="QRIS Toku Coffee"
                                            class="qris-image"
                                            referrerpolicy="no-referrer">

                                    <?php elseif ($qrPayload !== ''): ?>

                                        <div id="qrcode"></div>

                                    <?php else: ?>

                                        <div class="payment-value">
                                            <strong>QRIS belum tersedia</strong>
                                            <small>
                                                Data QRIS tidak ditemukan dalam respons pembayaran.
                                                Silakan hubungi admin dengan invoice ini.
                                            </small>
                                        </div>

                                    <?php endif; ?>

                                    <p>
                                        Pastikan nominal pembayaran sesuai dengan total pesanan.
                                    </p>

                                </div>

                            <?php elseif ($isTransferBank): ?>

                                <h3>
                                    <i class="fa-solid fa-building-columns"></i>
                                    Instruksi Transfer Bank
                                </h3>

                                <?php if ($vaNumber !== ''): ?>

                                    <div class="payment-value">

                                        <small>
                                            Nomor Virtual Account
                                            <?= $bank !== '' ? ' - ' . e(strtoupper($bank)) : '' ?>
                                        </small>

                                        <strong id="paymentNumber">
                                            <?= e($vaNumber) ?>
                                        </strong>

                                        <button
                                            type="button"
                                            class="copy-btn"
                                            onclick="copyText(document.getElementById('paymentNumber').textContent.trim())">

                                            <i class="fa-regular fa-copy"></i>
                                            Salin Nomor VA

                                        </button>

                                    </div>

                                <?php elseif ($billKey !== ''): ?>

                                    <div class="payment-value">

                                        <?php if ($billerCode !== ''): ?>

                                            <small>Kode Perusahaan</small>
                                            <strong id="billerCode">
                                                <?= e($billerCode) ?>
                                            </strong>

                                        <?php endif; ?>

                                        <small>Bill Key / Kode Pembayaran</small>

                                        <strong id="paymentNumber">
                                            <?= e($billKey) ?>
                                        </strong>

                                        <button
                                            type="button"
                                            class="copy-btn"
                                            onclick="copyText(document.getElementById('paymentNumber').textContent.trim())">

                                            <i class="fa-regular fa-copy"></i>
                                            Salin Bill Key

                                        </button>

                                    </div>

                                <?php else: ?>

                                    <div class="payment-value">
                                        <strong>Nomor pembayaran belum tersedia</strong>
                                        <small>
                                            Nomor VA atau kode pembayaran tidak ditemukan.
                                            Hubungi admin dengan invoice <?= e($invoice) ?>.
                                        </small>
                                    </div>

                                <?php endif; ?>

                                <ol class="steps">

                                    <li>
                                        <span class="step-number">1</span>
                                        Buka aplikasi mobile banking atau ATM.
                                    </li>

                                    <li>
                                        <span class="step-number">2</span>
                                        Pilih menu Transfer atau Virtual Account.
                                    </li>

                                    <li>
                                        <span class="step-number">3</span>
                                        Masukkan nomor pembayaran yang ditampilkan.
                                    </li>

                                    <li>
                                        <span class="step-number">4</span>
                                        Periksa nominal dan selesaikan pembayaran.
                                    </li>

                                </ol>

                            <?php elseif ($isEwallet): ?>

                                <h3>
                                    <i class="fa-solid fa-wallet"></i>
                                    Instruksi E-Wallet
                                </h3>

                                <?php if ($qrImageUrl !== ''): ?>

                                    <div class="qris-area">

                                        <p>
                                            Scan QR menggunakan aplikasi pembayaran yang tersedia.
                                        </p>

                                        <img
                                            src="<?= e($qrImageUrl) ?>"
                                            alt="QR E-Wallet"
                                            class="qris-image"
                                            referrerpolicy="no-referrer">

                                    </div>

                                <?php endif; ?>

                                <?php if ($deeplinkUrl !== ''): ?>

                                    <a
                                        href="<?= e($deeplinkUrl) ?>"
                                        class="btn btn-primary"
                                        style="margin-top:15px">

                                        <i class="fa-solid fa-mobile-screen-button"></i>
                                        Buka Aplikasi Pembayaran

                                    </a>

                                <?php endif; ?>

                                <?php if ($qrImageUrl === '' && $deeplinkUrl === ''): ?>

                                    <div class="payment-value">

                                        <strong>Instruksi E-Wallet belum tersedia</strong>

                                        <small>
                                            Data QR atau tautan pembayaran tidak ditemukan.
                                            Hubungi admin dengan invoice <?= e($invoice) ?>.
                                        </small>

                                    </div>

                                <?php endif; ?>

                                <p>
                                    Ikuti instruksi pada aplikasi pembayaran sampai transaksi selesai.
                                </p>

                            <?php else: ?>

                                <h3>
                                    <i class="fa-solid fa-wallet"></i>
                                    Instruksi Pembayaran
                                </h3>

                                <p>
                                    Metode pembayaran <?= e($metode) ?> belum memiliki
                                    instruksi yang dapat ditampilkan.
                                    Silakan hubungi admin.
                                </p>

                            <?php endif; ?>

                        </section>

                        <?php if (!MIDTRANS_IS_PRODUCTION): ?>

                            <div class="sandbox-note">
                                <i class="fa-solid fa-flask"></i>
                                Mode <strong>Sandbox</strong>: bayar lewat
                                <a href="https://simulator.sandbox.midtrans.com/" target="_blank" rel="noopener">
                                    Midtrans Payment Simulator
                                </a>
                                dengan memasukkan nomor VA / QR di atas.
                            </div>

                        <?php endif; ?>

                        <div class="waiting-note">

                            <i class="fa-solid fa-circle-info"></i>

                            <div>
                                Halaman ini memeriksa status pembayaran secara otomatis
                                setiap 5 detik. Jangan melakukan pembayaran dua kali.
                            </div>

                        </div>

                    <?php endif; ?>

                    <!-- TOMBOL -->

                    <div class="actions">

                        <?php if ($isPaid): ?>

                            <a
                                href="akun-pelanggan.php"
                                class="btn btn-primary">

                                <i class="fa-solid fa-receipt"></i>
                                Lihat Riwayat Pesanan

                            </a>

                        <?php elseif ($isFailed): ?>

                            <a
                                href="akun-pelanggan.php"
                                class="btn btn-primary">

                                <i class="fa-solid fa-list"></i>
                                Lihat Riwayat Pesanan

                            </a>

                        <?php else: ?>

                            <button
                                type="button"
                                class="btn btn-primary"
                                id="checkButton"
                                onclick="checkPaymentStatus()">

                                <i class="fa-solid fa-rotate"></i>
                                Cek Status Pembayaran

                            </button>

                            <a
                                href="akun-pelanggan.php"
                                class="btn btn-secondary">

                                <i class="fa-solid fa-arrow-left"></i>
                                Kembali ke Akun Pelanggan

                            </a>

                        <?php endif; ?>

                    </div>

                </div>

            </main>

            <footer class="footer">
                &copy; <?= date('Y') ?> TO'KU COFFEE.
                Fresh Coffee, Better Moments.
            </footer>

        </div>

    </div>

    <!-- QR CODE LIBRARY -->

    <?php if (!$isPaid && !$isFailed && $isQRIS && $qrPayload !== ''): ?>

        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

        <script>
            const qrPayload = <?= json_encode(
                                    $qrPayload,
                                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                                ) ?>;

            if (document.getElementById('qrcode') && typeof QRCode !== 'undefined') {
                new QRCode(
                    document.getElementById('qrcode'), {
                        text: qrPayload,
                        width: 230,
                        height: 230,
                        correctLevel: QRCode.CorrectLevel.M
                    }
                );
            }
        </script>

    <?php endif; ?>

    <script>
        const invoice = <?= json_encode(
                            $invoice,
                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                        ) ?>;

        let isChecking = false;
        let paymentCheckTimer = null;

        /* =========================================
           SALIN TEKS
        ========================================= */

        async function copyText(value) {

            value = String(value || '').trim();

            if (!value) {
                alert('Tidak ada teks untuk disalin.');
                return;
            }

            try {

                if (navigator.clipboard && window.isSecureContext) {

                    await navigator.clipboard.writeText(value);

                } else {

                    const input = document.createElement('textarea');

                    input.value = value;
                    input.style.position = 'fixed';
                    input.style.opacity = '0';

                    document.body.appendChild(input);

                    input.select();

                    const berhasil = document.execCommand('copy');

                    input.remove();

                    if (!berhasil) {
                        throw new Error('Salin gagal.');
                    }
                }

                alert('Berhasil disalin!');

            } catch (error) {

                console.error(error);
                alert('Tidak dapat menyalin teks.');
            }
        }

        /* =========================================
           CEK STATUS PEMBAYARAN
        ========================================= */

        async function checkPaymentStatus() {

            if (isChecking) {
                return;
            }

            isChecking = true;

            const button = document.getElementById('checkButton');

            if (button) {

                button.disabled = true;

                button.innerHTML = `
                <i class="fa-solid fa-spinner fa-spin"></i>
                Memeriksa Pembayaran...
            `;
            }

            try {

                const response = await fetch(
                    'menunggu-pembayaran.php?ajax=status&invoice=' +
                    encodeURIComponent(invoice), {
                        method: 'GET',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Accept': 'application/json'
                        }
                    }
                );

                if (!response.ok) {
                    throw new Error('Gagal mengambil status pembayaran.');
                }

                const result = await response.json();

                if (!result.success) {
                    throw new Error(
                        result.message || 'Status pembayaran tidak tersedia.'
                    );
                }

                if (result.paid || result.failed) {
                    if (paymentCheckTimer) {
                        clearInterval(paymentCheckTimer);
                        paymentCheckTimer = null;
                    }
                    window.location.reload();
                    return;
                }

            } catch (error) {

                console.error('Pengecekan status Midtrans:', error);

            } finally {

                isChecking = false;

                if (button && document.body.contains(button)) {

                    button.disabled = false;

                    button.innerHTML = `
                    <i class="fa-solid fa-rotate"></i>
                    Cek Status Pembayaran
                `;
                }
            }
        }

        <?php if (!$isPaid && !$isFailed): ?>

            // Cek pertama setelah halaman siap, lalu ulangi setiap 5 detik.
            checkPaymentStatus();
            paymentCheckTimer = setInterval(checkPaymentStatus, 5000);

        <?php endif; ?>
    </script>

</body>

</html>
