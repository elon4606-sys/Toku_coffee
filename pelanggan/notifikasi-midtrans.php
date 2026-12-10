
<?php

require_once dirname(__DIR__) . '/config/koneksi.php';
require_once dirname(__DIR__) . '/config/midtrans.php';

header('Content-Type: application/json; charset=utf-8');

function responseMidtrans($code, $message)
{
    http_response_code($code);

    echo json_encode([
        'success' => $code === 200,
        'message' => $message
    ]);

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responseMidtrans(405, 'Method not allowed');
}

$body = file_get_contents('php://input');
$notification = json_decode($body, true);

if (!is_array($notification)) {
    responseMidtrans(400, 'Invalid notification');
}

$orderId = $notification['order_id'] ?? '';
$statusCode = $notification['status_code'] ?? '';
$grossAmount = $notification['gross_amount'] ?? '';
$signature = $notification['signature_key'] ?? '';

$transactionId = $notification['transaction_id'] ?? '';
$transactionStatus = $notification['transaction_status'] ?? '';
$fraudStatus = $notification['fraud_status'] ?? '';


if (
    $orderId === '' ||
    $statusCode === '' ||
    $grossAmount === '' ||
    $signature === ''
) {
    responseMidtrans(400, 'Incomplete notification');
}

$expectedSignature = hash(
    'sha512',
    $orderId . $statusCode . $grossAmount . MIDTRANS_SERVER_KEY
);

if (!hash_equals($expectedSignature, $signature)) {
    responseMidtrans(403, 'Invalid signature');
}

try {

    $conn->begin_transaction();

    $stmt = $conn->prepare("
    SELECT
        id,
        total,
        status,
        status_pembayaran,
        stok_dikembalikan
    FROM pesanan
    WHERE invoice = ?
    LIMIT 1
    FOR UPDATE
");

    if (!$stmt) {
        throw new Exception('Gagal menyiapkan pencarian pesanan.');
    }

    $stmt->bind_param("s", $orderId);
    $stmt->execute();

    $pesanan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pesanan) {
        throw new Exception('Pesanan tidak ditemukan.');
    }


    $totalDatabase = number_format(
        (float) $pesanan['total'],
        2,
        '.',
        ''
    );

    $totalNotifikasi = number_format(
        (float) $grossAmount,
        2,
        '.',
        ''
    );

    if ($totalDatabase !== $totalNotifikasi) {
        throw new Exception('Nominal pembayaran tidak sesuai.');
    }

    $pesananId = (int) $pesanan['id'];
    $statusLama = $pesanan['status_pembayaran'];
    $statusPesananLama = $pesanan['status'];
    $stokDikembalikan = (int) $pesanan['stok_dikembalikan'];


    $statusPembayaran = $statusLama;
    $statusPesanan = $statusPesananLama;

    $transaksiBerhasil = (
        $transactionStatus === 'settlement' ||
        (
            $transactionStatus === 'capture' &&
            $fraudStatus === 'accept'
        )
    );

    $transaksiGagal = in_array(
        $transactionStatus,
        ['deny', 'cancel', 'expire'],
        true
    );


    if ($statusLama === 'Lunas') {

        $statusPembayaran = 'Lunas';
    } elseif ($transaksiBerhasil) {


        if ($stokDikembalikan === 1) {

            $conn->rollback();

            error_log(
                'Midtrans: pembayaran berhasil terlambat dan stok sudah dikembalikan. Invoice: ' .
                    $orderId
            );

            responseMidtrans(
                200,
                'Late payment requires manual review'
            );
        }

        $statusPembayaran = 'Lunas';

        if ($statusPesananLama === 'Menunggu') {
            $statusPesanan = 'Diproses';
        }
    } elseif ($transaksiGagal) {


        if (
            $statusLama !== 'Gagal' &&
            $statusLama !== 'Kedaluwarsa'
        ) {

            $statusPembayaran = (
                $transactionStatus === 'expire'
                ? 'Kedaluwarsa'
                : 'Gagal'
            );

            if ($statusPesananLama === 'Menunggu') {
                $statusPesanan = 'Dibatalkan';
            }


            if ($stokDikembalikan === 0) {

                $stmtDetail = $conn->prepare("
                SELECT produk_id, jumlah
                FROM detail_pesanan
                WHERE pesanan_id = ?
            ");

                if (!$stmtDetail) {
                    throw new Exception(
                        'Gagal mengambil detail produk.'
                    );
                }

                $stmtDetail->bind_param("i", $pesananId);
                $stmtDetail->execute();

                $resultDetail = $stmtDetail->get_result();

                $stmtTambahStok = $conn->prepare("
                UPDATE produk
                SET stok = stok + ?
                WHERE id = ?
            ");

                if (!$stmtTambahStok) {
                    throw new Exception(
                        'Gagal menyiapkan pengembalian stok.'
                    );
                }

                while ($detail = $resultDetail->fetch_assoc()) {

                    $produkId = (int) $detail['produk_id'];
                    $jumlah = (int) $detail['jumlah'];

                    $stmtTambahStok->bind_param(
                        "ii",
                        $jumlah,
                        $produkId
                    );

                    if (!$stmtTambahStok->execute()) {
                        throw new Exception(
                            'Gagal mengembalikan stok produk.'
                        );
                    }
                }

                $stmtTambahStok->close();
                $stmtDetail->close();

                $stmtRestore = $conn->prepare("
                UPDATE pesanan
                SET stok_dikembalikan = 1
                WHERE id = ?
            ");

                if (!$stmtRestore) {
                    throw new Exception(
                        'Gagal memperbarui status pengembalian stok.'
                    );
                }

                $stmtRestore->bind_param("i", $pesananId);

                if (!$stmtRestore->execute()) {
                    throw new Exception(
                        'Gagal menyimpan status pengembalian stok.'
                    );
                }

                $stmtRestore->close();
            }
        }
    } else {

        if (
            $statusLama !== 'Gagal' &&
            $statusLama !== 'Kedaluwarsa' &&
            $statusLama !== 'Lunas'
        ) {
            $statusPembayaran = 'Menunggu';
            $statusPesanan = 'Menunggu';
        }
    }


    // Perbarui status transaksi
    $stmtUpdate = $conn->prepare("
        UPDATE pesanan
        SET status_pembayaran = ?,
            status = ?,
            midtrans_transaction_id = ?,
            midtrans_transaction_status = ?
        WHERE id = ?
    ");

    $stmtUpdate->bind_param(
        "ssssi",
        $statusPembayaran,
        $statusPesanan,
        $transactionId,
        $transactionStatus,
        $pesananId
    );

    if (!$stmtUpdate->execute()) {
        throw new Exception('Gagal memperbarui status pesanan.');
    }

    $stmtUpdate->close();


    if ($statusPembayaran === 'Lunas') {
        $statusPembayaranDB = 'Dibayar';
    } elseif (
        in_array(
            $statusPembayaran,
            ['Gagal', 'Kedaluwarsa'],
            true
        )
    ) {
        $statusPembayaranDB = 'Gagal';
    } elseif ($statusPembayaran === 'Dikembalikan') {
        $statusPembayaranDB = 'Dikembalikan';
    } else {
        $statusPembayaranDB = 'Menunggu';
    }

    $stmtUpdatePembayaran = $conn->prepare("
    UPDATE pembayaran
    SET status = ?,
        tanggal_pembayaran = IF(
            ? = 'Dibayar',
            NOW(),
            tanggal_pembayaran
        )
    WHERE pesanan_id = ?
");

    if (!$stmtUpdatePembayaran) {
        throw new Exception(
            'Gagal menyiapkan sinkronisasi pembayaran.'
        );
    }

    $stmtUpdatePembayaran->bind_param(
        "ssi",
        $statusPembayaranDB,
        $statusPembayaranDB,
        $pesananId
    );

    if (!$stmtUpdatePembayaran->execute()) {
        throw new Exception(
            'Gagal memperbarui status tabel pembayaran.'
        );
    }

    $stmtUpdatePembayaran->close();

    /* Integrasi inventaris & keuangan otomatis */
    if (function_exists('ftSetelahStatusPesanan')) {
        ftSetelahStatusPesanan($conn, $pesananId, $statusPesanan);
    }

    $conn->commit();

    responseMidtrans(200, 'Notification processed');
} catch (Throwable $e) {

    $conn->rollback();

    error_log(
        'Midtrans notification error: ' . $e->getMessage()
    );

    responseMidtrans(500, 'Notification processing failed');
}
