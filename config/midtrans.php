
    <?php

    require_once dirname(__DIR__) . '/vendor/autoload.php';

    define('MIDTRANS_SERVER_KEY', 'SB-Mid-server-dN6veQAoPn2ijKt73KYut5e-');
    define('MIDTRANS_CLIENT_KEY', 'SB-Mid-client-i5ueWMuyNfuK5YdP0J3vRp0i');

    if (
        empty(trim(MIDTRANS_SERVER_KEY)) ||
        empty(trim(MIDTRANS_CLIENT_KEY)) ||
        str_contains(MIDTRANS_SERVER_KEY, 'MASUKKAN_') ||
        str_contains(MIDTRANS_CLIENT_KEY, 'MASUKKAN_')
    ) {
        throw new RuntimeException(
            'Server Key atau Client Key Midtrans belum diisi.'
        );
    }

    \Midtrans\Config::$serverKey = trim(MIDTRANS_SERVER_KEY);
    \Midtrans\Config::$isProduction = false;
    \Midtrans\Config::$isSanitized = true;
    \Midtrans\Config::$is3ds = true;
