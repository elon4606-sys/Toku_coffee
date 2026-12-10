<?php
require_once "../config/koneksi.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =====================================================
   LOGIN DAN ROLE PELANGGAN
===================================================== */

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'customer') {
    header("Location: ../login/login.php");
    exit;
}

/* =====================================================
   DATA PELANGGAN
===================================================== */

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$namaUser = $_SESSION['full_name']
    ?? $_SESSION['username']
    ?? 'Pelanggan';

$avatarName = urlencode($namaUser);

/* =====================================================
   JUMLAH KERANJANG
===================================================== */

$jumlahKeranjang = 0;

if (isset($_SESSION['keranjang']) && is_array($_SESSION['keranjang'])) {
    foreach ($_SESSION['keranjang'] as $item) {
        $jumlahKeranjang += (int) ($item['jumlah'] ?? $item['qty'] ?? 1);
    }
}

/* =====================================================
   DATA FAQ
===================================================== */

$faqList = [
    [
        'kategori' => 'pesanan',
        'pertanyaan' => 'Bagaimana cara melakukan pemesanan di TOKU COFFEE?',
        'jawaban' => 'Pilih menu kopi atau minuman yang tersedia, kemudian masukkan produk ke keranjang. Setelah itu buka halaman keranjang, periksa pesanan, isi informasi pengiriman, lalu lanjutkan ke proses pembayaran.'
    ],
    [
        'kategori' => 'pesanan',
        'pertanyaan' => 'Bagaimana cara melihat status pesanan saya?',
        'jawaban' => 'Pelanggan dapat melihat status pesanan melalui halaman Pesanan Saya atau riwayat pesanan pada akun pelanggan. Informasi status akan diperbarui sesuai proses pesanan.'
    ],
    [
        'kategori' => 'pembayaran',
        'pertanyaan' => 'Metode pembayaran apa saja yang tersedia?',
        'jawaban' => 'Metode pembayaran yang tersedia dapat dilihat pada halaman checkout. Pilih metode pembayaran yang ditampilkan oleh sistem sebelum menyelesaikan pesanan.'
    ],
    [
        'kategori' => 'pembayaran',
        'pertanyaan' => 'Bagaimana jika pembayaran saya belum terkonfirmasi?',
        'jawaban' => 'Periksa kembali status transaksi dan pastikan pembayaran sudah berhasil. Jika status belum berubah, silakan hubungi pihak TOKU COFFEE dengan menyertakan nomor invoice atau bukti pembayaran.'
    ],
    [
        'kategori' => 'pengiriman',
        'pertanyaan' => 'Apakah TOKU COFFEE menyediakan layanan pengiriman?',
        'jawaban' => 'Ya, pelanggan dapat memilih layanan pengiriman apabila tersedia pada proses checkout. Biaya pengiriman akan ditampilkan sebelum pelanggan menyelesaikan pesanan.'
    ],
    [
        'kategori' => 'pengiriman',
        'pertanyaan' => 'Apakah saya bisa mengambil pesanan langsung?',
        'jawaban' => 'Pelanggan dapat memilih opsi Take Away apabila tersedia. Dengan pilihan ini, pelanggan dapat mengambil pesanan secara langsung sesuai informasi yang diberikan pada proses pemesanan.'
    ],
    [
        'kategori' => 'pesanan',
        'pertanyaan' => 'Apakah pesanan yang sudah dibuat bisa dibatalkan?',
        'jawaban' => 'Pembatalan pesanan bergantung pada status dan proses pesanan. Silakan segera hubungi pihak TOKU COFFEE apabila ingin mengajukan pembatalan.'
    ],
    [
        'kategori' => 'promo',
        'pertanyaan' => 'Bagaimana cara menggunakan kode promo?',
        'jawaban' => 'Masukkan kode promo pada bagian promo ketika checkout, kemudian terapkan kode tersebut. Jika kode masih berlaku dan memenuhi ketentuan, potongan harga akan dihitung oleh sistem.'
    ],
    [
        'kategori' => 'akun',
        'pertanyaan' => 'Bagaimana cara mengubah informasi akun?',
        'jawaban' => 'Buka menu Akun Saya untuk melihat dan mengelola informasi akun pelanggan. Pastikan informasi yang dimasukkan sudah benar.'
    ],
    [
        'kategori' => 'pesanan',
        'pertanyaan' => 'Bagaimana jika pesanan yang diterima tidak sesuai?',
        'jawaban' => 'Silakan hubungi pihak TOKU COFFEE dan jelaskan kendala yang dialami. Sertakan nomor invoice serta informasi pendukung agar kendala dapat diperiksa.'
    ],
];

$totalFAQ = count($faqList);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>FAQ - TOKU COFFEE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <link rel="stylesheet" href="../css/style.css">

    <style>
        /* =====================================================
           HEADER TOKU COFFEE - MENGIKUTI INDEX.PHP
        ===================================================== */

        .header .logo {
            text-decoration: none;
        }

        .toku-logo-text {
            font-size: 2.8rem;
            font-weight: 800;
            letter-spacing: .1rem;
            color: var(--main-color);
        }

        .toku-logo-text span {
            color: #c68b3c;
        }

        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 2rem;
        }

        .header .navbar {
            display: flex;
            align-items: center;
            gap: 2.5rem;
        }

        .header .navbar a {
            font-size: 1.5rem;
            color: #444;
            text-decoration: none;
            transition: .2s linear;
        }

        .header .navbar a:hover,
        .header .navbar a.active {
            color: var(--main-color);
        }

        .header .user-box {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        #menu-btn {
            display: none;
            font-size: 2.5rem;
            cursor: pointer;
            color: var(--main-color);
            background: none;
            border: none;
        }

        /* =====================================================
           CART
        ===================================================== */

        .cart-link {
            position: relative;
            width: 4.5rem;
            height: 4.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border: .1rem solid #ddd;
            border-radius: 50%;
            background: #fff;
            color: var(--main-color);
            font-size: 1.8rem;
            text-decoration: none;
            transition: .2s linear;
        }

        .cart-link:hover {
            background: #f5f2ea;
            border-color: var(--main-color);
            transform: translateY(-2px);
        }

        .cart-link .count {
            position: absolute;
            top: -.5rem;
            right: -.5rem;
            min-width: 2rem;
            height: 2rem;
            padding: 0 .4rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #a94442;
            color: #fff;
            border-radius: 50%;
            font-size: 1rem;
            font-weight: 600;
        }

        /* =====================================================
           USER PROFILE
        ===================================================== */

        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .user-avatar-wrapper {
            position: relative;
        }

        .user-profile-btn {
            width: 4.2rem;
            height: 4.2rem;
            padding: 0;
            border: none;
            border-radius: 50%;
            overflow: hidden;
            cursor: pointer;
            background: #eee;
        }

        .user-profile-btn img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-dropdown {
            position: absolute;
            top: 120%;
            right: 0;
            width: 18rem;
            background: #fff;
            border-radius: .8rem;
            box-shadow: 0 0.5rem 2rem rgba(0, 0, 0, .15);
            padding: 1rem;
            display: none;
            z-index: 1001;
        }

        .user-dropdown.active {
            display: block;
        }

        .user-dropdown a {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            color: #444;
            font-size: 1.3rem;
            text-decoration: none;
            border-radius: .5rem;
        }

        .user-dropdown a:hover {
            background: #f5f2ea;
            color: var(--main-color);
        }

        .user-data h4 {
            font-size: 1.3rem;
            color: #333;
            margin: 0;
        }

        .user-data a {
            font-size: 1.1rem;
            color: #777;
            text-decoration: none;
        }

        /* =====================================================
           FAQ PAGE
        ===================================================== */

        .faq-page {
            min-height: 70vh;
            padding: 5rem 7%;
            background: #faf9f6;
        }

        .faq-heading {
            text-align: center;
            max-width: 75rem;
            margin: 0 auto 3.5rem;
        }

        .faq-label {
            display: inline-flex;
            align-items: center;
            gap: .7rem;
            background: #f4efe7;
            color: var(--main-color);
            border-radius: 5rem;
            padding: .7rem 1.6rem;
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 1.2rem;
        }

        .faq-heading h1 {
            font-size: 3.5rem;
            color: #2d211b;
            margin-bottom: 1rem;
        }

        .faq-heading h1 span {
            color: var(--main-color);
        }

        .faq-heading p {
            font-size: 1.5rem;
            color: #777;
            line-height: 1.8;
        }

        /* SEARCH */

        .faq-search {
            position: relative;
            max-width: 65rem;
            margin: 0 auto 2.5rem;
        }

        .faq-search i {
            position: absolute;
            left: 2rem;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            font-size: 1.6rem;
        }

        .faq-search input {
            width: 100%;
            padding: 1.5rem 2rem 1.5rem 5rem;
            border: .1rem solid #ddd;
            border-radius: 5rem;
            background: #fff;
            font-family: inherit;
            font-size: 1.4rem;
            outline: none;
            transition: .2s;
        }

        .faq-search input:focus {
            border-color: var(--main-color);
            box-shadow: 0 0 0 .3rem rgba(82, 120, 83, .1);
        }

        /* CATEGORY */

        .faq-categories {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 3rem;
        }

        .faq-category {
            padding: 1rem 2rem;
            border: .1rem solid #ddd;
            border-radius: 5rem;
            background: #fff;
            color: #555;
            font-family: inherit;
            font-size: 1.3rem;
            cursor: pointer;
            transition: .2s;
        }

        .faq-category:hover,
        .faq-category.active {
            background: var(--main-color);
            border-color: var(--main-color);
            color: #fff;
        }

        /* FAQ LIST */

        .faq-container {
            max-width: 85rem;
            margin: 0 auto;
        }

        .faq-item {
            background: #fff;
            border: .1rem solid #eee;
            border-radius: 1.2rem;
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: .2s;
        }

        .faq-item:hover {
            border-color: #d9cbb8;
            box-shadow: 0 .5rem 1.5rem rgba(0, 0, 0, .04);
        }

        .faq-question {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 2rem;
            padding: 2rem 2.2rem;
            background: transparent;
            border: none;
            text-align: left;
            cursor: pointer;
            font-family: inherit;
            font-size: 1.5rem;
            font-weight: 600;
            color: #332820;
        }

        .faq-question i {
            flex-shrink: 0;
            color: var(--main-color);
            font-size: 1.5rem;
            transition: transform .25s;
        }

        .faq-item.active .faq-question i {
            transform: rotate(180deg);
        }

        .faq-answer {
            display: none;
            padding: 0 2.2rem 2rem;
            color: #777;
            font-size: 1.4rem;
            line-height: 1.9;
        }

        .faq-item.active .faq-answer {
            display: block;
            animation: faqFade .25s ease;
        }

        @keyframes faqFade {
            from {
                opacity: 0;
                transform: translateY(-5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .faq-empty {
            display: none;
            text-align: center;
            padding: 3rem 2rem;
            color: #888;
            font-size: 1.5rem;
        }

        .faq-empty i {
            display: block;
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #c68b3c;
        }

        /* CONTACT CTA */

        .faq-contact {
            max-width: 85rem;
            margin: 4rem auto 0;
            padding: 3rem;
            background: #f4efe7;
            border-radius: 1.5rem;
            text-align: center;
        }

        .faq-contact i {
            font-size: 3rem;
            color: var(--main-color);
            margin-bottom: 1.5rem;
        }

        .faq-contact h2 {
            font-size: 2.3rem;
            color: #2d211b;
            margin-bottom: 1rem;
        }

        .faq-contact p {
            font-size: 1.4rem;
            color: #777;
            line-height: 1.8;
            margin-bottom: 2rem;
        }

        .faq-contact a {
            display: inline-flex;
            align-items: center;
            gap: .8rem;
            padding: 1.2rem 2.5rem;
            border-radius: 5rem;
            background: var(--main-color);
            color: #fff;
            font-size: 1.4rem;
            text-decoration: none;
            transition: .2s;
        }

        .faq-contact a:hover {
            background: #3f6240;
            transform: translateY(-2px);
        }

        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 991px) {
            .faq-page {
                padding: 4rem 3%;
            }

            .header {
                padding: 2rem 3%;
            }

            .header .navbar {
                gap: 1.5rem;
            }
        }

        @media (max-width: 768px) {
            #menu-btn {
                display: block;
            }

            .header .navbar {
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                display: none;
                flex-direction: column;
                align-items: stretch;
                gap: 0;
                background: #fff;
                border-top: .1rem solid #eee;
                box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .08);
                padding: 1rem 3%;
                z-index: 1000;
            }

            .header .navbar.active {
                display: flex;
            }

            .header .navbar a {
                padding: 1.3rem 1rem;
                border-bottom: .1rem solid #f1f1f1;
            }

            .header .user-data {
                display: none;
            }

            .faq-heading h1 {
                font-size: 2.8rem;
            }

            .faq-question {
                font-size: 1.4rem;
                padding: 1.7rem;
            }

            .faq-answer {
                padding: 0 1.7rem 1.7rem;
            }
        }

        @media (max-width: 480px) {
            .toku-logo-text {
                font-size: 2.2rem;
            }

            .header .user-box {
                gap: .8rem;
            }

            .cart-link {
                width: 4rem;
                height: 4rem;
            }

            .faq-heading h1 {
                font-size: 2.4rem;
            }

            .faq-contact {
                padding: 2rem;
            }

            .faq-contact h2 {
                font-size: 2rem;
            }
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/navbar.php'; ?>

    <!-- =====================================================
         FAQ CONTENT
    ====================================================== -->

    <main class="faq-page">

        <div class="faq-heading">

            <span class="faq-label">
                <i class="fas fa-circle-question"></i>
                Pusat Bantuan TOKU COFFEE
            </span>

            <h1>
                Pertanyaan yang <span>Sering Diajukan</span>
            </h1>

            <p>
                Temukan jawaban dari pertanyaan seputar pemesanan,
                pembayaran, pengiriman, dan layanan TOKU COFFEE.
            </p>

        </div>


        <!-- SEARCH FAQ -->

        <div class="faq-search">
            <i class="fas fa-search"></i>

            <input
                type="text"
                id="faqSearch"
                placeholder="Cari pertanyaan yang ingin kamu ketahui..."
                autocomplete="off">
        </div>


        <!-- CATEGORY FAQ -->

        <div class="faq-categories">

            <button type="button"
                class="faq-category active"
                data-category="semua">
                Semua
            </button>

            <button type="button"
                class="faq-category"
                data-category="pesanan">
                Pesanan
            </button>

            <button type="button"
                class="faq-category"
                data-category="pembayaran">
                Pembayaran
            </button>

            <button type="button"
                class="faq-category"
                data-category="pengiriman">
                Pengiriman
            </button>

            <button type="button"
                class="faq-category"
                data-category="promo">
                Promo
            </button>

            <button type="button"
                class="faq-category"
                data-category="akun">
                Akun
            </button>

        </div>


        <!-- FAQ ACCORDION -->

        <div class="faq-container" id="faqContainer">

            <?php foreach ($faqList as $index => $faq): ?>

                <div class="faq-item"
                    data-category="<?= e($faq['kategori']) ?>">

                    <button
                        type="button"
                        class="faq-question"
                        aria-expanded="false">

                        <span>
                            <?= e($faq['pertanyaan']) ?>
                        </span>

                        <i class="fas fa-chevron-down"></i>

                    </button>

                    <div class="faq-answer">
                        <?= e($faq['jawaban']) ?>
                    </div>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- EMPTY SEARCH RESULT -->

        <div class="faq-empty" id="faqEmpty">
            <i class="fas fa-magnifying-glass"></i>
            <p>Pertanyaan tidak ditemukan.</p>
            <span>Coba gunakan kata kunci yang berbeda.</span>
        </div>


        <!-- CONTACT -->

        <div class="faq-contact">

            <i class="fas fa-headset"></i>

            <h2>Masih Butuh Bantuan?</h2>

            <p>
                Belum menemukan jawaban yang kamu cari?
                Silakan hubungi tim TOKU COFFEE untuk mendapatkan bantuan
                lebih lanjut mengenai pesanan atau layanan kami.
            </p>

            <a href="mailto:tok coffee@gmail.com">
                <i class="fas fa-envelope"></i>
                Hubungi Kami
            </a>

        </div>

    </main>


    <!-- =====================================================
         FOOTER TOKU COFFEE
    ====================================================== -->

    <section class="footer" id="footer">

        <div class="box-container">

            <div class="box">

                <h3>TOKU COFFEE</h3>

                <p>
                    Nikmati pengalaman kopi yang dibuat dengan sepenuh hati.
                    Terima kasih telah menjadi bagian dari TOKU COFFEE.
                </p>

                <div class="share">
                    <a href="#" class="fab fa-facebook-f"></a>
                    <a href="#" class="fab fa-instagram"></a>
                    <a href="#" class="fab fa-tiktok"></a>
                </div>

            </div>


            <div class="box">

                <h3>Akun</h3>

                <a href="akun-pelanggan.php">
                    <i class="fas fa-angle-right"></i>
                    Akun Saya
                </a>

                <a href="riwayat-pesanan.php">
                    <i class="fas fa-angle-right"></i>
                    Pesanan Saya
                </a>

                <a href="wishlist.php">
                    <i class="fas fa-angle-right"></i>
                    Wishlist
                </a>

                <a href="reward.php">
                    <i class="fas fa-angle-right"></i>
                    Reward
                </a>

            </div>


            <div class="box">

                <h3>Menu</h3>

                <a href="index.php#menu">
                    <i class="fas fa-angle-right"></i>
                    Semua Menu
                </a>

                <a href="index.php#menu">
                    <i class="fas fa-angle-right"></i>
                    Kopi
                </a>

                <a href="index.php#menu">
                    <i class="fas fa-angle-right"></i>
                    Non-Kopi
                </a>

                <a href="keranjang.php">
                    <i class="fas fa-angle-right"></i>
                    Keranjang
                    <span id="footerCartCount">
                        (<?= $jumlahKeranjang ?>)
                    </span>
                </a>

            </div>


            <div class="box">

                <h3>Bantuan</h3>

                <a href="faq.php">
                    <i class="fas fa-angle-right"></i>
                    FAQ
                </a>

                <a href="syarat-ketentuan.php">
                    <i class="fas fa-angle-right"></i>
                    Syarat dan Ketentuan
                </a>

                <a href="kebijakan-privasi.php">
                    <i class="fas fa-angle-right"></i>
                    Kebijakan Privasi
                </a>

                <a href="delivery-cod.php">
                    <i class="fas fa-angle-right"></i>
                    Informasi Pengiriman
                </a>

                <a href="retur.php">
                    <i class="fas fa-angle-right"></i>
                    Retur
                </a>

            </div>


            <div class="box">

                <h3>Hubungi Kami</h3>

                <a href="tel:+6281200000000">
                    <i class="fas fa-phone"></i>
                    +62 812-0000-0000
                </a>

                <a href="mailto:tok coffee@gmail.com">
                    <i class="fas fa-envelope"></i>
                    Email TOKU COFFEE
                </a>

                <a href="faq.php">
                    <i class="fas fa-question-circle"></i>
                    Pusat Bantuan
                </a>

            </div>

        </div>

        <div class="credit">
            &copy; <?= date('Y') ?>
            <span>TOKU COFFEE</span>.
            All Rights Reserved.
        </div>

    </section>


    <!-- =====================================================
         JAVASCRIPT
    ====================================================== -->

    <script>
        document.addEventListener('DOMContentLoaded', function() {

            /* =================================================
               PROFILE DROPDOWN
            ================================================= */

            const profileBtn = document.getElementById('userProfileBtn');
            const userDropdown = document.getElementById('userDropdown');

            if (profileBtn && userDropdown) {

                profileBtn.addEventListener('click', function(event) {
                    event.stopPropagation();
                    userDropdown.classList.toggle('active');
                });

                document.addEventListener('click', function(event) {

                    if (
                        !profileBtn.contains(event.target) &&
                        !userDropdown.contains(event.target)
                    ) {
                        userDropdown.classList.remove('active');
                    }

                });

            }


            /* =================================================
               MOBILE NAVBAR
            ================================================= */

            const menuBtn = document.getElementById('menu-btn');
            const navbar = document.getElementById('main-navbar');

            if (menuBtn && navbar) {

                menuBtn.addEventListener('click', function() {

                    navbar.classList.toggle('active');

                    const isOpen = navbar.classList.contains('active');

                    menuBtn.classList.toggle('fa-bars', !isOpen);
                    menuBtn.classList.toggle('fa-times', isOpen);

                    menuBtn.setAttribute('aria-expanded', isOpen);

                });

                navbar.querySelectorAll('a').forEach(function(link) {

                    link.addEventListener('click', function() {
                        navbar.classList.remove('active');

                        menuBtn.classList.add('fa-bars');
                        menuBtn.classList.remove('fa-times');

                        menuBtn.setAttribute('aria-expanded', 'false');
                    });

                });

            }


            /* =================================================
               FAQ ACCORDION
            ================================================= */

            const faqItems = document.querySelectorAll('.faq-item');

            faqItems.forEach(function(item) {

                const question = item.querySelector('.faq-question');

                question.addEventListener('click', function() {

                    const isActive = item.classList.contains('active');

                    // Tutup semua FAQ lain
                    faqItems.forEach(function(otherItem) {
                        otherItem.classList.remove('active');

                        const otherQuestion =
                            otherItem.querySelector('.faq-question');

                        if (otherQuestion) {
                            otherQuestion.setAttribute('aria-expanded', 'false');
                        }
                    });

                    // Buka FAQ yang dipilih
                    if (!isActive) {
                        item.classList.add('active');
                        question.setAttribute('aria-expanded', 'true');
                    }

                });

            });


            /* =================================================
               FAQ SEARCH DAN CATEGORY FILTER
            ================================================= */

            const searchInput = document.getElementById('faqSearch');
            const categoryButtons =
                document.querySelectorAll('.faq-category');

            const faqEmpty = document.getElementById('faqEmpty');

            let activeCategory = 'semua';

            function filterFAQ() {

                const keyword = searchInput.value
                    .toLowerCase()
                    .trim();

                let visibleCount = 0;

                faqItems.forEach(function(item) {

                    const question = item.querySelector(
                        '.faq-question'
                    ).textContent.toLowerCase();

                    const answer = item.querySelector(
                        '.faq-answer'
                    ).textContent.toLowerCase();

                    const category = item.dataset.category;

                    const matchesKeyword =
                        question.includes(keyword) ||
                        answer.includes(keyword);

                    const matchesCategory =
                        activeCategory === 'semua' ||
                        category === activeCategory;

                    const shouldShow =
                        matchesKeyword && matchesCategory;

                    item.style.display = shouldShow ? 'block' : 'none';

                    if (shouldShow) {
                        visibleCount++;
                    } else {
                        item.classList.remove('active');

                        const questionButton =
                            item.querySelector('.faq-question');

                        questionButton.setAttribute(
                            'aria-expanded',
                            'false'
                        );
                    }

                });

                faqEmpty.style.display =
                    visibleCount === 0 ? 'block' : 'none';

            }


            if (searchInput) {
                searchInput.addEventListener('input', filterFAQ);
            }


            categoryButtons.forEach(function(button) {

                button.addEventListener('click', function() {

                    categoryButtons.forEach(function(btn) {
                        btn.classList.remove('active');
                    });

                    button.classList.add('active');

                    activeCategory = button.dataset.category;

                    filterFAQ();

                });

            });

        });
    </script>

</body>

</html>
