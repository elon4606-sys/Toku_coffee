
<?php

/*
 * MIDTRANS PAYMENT NOTIFICATION
 * URL:
 * /pelanggan/notifikasi-midtrans.php
 */

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/midtrans.php';

header('Content-Type: application/json; charset=utf-8');


/* =========================================================
   BACA PAYLOAD MIDTRANS
========================================================= */

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);


if (!is_array($data)) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Payload tidak valid.'
    ]);

    exit;
}


/* =========================================================
   AMBIL DATA NOTIFIKASI
========================================================= */

$orderId = trim(
    (string) ($data['order_id'] ?? '')
);

$statusCode = (string) (
    $data['status_code'] ?? ''
);

$grossAmount = (string) (
    $data['gross_amount'] ?? ''
);

$signature = (string) (
    $data['signature_key'] ?? ''
);


if (
    $orderId === '' ||
    $statusCode === '' ||
    $grossAmount === '' ||
    $signature === ''
) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Data notifikasi tidak lengkap.'
    ]);

    exit;
}


/* =========================================================
   VALIDASI SIGNATURE MIDTRANS
========================================================= */

$expectedSignature = hash(
    'sha512',
    $orderId .
        $statusCode .
        $grossAmount .
        MIDTRANS_SERVER_KEY
);


if (!hash_equals($expectedSignature, $signature)) {

    error_log(
        'Midtrans signature tidak valid. Invoice: ' .
            $orderId
    );

    http_response_code(403);

    echo json_encode([
        'success' => false,
        'message' => 'Signature tidak valid.'
    ]);

    exit;
}


/* =========================================================
   AMBIL STATUS TRANSAKSI
========================================================= */

$trx = strtolower(
    trim((string) ($data['transaction_status'] ?? ''))
);

$fraud = strtolower(
    trim((string) ($data['fraud_status'] ?? ''))
);


if ($trx === '') {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Status transaksi kosong.'
    ]);

    exit;
}


/* =========================================================
   PROSES NOTIFIKASI
========================================================= */

try {

    error_log(
        'Midtrans webhook diterima. Invoice: ' .
            $orderId .
            ', status: ' . $trx
    );


    /* ---------------------------------------------
       CARI PESANAN BERDASARKAN INVOICE
    --------------------------------------------- */

    $stmt = $conn->prepare("
        SELECT id
        FROM pesanan
        WHERE invoice = ?
        LIMIT 1
    ");

    if (!$stmt) {

        throw new Exception(
            'Prepare SELECT pesanan gagal: ' . $conn->error
        );
    }


    $stmt->bind_param(
        's',
        $orderId
    );


    if (!$stmt->execute()) {

        $error = $stmt->error;
        $stmt->close();

        throw new Exception(
            'Execute SELECT pesanan gagal: ' . $error
        );
    }


    $result = $stmt->get_result();

    if (!$result) {

        $error = $stmt->error;
        $stmt->close();

        throw new Exception(
            'Gagal mengambil hasil SELECT: ' . $error
        );
    }


    $row = $result->fetch_assoc();

    $stmt->close();


    /* ---------------------------------------------
       PESANAN TIDAK DITEMUKAN
    --------------------------------------------- */

    if (!$row) {

        error_log(
            'Midtrans webhook: invoice tidak ditemukan: ' .
                $orderId
        );

        http_response_code(404);

        echo json_encode([
            'success' => false,
            'message' => 'Pesanan tidak ditemukan.',
            'order_id' => $orderId
        ]);

        exit;
    }


    /* ---------------------------------------------
       UPDATE STATUS PESANAN DAN PEMBAYARAN
    --------------------------------------------- */

    $pesananId = (int) $row['id'];

    updateStatusPesanan(
        $conn,
        $pesananId,
        $trx,
        $fraud
    );


    /* ---------------------------------------------
       RESPONS BERHASIL
    --------------------------------------------- */

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Notifikasi berhasil diproses.',
        'order_id' => $orderId,
        'pesanan_id' => $pesananId,
        'transaction_status' => $trx
    ]);
} catch (Throwable $e) {

    error_log(
        'Webhook Midtrans gagal. Invoice: ' .
            $orderId .
            '. Error: ' . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Gagal memproses notifikasi.'
    ]);
}
