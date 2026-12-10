
<?php

require_once __DIR__ . '/config/midtrans.php';

echo "=== PEMERIKSAAN MIDTRANS ===" . PHP_EOL;

echo "Environment: ";
echo \Midtrans\Config::$isProduction ? "Production" : "Sandbox";
echo PHP_EOL;

echo "Server Key Prefix: ";
echo substr(\Midtrans\Config::$serverKey, 0, 14);
echo PHP_EOL;

echo "Server Key Length: ";
echo strlen(\Midtrans\Config::$serverKey);
echo PHP_EOL;

echo "Server Key Whitespace: ";
echo preg_match('/\s/', \Midtrans\Config::$serverKey)
    ? "ADA"
    : "TIDAK ADA";
echo PHP_EOL;

echo "Server Key SDK Cocok: ";
echo \Midtrans\Config::$serverKey === MIDTRANS_SERVER_KEY
    ? "YA"
    : "TIDAK";
echo PHP_EOL;

echo "SDK Midtrans: ";
echo class_exists('Midtrans\Snap')
    ? "TERBACA"
    : "TIDAK TERBACA";
echo PHP_EOL;
