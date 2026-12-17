
<?php

require_once __DIR__ . '/../vendor/autoload.php';


/* =========================================================
   KONFIGURASI MIDTRANS
========================================================= */

if (!defined('MIDTRANS_SERVER_KEY')) {
    define(
        'MIDTRANS_SERVER_KEY',
        getenv('MIDTRANS_SERVER_KEY') ?: 'SB-Mid-server-dN6veQAoPn2ijKt73KYut5e-'
    );
}

if (!defined('MIDTRANS_CLIENT_KEY')) {
    define(
        'MIDTRANS_CLIENT_KEY',
        getenv('MIDTRANS_CLIENT_KEY') ?: 'SB-Mid-client-i5ueWMuyNfuK5YdP0J3vRp0i'
    );
}

if (!defined('MIDTRANS_IS_PRODUCTION')) {
    define('MIDTRANS_IS_PRODUCTION', false);
}

\Midtrans\Config::$serverKey    = MIDTRANS_SERVER_KEY;
\Midtrans\Config::$clientKey    = MIDTRANS_CLIENT_KEY;
\Midtrans\Config::$isProduction = MIDTRANS_IS_PRODUCTION;
\Midtrans\Config::$isSanitized  = true;
\Midtrans\Config::$is3ds        = true;


/* =========================================================
   UPDATE STATUS PESANAN DAN PEMBAYARAN
========================================================= */

function updateStatusPesanan(
    mysqli $conn,
    int $pesananId,
    string $trxStatus,
    string $fraudStatus = ''
): void {

    $trxStatus = strtolower(trim($trxStatus));
    $fraudStatus = strtolower(trim($fraudStatus));

    if ($trxStatus === '') {
        return;
    }


    /* =====================================================
       TENTUKAN STATUS PEMBAYARAN
    ===================================================== */

    if ($trxStatus === 'capture') {

        if ($fraudStatus === 'accept') {
            $statusBayar = 'paid';
        } else {
            $trxStatus = 'challenge';
            $statusBayar = 'pending';
        }
    } elseif ($trxStatus === 'settlement') {

        $statusBayar = 'paid';
    } elseif (in_array(
        $trxStatus,
        ['deny', 'cancel', 'expire', 'failure'],
        true
    )) {

        $statusBayar = 'failed';
    } else {

        $statusBayar = 'pending';
    }


    /* =====================================================
       MULAI TRANSAKSI DATABASE
    ===================================================== */

    $conn->begin_transaction();

    try {

        /* ================================================
           1. PEMBAYARAN BERHASIL
        ================================================ */

        if ($statusBayar === 'paid') {

            /* --------------------------------------------
               UPDATE TABEL PESANAN
            -------------------------------------------- */

            $stmt = $conn->prepare("
                UPDATE pesanan
                SET
                    midtrans_transaction_status = ?,
                    status_pembayaran = 'Lunas',
                    status = CASE
                        WHEN LOWER(TRIM(COALESCE(status, '')))
                             IN ('menunggu', 'pending')
                        THEN 'Diproses'
                        ELSE status
                    END
                WHERE id = ?
            ");

            if (!$stmt) {
                throw new Exception(
                    'Prepare UPDATE pesanan gagal: ' . $conn->error
                );
            }

            $stmt->bind_param(
                "si",
                $trxStatus,
                $pesananId
            );

            if (!$stmt->execute()) {

                $error = $stmt->error;
                $stmt->close();

                throw new Exception(
                    'Execute UPDATE pesanan gagal: ' . $error
                );
            }

            error_log(
                'Midtrans UPDATE pesanan berhasil. ID: ' .
                    $pesananId .
                    ', affected_rows: ' . $stmt->affected_rows
            );

            $stmt->close();


            /* --------------------------------------------
               UPDATE TABEL PEMBAYARAN
            -------------------------------------------- */

            $stmt = $conn->prepare("
                UPDATE pembayaran
                SET
                    status = 'paid',
                    tanggal_pembayaran =
                        COALESCE(tanggal_pembayaran, NOW())
                WHERE pesanan_id = ?
            ");

            if (!$stmt) {
                throw new Exception(
                    'Prepare UPDATE pembayaran gagal: ' . $conn->error
                );
            }

            $stmt->bind_param(
                "i",
                $pesananId
            );

            if (!$stmt->execute()) {

                $error = $stmt->error;
                $stmt->close();

                throw new Exception(
                    'Execute UPDATE pembayaran gagal: ' . $error
                );
            }

            error_log(
                'Midtrans UPDATE pembayaran berhasil. ID pesanan: ' .
                    $pesananId .
                    ', affected_rows: ' . $stmt->affected_rows
            );

            $stmt->close();


            /* ================================================
           2. PEMBAYARAN GAGAL
        ================================================ */
        } elseif ($statusBayar === 'failed') {

            /* --------------------------------------------
               UPDATE TABEL PESANAN
            -------------------------------------------- */

            $stmt = $conn->prepare("
                UPDATE pesanan
                SET
                    midtrans_transaction_status = ?,
                    status_pembayaran = 'Gagal'
                WHERE id = ?
                  AND LOWER(COALESCE(status_pembayaran, ''))
                      NOT IN ('lunas', 'paid', 'dibayar')
                  AND LOWER(COALESCE(midtrans_transaction_status, ''))
                      <> 'settlement'
            ");

            if (!$stmt) {
                throw new Exception(
                    'Prepare UPDATE pesanan gagal: ' . $conn->error
                );
            }

            $stmt->bind_param(
                "si",
                $trxStatus,
                $pesananId
            );

            if (!$stmt->execute()) {

                $error = $stmt->error;
                $stmt->close();

                throw new Exception(
                    'Execute UPDATE pesanan gagal: ' . $error
                );
            }

            $stmt->close();


            /* --------------------------------------------
               UPDATE TABEL PEMBAYARAN
            -------------------------------------------- */

            $stmt = $conn->prepare("
                UPDATE pembayaran
                SET status = 'failed'
                WHERE pesanan_id = ?
                  AND LOWER(COALESCE(status, '')) <> 'paid'
            ");

            if (!$stmt) {
                throw new Exception(
                    'Prepare UPDATE pembayaran gagal: ' . $conn->error
                );
            }

            $stmt->bind_param(
                "i",
                $pesananId
            );

            if (!$stmt->execute()) {

                $error = $stmt->error;
                $stmt->close();

                throw new Exception(
                    'Execute UPDATE pembayaran gagal: ' . $error
                );
            }

            $stmt->close();


            /* ================================================
           3. PEMBAYARAN MENUNGGU
        ================================================ */
        } else {

            /* --------------------------------------------
               UPDATE TABEL PESANAN
            -------------------------------------------- */

            $stmt = $conn->prepare("
                UPDATE pesanan
                SET midtrans_transaction_status = ?
                WHERE id = ?
                  AND LOWER(COALESCE(status_pembayaran, ''))
                      NOT IN ('lunas', 'paid', 'dibayar')
                  AND LOWER(COALESCE(midtrans_transaction_status, ''))
                      <> 'settlement'
            ");

            if (!$stmt) {
                throw new Exception(
                    'Prepare UPDATE pesanan gagal: ' . $conn->error
                );
            }

            $stmt->bind_param(
                "si",
                $trxStatus,
                $pesananId
            );

            if (!$stmt->execute()) {

                $error = $stmt->error;
                $stmt->close();

                throw new Exception(
                    'Execute UPDATE pesanan gagal: ' . $error
                );
            }

            $stmt->close();


            /* --------------------------------------------
               UPDATE TABEL PEMBAYARAN
            -------------------------------------------- */

            $stmt = $conn->prepare("
                UPDATE pembayaran
                SET status = 'pending'
                WHERE pesanan_id = ?
                  AND LOWER(COALESCE(status, '')) <> 'paid'
            ");

            if (!$stmt) {
                throw new Exception(
                    'Prepare UPDATE pembayaran gagal: ' . $conn->error
                );
            }

            $stmt->bind_param(
                "i",
                $pesananId
            );

            if (!$stmt->execute()) {

                $error = $stmt->error;
                $stmt->close();

                throw new Exception(
                    'Execute UPDATE pembayaran gagal: ' . $error
                );
            }

            $stmt->close();
        }


        /* =================================================
           COMMIT DATABASE
        ================================================= */

        $conn->commit();

        error_log(
            'Midtrans sinkronisasi berhasil. Pesanan ID: ' .
                $pesananId .
                ', transaction_status: ' . $trxStatus .
                ', payment_status: ' . $statusBayar
        );
    } catch (Throwable $e) {

        $conn->rollback();

        error_log(
            'updateStatusPesanan gagal: ' . $e->getMessage()
        );

        throw $e;
    }
}


/* =========================================================
   SINKRONISASI STATUS LANGSUNG KE MIDTRANS
========================================================= */

function sinkronStatusMidtrans(
    mysqli $conn,
    int $pesananId,
    string $invoice
): ?string {

    try {

        $res = \Midtrans\Transaction::status($invoice);
    } catch (Throwable $e) {

        error_log(
            'Midtrans status check gagal untuk invoice ' .
                $invoice . ': ' . $e->getMessage()
        );

        return null;
    }


    $trx = strtolower(
        trim((string) ($res->transaction_status ?? ''))
    );

    $fraud = strtolower(
        trim((string) ($res->fraud_status ?? ''))
    );


    if ($trx === '') {

        error_log(
            'Midtrans tidak mengembalikan transaction_status: ' .
                $invoice
        );

        return null;
    }


    updateStatusPesanan(
        $conn,
        $pesananId,
        $trx,
        $fraud
    );


    if ($trx === 'capture' && $fraud !== 'accept') {
        return 'challenge';
    }

    return $trx;
}
