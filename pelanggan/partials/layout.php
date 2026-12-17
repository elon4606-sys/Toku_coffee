<?php

require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


$tokuNavbarPromoFile = dirname(__DIR__) . '/sales-promo.php';

$promoList = [
    [
        'kode' => 'TOKUBARU',
        'judul' => 'Diskon 20% Pelanggan Baru',
        'deskripsi' => 'Potongan 20% maksimal Rp15.000',
        'syarat' => 'Minimal belanja Rp50.000 • Transaksi pertama',
        'icon' => 'fa-gift'
    ],
    [
        'kode' => 'TOKUHEMAT',
        'judul' => 'Hemat Rp10.000',
        'deskripsi' => 'Potongan langsung Rp10.000',
        'syarat' => 'Minimal belanja Rp75.000',
        'icon' => 'fa-tags'
    ],
    [
        'kode' => 'TOKUWEEKEND',
        'judul' => 'Weekend Coffee Sale',
        'deskripsi' => 'Diskon 15% maksimal Rp20.000',
        'syarat' => 'Minimal belanja Rp100.000',
        'icon' => 'fa-mug-hot'
    ]
];


$produkMenu = [];

if (isset($conn) && $conn instanceof mysqli) {

    $sqlSales = "
        SELECT
            p.id,
            p.nama_produk,
            p.harga,
            p.gambar,
            p.deskripsi,
            p.stok
        FROM produk p
        WHERE p.status = 'aktif'
        ORDER BY p.id DESC
    ";

    $resultSales = @$conn->query($sqlSales);

    if ($resultSales) {

        while ($rowSales = $resultSales->fetch_assoc()) {

            $gambarSales = trim($rowSales['gambar'] ?? '');

            if ($gambarSales === '') {

                $gambarSales = '../upload/toku-americano.png';
            } elseif (
                strpos($gambarSales, 'http://') !== 0 &&
                strpos($gambarSales, 'https://') !== 0 &&
                strpos($gambarSales, '../upload/') !== 0
            ) {

                $gambarSales = '../upload/' . basename($gambarSales);
            }

            $produkMenu[] = [
                'id' => $rowSales['id'],
                'nama_produk' => $rowSales['nama_produk'],
                'harga' => $rowSales['harga'],
                'gambar' => $gambarSales,
                'deskripsi' => $rowSales['deskripsi'] ?? '',
                'stok' => (int) ($rowSales['stok'] ?? 0)
            ];
        }
    }
}

if (!function_exists('tkE')) {

    function tkE($text)
    {
        return htmlspecialchars(
            (string) $text,
            ENT_QUOTES,
            'UTF-8'
        );
    }

    function tkRupiah($angka)
    {
        return 'Rp ' . number_format(
            (float) $angka,
            0,
            ',',
            '.'
        );
    }

    /* Pelanggan yang sedang login */

    function tkUser()
    {
        if (
            !empty($_SESSION['user_id']) &&
            ($_SESSION['role'] ?? '') === 'customer'
        ) {

            return [
                'id' => (int) $_SESSION['user_id'],
                'nama' => $_SESSION['full_name']
                    ?? ($_SESSION['username'] ?? 'Pelanggan'),
            ];
        }

        return null;
    }

    function tkWajibLogin()
    {
        if (empty($_SESSION['user_id'])) {
            header('Location: ../login/login.php');
            exit;
        }

        if (($_SESSION['role'] ?? '') !== 'customer') {
            header('Location: ../login/login.php?error=akses_ditolak');
            exit;
        }

        return tkUser();
    }

    if (!function_exists('ftTableExists')) {
        function ftTableExists($conn, $table) {}

        $stmt = $conn->prepare("
            SELECT COUNT(*) AS total
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
            AND table_name = ?
        ");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('s', $table);

        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;

        $stmt->close();

        return (int)($row['total'] ?? 0) > 0;
    }
    function tkCartCount()
    {
        $n = 0;

        if (
            !empty($_SESSION['keranjang']) &&
            is_array($_SESSION['keranjang'])
        ) {

            foreach ($_SESSION['keranjang'] as $item) {

                $n += (int) (
                    $item['qty']
                    ?? $item['jumlah']
                    ?? 0
                );
            }
        }

        return $n;
    }

    function tkGambarProduk($gambar)
    {
        $gambar = trim((string) $gambar);

        if ($gambar === '') {
            return '../upload/toku-americano.png';
        }

        if (
            strpos($gambar, 'http://') === 0 ||
            strpos($gambar, 'https://') === 0
        ) {
            return $gambar;
        }

        if (strpos($gambar, '../upload/') === 0) {
            return $gambar;
        }

        return '../upload/' . basename($gambar);
    }

    /* Format tanggal */

    function tkTanggal($datetime)
    {
        $bulan = [
            1 => 'Januari',
            'Februari',
            'Maret',
            'April',
            'Mei',
            'Juni',
            'Juli',
            'Agustus',
            'September',
            'Oktober',
            'November',
            'Desember',
        ];

        $t = strtotime((string) $datetime);

        if (!$t) {
            return '-';
        }

        return date('j', $t)
            . ' '
            . $bulan[(int) date('n', $t)]
            . ' '
            . date('Y', $t);
    }

    function tkStart($title, $active = '', $deskripsi = '')
    {
        global $tokuNavbarPromoFile, $promoList, $produkMenu;

        $user = tkUser();

        $count = tkCartCount();

        $avatar = urlencode(
            $user ? $user['nama'] : 'Tamu'
        );

        $menu = [
            'beranda' => ['index.php', 'beranda'],
            'menu' => ['index.php#menu', 'menu'],
            'tentang' => ['index.php#about', 'tentang'],
            'faq' => ['index.php#faq', 'faq'],
            'blog' => ['blog.php', 'blog'],
            'kontak' => ['#footer', 'kontak'],
        ];

?>

        <!DOCTYPE html>
        <html lang="id">

        <head>

            <meta charset="UTF-8">

            <meta name="viewport" content="width=device-width, initial-scale=1.0">

            <title><?= tkE($title) ?> - Toku Coffee</title>

            <?php if ($deskripsi !== '') { ?>

                <meta
                    name="description"
                    content="<?= tkE($deskripsi) ?>">

            <?php } ?>

            <link rel="preconnect" href="https://fonts.googleapis.com">

            <link
                rel="preconnect"
                href="https://fonts.gstatic.com"
                crossorigin>

            <link
                href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap"
                rel="stylesheet">

            <link
                rel="stylesheet"
                href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

            <link rel="stylesheet" href="../css/style.css">

            <link rel="stylesheet" href="../css/pelanggan-tambahan.css">

        </head>

        <body class="tk-body">

            <!-- HEADER -->

            <header class="header">

                <a href="index.php" class="logo">

                    <span class="toku-logo-text">
                        TOKU <span>COFFEE</span>
                    </span>

                </a>

                <!-- NAVIGASI -->

                <nav class="navbar" id="main-navbar">

                    <?php foreach ($menu as $key => $m) { ?>

                        <a
                            href="<?= tkE($m[0]) ?>"
                            <?= $active === $key ? 'style="color:#a87942;"' : '' ?>>
                            <?= tkE($m[1]) ?>
                        </a>

                    <?php } ?>

                </nav>

                <!-- USER BOX -->

                <div class="user-box">

                    <!-- SALES PROMO -->



                    <?php if ($user) { ?>

                        <!-- KERANJANG -->

                        <a
                            href="keranjang.php"
                            class="cart-link"
                            title="Keranjang Saya"
                            aria-label="Keranjang Saya">

                            <i class="fas fa-shopping-bag"></i>

                            <span
                                class="count"
                                id="cartCount"
                                style="<?= $count > 0 ? '' : 'display:none;' ?>">
                                <?= $count ?>
                            </span>

                        </a>
                        <div class="toku-navbar-promo">

                            <?php

                            if (
                                isset($tokuNavbarPromoFile) &&
                                is_file($tokuNavbarPromoFile)
                            ) {

                                include $tokuNavbarPromoFile;
                            }

                            ?>

                        </div>
                        <!-- PROFIL PELANGGAN -->

                        <div class="user-info">

                            <div class="user-avatar-wrapper">

                                <button
                                    type="button"
                                    class="user-profile-btn"
                                    id="userProfileBtn"
                                    aria-label="Buka menu akun"
                                    aria-expanded="false"
                                    aria-controls="userDropdown">

                                    <img
                                        src="https://ui-avatars.com/api/?name=<?= tkE($avatar) ?>&background=443&color=fff"
                                        alt="Profil pelanggan">

                                </button>

                                <!-- DROPDOWN -->

                                <div
                                    class="user-dropdown"
                                    id="userDropdown">

                                    <div class="dropdown-user-header">

                                        <img
                                            src="https://ui-avatars.com/api/?name=<?= tkE($avatar) ?>&background=443&color=fff"
                                            alt="Profil pelanggan">

                                        <div class="dropdown-user-info">

                                            <strong>
                                                <?= tkE($user['nama']) ?>
                                            </strong>

                                            <span>Akun Pelanggan</span>

                                        </div>

                                    </div>

                                    <div class="dropdown-divider"></div>

                                    <a href="akun-pelanggan.php">

                                        <i class="fas fa-user"></i>

                                        <span>Akun Saya</span>

                                    </a>

                                    <a href="wishlist.php">

                                        <i class="fas fa-heart"></i>

                                        <span>Wishlist</span>

                                    </a>

                                    <a href="retur.php">

                                        <i class="fas fa-rotate-left"></i>

                                        <span>Retur &amp; Penukaran</span>

                                    </a>

                                    <div class="dropdown-divider"></div>

                                    <a
                                        href="../login/logout.php"
                                        class="logout-link">

                                        <i class="fas fa-sign-out-alt"></i>

                                        <span>Logout</span>

                                    </a>

                                </div>

                            </div>

                            <!-- INFORMASI AKUN -->

                            <div class="user-data">

                                <h4><?= tkE($user['nama']) ?></h4>

                                <a href="akun-pelanggan.php">

                                    <i class="fas fa-user"></i>

                                    Akun Saya

                                </a>

                            </div>

                        </div>

                    <?php } else { ?>

                        <!-- TOMBOL MASUK -->

                        <a
                            href="../login/login.php"
                            class="tk-btn sm">

                            <i class="fas fa-right-to-bracket"></i>

                            Masuk

                        </a>

                    <?php } ?>

                </div>

                <!-- MOBILE MENU -->

                <button
                    type="button"
                    id="menu-btn"
                    class="fas fa-bars"
                    aria-label="Buka menu navigasi"
                    aria-controls="main-navbar"
                    aria-expanded="false"></button>

            </header>

        <?php
    }

    /* =====================================================
       FOOTER / END LAYOUT
    ===================================================== */

    function tkEnd()
    {
        $count = tkCartCount();

        ?>

            <!-- FOOTER -->

            <section class="footer" id="footer">

                <div class="box-container">

                    <div class="box">

                        <h3>Toku Coffee</h3>

                        <a href="index.php">beranda</a>

                        <a href="index.php#about">tentang kami</a>

                        <a href="blog.php">blog</a>

                        <a href="faq.php">faq</a>

                    </div>

                    <div class="box">

                        <h3>bantuan</h3>

                        <a href="syarat-ketentuan.php">
                            <i class="fas fa-file-contract"></i>
                            Syarat &amp; Ketentuan
                        </a>

                        <a href="kebijakan-privasi.php">
                            <i class="fas fa-shield-halved"></i>
                            Kebijakan Privasi
                        </a>

                        <a href="delivery-cod.php">
                            <i class="fas fa-motorcycle"></i>
                            Delivery &amp; COD
                        </a>

                        <a href="retur.php">
                            <i class="fas fa-rotate-left"></i>
                            Retur &amp; Penukaran
                        </a>

                    </div>

                    <div class="box">

                        <h3>akun</h3>

                        <a href="akun-pelanggan.php">
                            <i class="fas fa-user"></i>
                            Akun Saya
                        </a>

                        <a href="akun-pelanggan.php#riwayat">
                            <i class="fas fa-receipt"></i>
                            Pesanan Saya
                        </a>

                        <a href="wishlist.php">
                            <i class="fas fa-heart"></i>
                            Wishlist
                        </a>

                        <a href="keranjang.php">
                            <i class="fas fa-shopping-bag"></i>
                            Keranjang (<?= $count ?>)
                        </a>

                    </div>

                    <div class="box">

                        <h3>hubungi kami</h3>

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

                </div>

            </section>

            <!-- JAVASCRIPT -->

            <script>
                document.addEventListener('DOMContentLoaded', function() {

                    /* DROPDOWN AKUN */

                    const profileBtn = document.getElementById('userProfileBtn');

                    const dropdown = document.getElementById('userDropdown');

                    if (profileBtn && dropdown) {

                        profileBtn.addEventListener('click', function(e) {

                            e.stopPropagation();

                            const isOpen = dropdown.classList.toggle('active');

                            profileBtn.setAttribute(
                                'aria-expanded',
                                String(isOpen)
                            );

                        });

                        document.addEventListener('click', function(e) {

                            if (
                                !dropdown.contains(e.target) &&
                                !profileBtn.contains(e.target)
                            ) {

                                dropdown.classList.remove('active');

                                profileBtn.setAttribute('aria-expanded', 'false');

                            }

                        });

                        document.addEventListener('keydown', function(e) {

                            if (e.key === 'Escape') {

                                dropdown.classList.remove('active');

                                profileBtn.setAttribute('aria-expanded', 'false');

                            }

                        });

                    }

                    /* MOBILE MENU */

                    const menuBtn = document.getElementById('menu-btn');

                    const navbar = document.getElementById('main-navbar');

                    if (menuBtn && navbar) {

                        menuBtn.addEventListener('click', function(e) {

                            e.stopPropagation();

                            const isOpen = navbar.classList.toggle('active');

                            menuBtn.classList.toggle('fa-bars', !isOpen);

                            menuBtn.classList.toggle('fa-times', isOpen);

                            menuBtn.setAttribute(
                                'aria-expanded',
                                String(isOpen)
                            );

                        });

                        navbar.querySelectorAll('a').forEach(function(link) {

                            link.addEventListener('click', function() {

                                navbar.classList.remove('active');

                                menuBtn.classList.remove('fa-times');

                                menuBtn.classList.add('fa-bars');

                                menuBtn.setAttribute('aria-expanded', 'false');

                            });

                        });

                        document.addEventListener('click', function(e) {

                            if (
                                !navbar.contains(e.target) &&
                                !menuBtn.contains(e.target)
                            ) {

                                navbar.classList.remove('active');

                                menuBtn.classList.remove('fa-times');

                                menuBtn.classList.add('fa-bars');

                                menuBtn.setAttribute('aria-expanded', 'false');

                            }

                        });

                        document.addEventListener('keydown', function(e) {

                            if (e.key === 'Escape') {

                                navbar.classList.remove('active');

                                menuBtn.classList.remove('fa-times');

                                menuBtn.classList.add('fa-bars');

                                menuBtn.setAttribute('aria-expanded', 'false');

                            }

                        });

                    }

                });
            </script>

        </body>

        </html>

<?php
    }
}
