    <?php

    require_once "../config/koneksi.php";
    require_once "../config/session.php";

    if (file_exists("../config/notifikasi.php")) {
        require_once "../config/notifikasi.php";
    }

    /* =========================================================
    SESSION
    ========================================================= */

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    /* =========================================================
    CEK LOGIN DAN ROLE
    ========================================================= */

    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login/login.php");
        exit;
    }

    $role = $_SESSION['role'] ?? '';

    if ($role !== 'customer') {
        header("Location: ../login/login.php?error=akses_ditolak");
        exit;
    }

    /* =========================================================
    HELPER
    ========================================================= */

    if (!function_exists('rupiah')) {
        function rupiah($angka)
        {
            return 'Rp ' . number_format((float)$angka, 0, ',', '.');
        }
    }

    if (!function_exists('e')) {
        function e($text)
        {
            return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
        }
    }

    /* =========================================================
    DATA USER
    ========================================================= */

    $userId = (int)($_SESSION['user_id'] ?? 0);

    $namaUser = $_SESSION['full_name']
        ?? $_SESSION['username']
        ?? 'Pelanggan';

    $username = $_SESSION['username'] ?? '';
    $emailUser = $_SESSION['email'] ?? '';
    $avatarName = urlencode($namaUser);

    $dataUser = [];

    if ($userId > 0) {
        $sqlUser = "
            SELECT
                id,
                full_name,
                username,
                email,
                phone,
                city,
                address
            FROM users
            WHERE id = ?
            LIMIT 1
        ";

        $stmtUser = $conn->prepare($sqlUser);

        if ($stmtUser) {
            $stmtUser->bind_param("i", $userId);
            $stmtUser->execute();

            $resultUser = $stmtUser->get_result();

            if ($resultUser) {
                $dataUser = $resultUser->fetch_assoc() ?? [];
            }

            $stmtUser->close();
        }
    }

    /* =========================================================
    DATA DEFAULT CHECKOUT
    ========================================================= */

    $namaCheckout = $dataUser['full_name'] ?? $namaUser;
    $emailCheckout = $dataUser['email'] ?? $emailUser;
    $teleponCheckout = $dataUser['phone'] ?? '';
    $kotaCheckout = $dataUser['city'] ?? '';
    $alamatCheckout = $dataUser['address'] ?? '';
    $metodePembayaranCheckout = '';

    /* =========================================================
    JUMLAH KERANJANG
    ========================================================= */

    $jumlahKeranjang = 0;

    if (isset($_SESSION['keranjang']) && is_array($_SESSION['keranjang'])) {
        foreach ($_SESSION['keranjang'] as $item) {
            $jumlahKeranjang += (int)($item['qty'] ?? 0);
        }
    }

    /* =========================================================
    CEK KERANJANG
    ========================================================= */

    if (
        !isset($_SESSION['keranjang']) ||
        !is_array($_SESSION['keranjang']) ||
        empty($_SESSION['keranjang'])
    ) {
        header("Location: keranjang.php?error=keranjang_kosong");
        exit;
    }

    /* =========================================================
    AMBIL ID PRODUK
    ========================================================= */

    $idProdukList = [];

    foreach ($_SESSION['keranjang'] as $item) {
        $id = (int)($item['id'] ?? 0);
        $qty = (int)($item['qty'] ?? 0);

        if ($id > 0 && $qty > 0) {
            $idProdukList[] = $id;
        }
    }

    /* =========================================================
    DATA PRODUK CHECKOUT
    ========================================================= */

    $produkCheckout = [];
    $totalItem = 0;
    $subtotal = 0;

    if (!empty($idProdukList)) {
        $idProdukList = array_values(array_unique($idProdukList));

        $placeholders = implode(',', array_fill(0, count($idProdukList), '?'));
        $types = str_repeat('i', count($idProdukList));

        $sqlProduk = "
            SELECT
                p.id,
                p.nama_produk,
                p.harga,
                p.gambar,
                p.deskripsi,
                p.status,
                k.nama_kategori
            FROM produk p
            LEFT JOIN kategori k
                ON k.id = p.kategori_id
            WHERE p.id IN ($placeholders)
            AND p.status = 'aktif'
        ";

        $stmtProduk = $conn->prepare($sqlProduk);

        if ($stmtProduk) {
            $stmtProduk->bind_param($types, ...$idProdukList);
            $stmtProduk->execute();

            $resultProduk = $stmtProduk->get_result();
            $dataProdukDB = [];

            if ($resultProduk) {
                while ($row = $resultProduk->fetch_assoc()) {
                    $dataProdukDB[(int)$row['id']] = $row;
                }
            }

            $stmtProduk->close();

            foreach ($_SESSION['keranjang'] as $item) {
                $id = (int)($item['id'] ?? 0);
                $qty = (int)($item['qty'] ?? 0);

                if (
                    $id <= 0 ||
                    $qty <= 0 ||
                    !isset($dataProdukDB[$id])
                ) {
                    continue;
                }

                $produk = $dataProdukDB[$id];
                $harga = (float)$produk['harga'];
                $jumlah = $harga * $qty;

                /* GAMBAR PRODUK */

                $gambar = trim($produk['gambar'] ?? '');

                if (!empty($gambar)) {
                    if (
                        strpos($gambar, 'http://') === 0 ||
                        strpos($gambar, 'https://') === 0
                    ) {
                        // URL tetap digunakan
                    } elseif (strpos($gambar, '../upload/') === 0) {
                        // Path sudah benar
                    } else {
                        $gambar = '../upload/' . basename($gambar);
                    }
                }

                if (empty($gambar)) {
                    $gambar = '../upload/toku-americano.png';
                }

                /* KATEGORI */

                $kategoriDB = strtolower(trim($produk['nama_kategori'] ?? ''));

                if ($kategoriDB === 'kopi') {
                    $kategori = 'Kopi';
                } elseif (
                    $kategoriDB === 'minuman' ||
                    $kategoriDB === 'non coffee' ||
                    $kategoriDB === 'non-kopi' ||
                    $kategoriDB === 'non kopi'
                ) {
                    $kategori = 'Non-Kopi';
                } else {
                    $kategori = $produk['nama_kategori'] ?? 'Umum';
                }

                $produkCheckout[] = [
                    'id' => $id,
                    'nama_produk' => $produk['nama_produk'],
                    'harga' => $harga,
                    'qty' => $qty,
                    'jumlah' => $jumlah,
                    'gambar' => $gambar,
                    'kategori' => $kategori
                ];

                $totalItem += $qty;
                $subtotal += $jumlah;
            }
        }
    }

    /* =========================================================
    PRODUK TIDAK VALID
    ========================================================= */

    if (empty($produkCheckout)) {
        $_SESSION['keranjang'] = [];

        header("Location: keranjang.php?error=produk_tidak_valid");
        exit;
    }


    /* =========================================================
   TAKE AWAY / DELIVERY
========================================================= */

    $orderTypeCheckout = 'Delivery';
    $ongkir = 10000;

    if (isset($_POST['tipe_pesanan'])) {
        $orderTypeCheckout = trim($_POST['tipe_pesanan']);
    }

    if ($orderTypeCheckout === 'Take Away') {
        $ongkir = 0;
    } else {
        $orderTypeCheckout = 'Delivery';
        $ongkir = 10000;
    }

    $pickupLocation = 'Toku Coffee';
    $pickupAddress = 'Ambil langsung di outlet Toku Coffee';

    /* =========================================================
   PROMO / DISKON
========================================================= */

    $kodePromo = strtoupper(trim($_SESSION['promo_code'] ?? ''));
    $namaPromo = trim($_SESSION['promo_name'] ?? '');
    $diskonPromo = (float)($_SESSION['promo_discount'] ?? 0);

    /* =========================================================
   VALIDASI ULANG PROMO
========================================================= */

    if ($kodePromo !== '') {

        if ($kodePromo === 'TOKUBARU') {

            $jumlahPesananUser = 0;

            $stmtPromo = $conn->prepare("
            SELECT COUNT(*) AS total
            FROM pesanan
            WHERE user_id = ?
            AND status != 'Dibatalkan'
        ");

            if ($stmtPromo) {
                $stmtPromo->bind_param("i", $userId);
                $stmtPromo->execute();

                $resultPromo = $stmtPromo->get_result();

                if ($resultPromo) {
                    $dataPromo = $resultPromo->fetch_assoc();
                    $jumlahPesananUser = (int)($dataPromo['total'] ?? 0);
                }

                $stmtPromo->close();
            }

            if ($subtotal < 50000 || $jumlahPesananUser > 0) {
                $kodePromo = '';
                $namaPromo = '';
                $diskonPromo = 0;

                unset(
                    $_SESSION['promo_code'],
                    $_SESSION['promo_name'],
                    $_SESSION['promo_discount']
                );
            } else {
                $diskonPromo = min($subtotal * 0.20, 15000);
                $namaPromo = 'Diskon 20% Pelanggan Baru';
            }
        } elseif ($kodePromo === 'TOKUHEMAT') {

            if ($subtotal >= 75000) {
                $diskonPromo = 10000;
                $namaPromo = 'Potongan Rp10.000';
            } else {
                $kodePromo = '';
                $namaPromo = '';
                $diskonPromo = 0;

                unset(
                    $_SESSION['promo_code'],
                    $_SESSION['promo_name'],
                    $_SESSION['promo_discount']
                );
            }
        } elseif ($kodePromo === 'TOKUWEEKEND') {

            if ($subtotal >= 100000) {
                $diskonPromo = min($subtotal * 0.15, 20000);
                $namaPromo = 'Weekend Coffee Sale';
            } else {
                $kodePromo = '';
                $namaPromo = '';
                $diskonPromo = 0;

                unset(
                    $_SESSION['promo_code'],
                    $_SESSION['promo_name'],
                    $_SESSION['promo_discount']
                );
            }
        } else {
            $kodePromo = '';
            $namaPromo = '';
            $diskonPromo = 0;

            unset(
                $_SESSION['promo_code'],
                $_SESSION['promo_name'],
                $_SESSION['promo_discount']
            );
        }
    }

    /* =========================================================
   BATASI DISKON DAN HITUNG TOTAL
========================================================= */

    $diskonPromo = min(max(0, $diskonPromo), $subtotal);

    $totalSetelahPromo = max(0, $subtotal - $diskonPromo);
    $totalBayar = $totalSetelahPromo + $ongkir;

    /* =========================================================
   ERROR CHECKOUT
========================================================= */

    $errorCheckout = '';

    /* =========================================================
   PROSES CHECKOUT
========================================================= */

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        ($_POST['action'] ?? '') === 'buat_pesanan'
    ) {

        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $telepon = trim($_POST['telepon'] ?? '');
        $kota = trim($_POST['kota'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $metodePembayaran = trim($_POST['metode_pembayaran'] ?? '');
        $tipePesanan = trim($_POST['tipe_pesanan'] ?? 'Delivery');

        /* KOORDINAT PETA */

        $latitudeInput = trim($_POST['latitude'] ?? '');
        $longitudeInput = trim($_POST['longitude'] ?? '');

        $latitude = null;
        $longitude = null;

        if ($latitudeInput !== '' && $longitudeInput !== '') {
            if (
                is_numeric($latitudeInput) &&
                is_numeric($longitudeInput)
            ) {
                $latitude = (float)$latitudeInput;
                $longitude = (float)$longitudeInput;
            }
        }

        /* VALIDASI TIPE PESANAN */

        if (!in_array($tipePesanan, ['Take Away', 'Delivery'], true)) {
            $tipePesanan = 'Delivery';
        }

        $ongkir = ($tipePesanan === 'Delivery') ? 10000 : 0;

        $totalSetelahPromo = max(0, $subtotal - $diskonPromo);
        $totalBayar = $totalSetelahPromo + $ongkir;

        /* TAMPILKAN KEMBALI DATA FORM */

        $namaCheckout = $nama;
        $emailCheckout = $email;
        $teleponCheckout = $telepon;
        $kotaCheckout = $kota;
        $alamatCheckout = $alamat;
        $metodePembayaranCheckout = $metodePembayaran;
        $orderTypeCheckout = $tipePesanan;

        /* =====================================================
       VALIDASI INPUT
    ===================================================== */

        if ($nama === '') {
            $errorCheckout = 'Nama pelanggan wajib diisi.';
        } elseif ($telepon === '') {
            $errorCheckout = 'Nomor telepon wajib diisi.';
        } elseif (
            $email !== '' &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $errorCheckout = 'Format email tidak valid.';
        } elseif (
            $tipePesanan === 'Delivery' &&
            $kota === ''
        ) {
            $errorCheckout = 'Kota wajib diisi untuk Delivery.';
        } elseif (
            $tipePesanan === 'Delivery' &&
            $alamat === ''
        ) {
            $errorCheckout = 'Alamat lengkap wajib diisi untuk Delivery.';
        } elseif (
            $tipePesanan === 'Delivery' &&
            ($latitude === null || $longitude === null)
        ) {
            $errorCheckout = 'Silakan tentukan lokasi pengiriman pada peta.';
        } elseif (
            $latitude !== null &&
            ($latitude < -90 || $latitude > 90)
        ) {
            $errorCheckout = 'Latitude tidak valid.';
        } elseif (
            $longitude !== null &&
            ($longitude < -180 || $longitude > 180)
        ) {
            $errorCheckout = 'Longitude tidak valid.';
        } elseif (
            !in_array(
                $metodePembayaran,
                ['COD', 'QRIS', 'Transfer Bank', 'E-Wallet'],
                true
            )
        ) {
            $errorCheckout = 'Silakan pilih metode pembayaran.';
        } elseif ($userId <= 0) {
            $errorCheckout = 'Data pengguna tidak ditemukan.';
        } elseif (empty($produkCheckout)) {
            $errorCheckout = 'Produk dalam keranjang tidak tersedia.';
        }

        /* =====================================================
       JIKA VALIDASI BERHASIL
    ===================================================== */

        if ($errorCheckout === '') {

            try {

                /* BUAT INVOICE */

                $invoice = 'TOKU-' .
                    date('YmdHis') .
                    '-' .
                    strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

                /* =================================================
               SIMPAN DATA CHECKOUT KE SESSION
            ================================================= */

                $_SESSION['checkout'] = [
                    'user_id' => $userId,
                    'nama' => $nama,
                    'email' => $email,
                    'telepon' => $telepon,
                    'kota' => $kota,
                    'alamat' => $alamat,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'tipe_pesanan' => $tipePesanan,
                    'ongkir' => $ongkir,
                    'pickup_location' => $pickupLocation,
                    'pickup_address' => $pickupAddress,
                    'metode_pembayaran' => $metodePembayaran,
                    'subtotal' => $subtotal,
                    'kode_promo' => $kodePromo,
                    'nama_promo' => $namaPromo,
                    'diskon_promo' => $diskonPromo,
                    'total' => $totalBayar,
                    'invoice' => $invoice,
                    'tanggal' => date('Y-m-d H:i:s')
                ];

                /* =================================================
               JIKA PEMBAYARAN COD
            ================================================= */

                if ($metodePembayaran === 'COD') {

                    $conn->begin_transaction();

                    /* KOORDINAT NULL UNTUK TAKE AWAY */

                    $latitudeDB = $latitude !== null
                        ? (string)$latitude
                        : '';

                    $longitudeDB = $longitude !== null
                        ? (string)$longitude
                        : '';

                    /* INSERT PESANAN */

                    $sqlPesanan = "
                    INSERT INTO pesanan
                    (
                        user_id,
                        invoice,
                        total,
                        metode_pembayaran,
                        tipe_pesanan,
                        kota,
                        alamat_pengiriman,
                        latitude,
                        longitude,
                        ongkir,
                        status
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?,
                        NULLIF(?, ''),
                        NULLIF(?, ''),
                        ?,
                        'Menunggu'
                    )
                ";

                    $stmtPesanan = $conn->prepare($sqlPesanan);

                    if (!$stmtPesanan) {
                        throw new Exception(
                            'Gagal menyiapkan pesanan: ' . $conn->error
                        );
                    }

                    $stmtPesanan->bind_param(
                        "isdssssssd",
                        $userId,
                        $invoice,
                        $totalBayar,
                        $metodePembayaran,
                        $tipePesanan,
                        $kota,
                        $alamat,
                        $latitudeDB,
                        $longitudeDB,
                        $ongkir
                    );

                    if (!$stmtPesanan->execute()) {
                        throw new Exception(
                            'Gagal menyimpan pesanan: ' . $stmtPesanan->error
                        );
                    }

                    $pesananId = (int)$conn->insert_id;

                    $stmtPesanan->close();

                    /* =================================================
                   INSERT DETAIL PESANAN
                ================================================= */

                    $sqlDetail = "
                    INSERT INTO detail_pesanan
                    (
                        pesanan_id,
                        produk_id,
                        jumlah,
                        harga
                    )
                    VALUES (?, ?, ?, ?)
                ";

                    $stmtDetail = $conn->prepare($sqlDetail);

                    if (!$stmtDetail) {
                        throw new Exception(
                            'Gagal menyiapkan detail pesanan: ' . $conn->error
                        );
                    }

                    foreach ($produkCheckout as $produk) {

                        $produkId = (int)$produk['id'];
                        $jumlahProduk = (int)$produk['qty'];
                        $hargaProduk = (float)$produk['harga'];

                        $stmtDetail->bind_param(
                            "iiid",
                            $pesananId,
                            $produkId,
                            $jumlahProduk,
                            $hargaProduk
                        );

                        if (!$stmtDetail->execute()) {
                            throw new Exception(
                                'Gagal menyimpan detail pesanan: ' .
                                    $stmtDetail->error
                            );
                        }
                    }

                    $stmtDetail->close();


                    if (function_exists('ftPotongStokPenjualan')) {
                        ftPotongStokPenjualan($conn, $pesananId);
                    }


                    $conn->commit();


                    if (function_exists('createNotification')) {
                        try {
                            createNotification(
                                $conn,
                                'Pesanan Baru Masuk',
                                'Pesanan baru dari ' . $nama . ' dengan invoice ' . $invoice,
                                'order',
                                'fa-shopping-bag',
                                'orders.php'
                            );
                        } catch (Throwable $notificationError) {
                            error_log(
                                'Notifikasi pesanan COD: ' .
                                    $notificationError->getMessage()
                            );
                        }
                    }

                    $_SESSION['pesanan_terakhir'] = [
                        'pesanan_id' => $pesananId,
                        'invoice' => $invoice,
                        'nama' => $nama,
                        'email' => $email,
                        'telepon' => $telepon,
                        'kota' => $kota,
                        'alamat' => $alamat,
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                        'tipe_pesanan' => $tipePesanan,
                        'ongkir' => $ongkir,
                        'metode_pembayaran' => $metodePembayaran,
                        'subtotal' => $subtotal,
                        'kode_promo' => $kodePromo,
                        'nama_promo' => $namaPromo,
                        'diskon_promo' => $diskonPromo,
                        'total' => $totalBayar,
                        'tanggal' => date('Y-m-d H:i:s')
                    ];



                    $_SESSION['keranjang'] = [];



                    unset($_SESSION['checkout']);



                    unset(
                        $_SESSION['promo_code'],
                        $_SESSION['promo_discount'],
                        $_SESSION['promo_name']
                    );

                    header("Location: pesanan-selesai.php");
                    exit;
                } else {


                    header("Location: pembayaran.php");
                    exit;
                }
            } catch (Throwable $e) {

                try {
                    $conn->rollback();
                } catch (Throwable $rollbackError) {
                    error_log($rollbackError->getMessage());
                }
                try {
                    $conn->rollback();
                } catch (Throwable $rollbackError) {
                    error_log($rollbackError->getMessage());
                }

                error_log(
                    'Checkout Toku Coffee: ' . $e->getMessage()
                );

                $errorCheckout = 'Pesanan gagal diproses. Silakan coba kembali.';
            }
        }
    }
    ?>

    <!DOCTYPE html>
    <html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>Checkout - Toku Coffee</title>

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

        <link
            href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
            rel="stylesheet">

        <link
            rel="stylesheet"
            href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

        <link rel="stylesheet" href="../css/style.css">
        <link
            rel="stylesheet"
            href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
        <style>
            /* =========================================================
            1. GLOBAL
            ========================================================= */

            :root {
                --checkout-main: var(--main-color, #443);
                --checkout-green: var(--green, #527853);
                --checkout-blue: var(--blue, #557a95);
                --checkout-text: #443;
                --checkout-heading: #2d211b;
                --checkout-muted: #777;
                --checkout-border: #e8e3dc;
                --checkout-background: #faf9f5;
                --checkout-radius: 1.8rem;
                --checkout-shadow: 0 1.5rem 3rem rgba(68, 51, 51, .06);
            }

            * {
                box-sizing: border-box;
                font-family: 'Poppins', sans-serif;
            }

            html {
                scroll-behavior: smooth;
                font-size: 62.5%;
            }

            body {
                margin: 0;
                overflow-x: hidden;
                background: var(--checkout-background);
                color: var(--checkout-text);
            }

            button,
            input,
            textarea {
                font-family: 'Poppins', sans-serif;
            }

            button,
            a {
                -webkit-tap-highlight-color: transparent;
            }

            img {
                max-width: 100%;
            }

            .checkout-hero,
            .checkout-section {
                width: 100%;
            }

            /* =========================================================
            2. HEADER
            ========================================================= */

            .header .logo {
                display: flex;
                align-items: center;
                color: var(--checkout-text);
                text-decoration: none;
                font-weight: 700;
                letter-spacing: .1rem;
                white-space: nowrap;
            }

            .toku-logo-text {
                font-weight: 700;
            }

            .toku-logo-text span {
                color: var(--checkout-main);
            }

            .header .navbar a {
                color: var(--checkout-text);
                font-size: 1.7rem;
                text-decoration: none;
                transition: .2s ease;
            }

            .header .navbar a:hover {
                color: var(--checkout-main);
            }

            .header .user-box {
                display: flex;
                align-items: center;
                gap: 1.5rem;
            }

            .cart-link {
                position: relative;
                display: flex;
                align-items: center;
                justify-content: center;
                width: 4.5rem;
                height: 4.5rem;
                flex-shrink: 0;
                border: .1rem solid #ddd;
                border-radius: 50%;
                background: #fff;
                color: var(--checkout-main);
                font-size: 1.8rem;
                text-decoration: none;
                transition: .2s ease;
            }

            .cart-link:hover {
                border-color: var(--checkout-main);
                background: #f5f2ea;
                transform: translateY(-2px);
            }

            .cart-link .count {
                position: absolute;
                top: -.5rem;
                right: -.5rem;
                display: flex;
                align-items: center;
                justify-content: center;
                min-width: 2rem;
                height: 2rem;
                padding: 0 .4rem;
                border-radius: 50%;
                background: #a94442;
                color: #fff;
                font-size: 1rem;
                font-weight: 600;
            }

            .user-info {
                display: flex;
                align-items: center;
                gap: 1rem;
            }

            .user-avatar-wrapper {
                position: relative;
                flex-shrink: 0;
            }

            .user-profile-link,
            .user-profile-btn {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 4.5rem;
                height: 4.5rem;
            }

            .user-profile-btn {
                padding: 0;
                border: none;
                background: transparent;
                cursor: pointer;
            }

            .user-profile-link img,
            .user-profile-btn img {
                display: block;
                width: 100%;
                height: 100%;
                border: .2rem solid #eee;
                border-radius: 50%;
                object-fit: cover;
            }

            .user-data h4 {
                margin: 0;
                color: #333;
                font-size: 1.4rem;
                font-weight: 600;
                white-space: nowrap;
            }

            .user-data a {
                color: var(--checkout-main);
                font-size: 1.2rem;
                text-decoration: none;
            }

            .user-data a:hover {
                text-decoration: underline;
            }

            /* =========================================================
            3. USER DROPDOWN
            ========================================================= */

            .user-dropdown {
                position: absolute;
                top: 5.2rem;
                right: 0;
                z-index: 9999;
                width: 18rem;
                padding: .8rem;
                border-radius: 1rem;
                background: #fff;
                box-shadow: 0 .8rem 2.5rem rgba(0, 0, 0, .15);
                opacity: 0;
                visibility: hidden;
                transform: translateY(-.8rem);
                transition: .25s ease;
            }

            .user-dropdown.active {
                opacity: 1;
                visibility: visible;
                transform: translateY(0);
            }

            .user-dropdown a {
                display: flex;
                align-items: center;
                gap: 1rem;
                padding: 1.1rem 1.2rem;
                border-radius: .7rem;
                color: var(--checkout-text);
                font-size: 1.4rem;
                text-decoration: none;
                transition: .2s ease;
            }

            .user-dropdown a:hover {
                background: #f7f3ef;
            }

            .user-dropdown .logout-link {
                color: #a94442;
            }

            .user-dropdown .logout-link:hover {
                background: #fff0ef;
            }

            /* =========================================================
            4. MOBILE MENU
            ========================================================= */

            #menu-btn {
                display: none;
                color: var(--checkout-main);
                font-size: 2.5rem;
                cursor: pointer;
            }

            /* =========================================================
            5. CHECKOUT HERO
            ========================================================= */

            .checkout-hero {
                padding: 12rem 7% 4rem;
                background: var(--checkout-background);
                text-align: center;
            }

            .checkout-label {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: .7rem;
                margin-bottom: 1.3rem;
                padding: .7rem 1.6rem;
                border-radius: 5rem;
                background: #f4efe7;
                color: var(--checkout-main);
                font-size: 1.3rem;
                font-weight: 600;
            }

            .checkout-hero h1 {
                margin-bottom: .8rem;
                color: var(--checkout-heading);
                font-size: 3.5rem;
                line-height: 1.3;
            }

            .checkout-hero h1 span {
                color: var(--checkout-main);
            }

            .checkout-hero p {
                max-width: 70rem;
                margin: 0 auto;
                color: var(--checkout-muted);
                font-size: 1.5rem;
                line-height: 1.7;
            }

            /* =========================================================
            6. CHECKOUT STEPS
            ========================================================= */

            .checkout-steps {
                display: flex;
                align-items: center;
                justify-content: center;
                max-width: 70rem;
                margin: 0 auto 3rem;
                padding: 0 1.5rem;
            }

            .step {
                display: flex;
                align-items: center;
                gap: .8rem;
                color: #999;
                font-size: 1.2rem;
                font-weight: 500;
                white-space: nowrap;
            }

            .step.active {
                color: var(--checkout-main);
            }

            .step-number {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 3.5rem;
                height: 3.5rem;
                flex-shrink: 0;
                border: .1rem solid #ddd;
                border-radius: 50%;
                background: #fff;
                color: #777;
                font-weight: 600;
            }

            .step.active .step-number {
                border-color: var(--checkout-main);
                background: var(--checkout-main);
                color: #fff;
            }

            .step-line {
                width: 7rem;
                height: .1rem;
                flex-shrink: 1;
                margin: 0 1rem;
                background: #ddd;
            }

            /* =========================================================
            7. CHECKOUT SECTION
            ========================================================= */

            .checkout-section {
                padding: 1rem 7% 7rem;
                background: var(--checkout-background);
            }

            .checkout-container {
                display: grid;
                grid-template-columns: minmax(0, 1.5fr) minmax(0, .8fr);
                align-items: start;
                gap: 2.5rem;
                width: 100%;
                max-width: 120rem;
                margin: 0 auto;
            }

            /* =========================================================
            8. CHECKOUT CARD
            ========================================================= */

            .checkout-card {
                min-width: 0;
                padding: 2.5rem;
                border: .1rem solid var(--checkout-border);
                border-radius: var(--checkout-radius);
                background: #fff;
                box-shadow: var(--checkout-shadow);
            }

            .checkout-card h2 {
                display: flex;
                align-items: center;
                gap: .9rem;
                margin-bottom: 2rem;
                color: var(--checkout-heading);
                font-size: 2rem;
                line-height: 1.4;
            }

            .checkout-card h2 i {
                flex-shrink: 0;
                color: var(--checkout-main);
            }

            .card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 1rem;
                margin-bottom: 2rem;
                padding-bottom: 1.5rem;
                border-bottom: .1rem solid #eee;
            }

            .card-header h2 {
                min-width: 0;
                margin: 0;
            }

            .item-badge {
                flex-shrink: 0;
                padding: .6rem 1.2rem;
                border-radius: 5rem;
                background: #f4efe7;
                color: var(--checkout-main);
                font-size: 1.1rem;
                font-weight: 600;
                white-space: nowrap;
            }

            /* =========================================================
            9. ERROR MESSAGE
            ========================================================= */

            .checkout-error {
                display: flex;
                align-items: flex-start;
                gap: .8rem;
                margin-bottom: 2rem;
                padding: 1.3rem 1.5rem;
                border: .1rem solid #e4b2b2;
                border-radius: 1rem;
                background: #fff0f0;
                color: #a94442;
                font-size: 1.2rem;
                line-height: 1.6;
            }

            .checkout-error i {
                flex-shrink: 0;
                margin-top: .2rem;
            }

            /* =========================================================
            10. FORM
            ========================================================= */

            .form-group {
                min-width: 0;
                margin-bottom: 1.7rem;
            }

            .form-group label {
                display: block;
                margin-bottom: .7rem;
                color: var(--checkout-text);
                font-size: 1.25rem;
                font-weight: 600;
            }

            .form-group label i {
                margin-right: .4rem;
                color: var(--checkout-main);
            }

            .form-group input,
            .form-group textarea {
                display: block;
                width: 100%;
                min-width: 0;
                padding: 1.2rem 1.4rem;
                border: .1rem solid #ddd;
                border-radius: 1rem;
                outline: none;
                background: #fff;
                color: var(--checkout-text);
                font-size: 1.25rem;
                transition: .2s ease;
            }

            .form-group input {
                min-height: 4.8rem;
            }

            .form-group textarea {
                min-height: 11rem;
                resize: vertical;
                line-height: 1.6;
            }

            .form-group input:focus,
            .form-group textarea:focus {
                border-color: var(--checkout-main);
                box-shadow: 0 0 0 .2rem rgba(68, 51, 51, .07);
            }

            .form-group input::placeholder,
            .form-group textarea::placeholder {
                color: #aaa;
            }

            .form-row {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1.5rem;
            }

            /* =========================================================
            11. ORDER TYPE
            ========================================================= */

            .order-type-title {
                display: flex;
                align-items: center;
                gap: .8rem;
                margin: 1.5rem 0 1rem;
                color: var(--checkout-heading);
                font-size: 1.45rem;
                font-weight: 600;
            }

            .order-type-title i {
                color: var(--checkout-green);
            }

            .order-type-options {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1.2rem;
                margin-bottom: 1.5rem;
            }

            .order-type-option {
                position: relative;
                display: flex;
                align-items: center;
                gap: 1.1rem;
                min-width: 0;
                padding: 1.5rem;
                border: .2rem solid #e8e2d8;
                border-radius: 1.5rem;
                background: #faf9f5;
                cursor: pointer;
                transition: .2s ease;
            }

            .order-type-option:hover,
            .order-type-option.selected {
                border-color: var(--checkout-green);
                background: #f5f8f1;
            }

            .order-type-option input {
                position: absolute;
                width: 1px;
                height: 1px;
                opacity: 0;
                pointer-events: none;
            }

            .order-type-icon {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 4.5rem;
                height: 4.5rem;
                flex-shrink: 0;
                border: .15rem solid #ddd;
                border-radius: 50%;
                background: #fff;
                font-size: 1.8rem;
                transition: .2s ease;
            }

            .order-type-option.selected .order-type-icon {
                border-color: var(--checkout-green);
                background: var(--checkout-green);
                color: #fff;
            }

            .order-type-text {
                display: flex;
                flex: 1;
                flex-direction: column;
                gap: .3rem;
                min-width: 0;
            }

            .order-type-text strong {
                color: var(--checkout-heading);
                font-size: 1.35rem;
            }

            .order-type-text small {
                color: #888;
                font-size: 1.05rem;
                line-height: 1.5;
            }

            .order-type-option b {
                flex-shrink: 0;
                color: var(--checkout-green);
                font-size: 1.1rem;
                white-space: nowrap;
            }

            .pickup-info {
                display: flex;
                align-items: center;
                gap: 1.2rem;
                margin-bottom: 1.5rem;
                padding: 1.4rem;
                border: .15rem solid #dce8d5;
                border-radius: 1.2rem;
                background: #f4f7ef;
            }

            .pickup-info>i {
                flex-shrink: 0;
                color: var(--checkout-green);
                font-size: 2rem;
            }

            .pickup-info div {
                display: flex;
                flex-direction: column;
                gap: .25rem;
                min-width: 0;
            }

            .pickup-info strong {
                color: var(--checkout-heading);
                font-size: 1.3rem;
            }

            .pickup-info span {
                color: #777;
                font-size: 1.1rem;
                line-height: 1.6;
            }

            /* =========================================================
            12. PAYMENT METHOD
            ========================================================= */

            .payment-title {
                margin-top: 3rem !important;
                margin-bottom: 1.5rem !important;
            }

            .payment-options {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1rem;
            }

            .payment-option {
                display: flex;
                align-items: center;
                gap: 1rem;
                min-width: 0;
                padding: 1.4rem;
                border: .1rem solid #ddd;
                border-radius: 1.2rem;
                background: #fff;
                cursor: pointer;
                transition: .2s ease;
            }

            .payment-option:hover {
                border-color: var(--checkout-main);
                background: #fdfaf6;
            }

            .payment-option:has(input:checked) {
                border-color: var(--checkout-main);
                background: #f8f5ef;
            }

            .payment-option input {
                width: 1.7rem;
                height: 1.7rem;
                flex-shrink: 0;
                accent-color: var(--checkout-main);
                cursor: pointer;
            }

            .payment-option i {
                width: 2.5rem;
                flex-shrink: 0;
                color: var(--checkout-main);
                font-size: 1.7rem;
                text-align: center;
            }

            .payment-option span {
                min-width: 0;
                color: var(--checkout-text);
                font-size: 1.2rem;
                line-height: 1.5;
            }

            /* =========================================================
            13. ORDER LIST
            ========================================================= */

            .order-list {
                margin-bottom: 1rem;
            }

            .order-item {
                display: flex;
                align-items: center;
                gap: 1.3rem;
                min-width: 0;
                padding: 1.4rem 0;
                border-bottom: .1rem solid #eee;
            }

            .order-item:last-child {
                border-bottom: none;
            }

            .order-item-image {
                position: relative;
                width: 7rem;
                height: 7rem;
                flex-shrink: 0;
                overflow: hidden;
                border-radius: 1.2rem;
                background: #f5f1ea;
            }

            .order-item-image img {
                display: block;
                width: 100%;
                height: 100%;
                object-fit: cover;
            }

            .order-item-qty {
                position: absolute;
                right: .4rem;
                bottom: .4rem;
                display: flex;
                align-items: center;
                justify-content: center;
                min-width: 2rem;
                height: 2rem;
                padding: 0 .4rem;
                border-radius: .5rem;
                background: var(--checkout-main);
                color: #fff;
                font-size: 1rem;
                font-weight: 600;
            }

            .order-item-info {
                flex: 1;
                min-width: 0;
            }

            .order-item-category {
                display: inline-block;
                margin-bottom: .4rem;
                padding: .3rem .8rem;
                border-radius: 5rem;
                background: #f4efe7;
                color: var(--checkout-main);
                font-size: 1rem;
            }

            .order-item-info h3 {
                overflow: hidden;
                margin-bottom: .3rem;
                color: var(--checkout-heading);
                font-size: 1.35rem;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .order-item-info p {
                color: #999;
                font-size: 1.1rem;
            }

            .order-item-price {
                flex-shrink: 0;
                color: var(--checkout-main);
                font-size: 1.25rem;
                font-weight: 700;
                text-align: right;
                white-space: nowrap;
            }

            /* =========================================================
            14. ORDER SUMMARY
            ========================================================= */

            .summary {
                margin-top: 1rem;
                padding-top: 1.5rem;
                border-top: .1rem solid #eee;
            }

            .summary-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 1rem;
                padding: .8rem 0;
                color: #777;
                font-size: 1.25rem;
            }

            .summary-row span {
                min-width: 0;
                line-height: 1.5;
            }

            .summary-row strong {
                flex-shrink: 0;
                color: var(--checkout-text);
                font-weight: 600;
                text-align: right;
            }

            .summary-row i {
                margin-right: .4rem;
                color: var(--checkout-main);
            }

            .free-shipping {
                color: var(--checkout-green) !important;
            }

            .summary-total {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 1rem;
                margin-top: 1rem;
                padding: 1.5rem 0 0;
                border-top: .1rem solid #ddd;
            }

            .summary-total span {
                color: var(--checkout-text);
                font-size: 1.35rem;
                font-weight: 600;
            }

            .summary-total strong {
                color: var(--checkout-main);
                font-size: 2rem;
                text-align: right;
                overflow-wrap: anywhere;
            }

            /* =========================================================
            15. PROMO CHECKOUT
            ========================================================= */

            .promo-checkout {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 1rem;
                margin-top: 1rem;
                padding: 1.2rem 1.4rem;
                border: .1rem solid #dbe8d5;
                border-radius: 1rem;
                background: #f4f8f2;
            }

            .promo-checkout-left {
                display: flex;
                align-items: center;
                gap: 1rem;
                min-width: 0;
            }

            .promo-checkout-icon {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 3.6rem;
                height: 3.6rem;
                flex-shrink: 0;
                border-radius: 50%;
                background: var(--checkout-green);
                color: #fff;
            }

            .promo-checkout-text {
                min-width: 0;
            }

            .promo-checkout-text strong {
                display: block;
                color: var(--checkout-green);
                font-size: 1.15rem;
            }

            .promo-checkout-text span {
                display: block;
                margin-top: .2rem;
                color: #777;
                font-size: 1rem;
                line-height: 1.5;
            }

            .promo-checkout-code {
                flex-shrink: 0;
                padding: .5rem .8rem;
                border: .1rem solid #ddd;
                border-radius: .6rem;
                background: #fff;
                color: var(--checkout-main);
                font-size: 1rem;
                font-weight: 700;
                white-space: nowrap;
            }

            /* =========================================================
            16. SHIPPING INFO
            ========================================================= */

            .free-box {
                display: flex;
                align-items: center;
                gap: 1rem;
                margin-top: 1.5rem;
                padding: 1.2rem;
                border: .1rem solid #dbe8d5;
                border-radius: 1rem;
                background: #f4f8f2;
            }

            .free-box>i {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 3.5rem;
                height: 3.5rem;
                flex-shrink: 0;
                border-radius: 50%;
                background: var(--checkout-green);
                color: #fff;
            }

            .free-box div {
                min-width: 0;
            }

            .free-box strong {
                display: block;
                color: var(--checkout-green);
                font-size: 1.2rem;
                line-height: 1.5;
            }

            .free-box span {
                display: block;
                margin-top: .2rem;
                color: #777;
                font-size: 1.05rem;
                line-height: 1.5;
            }

            /* =========================================================
            17. CHECKOUT BUTTONS
            ========================================================= */

            .btn-checkout {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: .8rem;
                width: 100%;
                min-height: 5rem;
                margin-top: 2rem;
                padding: 1.4rem 2rem;
                border: none;
                border-radius: 1rem;
                background: var(--checkout-main);
                color: #fff;
                font-size: 1.3rem;
                font-weight: 600;
                cursor: pointer;
                transition: .2s ease;
            }

            .btn-checkout:hover {
                background: #2f2424;
                transform: translateY(-2px);
            }

            .btn-kembali {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: .7rem;
                width: 100%;
                min-height: 4.7rem;
                margin-top: 1rem;
                padding: 1.2rem 2rem;
                border: .1rem solid #ddd;
                border-radius: 1rem;
                background: #fff;
                color: var(--checkout-text);
                font-size: 1.2rem;
                font-weight: 500;
                text-decoration: none;
                transition: .2s ease;
            }

            .btn-kembali:hover {
                border-color: var(--checkout-main);
                background: #f8f5ef;
            }

            /* =========================================================
            18. SECURITY INFO
            ========================================================= */

            .security-info {
                margin-top: 2rem;
                padding: 1.5rem;
                border: .1rem solid #eadfce;
                border-radius: 1.2rem;
                background: #f8f4ed;
            }

            .security-info h3 {
                display: flex;
                align-items: center;
                gap: .7rem;
                margin-bottom: .8rem;
                color: var(--checkout-text);
                font-size: 1.35rem;
            }

            .security-info h3 i {
                color: var(--checkout-green);
            }

            .security-info p {
                color: #777;
                font-size: 1.15rem;
                line-height: 1.7;
            }

            /* =========================================================
            19. FOOTER
            ========================================================= */

            .footer .box-container {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 2rem;
            }

            .footer .box {
                min-width: 0;
            }

            .footer .box a {
                overflow-wrap: anywhere;
            }

            .footer .credit {
                text-align: center;
            }

            /* =========================================================
            20. TABLET BESAR
            ========================================================= */

            @media (max-width: 1100px) {
                .checkout-hero {
                    padding-right: 4%;
                    padding-left: 4%;
                }

                .checkout-section {
                    padding-right: 4%;
                    padding-left: 4%;
                }

                .checkout-container {
                    grid-template-columns: minmax(0, 1fr);
                    gap: 2rem;
                }

                .checkout-container>div:last-child {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr);
                    gap: 1.5rem;
                }

                .checkout-container>div:last-child .checkout-card {
                    width: 100%;
                }

                .checkout-container>div:last-child .security-info {
                    margin-top: 0;
                }
            }

            /* =========================================================
            21. TABLET
            ========================================================= */

            @media (max-width: 768px) {
                .header .user-box {
                    gap: .8rem;
                }

                .user-data {
                    display: none;
                }

                #menu-btn {
                    display: block;
                }

                .header {
                    position: relative;
                }

                .header .navbar {
                    position: absolute;
                    top: 100%;
                    right: 0;
                    left: 0;
                    z-index: 1000;
                    display: none;
                    padding: 1rem;
                    border-top: .1rem solid #eee;
                    background: #fff;
                    box-shadow: 0 .8rem 1.5rem rgba(0, 0, 0, .08);
                }

                .header .navbar.active {
                    display: block;
                }

                .header .navbar a {
                    display: block;
                    padding: 1.2rem;
                    border-radius: .8rem;
                    font-size: 1.4rem;
                }

                .header .navbar a:hover {
                    background: #f7f3ef;
                }

                .checkout-hero {
                    padding: 4rem 3% 3rem;
                }

                .checkout-hero h1 {
                    font-size: 3rem;
                }

                .checkout-hero p {
                    font-size: 1.3rem;
                }

                .checkout-section {
                    padding: 1rem 3% 5rem;
                }

                .checkout-card {
                    padding: 2rem;
                }

                .checkout-container {
                    gap: 1.8rem;
                }

                .form-row {
                    gap: 1.2rem;
                }

                .order-type-options {
                    gap: 1rem;
                }

                .order-type-option {
                    padding: 1.2rem;
                }

                .payment-options {
                    gap: .8rem;
                }

                .footer .box-container {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            /* =========================================================
            22. MOBILE
            ========================================================= */

            @media (max-width: 550px) {
                .header .user-box {
                    gap: .7rem;
                }

                .cart-link {
                    width: 4rem;
                    height: 4rem;
                    font-size: 1.6rem;
                }

                .user-profile-btn,
                .user-profile-link {
                    width: 4rem;
                    height: 4rem;
                }

                .checkout-hero {
                    padding: 2rem 2rem 2.5rem;
                }

                .checkout-label {
                    padding: .6rem 1.2rem;
                    font-size: 1.1rem;
                }

                .checkout-hero h1 {
                    font-size: 2.6rem;
                }

                .checkout-hero p {
                    font-size: 1.2rem;
                    line-height: 1.7;
                }

                .checkout-steps {
                    gap: 0;
                    margin-bottom: 2.5rem;
                    padding: 0 2rem;
                }

                .step {
                    gap: .5rem;
                    font-size: 1rem;
                }

                .step-number {
                    width: 3rem;
                    height: 3rem;
                    font-size: 1.1rem;
                }

                .step-line {
                    flex: 1;
                    width: auto;
                    margin: 0 .7rem;
                }

                .checkout-section {
                    padding: .5rem 1.5rem 4rem;
                }

                .checkout-container {
                    gap: 1.5rem;
                }

                .checkout-card {
                    padding: 1.6rem;
                    border-radius: 1.5rem;
                }

                .card-header {
                    gap: .7rem;
                    margin-bottom: 1.5rem;
                    padding-bottom: 1.2rem;
                }

                .checkout-card h2 {
                    gap: .7rem;
                    font-size: 1.65rem;
                }

                .item-badge {
                    padding: .5rem .9rem;
                    font-size: 1rem;
                }

                .form-row {
                    grid-template-columns: minmax(0, 1fr);
                    gap: 0;
                }

                .form-group {
                    margin-bottom: 1.4rem;
                }

                .form-group label {
                    font-size: 1.2rem;
                }

                .form-group input,
                .form-group textarea {
                    padding: 1.1rem 1.2rem;
                    font-size: 1.2rem;
                }

                .order-type-title {
                    font-size: 1.3rem;
                }

                .order-type-options {
                    grid-template-columns: minmax(0, 1fr);
                    gap: .9rem;
                }

                .order-type-option {
                    gap: 1rem;
                    padding: 1.2rem;
                }

                .order-type-icon {
                    width: 4rem;
                    height: 4rem;
                    font-size: 1.6rem;
                }

                .order-type-text strong {
                    font-size: 1.25rem;
                }

                .order-type-text small {
                    font-size: 1rem;
                }

                .order-type-option b {
                    font-size: 1rem;
                }

                .pickup-info {
                    align-items: flex-start;
                    padding: 1.2rem;
                }

                .pickup-info strong {
                    font-size: 1.2rem;
                }

                .pickup-info span {
                    font-size: 1rem;
                }

                .payment-title {
                    margin-top: 2.3rem !important;
                }

                .payment-options {
                    grid-template-columns: minmax(0, 1fr);
                    gap: .8rem;
                }

                .payment-option {
                    padding: 1.2rem;
                }

                .payment-option span {
                    font-size: 1.15rem;
                }

                .order-item {
                    gap: 1rem;
                    padding: 1.2rem 0;
                }

                .order-item-image {
                    width: 6.2rem;
                    height: 6.2rem;
                }

                .order-item-info h3 {
                    font-size: 1.2rem;
                }

                .order-item-info p {
                    font-size: 1rem;
                }

                .order-item-price {
                    font-size: 1.1rem;
                }

                .summary-row {
                    font-size: 1.15rem;
                }

                .summary-total span {
                    font-size: 1.2rem;
                }

                .summary-total strong {
                    font-size: 1.7rem;
                }

                .promo-checkout {
                    align-items: flex-start;
                    flex-direction: column;
                    padding: 1.1rem;
                }

                .promo-checkout-left {
                    width: 100%;
                }

                .promo-checkout-code {
                    align-self: flex-start;
                    margin-left: 4.6rem;
                }

                .free-box {
                    align-items: flex-start;
                    padding: 1.1rem;
                }

                .free-box strong {
                    font-size: 1.1rem;
                }

                .free-box span {
                    font-size: 1rem;
                }

                .btn-checkout {
                    min-height: 4.8rem;
                    padding: 1.2rem;
                    font-size: 1.2rem;
                }

                .btn-kembali {
                    min-height: 4.5rem;
                    font-size: 1.15rem;
                }

                .security-info {
                    padding: 1.3rem;
                }

                .security-info h3 {
                    font-size: 1.2rem;
                }

                .security-info p {
                    font-size: 1.05rem;
                }

                .footer .box-container {
                    grid-template-columns: minmax(0, 1fr);
                    gap: 1.5rem;
                }
            }

            /* =========================================================
            23. MOBILE KECIL
            ========================================================= */

            @media (max-width: 380px) {
                .checkout-hero {
                    padding-right: 1.5rem;
                    padding-left: 1.5rem;
                }

                .checkout-hero h1 {
                    font-size: 2.3rem;
                }

                .checkout-steps {
                    padding-right: 1rem;
                    padding-left: 1rem;
                }

                .step {
                    gap: .4rem;
                    font-size: .9rem;
                }

                .step-number {
                    width: 2.7rem;
                    height: 2.7rem;
                }

                .step-line {
                    margin: 0 .5rem;
                }

                .checkout-section {
                    padding-right: 1rem;
                    padding-left: 1rem;
                }

                .checkout-card {
                    padding: 1.3rem;
                }

                .checkout-card h2 {
                    font-size: 1.45rem;
                }

                .card-header {
                    align-items: flex-start;
                }

                .item-badge {
                    font-size: .9rem;
                }

                .order-type-option {
                    gap: .8rem;
                    padding: 1rem;
                }

                .order-type-icon {
                    width: 3.6rem;
                    height: 3.6rem;
                    font-size: 1.4rem;
                }

                .order-type-text strong {
                    font-size: 1.15rem;
                }

                .order-type-text small {
                    font-size: .9rem;
                }

                .order-item-image {
                    width: 5.5rem;
                    height: 5.5rem;
                }

                .order-item {
                    gap: .8rem;
                }

                .order-item-price {
                    font-size: 1rem;
                }

                .summary-total {
                    align-items: flex-start;
                    flex-direction: column;
                }

                .summary-total strong {
                    font-size: 1.8rem;
                }

                .promo-checkout-code {
                    margin-left: 0;
                }
            }

            /* =========================================================
            24. EXTRA SMALL DEVICE
            ========================================================= */

            @media (max-width: 320px) {
                .header .user-box {
                    gap: .5rem;
                }

                .cart-link {
                    width: 3.6rem;
                    height: 3.6rem;
                }

                .user-profile-btn,
                .user-profile-link {
                    width: 3.6rem;
                    height: 3.6rem;
                }

                #menu-btn {
                    font-size: 2.2rem;
                }

                .checkout-label {
                    font-size: 1rem;
                }

                .checkout-hero h1 {
                    font-size: 2.1rem;
                }

                .step {
                    font-size: .8rem;
                }

                .step-number {
                    width: 2.4rem;
                    height: 2.4rem;
                }

                .checkout-card {
                    padding: 1.1rem;
                }

                .card-header h2 {
                    font-size: 1.3rem;
                }

                .order-item-price {
                    font-size: .9rem;
                }

                .payment-option {
                    gap: .7rem;
                    padding: 1rem;
                }
            }

            /* =========================================================
   PETA LOKASI DELIVERY
========================================================= */

            .delivery-map-wrapper {
                margin-top: 1.5rem;
                margin-bottom: 2rem;
            }

            .delivery-map-wrapper h3 {
                margin-bottom: 1rem;
                color: var(--checkout-heading);
                font-size: 1.4rem;
            }

            .delivery-map-wrapper p {
                margin-bottom: 1rem;
                color: var(--checkout-muted);
                font-size: 1.15rem;
                line-height: 1.6;
            }

            .map-search {
                display: flex;
                gap: .8rem;
                margin-bottom: 1rem;
            }

            .map-search input {
                flex: 1;
                min-width: 0;
                padding: 1.1rem;
                border: .1rem solid #ddd;
                border-radius: .8rem;
                font-size: 1.2rem;
            }

            .map-search button,
            .btn-location {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: .7rem;
                padding: 1.1rem 1.4rem;
                border: none;
                border-radius: .8rem;
                background: var(--checkout-green);
                color: white;
                font-size: 1.15rem;
                cursor: pointer;
            }

            .btn-location {
                width: 100%;
                margin-bottom: 1rem;
            }

            .map-search button:hover,
            .btn-location:hover {
                background: #3f6540;
            }

            #deliveryMap {
                z-index: 1;
                width: 100%;
                height: 32rem;
                overflow: hidden;
                border: .1rem solid #ddd;
                border-radius: 1.2rem;
            }

            .map-coordinate {
                margin-top: 1rem;
                padding: 1rem;
                border-radius: .8rem;
                background: #f5f8f1;
                color: var(--checkout-green);
                font-size: 1.1rem;
                overflow-wrap: anywhere;
            }

            @media (max-width: 550px) {
                #deliveryMap {
                    height: 27rem;
                }

                .map-search {
                    flex-direction: column;
                }

                .map-search button {
                    width: 100%;
                }
            }
        </style>
    </head>

    <body>
        <?php include __DIR__ . '/navbar.php'; ?>

        <section class="checkout-hero">

            <div class="checkout-label">
                <i class="fas fa-receipt"></i>
                TOKU COFFEE CHECKOUT
            </div>

            <h1>
                Selesaikan
                <span>Pesananmu</span>
            </h1>

            <p>
                Pilih Take Away atau Delivery, lengkapi data pelanggan,
                lalu pilih metode pembayaran.
            </p>

        </section>

        <!-- ======================================================
            CHECKOUT STEPS
        ======================================================= -->

        <div class="checkout-steps">

            <div class="step active">
                <div class="step-number">
                    <i class="fas fa-shopping-bag"></i>
                </div>
                <span>Keranjang</span>
            </div>

            <div class="step-line"></div>

            <div class="step active">
                <div class="step-number">
                    <i class="fas fa-location-dot"></i>
                </div>
                <span>Checkout</span>
            </div>

            <div class="step-line"></div>

            <div class="step">
                <div class="step-number">
                    <i class="fas fa-check"></i>
                </div>
                <span>Selesai</span>
            </div>

        </div>

        <!-- ======================================================
            CHECKOUT SECTION
        ======================================================= -->

        <section class="checkout-section">

            <div class="checkout-container">

                <!-- ==================================================
                    FORM CHECKOUT
                =================================================== -->

                <div class="checkout-card">

                    <div class="card-header">

                        <h2>
                            <i class="fas fa-bag-shopping"></i>
                            Tipe Pesanan & Data Pelanggan
                        </h2>

                        <span class="item-badge">
                            <?= (int)$totalItem ?> item
                        </span>

                    </div>

                    <?php if ($errorCheckout !== ''): ?>
                        <div class="checkout-error">
                            <i class="fas fa-circle-exclamation"></i>
                            <span><?= e($errorCheckout) ?></span>
                        </div>
                    <?php endif; ?>

                    <form
                        method="POST"
                        action="checkout.php"
                        onsubmit="return konfirmasiPesanan();">

                        <input type="hidden" name="action" value="buat_pesanan">

                        <!-- TIPE PESANAN -->

                        <div class="order-type-title">
                            <i class="fas fa-store"></i>
                            Pilih Cara Menerima Pesanan
                        </div>

                        <div class="order-type-options">

                            <label class="order-type-option <?= $orderTypeCheckout === 'Take Away' ? 'selected' : '' ?>">

                                <input
                                    type="radio"
                                    name="tipe_pesanan"
                                    value="Take Away"
                                    <?= $orderTypeCheckout === 'Take Away' ? 'checked' : '' ?>
                                    required
                                    onchange="toggleOrderType()">

                                <span class="order-type-icon">
                                    <i class="fas fa-bag-shopping"></i>
                                </span>

                                <span class="order-type-text">
                                    <strong>Take Away</strong>
                                    <small>Ambil langsung di Toku Coffee</small>
                                </span>

                                <b>Gratis</b>

                            </label>

                            <label class="order-type-option <?= $orderTypeCheckout === 'Delivery' ? 'selected' : '' ?>">

                                <input
                                    type="radio"
                                    name="tipe_pesanan"
                                    value="Delivery"
                                    <?= $orderTypeCheckout === 'Delivery' ? 'checked' : '' ?>
                                    onchange="toggleOrderType()">

                                <span class="order-type-icon">
                                    <i class="fas fa-truck-fast"></i>
                                </span>

                                <span class="order-type-text">
                                    <strong>Delivery</strong>
                                    <small>Pesanan diantar ke alamat</small>
                                </span>

                                <b><?= rupiah(10000) ?></b>

                            </label>

                        </div>

                        <!-- TAKE AWAY INFO -->

                        <div
                            id="takeAwayInfo"
                            class="pickup-info"
                            style="<?= $orderTypeCheckout === 'Take Away' ? '' : 'display:none;' ?>">

                            <i class="fas fa-store"></i>

                            <div>
                                <strong>Pengambilan di Toku Coffee</strong>
                                <span>
                                    Pesanan akan disiapkan untuk diambil langsung di outlet.
                                </span>
                            </div>

                        </div>

                        <!-- NAMA -->

                        <div class="form-group">

                            <label>
                                <i class="fas fa-user"></i>
                                Nama Pelanggan
                            </label>

                            <input
                                type="text"
                                name="nama"
                                value="<?= e($namaCheckout) ?>"
                                placeholder="Masukkan nama pelanggan"
                                required>

                        </div>

                        <!-- EMAIL DAN TELEPON -->

                        <div class="form-row">

                            <div class="form-group">

                                <label>
                                    <i class="fas fa-envelope"></i>
                                    Email
                                </label>

                                <input
                                    type="email"
                                    name="email"
                                    value="<?= e($emailCheckout) ?>"
                                    placeholder="contoh@email.com">

                            </div>

                            <div class="form-group">

                                <label>
                                    <i class="fas fa-phone"></i>
                                    Nomor Telepon
                                </label>

                                <input
                                    type="text"
                                    name="telepon"
                                    value="<?= e($teleponCheckout) ?>"
                                    placeholder="08xxxxxxxxxx"
                                    required>

                            </div>

                        </div>

                        <!-- ALAMAT PENGIRIMAN -->

                        <div
                            id="deliveryFields"
                            style="<?= $orderTypeCheckout === 'Take Away' ? 'display:none;' : '' ?>">

                            <div class="form-group">

                                <label>
                                    <i class="fas fa-city"></i>
                                    Kota
                                </label>

                                <input
                                    id="kota"
                                    type="text"
                                    name="kota"
                                    value="<?= e($kotaCheckout) ?>"
                                    placeholder="Contoh: Jayapura"
                                    <?= $orderTypeCheckout === 'Delivery' ? 'required' : '' ?>>

                            </div>

                            <div class="form-group">

                                <label>
                                    <i class="fas fa-map-location-dot"></i>
                                    Alamat Lengkap
                                </label>

                                <textarea
                                    id="alamat"
                                    name="alamat"
                                    placeholder="Masukkan alamat lengkap pengiriman..."
                                    <?= $orderTypeCheckout === 'Delivery' ? 'required' : '' ?>><?= e($alamatCheckout) ?></textarea>

                                <!-- PETA LOKASI PENGIRIMAN -->

                                <div class="delivery-map-wrapper">

                                    <h3>
                                        <i class="fas fa-map-marked-alt"></i>
                                        Tentukan Lokasi Pengiriman
                                    </h3>

                                    <p>
                                        Cari alamat atau geser pin pada peta untuk menentukan
                                        titik lokasi pengiriman pesanan.
                                    </p>

                                    <div class="map-search">

                                        <input
                                            type="text"
                                            id="mapSearchInput"
                                            placeholder="Cari nama jalan, gedung, atau lokasi...">

                                        <button type="button" onclick="cariLokasi()">
                                            <i class="fas fa-search"></i>
                                            Cari
                                        </button>

                                    </div>

                                    <button
                                        type="button"
                                        class="btn-location"
                                        onclick="gunakanLokasiSaya()">

                                        <i class="fas fa-location-crosshairs"></i>
                                        Gunakan Lokasi Saya

                                    </button>

                                    <div id="deliveryMap"></div>

                                    <div class="map-coordinate">
                                        <strong>Koordinat Lokasi:</strong>
                                        <div id="coordinateText">
                                            Lokasi belum ditentukan.
                                        </div>
                                    </div>

                                    <input
                                        type="hidden"
                                        name="latitude"
                                        id="latitude">

                                    <input
                                        type="hidden"
                                        name="longitude"
                                        id="longitude">

                                </div>
                            </div>

                        </div>

                        <!-- METODE PEMBAYARAN -->

                        <h2 class="payment-title">
                            <i class="fas fa-credit-card"></i>
                            Metode Pembayaran
                        </h2>

                        <div class="payment-options">

                            <label class="payment-option">

                                <input
                                    type="radio"
                                    name="metode_pembayaran"
                                    value="COD"
                                    <?= $metodePembayaranCheckout === 'COD' ? 'checked' : '' ?>
                                    required>

                                <i class="fas fa-money-bill-wave"></i>

                                <span>COD / Bayar di Tempat</span>

                            </label>

                            <label class="payment-option">

                                <input
                                    type="radio"
                                    name="metode_pembayaran"
                                    value="QRIS"
                                    <?= $metodePembayaranCheckout === 'QRIS' ? 'checked' : '' ?>>

                                <i class="fas fa-qrcode"></i>

                                <span>QRIS</span>

                            </label>

                            <label class="payment-option">

                                <input
                                    type="radio"
                                    name="metode_pembayaran"
                                    value="Transfer Bank"
                                    <?= $metodePembayaranCheckout === 'Transfer Bank' ? 'checked' : '' ?>>

                                <i class="fas fa-building-columns"></i>

                                <span>Transfer Bank</span>

                            </label>

                            <label class="payment-option">

                                <input
                                    type="radio"
                                    name="metode_pembayaran"
                                    value="E-Wallet"
                                    <?= $metodePembayaranCheckout === 'E-Wallet' ? 'checked' : '' ?>>

                                <i class="fas fa-wallet"></i>

                                <span>E-Wallet</span>

                            </label>

                        </div>

                        <!-- BUTTON CHECKOUT -->

                        <button type="submit" class="btn-checkout">

                            <i class="fas fa-check-circle"></i>
                            Lanjutkan Pesanan

                        </button>

                        <a href="keranjang.php" class="btn-kembali">

                            <i class="fas fa-arrow-left"></i>
                            Kembali ke Keranjang

                        </a>

                    </form>

                </div>

                <!-- ==================================================
                    RINGKASAN PESANAN
                =================================================== -->

                <div>

                    <div class="checkout-card">

                        <div class="card-header">

                            <h2>
                                <i class="fas fa-receipt"></i>
                                Pesanan Saya
                            </h2>

                            <span class="item-badge">
                                <?= count($produkCheckout) ?> produk
                            </span>

                        </div>

                        <div class="order-list">

                            <?php foreach ($produkCheckout as $produk): ?>

                                <div class="order-item">

                                    <div class="order-item-image">

                                        <img
                                            src="<?= e($produk['gambar']) ?>"
                                            alt="<?= e($produk['nama_produk']) ?>"
                                            onerror="this.src='../upload/toku-americano.png';">

                                        <span class="order-item-qty">
                                            <?= (int)$produk['qty'] ?>
                                        </span>

                                    </div>

                                    <div class="order-item-info">

                                        <span class="order-item-category">
                                            <?= e($produk['kategori']) ?>
                                        </span>

                                        <h3>
                                            <?= e($produk['nama_produk']) ?>
                                        </h3>

                                        <p>
                                            <?= rupiah($produk['harga']) ?> / item
                                        </p>

                                    </div>

                                    <div class="order-item-price">
                                        <?= rupiah($produk['jumlah']) ?>
                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <!-- RINGKASAN TOTAL -->

                        <div class="summary">

                            <div class="summary-row">

                                <span>Total Item</span>

                                <strong>
                                    <?= (int)$totalItem ?> item
                                </strong>

                            </div>

                            <div class="summary-row">

                                <span>Subtotal</span>

                                <strong>
                                    <?= rupiah($subtotal) ?>
                                </strong>

                            </div>

                            <?php if ($diskonPromo > 0): ?>

                                <div class="summary-row">

                                    <span>
                                        <i class="fas fa-tag"></i>
                                        Promo (<?= e($kodePromo) ?>)
                                    </span>

                                    <strong style="color:#527853;">
                                        - <?= rupiah($diskonPromo) ?>
                                    </strong>

                                </div>

                            <?php endif; ?>

                            <div class="summary-row">

                                <span>Ongkir</span>

                                <strong class="free-shipping" id="summaryOngkir">
                                    <?= $orderTypeCheckout === 'Take Away' ? 'Gratis' : rupiah($ongkir) ?>
                                </strong>

                            </div>

                            <div class="summary-total">

                                <span>Total Pembayaran</span>

                                <strong id="summaryTotal">
                                    <?= rupiah($totalBayar) ?>
                                </strong>

                            </div>

                        </div>

                        <!-- PROMO AKTIF -->

                        <?php if ($diskonPromo > 0): ?>

                            <div class="promo-checkout">

                                <div class="promo-checkout-left">

                                    <div class="promo-checkout-icon">
                                        <i class="fas fa-tag"></i>
                                    </div>

                                    <div class="promo-checkout-text">

                                        <strong>Promo berhasil digunakan</strong>

                                        <span>
                                            <?= e($namaPromo) ?>
                                        </span>

                                    </div>

                                </div>

                                <div class="promo-checkout-code">
                                    <?= e($kodePromo) ?>
                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- INFORMASI ONGKIR -->

                        <div class="free-box">

                            <i class="fas fa-truck-fast"></i>

                            <div>

                                <strong id="shippingTitle">
                                    <?= $orderTypeCheckout === 'Take Away'
                                        ? 'Take Away - Gratis'
                                        : 'Delivery - Ongkir ' . e(rupiah($ongkir)) ?>
                                </strong>

                                <span id="shippingText">
                                    <?= $orderTypeCheckout === 'Take Away'
                                        ? 'Ambil langsung di outlet Toku Coffee.'
                                        : 'Pesanan akan diantar ke alamat yang kamu masukkan.' ?>
                                </span>

                            </div>

                        </div>

                    </div>

                    <!-- SECURITY INFO -->

                    <div class="security-info">

                        <h3>
                            <i class="fas fa-shield-halved"></i>
                            Checkout Aman
                        </h3>

                        <p>
                            Pastikan tipe pesanan, nama, nomor telepon,
                            alamat (untuk Delivery), dan metode pembayaran
                            sudah benar sebelum melanjutkan pesanan.
                        </p>

                    </div>

                </div>

            </div>

        </section>

        <!-- ======================================================
            FOOTER
        ======================================================= -->

        <section class="footer" id="footer">

            <div class="box-container">

                <div class="box">

                    <h3>Toku Coffee</h3>

                    <a href="index.php">Beranda</a>
                    <a href="index.php#menu">Menu</a>
                    <a href="index.php#about">Tentang Kami</a>

                </div>

                <div class="box">

                    <h3>Akun</h3>

                    <a href="akun-pelanggan.php">
                        <i class="fas fa-user"></i>
                        Akun Saya
                    </a>

                    <a href="akun-pelanggan.php#riwayat">
                        <i class="fas fa-receipt"></i>
                        Pesanan Saya
                    </a>

                </div>

                <div class="box">

                    <h3>Menu</h3>

                    <a href="index.php#menu">
                        <i class="fas fa-mug-hot"></i>
                        Semua Menu
                    </a>

                    <a href="keranjang.php">
                        <i class="fas fa-shopping-bag"></i>
                        Keranjang (<?= $jumlahKeranjang ?>)
                    </a>

                </div>

                <div class="box">

                    <h3>Hubungi Kami</h3>

                    <a href="tel:+6281200000000">
                        <i class="fas fa-phone"></i>
                        +62 812-0000-0000
                    </a>

                    <a href="mailto:hallo@tokucoffee.id">
                        <i class="fas fa-envelope"></i>
                        hallo@tokucoffee.id
                    </a>

                </div>

            </div>

            <div class="credit">

                &copy; <?= date('Y') ?>

                <span>Toku Coffee</span>

                | Seluruh hak cipta dilindungi

            </div>

        </section>


        <script>
            function formatRupiah(angka) {
                return 'Rp ' + Number(angka).toLocaleString('id-ID');
            }


            function toggleOrderType() {

                const selected =
                    document.querySelector('input[name="tipe_pesanan"]:checked')?.value ||
                    'Delivery';

                const deliveryFields =
                    document.getElementById('deliveryFields');

                const takeAwayInfo =
                    document.getElementById('takeAwayInfo');

                const kota =
                    document.getElementById('kota');

                const alamat =
                    document.getElementById('alamat');

                const title =
                    document.getElementById('shippingTitle');

                const text =
                    document.getElementById('shippingText');

                const summaryOngkir =
                    document.getElementById('summaryOngkir');

                const summaryTotal =
                    document.getElementById('summaryTotal');

                const subtotal =
                    <?= json_encode((float)$subtotal) ?>;

                const diskonPromo =
                    <?= json_encode((float)$diskonPromo) ?>;

                const ongkirDelivery = 10000;

                const subtotalSetelahPromo =
                    Math.max(0, subtotal - diskonPromo);

                const ongkirSekarang =
                    selected === 'Take Away' ? 0 : ongkirDelivery;

                const totalSekarang =
                    subtotalSetelahPromo + ongkirSekarang;


                document.querySelectorAll('.order-type-option').forEach(el => {
                    el.classList.remove('selected');
                });

                document
                    .querySelector('input[name="tipe_pesanan"]:checked')
                    ?.closest('.order-type-option')
                    ?.classList.add('selected');

                /* TAKE AWAY */

                if (selected === 'Take Away') {

                    deliveryFields.style.display = 'none';
                    takeAwayInfo.style.display = 'flex';

                    kota.required = false;
                    alamat.required = false;

                    title.textContent = 'Take Away - Gratis';
                    text.textContent = 'Ambil langsung di outlet Toku Coffee.';

                    if (summaryOngkir) {
                        summaryOngkir.textContent = 'Gratis';
                    }

                } else {

                    /* DELIVERY */

                    deliveryFields.style.display = 'block';
                    takeAwayInfo.style.display = 'none';

                    kota.required = true;
                    alamat.required = true;

                    title.textContent = 'Delivery - Ongkir Rp 10.000';
                    text.textContent = 'Pesanan akan diantar ke alamat yang kamu masukkan.';

                    if (summaryOngkir) {
                        summaryOngkir.textContent = formatRupiah(ongkirDelivery);
                    }
                }

                /* UPDATE TOTAL PEMBAYARAN */

                if (summaryTotal) {
                    summaryTotal.textContent = formatRupiah(totalSekarang);
                }
            }


            function konfirmasiPesanan() {

                const nama =
                    document.querySelector('input[name="nama"]')?.value.trim();

                const telepon =
                    document.querySelector('input[name="telepon"]')?.value.trim();

                const tipe =
                    document.querySelector('input[name="tipe_pesanan"]:checked')?.value;

                const metode =
                    document.querySelector('input[name="metode_pembayaran"]:checked')?.value;

                if (!nama) {
                    alert('Nama pelanggan wajib diisi.');
                    return false;
                }

                if (!telepon) {
                    alert('Nomor telepon wajib diisi.');
                    return false;
                }

                if (!tipe) {
                    alert('Silakan pilih Take Away atau Delivery.');
                    return false;
                }

                if (tipe === 'Delivery') {

                    const kota =
                        document.querySelector('input[name="kota"]')?.value.trim();

                    const alamat =
                        document.querySelector('textarea[name="alamat"]')?.value.trim();

                    if (!kota || !alamat) {
                        alert('Kota dan alamat wajib diisi untuk Delivery.');
                        return false;
                    }
                }

                if (!metode) {
                    alert('Silakan pilih metode pembayaran.');
                    return false;
                }

                let pesan = 'Tipe pesanan: ' + tipe + '\n';
                pesan += 'Pembayaran: ' + metode + '\n\n';

                if (tipe === 'Take Away') {
                    pesan += 'Pesanan akan diambil langsung di Toku Coffee.\n\n';
                } else {
                    pesan += 'Ongkir: Rp 10.000\n\n';
                }

                pesan += metode === 'COD' ?
                    'Pesanan COD akan langsung dibuat.\nApakah data pesanan sudah benar?' :
                    'Kamu akan diarahkan ke halaman pembayaran.\nApakah data pesanan sudah benar?';

                <?php if ($diskonPromo > 0): ?>
                    pesan =
                        'Promo <?= e($kodePromo) ?> aktif dengan diskon <?= e(rupiah($diskonPromo)) ?>.\n\n' +
                        pesan;
                <?php endif; ?>

                return confirm(pesan);
            }

            /* =====================================================
            JALANKAN SAAT HALAMAN DIBUKA
            ===================================================== */

            document.addEventListener('DOMContentLoaded', function() {
                toggleOrderType();
            });
        </script>
        <script>
            let deliveryMap = null;
            let deliveryMarker = null;

            const defaultMapPosition = [-2.5, 118];

            function initDeliveryMap() {

                if (deliveryMap) {
                    setTimeout(() => deliveryMap.invalidateSize(), 200);
                    return;
                }

                deliveryMap = L.map('deliveryMap').setView(
                    defaultMapPosition,
                    5
                );

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap'
                }).addTo(deliveryMap);

                deliveryMarker = L.marker(defaultMapPosition, {
                    draggable: true
                }).addTo(deliveryMap);

                deliveryMarker.on('dragend', function() {

                    const position = deliveryMarker.getLatLng();

                    setLokasi(
                        position.lat,
                        position.lng
                    );

                });

                deliveryMap.on('click', function(event) {

                    setLokasi(
                        event.latlng.lat,
                        event.latlng.lng
                    );

                });

                // Jika koordinat sudah pernah diisi,
                // gunakan kembali koordinat tersebut.

                const oldLat = document.getElementById('latitude').value;
                const oldLng = document.getElementById('longitude').value;

                if (oldLat && oldLng) {

                    setLokasi(
                        parseFloat(oldLat),
                        parseFloat(oldLng)
                    );

                }
            }


            function setLokasi(lat, lng) {

                if (!deliveryMap || !deliveryMarker) return;

                deliveryMarker.setLatLng([lat, lng]);

                deliveryMap.setView([lat, lng], 17);

                document.getElementById('latitude').value = lat.toFixed(7);
                document.getElementById('longitude').value = lng.toFixed(7);

                document.getElementById('coordinateText').textContent =
                    lat.toFixed(7) + ', ' + lng.toFixed(7);

            }


            async function cariLokasi() {

                const keyword = document
                    .getElementById('mapSearchInput')
                    .value.trim();

                if (!keyword) {
                    alert('Masukkan alamat atau nama lokasi terlebih dahulu.');
                    return;
                }

                try {

                    const url =
                        'https://nominatim.openstreetmap.org/search?' +
                        new URLSearchParams({
                            q: keyword,
                            format: 'jsonv2',
                            limit: 1,
                            countrycodes: 'id'
                        });

                    const response = await fetch(url);

                    if (!response.ok) {
                        throw new Error('Gagal mencari lokasi.');
                    }

                    const results = await response.json();

                    if (!results.length) {
                        alert('Lokasi tidak ditemukan. Coba gunakan kata kunci lain.');
                        return;
                    }

                    const location = results[0];

                    setLokasi(
                        parseFloat(location.lat),
                        parseFloat(location.lon)
                    );

                } catch (error) {

                    alert('Tidak dapat mencari lokasi. Periksa koneksi internet.');

                    console.error(error);

                }
            }


            function gunakanLokasiSaya() {

                if (!navigator.geolocation) {
                    alert('Browser tidak mendukung fitur lokasi.');
                    return;
                }

                navigator.geolocation.getCurrentPosition(

                    function(position) {

                        setLokasi(
                            position.coords.latitude,
                            position.coords.longitude
                        );

                    },

                    function(error) {

                        let pesan = 'Gagal mendapatkan lokasi.';

                        if (error.code === 1) {
                            pesan = 'Izin lokasi ditolak. Aktifkan izin lokasi pada browser.';
                        } else if (error.code === 2) {
                            pesan = 'Lokasi tidak tersedia.';
                        } else if (error.code === 3) {
                            pesan = 'Permintaan lokasi melewati batas waktu.';
                        }

                        alert(pesan);

                    },

                    {
                        enableHighAccuracy: true,
                        timeout: 15000,
                        maximumAge: 0
                    }

                );
            }

            const originalToggleOrderType = toggleOrderType;

            toggleOrderType = function() {

                originalToggleOrderType();

                const selected = document.querySelector(
                    'input[name="tipe_pesanan"]:checked'
                )?.value;

                const mapWrapper = document.querySelector(
                    '.delivery-map-wrapper'
                );

                if (!mapWrapper) return;

                if (selected === 'Delivery') {

                    mapWrapper.style.display = 'block';

                    setTimeout(function() {

                        initDeliveryMap();

                        if (deliveryMap) {
                            deliveryMap.invalidateSize();
                        }

                    }, 200);

                } else {

                    mapWrapper.style.display = 'none';

                }
            };

            const originalKonfirmasiPesanan = konfirmasiPesanan;

            konfirmasiPesanan = function() {

                const tipe = document.querySelector(
                    'input[name="tipe_pesanan"]:checked'
                )?.value;

                if (tipe === 'Delivery') {

                    const latitude = document.getElementById('latitude').value;
                    const longitude = document.getElementById('longitude').value;

                    if (!latitude || !longitude) {

                        alert('Silakan tentukan lokasi pengiriman pada peta.');

                        document.querySelector('.delivery-map-wrapper')
                            ?.scrollIntoView({
                                behavior: 'smooth',
                                block: 'center'
                            });

                        return false;
                    }
                }

                return originalKonfirmasiPesanan();

            };


            document.addEventListener('DOMContentLoaded', function() {

                const searchInput = document.getElementById('mapSearchInput');

                searchInput?.addEventListener('keydown', function(event) {

                    if (event.key === 'Enter') {
                        event.preventDefault();
                        cariLokasi();
                    }

                });

                toggleOrderType();

            });
        </script>
    </body>

    </html>
