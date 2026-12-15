<?php
require_once dirname(__DIR__) . '/config/koneksi.php';
require_once dirname(__DIR__) . '/config/midtrans.php';

header('Content-Type: application/json; charset=utf-8');

function midtransReply(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['success' => $status === 200, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    midtransReply(405, 'Method not allowed');
}

$notification = json_decode(file_get_contents('php://input'), true);
if (!is_array($notification)) {
    midtransReply(400, 'Invalid notification');
}

$orderId = trim((string)($notification['order_id'] ?? ''));
$statusCode = trim((string)($notification['status_code'] ?? ''));
$grossAmount = trim((string)($notification['gross_amount'] ?? ''));
$signature = trim((string)($notification['signature_key'] ?? ''));
$transactionId = trim((string)($notification['transaction_id'] ?? ''));
$transactionStatus = trim((string)($notification['transaction_status'] ?? ''));
$fraudStatus = strtolower(trim((string)($notification['fraud_status'] ?? '')));

if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $signature === '') {
    midtransReply(400, 'Incomplete notification');
}

if (strpos(MIDTRANS_SIGNATURE_KEY, 'GANTI_') === 0) {
    error_log('Midtrans Signature Secret Key belum dikonfigurasi.');
    midtransReply(500, 'Notification signature key is not configured');
}

$expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . MIDTRANS_SIGNATURE_KEY);
if (!hash_equals($expectedSignature, $signature)) {
    midtransReply(403, 'Invalid signature');
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT id, total, status, status_pembayaran, stok_dikembalikan FROM pesanan WHERE invoice = ? LIMIT 1 FOR UPDATE");
    if (!$stmt) throw new Exception('Gagal menyiapkan pencarian pesanan.');
    $stmt->bind_param('s', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) throw new Exception('Pesanan tidak ditemukan.');

    $dbAmount = number_format((float)$order['total'], 2, '.', '');
    $noticeAmount = number_format((float)$grossAmount, 2, '.', '');
    if ($dbAmount !== $noticeAmount) throw new Exception('Nominal pembayaran tidak sesuai.');

    $orderPk = (int)$order['id'];
    $oldPaymentStatus = (string)$order['status_pembayaran'];
    $oldOrderStatus = (string)$order['status'];
    $stockReturned = (int)$order['stok_dikembalikan'];

    $paid = ($transactionStatus === 'settlement') || ($transactionStatus === 'capture' && $fraudStatus === 'accept');
    $failed = in_array($transactionStatus, ['deny', 'cancel', 'expire'], true);
    $newPaymentStatus = $oldPaymentStatus;
    $newOrderStatus = $oldOrderStatus;

    if ($oldPaymentStatus === 'Lunas') {
        $newPaymentStatus = 'Lunas';
    } elseif ($paid) {
        if ($stockReturned === 1) {
            $conn->rollback();
            error_log('Midtrans: pembayaran masuk setelah stok dikembalikan. Perlu pemeriksaan manual. Invoice: ' . $orderId);
            midtransReply(200, 'Late payment requires manual review');
        }
        $newPaymentStatus = 'Lunas';
        if ($oldOrderStatus === 'Menunggu') $newOrderStatus = 'Diproses';
    } elseif ($failed) {
        if (!in_array($oldPaymentStatus, ['Gagal', 'Kedaluwarsa'], true)) {
            $newPaymentStatus = ($transactionStatus === 'expire') ? 'Kedaluwarsa' : 'Gagal';
            if ($oldOrderStatus === 'Menunggu') $newOrderStatus = 'Dibatalkan';

            if ($stockReturned === 0) {
                $detail = $conn->prepare('SELECT produk_id, jumlah FROM detail_pesanan WHERE pesanan_id = ?');
                if (!$detail) throw new Exception('Gagal mengambil detail produk.');
                $detail->bind_param('i', $orderPk);
                $detail->execute();
                $rows = $detail->get_result();
                $restore = $conn->prepare('UPDATE produk SET stok = stok + ? WHERE id = ?');
                if (!$restore) throw new Exception('Gagal menyiapkan pengembalian stok.');
                while ($item = $rows->fetch_assoc()) {
                    $qty = (int)$item['jumlah'];
                    $productId = (int)$item['produk_id'];
                    $restore->bind_param('ii', $qty, $productId);
                    if (!$restore->execute()) throw new Exception('Gagal mengembalikan stok produk.');
                }
                $restore->close();
                $detail->close();

                $mark = $conn->prepare('UPDATE pesanan SET stok_dikembalikan = 1 WHERE id = ?');
                if (!$mark) throw new Exception('Gagal menandai pengembalian stok.');
                $mark->bind_param('i', $orderPk);
                if (!$mark->execute()) throw new Exception('Gagal menyimpan status pengembalian stok.');
                $mark->close();
            }
        }
    } elseif (!in_array($oldPaymentStatus, ['Gagal', 'Kedaluwarsa', 'Lunas'], true)) {
        $newPaymentStatus = 'Menunggu';
        $newOrderStatus = 'Menunggu';
    }

    $update = $conn->prepare('UPDATE pesanan SET status_pembayaran = ?, status = ?, midtrans_transaction_id = ?, midtrans_transaction_status = ? WHERE id = ?');
    if (!$update) throw new Exception('Gagal menyiapkan pembaruan pesanan.');
    $update->bind_param('ssssi', $newPaymentStatus, $newOrderStatus, $transactionId, $transactionStatus, $orderPk);
    if (!$update->execute()) throw new Exception('Gagal memperbarui pesanan.');
    $update->close();

    if ($newPaymentStatus === 'Lunas') $paymentStatus = 'Dibayar';
    elseif (in_array($newPaymentStatus, ['Gagal', 'Kedaluwarsa'], true)) $paymentStatus = 'Gagal';
    elseif ($newPaymentStatus === 'Dikembalikan') $paymentStatus = 'Dikembalikan';
    else $paymentStatus = 'Menunggu';

    $updatePayment = $conn->prepare("UPDATE pembayaran SET status = ?, tanggal_pembayaran = IF(? = 'Dibayar', NOW(), tanggal_pembayaran) WHERE pesanan_id = ?");
    if (!$updatePayment) throw new Exception('Gagal menyiapkan sinkronisasi pembayaran.');
    $updatePayment->bind_param('ssi', $paymentStatus, $paymentStatus, $orderPk);
    if (!$updatePayment->execute()) throw new Exception('Gagal memperbarui tabel pembayaran.');
    $updatePayment->close();

    if (function_exists('ftSetelahStatusPesanan')) {
        ftSetelahStatusPesanan($conn, $orderPk, $newOrderStatus);
    }

    $conn->commit();
    midtransReply(200, 'Notification processed');
} catch (Throwable $e) {
    if ($conn->errno === 0) { /* no-op: rollback below is safe for active transaction */
    }
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    error_log('Midtrans notification error: ' . $e->getMessage());
    midtransReply(500, 'Notification processing failed');
}
