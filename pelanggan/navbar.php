<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($conn)) {
    require_once __DIR__ . '/../config/koneksi.php';
}

if (!function_exists('tokuNavbarEscape')) {
    function tokuNavbarEscape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$tokuNavbarUserId = (int) ($_SESSION['user_id'] ?? 0);
$tokuNavbarName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Pelanggan';

if ($tokuNavbarUserId > 0 && isset($conn) && $conn instanceof mysqli) {
    $tokuNavbarStmt = $conn->prepare(
        'SELECT full_name, username FROM users WHERE id = ? LIMIT 1'
    );

    if ($tokuNavbarStmt) {
        $tokuNavbarStmt->bind_param('i', $tokuNavbarUserId);
        $tokuNavbarStmt->execute();
        $tokuNavbarResult = $tokuNavbarStmt->get_result();
        $tokuNavbarUser = $tokuNavbarResult->fetch_assoc();

        if ($tokuNavbarUser) {
            $tokuNavbarName = $tokuNavbarUser['full_name']
                ?: $tokuNavbarUser['username']
                ?: 'Pelanggan';
        }

        $tokuNavbarStmt->close();
    }
}

$tokuNavbarAvatar = urlencode($tokuNavbarName);
$tokuNavbarCartCount = 0;

if (isset($_SESSION['keranjang']) && is_array($_SESSION['keranjang'])) {
    foreach ($_SESSION['keranjang'] as $tokuNavbarItem) {
        $tokuNavbarCartCount += (int) (
            $tokuNavbarItem['qty'] ?? $tokuNavbarItem['jumlah'] ?? 0
        );
    }
}

$tokuNavbarCurrentPage = basename($_SERVER['PHP_SELF'] ?? '');
?>

<link rel="stylesheet" href="../css/navbar-toku.css">

<header class="header toku-shared-header">
    <a href="index.php" class="logo" aria-label="Toku Coffee Beranda">
        <span class="toku-logo-text">TOKU <span>COFFEE</span></span>
    </a>

    <nav class="navbar" id="main-navbar" aria-label="Navigasi utama">
        <a href="index.php">beranda</a>
        <a href="index.php#menu">menu</a>
        <a href="index.php#about">tentang</a>
        <a href="index.php#faq">faq</a>
        <a href="index.php#blog">blog</a>
        <a href="index.php#footer">kontak</a>
    </nav>

    <div class="user-box">
        <a href="keranjang.php" class="cart-link" title="Keranjang Saya" aria-label="Keranjang Saya">
            <i class="fas fa-shopping-bag" aria-hidden="true"></i>
            <span class="count" id="cartCount" <?php echo $tokuNavbarCartCount > 0 ? '' : 'style="display:none;"'; ?>>
                <?php echo $tokuNavbarCartCount; ?>
            </span>
        </a>


        <?php
        /*
|--------------------------------------------------------------------------
| DATA SALES TOKU COFFEE
| Menggunakan data yang sudah tersedia dari index.php jika ada.
|--------------------------------------------------------------------------
*/

        // Data promo
        if (!isset($promoList) || !is_array($promoList)) {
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
        }

        // Data produk
        if (!isset($produkMenu) || !is_array($produkMenu)) {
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
                            'stok' => (int)($rowSales['stok'] ?? 0)
                        ];
                    }
                }
            }
        }

        $tokuNavbarPromoFile = __DIR__ . '/sales-promo.php';

        if (is_file($tokuNavbarPromoFile)) {
            include $tokuNavbarPromoFile;
        }
        ?>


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
                        src="https://ui-avatars.com/api/?name=<?php echo $tokuNavbarAvatar; ?>&background=443&color=fff"
                        alt="Profil pelanggan">
                </button>


                <div class="user-dropdown" id="userDropdown">

                    <!-- HEADER PROFIL -->
                    <div class="dropdown-user-header">
                        <img
                            src="https://ui-avatars.com/api/?name=<?php echo $tokuNavbarAvatar; ?>&background=443&color=fff"
                            alt="Profil pelanggan">

                        <div class="dropdown-user-info">
                            <strong><?php echo tokuNavbarEscape($tokuNavbarName); ?></strong>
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
                        <i class="fas fa-exchange-alt"></i>
                        <span>Retur &amp; Penukaran</span>
                    </a>

                    <div class="dropdown-divider"></div>

                    <!-- LOGOUT -->
                    <a href="../login/logout.php" class="logout-link">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>

                </div>

            </div>

            <div class="user-data">
                <h4><?php echo tokuNavbarEscape($tokuNavbarName); ?></h4>
                <a href="akun-pelanggan.php">
                    <i class="fas fa-user" aria-hidden="true"></i>
                    Akun Saya
                </a>
            </div>
        </div>
    </div>

    <button
        type="button"
        id="menu-btn"
        class="fas fa-bars"
        aria-label="Buka menu navigasi"
        aria-controls="main-navbar"
        aria-expanded="false">
    </button>
</header>

<script>
    (function() {
        const menuBtn = document.getElementById('menu-btn');
        const navbar = document.getElementById('main-navbar');
        const profileBtn = document.getElementById('userProfileBtn');
        const dropdown = document.getElementById('userDropdown');

        if (menuBtn && navbar && !menuBtn.dataset.tokuBound) {
            menuBtn.dataset.tokuBound = '1';

            const closeMobileMenu = function() {
                navbar.classList.remove('active');
                menuBtn.classList.remove('fa-times');
                menuBtn.classList.add('fa-bars');
                menuBtn.setAttribute('aria-expanded', 'false');
                menuBtn.setAttribute('aria-label', 'Buka menu navigasi');
            };

            menuBtn.addEventListener('click', function(event) {
                event.stopPropagation();
                const isOpen = navbar.classList.toggle('active');
                menuBtn.classList.toggle('fa-bars', !isOpen);
                menuBtn.classList.toggle('fa-times', isOpen);
                menuBtn.setAttribute('aria-expanded', String(isOpen));
                menuBtn.setAttribute(
                    'aria-label',
                    isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi'
                );
            });

            navbar.querySelectorAll('a').forEach(function(link) {
                link.addEventListener('click', closeMobileMenu);
            });

            document.addEventListener('click', function(event) {
                if (!navbar.contains(event.target) && !menuBtn.contains(event.target)) {
                    closeMobileMenu();
                }
            });

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') closeMobileMenu();
            });

            window.addEventListener('resize', function() {
                if (window.innerWidth > 768) closeMobileMenu();
            });

            window.addEventListener('scroll', closeMobileMenu, {
                passive: true
            });
        }

        if (profileBtn && dropdown && !profileBtn.dataset.tokuBound) {
            profileBtn.dataset.tokuBound = '1';

            profileBtn.addEventListener('click', function(event) {
                event.stopPropagation();
                const isOpen = dropdown.classList.toggle('active');
                profileBtn.setAttribute('aria-expanded', String(isOpen));
            });

            document.addEventListener('click', function(event) {
                if (!dropdown.contains(event.target) && !profileBtn.contains(event.target)) {
                    dropdown.classList.remove('active');
                    profileBtn.setAttribute('aria-expanded', 'false');
                }
            });

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    dropdown.classList.remove('active');
                    profileBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }
    })();
</script>
