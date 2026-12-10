<?php
require 'config/midtrans.php';

echo "Environment: ";
echo \Midtrans\Config::$isProduction ? "Production" : "Sandbox";
echo PHP_EOL;

echo "Server Key Prefix: ";
echo substr(trim(MIDTRANS_SERVER_KEY), 0, 14);
echo PHP_EOL;

echo "Server Key Length: ";
echo strlen(trim(MIDTRANS_SERVER_KEY));
echo PHP_EOL;

echo "Ada spasi di awal/akhir: ";
echo MIDTRANS_SERVER_KEY === trim(MIDTRANS_SERVER_KEY) ? "Tidak" : "Ya";
echo PHP_EOL;
