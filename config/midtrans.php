
<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('MIDTRANS_SERVER_KEY')) {
    define('MIDTRANS_SERVER_KEY', 'SB-Mid-server-giiZXLB-uj9S59w0_pch06Uv');
}

if (!defined('MIDTRANS_CLIENT_KEY')) {
    define('MIDTRANS_CLIENT_KEY', 'SB-Mid-client-i5ueWMuyNfuK5YdP0J3vRp0i');
}


\Midtrans\Config::$serverKey = MIDTRANS_SERVER_KEY;

\Midtrans\Config::$isProduction = false;

\Midtrans\Config::$isSanitized = true;

\Midtrans\Config::$is3ds = true;
