
<?php

require_once __DIR__ . '/config/midtrans.php';

$serverKey = MIDTRANS_SERVER_KEY;


$orderId = 'TOKU-TEST-AUTH-001';

$url = 'https://api.sandbox.midtrans.com/v2/' .
       rawurlencode($orderId) . '/status';

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET => true,
    CURLOPT_USERPWD => $serverKey . ':',
    CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json'
    ]
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);

curl_close($ch);

echo "=== TES AUTENTIKASI MIDTRANS ===" . PHP_EOL;
echo "Environment: Sandbox" . PHP_EOL;
echo "HTTP Status: " . $httpCode . PHP_EOL;

if ($error) {
    echo "cURL Error: " . $error . PHP_EOL;
} else {
    echo "API Response: " . $response . PHP_EOL;
}

if ($httpCode === 401) {
    echo "HASIL: Server Key ditolak Midtrans." . PHP_EOL;
} elseif ($httpCode === 404) {
    echo "HASIL: Autentikasi berhasil, transaksi tes tidak ditemukan." . PHP_EOL;
} elseif ($httpCode >= 200 && $httpCode < 300) {
    echo "HASIL: Autentikasi berhasil." . PHP_EOL;
}
