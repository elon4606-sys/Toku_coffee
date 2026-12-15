<?php

require_once "../config/koneksi.php";
require_once "../config/session.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header("Location: ../login/login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

$invoice = trim($_GET['invoice'] ?? '');

if ($invoice === '') {
    header("Location: riwayat-pesanan.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT
        id,
        invoice,
        status,
        status_pembayaran,
        midtrans_transaction_status
    FROM pesanan
    WHERE invoice = ?
      AND user_id = ?
    LIMIT 1
");

$stmt->bind_param("si", $invoice, $userId);
$stmt->execute();

$result = $stmt->get_result();
$pesanan = $result->fetch_assoc();

$stmt->close();

if (!$pesanan) {
    header("Location: riwayat-pesanan.php?error=pesanan_tidak_ditemukan");
    exit;
}

$statusBayar = strtolower(trim($pesanan['status_pembayaran'] ?? ''));
$statusMidtrans = strtolower(trim($pesanan['midtrans_transaction_status'] ?? ''));

if (
    in_array($statusBayar, ['lunas', 'paid', 'success'], true) ||
    in_array($statusMidtrans, ['settlement', 'capture'], true)
) {
    header("Location: detail-pesanan.php?id=" . (int) $pesanan['id']);
    exit;
}

// Simpan invoice yang akan dibayar kembali.
$_SESSION['checkout']['invoice'] = $invoice;
$_SESSION['midtrans_retry_invoice'] = $invoice;

header("Location: pembayaran.php?invoice=" . urlencode($invoice));
exit;
