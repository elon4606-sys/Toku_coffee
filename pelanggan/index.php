<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "../config/koneksi.php";

if (file_exists("../config/notifikasi.php")) {
    require_once "../config/notifikasi.php";
}

/* =====================================================
   CEK LOGIN CUSTOMER
===================================================== */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login/login.php");
    exit;
}

$role = $_SESSION['role'] ?? '';

if ($role !== 'customer') {
    header("Location: ../login/login.php?error=akses_ditolak");
    exit;
}


/* =====================================================
   HELPER
===================================================== */
/* =====================================================
   AJAX WISHLIST
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['wishlist_action'])
) {
    header('Content-Type: application/json; charset=UTF-8');

    $userId = (int) $_SESSION['user_id'];
    $produkId = (int) ($_POST['produk_id'] ?? 0);
    $action = $_POST['wishlist_action'];

    if ($produkId <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Produk tidak valid.'
        ]);
        exit;
    }

    if ($action === 'toggle') {

        $stmtCek = $conn->prepare("
            SELECT id FROM wishlist
            WHERE user_id = ? AND produk_id = ?
            LIMIT 1
        ");

        $stmtCek->bind_param("ii", $userId, $produkId);
        $stmtCek->execute();

        $resultCek = $stmtCek->get_result();

        if ($resultCek->num_rows > 0) {

            $stmtHapus = $conn->prepare("
                DELETE FROM wishlist
                WHERE user_id = ? AND produk_id = ?
            ");

            $stmtHapus->bind_param("ii", $userId, $produkId);
            $stmtHapus->execute();
            $stmtHapus->close();

            echo json_encode([
                'success' => true,
                'status' => 'removed',
                'message' => 'Produk dihapus dari Wishlist.'
            ]);
        } else {

            $stmtProduk = $conn->prepare("
                SELECT id FROM produk
                WHERE id = ?
                LIMIT 1
            ");

            $stmtProduk->bind_param("i", $produkId);
            $stmtProduk->execute();

            $produkAda = $stmtProduk->get_result()->num_rows > 0;
            $stmtProduk->close();

            if (!$produkAda) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Produk tidak ditemukan.'
                ]);
                $stmtCek->close();
                exit;
            }

            $stmtTambah = $conn->prepare("
                INSERT INTO wishlist (user_id, produk_id)
                VALUES (?, ?)
            ");

            $stmtTambah->bind_param("ii", $userId, $produkId);
            $stmtTambah->execute();
            $stmtTambah->close();

            echo json_encode([
                'success' => true,
                'status' => 'added',
                'message' => 'Produk berhasil ditambahkan ke Wishlist.'
            ]);
        }

        $stmtCek->close();
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'Aksi Wishlist tidak dikenali.'
    ]);
    exit;
}
if (!function_exists('rupiah')) {
    function rupiah($angka)
    {
        return 'Rp ' . number_format(
            (float)$angka,
            0,
            ',',
            '.'
        );
    }
}

if (!function_exists('e')) {
    function e($text)
    {
        return htmlspecialchars(
            (string)$text,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}


/* =====================================================
   DATA USER
===================================================== */

$userId = $_SESSION['user_id'] ?? '';

$namaUser =
    $_SESSION['full_name']
    ?? $_SESSION['username']
    ?? 'Pelanggan';

$username =
    $_SESSION['username']
    ?? '';

$emailUser =
    $_SESSION['email']
    ?? '';


/* =====================================================
   AMBIL DATA USER
===================================================== */

if (!empty($userId)) {

    $stmtUser = @$conn->prepare("
        SELECT *
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    if ($stmtUser) {

        $stmtUser->bind_param("i", $userId);
        $stmtUser->execute();

        $resultUser = $stmtUser->get_result();

        if ($resultUser && $resultUser->num_rows > 0) {

            $userData = $resultUser->fetch_assoc();

            if (!empty($userData['full_name'])) {
                $namaUser = $userData['full_name'];
            }

            if (!empty($userData['username'])) {
                $username = $userData['username'];
            }

            if (!empty($userData['email'])) {
                $emailUser = $userData['email'];
            }
        }

        $stmtUser->close();
    }
}



/* =====================================================
   DATA WISHLIST PELANGGAN
===================================================== */

$wishlistProduk = [];

$stmtWishlist = $conn->prepare("
    SELECT produk_id
    FROM wishlist
    WHERE user_id = ?
");

$stmtWishlist->bind_param("i", $userId);
$stmtWishlist->execute();

$resultWishlist = $stmtWishlist->get_result();

while ($rowWishlist = $resultWishlist->fetch_assoc()) {
    $wishlistProduk[] = (int) $rowWishlist['produk_id'];
}

$stmtWishlist->close();
$avatarName = urlencode($namaUser);

/* =====================================================
   PROMO TOKU COFFEE
===================================================== */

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
/* =====================================================
   PRODUK FALLBACK
===================================================== */

$produkFallback = [

    [
        'id' => 'toku-americano',
        'nama_produk' => 'Toku Americano',
        'kategori' => 'Kopi',
        'harga' => 18000,
        'stok' => 10,
        'gambar' => '../upload/toku-americano.png',
        'deskripsi' => 'Kopi hitam klasik dengan cita rasa kuat dan aroma khas.'
    ],

    [
        'id' => 'toku-salted-caramel',
        'nama_produk' => 'Toku Salted Caramel',
        'kategori' => 'Kopi',
        'harga' => 23000,
        'stok' => 10,
        'gambar' => '../upload/toku-salted-caramel.png',
        'deskripsi' => 'Perpaduan espresso dan salted caramel yang creamy.'
    ],

    [
        'id' => 'toku-matcha-latte',
        'nama_produk' => 'Matcha Latte',
        'kategori' => 'Non-Kopi',
        'harga' => 25000,
        'stok' => 10,
        'gambar' => '../upload/toku-matcha-latte.png',
        'deskripsi' => 'Matcha premium dengan susu segar yang lembut.'
    ],

    [
        'id' => 'toku-pure-chocolate',
        'nama_produk' => 'Pure Chocolate',
        'kategori' => 'Non-Kopi',
        'harga' => 22000,
        'stok' => 10,
        'gambar' => '../upload/toku-pure-chocolate.png',
        'deskripsi' => 'Minuman cokelat dengan rasa pekat dan creamy.'
    ],

    [
        'id' => 'toku-caramel',
        'nama_produk' => 'Toku Caramel',
        'kategori' => 'Kopi',
        'harga' => 23000,
        'stok' => 10,
        'gambar' => '../upload/toku-caramel.png',
        'deskripsi' => 'Kopi dengan sentuhan caramel manis dan aroma lembut.'
    ],

    [
        'id' => 'toku-vanilla-latte',
        'nama_produk' => 'Vanilla Latte',
        'kategori' => 'Kopi',
        'harga' => 24000,
        'stok' => 10,
        'gambar' => '../upload/toku-vanilla-latte.png',
        'deskripsi' => 'Espresso dengan susu dan aroma vanilla yang lembut.'
    ]

];


/* =====================================================
   RATING PRODUK - AJAX
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['rating_action'])
) {
    header('Content-Type: application/json; charset=UTF-8');

    $ratingAction = $_POST['rating_action'];
    $productIdRating = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

    if (!$productIdRating || $productIdRating <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Produk tidak valid.'
        ]);
        exit;
    }

    // Pastikan produk benar-benar berasal dari tabel produk.
    $stmtProductRating = $conn->prepare("
        SELECT id
        FROM produk
        WHERE id = ?
          AND status = 'aktif'
        LIMIT 1
    ");

    if (!$stmtProductRating) {
        echo json_encode([
            'success' => false,
            'message' => 'Tidak dapat memeriksa data produk.'
        ]);
        exit;
    }

    $stmtProductRating->bind_param("i", $productIdRating);
    $stmtProductRating->execute();
    $productRatingExists = $stmtProductRating->get_result()->num_rows > 0;
    $stmtProductRating->close();

    if (!$productRatingExists) {
        echo json_encode([
            'success' => false,
            'message' => 'Produk tidak ditemukan.'
        ]);
        exit;
    }

    if ($ratingAction === 'ambil') {
        $stmtSummary = $conn->prepare("
            SELECT
                ROUND(AVG(r.rating), 1) AS average_rating,
                COUNT(r.id) AS total_reviews
            FROM product_reviews r
            WHERE r.product_id = ?
        ");
        $stmtSummary->bind_param("i", $productIdRating);
        $stmtSummary->execute();
        $summary = $stmtSummary->get_result()->fetch_assoc();
        $stmtSummary->close();

        $stmtReviews = $conn->prepare("
            SELECT
                r.rating,
                r.review,
                r.created_at,
                COALESCE(NULLIF(u.full_name, ''), u.username, 'Pelanggan') AS nama_user
            FROM product_reviews r
            INNER JOIN users u ON u.id = r.user_id
            WHERE r.product_id = ?
            ORDER BY r.updated_at DESC, r.id DESC
            LIMIT 20
        ");
        $stmtReviews->bind_param("i", $productIdRating);
        $stmtReviews->execute();
        $resultReviews = $stmtReviews->get_result();

        $reviews = [];
        while ($reviewRow = $resultReviews->fetch_assoc()) {
            $reviews[] = [
                'nama_user' => $reviewRow['nama_user'],
                'rating' => (int)$reviewRow['rating'],
                'review' => $reviewRow['review'],
                'created_at' => date('d-m-Y', strtotime($reviewRow['created_at']))
            ];
        }
        $stmtReviews->close();

        $stmtMyReview = $conn->prepare("
            SELECT rating, review
            FROM product_reviews
            WHERE product_id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmtMyReview->bind_param("ii", $productIdRating, $userId);
        $stmtMyReview->execute();
        $myReview = $stmtMyReview->get_result()->fetch_assoc();
        $stmtMyReview->close();

        echo json_encode([
            'success' => true,
            'average_rating' => (float)($summary['average_rating'] ?? 0),
            'total_reviews' => (int)($summary['total_reviews'] ?? 0),
            'reviews' => $reviews,
            'my_review' => $myReview ? [
                'rating' => (int)$myReview['rating'],
                'review' => $myReview['review']
            ] : null
        ]);
        exit;
    }

    if ($ratingAction === 'simpan') {
        $ratingValue = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
        $reviewText = trim($_POST['review'] ?? '');

        if (!$ratingValue || $ratingValue < 1 || $ratingValue > 5) {
            echo json_encode([
                'success' => false,
                'message' => 'Silakan pilih rating antara 1 sampai 5 bintang.'
            ]);
            exit;
        }

        if ($reviewText === '') {
            echo json_encode([
                'success' => false,
                'message' => 'Ulasan tidak boleh kosong.'
            ]);
            exit;
        }

        if (mb_strlen($reviewText) > 1000) {
            echo json_encode([
                'success' => false,
                'message' => 'Ulasan maksimal 1000 karakter.'
            ]);
            exit;
        }

        $stmtSaveReview = $conn->prepare("
            INSERT INTO product_reviews
                (product_id, user_id, rating, review)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                rating = VALUES(rating),
                review = VALUES(review),
                updated_at = CURRENT_TIMESTAMP
        ");

        if (!$stmtSaveReview) {
            echo json_encode([
                'success' => false,
                'message' => 'Gagal menyiapkan penyimpanan ulasan.'
            ]);
            exit;
        }

        $stmtSaveReview->bind_param(
            "iiis",
            $productIdRating,
            $userId,
            $ratingValue,
            $reviewText
        );

        if ($stmtSaveReview->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Rating dan ulasan berhasil disimpan.'
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Rating gagal disimpan. Silakan coba lagi.'
            ]);
        }

        $stmtSaveReview->close();
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'Aksi rating tidak dikenali.'
    ]);
    exit;
}


/* =====================================================
   TAMBAH KE KERANJANG - AJAX
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'tambah_keranjang'
) {

    header('Content-Type: application/json; charset=UTF-8');

    $idProduk = $_POST['id_produk'] ?? '';

    $qty = isset($_POST['qty'])
        ? (int)$_POST['qty']
        : 1;

    if ($qty < 1) {
        $qty = 1;
    }

    if (
        !isset($_SESSION['keranjang']) ||
        !is_array($_SESSION['keranjang'])
    ) {
        $_SESSION['keranjang'] = [];
    }


    /* =================================================
       PRODUK DATABASE
    ================================================= */

    if (is_numeric($idProduk)) {

        $idProdukDB = (int)$idProduk;

        $stmtProduk = @$conn->prepare("
            SELECT
                p.id,
                p.nama_produk,
                p.harga,
                p.gambar,
                p.deskripsi,
                p.stok
            FROM produk p
            WHERE p.id = ?
            AND p.status = 'aktif'
            LIMIT 1
        ");

        if ($stmtProduk) {

            $stmtProduk->bind_param(
                "i",
                $idProdukDB
            );

            $stmtProduk->execute();

            $resultProduk =
                $stmtProduk->get_result();

            $produkData =
                $resultProduk->fetch_assoc();

            $stmtProduk->close();


            if ($produkData) {

                $stok =
                    (int)$produkData['stok'];

                $key =
                    (string)$produkData['id'];

                $stokDalamKeranjang =
                    isset($_SESSION['keranjang'][$key])
                    ? (int)(
                        $_SESSION['keranjang'][$key]['qty']
                        ?? 0
                    )
                    : 0;


                /* STOK HABIS */

                if ($stok <= 0) {

                    echo json_encode([
                        'success' => false,
                        'message' => 'Produk sedang habis.'
                    ]);

                    exit;
                }


                /* MELEBIHI STOK */

                if (
                    ($stokDalamKeranjang + $qty)
                    > $stok
                ) {

                    echo json_encode([
                        'success' => false,
                        'message' =>
                        'Jumlah pesanan melebihi stok yang tersedia.'
                    ]);

                    exit;
                }


                /* PRODUK SUDAH ADA */

                if (
                    isset($_SESSION['keranjang'][$key])
                ) {

                    $_SESSION['keranjang'][$key]['qty'] =
                        $stokDalamKeranjang + $qty;
                } else {

                    $_SESSION['keranjang'][$key] = [

                        'id' =>
                        (int)$produkData['id'],

                        'nama_produk' =>
                        $produkData['nama_produk'],

                        'harga' =>
                        (float)$produkData['harga'],

                        'gambar' =>
                        $produkData['gambar'],

                        'deskripsi' =>
                        $produkData['deskripsi'] ?? '',

                        'qty' =>
                        $qty
                    ];
                }


                /* HITUNG CART */

                $jumlahKeranjangAjax = 0;

                foreach (
                    $_SESSION['keranjang']
                    as $item
                ) {

                    $jumlahKeranjangAjax +=
                        (int)(
                            $item['qty']
                            ?? $item['jumlah']
                            ?? 0
                        );
                }


                echo json_encode([
                    'success' => true,
                    'message' =>
                    $produkData['nama_produk']
                        . ' berhasil ditambahkan ke keranjang.',
                    'cart_count' =>
                    $jumlahKeranjangAjax
                ]);

                exit;
            }
        }


        echo json_encode([
            'success' => false,
            'message' => 'Produk tidak ditemukan.'
        ]);

        exit;
    }


    /* =================================================
       PRODUK FALLBACK
    ================================================= */

    foreach (
        $produkFallback
        as $produkFallbackItem
    ) {

        if (
            (string)$produkFallbackItem['id']
            ===
            (string)$idProduk
        ) {

            $key =
                (string)$produkFallbackItem['id'];

            $stok =
                (int)$produkFallbackItem['stok'];

            $stokDalamKeranjang =
                isset($_SESSION['keranjang'][$key])
                ? (int)(
                    $_SESSION['keranjang'][$key]['qty']
                    ?? 0
                )
                : 0;


            if ($stok <= 0) {

                echo json_encode([
                    'success' => false,
                    'message' => 'Produk sedang habis.'
                ]);

                exit;
            }


            if (
                ($stokDalamKeranjang + $qty)
                > $stok
            ) {

                echo json_encode([
                    'success' => false,
                    'message' =>
                    'Jumlah pesanan melebihi stok yang tersedia.'
                ]);

                exit;
            }


            if (
                isset(
                    $_SESSION['keranjang'][$key]
                )
            ) {

                $_SESSION['keranjang'][$key]['qty'] =
                    $stokDalamKeranjang + $qty;
            } else {

                $_SESSION['keranjang'][$key] = [

                    'id' =>
                    $produkFallbackItem['id'],

                    'nama_produk' =>
                    $produkFallbackItem['nama_produk'],

                    'harga' =>
                    (float)$produkFallbackItem['harga'],

                    'gambar' =>
                    $produkFallbackItem['gambar'],

                    'deskripsi' =>
                    $produkFallbackItem['deskripsi'],

                    'qty' =>
                    $qty
                ];
            }


            $jumlahKeranjangAjax = 0;

            foreach (
                $_SESSION['keranjang']
                as $item
            ) {

                $jumlahKeranjangAjax +=
                    (int)(
                        $item['qty']
                        ?? $item['jumlah']
                        ?? 0
                    );
            }


            echo json_encode([
                'success' => true,
                'message' =>
                $produkFallbackItem['nama_produk']
                    . ' berhasil ditambahkan ke keranjang.',
                'cart_count' =>
                $jumlahKeranjangAjax
            ]);

            exit;
        }
    }


    echo json_encode([
        'success' => false,
        'message' => 'Produk tidak ditemukan.'
    ]);

    exit;
}


/* =====================================================
   JUMLAH KERANJANG
===================================================== */

$jumlahKeranjang = 0;

if (
    isset($_SESSION['keranjang']) &&
    is_array($_SESSION['keranjang'])
) {

    foreach (
        $_SESSION['keranjang']
        as $item
    ) {

        $jumlahKeranjang +=
            (int)(
                $item['qty']
                ?? $item['jumlah']
                ?? 0
            );
    }
}


/* =====================================================
   AMBIL PRODUK DARI DATABASE
===================================================== */

$produkMenu = [];

$sql = "

    SELECT
        p.id,
        p.kategori_id,
        p.nama_produk,
        p.harga,
        p.gambar,
        p.deskripsi,
        p.stok,
        p.stok_minimum,
        p.satuan,
        p.status,
        k.nama_kategori

    FROM produk p

    LEFT JOIN kategori k
        ON k.id = p.kategori_id

    WHERE p.status = 'aktif'

    ORDER BY p.id DESC

";

$result = @$conn->query($sql);


/* =================================================
   NORMALISASI PRODUK
===================================================== */

if (
    $result &&
    $result->num_rows > 0
) {

    while (
        $row =
        $result->fetch_assoc()
    ) {

        /* =================================================
           GAMBAR PRODUK
        ================================================= */

        $gambar = trim(
            $row['gambar'] ?? ''
        );


        if (!empty($gambar)) {

            /* URL */

            if (
                strpos($gambar, 'http://') === 0 ||
                strpos($gambar, 'https://') === 0
            ) {
                // URL tetap digunakan
            }

            /* SUDAH BENAR */ elseif (
                strpos($gambar, '../upload/') === 0
            ) {
                // Tidak perlu diubah
            }

            /* DATABASE HANYA MENYIMPAN NAMA FILE */ else {

                $gambar =
                    '../upload/' .
                    basename($gambar);
            }
        }


        /* FALLBACK */

        if (empty($gambar)) {

            $gambar =
                '../upload/toku-americano.png';
        }


        /* =================================================
           KATEGORI
        ================================================= */

        $kategoriDB =
            strtolower(
                trim(
                    $row['nama_kategori'] ?? ''
                )
            );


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

            $kategori =
                $row['nama_kategori']
                ?? 'Umum';
        }


        $produkMenu[] = [

            'id' =>
            $row['id'],

            'nama_produk' =>
            $row['nama_produk'],

            'kategori' =>
            $kategori,

            'harga' =>
            $row['harga'],

            'stok' =>
            (int)($row['stok'] ?? 0),

            'gambar' =>
            $gambar,

            'deskripsi' =>
            $row['deskripsi'] ?? ''

        ];
    }
} else {

    $produkMenu =
        $produkFallback;
}

/* =====================================================
   AMBIL RINGKASAN RATING SETIAP PRODUK
===================================================== */

$ratingProdukMap = [];

$resultRatingProduk = @$conn->query("
    SELECT
        product_id,
        ROUND(AVG(rating), 1) AS average_rating,
        COUNT(*) AS total_reviews
    FROM product_reviews
    GROUP BY product_id
");

if ($resultRatingProduk) {
    while ($ratingRow = $resultRatingProduk->fetch_assoc()) {
        $ratingProdukMap[(string)$ratingRow['product_id']] = [
            'average_rating' => (float)$ratingRow['average_rating'],
            'total_reviews' => (int)$ratingRow['total_reviews']
        ];
    }
}

foreach ($produkMenu as &$produkRatingItem) {
    $ratingKey = (string)$produkRatingItem['id'];
    $produkRatingItem['average_rating'] =
        $ratingProdukMap[$ratingKey]['average_rating'] ?? 0;
    $produkRatingItem['total_reviews'] =
        $ratingProdukMap[$ratingKey]['total_reviews'] ?? 0;
}
unset($produkRatingItem);

/* =====================================================
   ARTIKEL BLOG TERBARU - BERANDA
   Query dibuat terpisah agar tidak mengganggu data produk.
===================================================== */
$blogTerbaru = [];
$resultBlogTerbaru = @$conn->query("
    SELECT judul, slug, ringkasan, kategori, gambar, tanggal_terbit
    FROM artikel
    WHERE status = 'terbit'
    ORDER BY tanggal_terbit DESC, id DESC
    LIMIT 3
");

if ($resultBlogTerbaru) {
    while ($rowBlog = $resultBlogTerbaru->fetch_assoc()) {
        $blogTerbaru[] = $rowBlog;
    }
}

?>

<!DOCTYPE html>

<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Toku Coffee</title>

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com">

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
    <link rel="stylesheet" href="../css/navbar-toku.css">

    <link rel="stylesheet" href="../css/index-toku.css">
</head>


<body>


    <?php include __DIR__ . '/navbar.php'; ?>

    <!-- =====================================================
         HOME
    ===================================================== -->

    <section class="home" id="home">

        <div class="row">

            <div class="content">

                <span class="welcome-tag">

                    <i class="fas fa-hand-sparkles"></i>

                    Halo, <?= e($namaUser) ?>!

                </span>


                <h3>

                    Nikmati Racikan

                    <br>

                    Toku Coffee

                </h3>


                <p>

                    Selamat datang kembali di Toku Coffee.
                    Jelajahi menu kopi dan minuman non-kopi
                    favoritmu, pesan dengan mudah, dan nikmati
                    kesegarannya kapan saja.

                </p>


                <div class="btn-group">

                    <a
                        href="#menu"
                        class="btn btn-solid">

                        lihat menu

                    </a>


                    <a
                        href="keranjang.php"
                        class="btn">

                        keranjang saya

                    </a>

                </div>

            </div>


            <div class="image">

                <img
                    src="../image/home-img-1.png"
                    alt="Toku Coffee">

            </div>

        </div>


        <div class="image-slider">

            <img
                src="../upload/menu-1.png"
                alt="Toku Americano">

            <img
                src="../upload/menu-2.png"
                alt="Toku Caramel">

            <img
                src="../upload/menu-3.png"
                alt="Matcha Latte">

            <img
                src="../upload/menu-4.png"
                alt="Vanilla Latte">

            <img
                src="../upload/menu-5.png"
                alt="Pure Chocolate">

        </div>

    </section>


    <section class="toku-ad-section" aria-label="Iklan Toku Coffee">
        <div class="toku-ad-container">
            <div class="toku-ad-media">
                <img
                    src="../image/Kisah Kopi Toku yang Hangat.gif"
                    alt="Iklan animasi Toku Coffee"
                    loading="lazy">
            </div>

            <div class="toku-ad-copy">
                <span class="toku-ad-kicker">
                    <i class="fas fa-mug-hot"></i>
                    TEMAN TERBAIK SETIAP HARI
                </span>

                <h2>
                    Satu Tegukan,
                    <br>
                    <span>Sejuta Cerita.</span>
                </h2>

                <p>
                    Temukan racikan kopi dan minuman favoritmu di Toku Coffee.
                    Dibuat untuk menemani waktu santai, aktivitas, dan momen
                    spesialmu. Pilih menu yang kamu suka dan pesan sekarang!
                </p>

                <div class="toku-ad-points">
                    <span><i class="fas fa-check-circle"></i> Racikan pilihan</span>
                    <span><i class="fas fa-check-circle"></i> Banyak varian rasa</span>
                    <span><i class="fas fa-check-circle"></i> Pesan praktis</span>
                </div>

                <a href="#menu" class="toku-ad-cta">
                    Jelajahi Menu <i class="fas fa-arrow-right"></i>
                </a>

                <small class="toku-ad-note">
                    Putar video untuk melihat promosi Toku Coffee.
                </small>
            </div>

        </div>
    </section>

    <!-- =====================================================
     PROMO TOKU COFFEE
    ===================================================== -->

    <section class="promo-section">

        <div class="promo-header">
            <span class="promo-label">
                <i class="fas fa-bolt"></i>
                PROMO SPESIAL
            </span>

            <h2>
                Nikmati Lebih Banyak,
                <span>Bayar Lebih Hemat</span>
            </h2>

            <p>
                Gunakan kode promo Toku Coffee saat checkout.
            </p>
        </div>


        <div class="promo-grid">

            <?php foreach ($promoList as $promo): ?>

                <div class="promo-card">

                    <div class="promo-icon">
                        <i class="fas <?= e($promo['icon']) ?>"></i>
                    </div>

                    <div class="promo-content">

                        <span class="promo-code">
                            <?= e($promo['kode']) ?>
                        </span>

                        <h3>
                            <?= e($promo['judul']) ?>
                        </h3>

                        <p>
                            <?= e($promo['deskripsi']) ?>
                        </p>

                        <small>
                            <?= e($promo['syarat']) ?>
                        </small>

                    </div>

                    <button
                        type="button"
                        class="btn-pakai-promo"
                        onclick="copyPromo('<?= e($promo['kode']) ?>')">

                        <i class="fas fa-copy"></i>
                        Salin Kode

                    </button>

                </div>

            <?php endforeach; ?>

        </div>

    </section>


    <!-- =====================================================
         ABOUT
    ===================================================== -->

    <section class="about" id="about">

        <div class="row">

            <div class="image">

                <img
                    src="../image/about-img.jpg"
                    alt="Tentang Toku Coffee">

            </div>


            <div class="content">

                <div class="title">
                    Kenapa Memilih Toku Coffee?
                </div>


                <p>

                    Setiap botol Toku diracik dari biji kopi
                    pilihan dan bahan premium tanpa pengawet,
                    dikemas segar agar cita rasanya tetap
                    terjaga sampai ke tanganmu.

                </p>


                <div class="icons-container">

                    <div class="icons">

                        <img
                            src="../image/about-icon-1.png"
                            alt="Bahan Segar">

                        <h3>
                            bahan segar
                        </h3>

                    </div>


                    <div class="icons">

                        <img
                            src="../image/about-icon-2.png"
                            alt="Racikan Premium">

                        <h3>
                            racikan premium
                        </h3>

                    </div>


                    <div class="icons">

                        <img
                            src="../image/about-icon-3.png"
                            alt="Pengiriman Cepat">

                        <h3>
                            pengiriman cepat
                        </h3>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =====================================================
         MENU
    ===================================================== -->

    <section class="menu" id="menu">

        <div class="menu-header">

            <div class="menu-label">

                <i class="fas fa-mug-hot"></i>

                TOKU COFFEE MENU

            </div>


            <h2>

                Pilihan Menu

                <span>Toku Coffee</span>

            </h2>


            <p>

                Temukan berbagai pilihan kopi dan minuman
                favorit yang dibuat dengan bahan pilihan
                untuk menemani aktivitasmu.

            </p>

        </div>


        <!-- TOOLBAR -->

        <div class="menu-toolbar">

            <div class="category-list">

                <button
                    type="button"
                    class="category-btn active"
                    data-category="Semua">

                    Semua Menu

                </button>


                <button
                    type="button"
                    class="category-btn"
                    data-category="Kopi">

                    <i class="fas fa-coffee"></i>

                    Kopi

                </button>


                <button
                    type="button"
                    class="category-btn"
                    data-category="Non-Kopi">

                    <i class="fas fa-glass-water"></i>

                    Non-Kopi

                </button>

            </div>


            <div class="menu-search">

                <i class="fas fa-search"></i>

                <input
                    type="text"
                    id="productSearch"
                    placeholder="Cari menu favoritmu...">

            </div>

        </div>


        <!-- PRODUCT GRID -->

        <div
            class="box-container-grid"
            id="productGrid">

            <?php foreach ($produkMenu as $produk): ?>

                <?php

                $stok =
                    (int)($produk['stok'] ?? 0);


                if ($stok <= 0) {

                    $stockClass =
                        'stock-empty';

                    $stockText =
                        'Habis';
                } elseif ($stok <= 5) {

                    $stockClass =
                        'stock-low';

                    $stockText =
                        'Stok: ' . $stok;
                } else {

                    $stockClass =
                        'stock-available';

                    $stockText =
                        'Stok: ' . $stok;
                }

                ?>


                <div
                    class="product-card"

                    data-category="<?= e($produk['kategori']) ?>"

                    data-name="<?= e(
                                    strtolower(
                                        $produk['nama_produk']
                                    )
                                ) ?>"

                    data-id="<?= e($produk['id']) ?>"

                    data-product-name="<?= e(
                                            $produk['nama_produk']
                                        ) ?>"

                    data-price="<?= e(
                                    $produk['harga']
                                ) ?>"

                    data-stock="<?= $stok ?>"

                    data-image="<?= e(
                                    $produk['gambar']
                                ) ?>"

                    data-description="<?= e(
                                            $produk['deskripsi']
                                        ) ?>">


                    <div class="product-image">

                        <img
                            src="<?= e($produk['gambar']) ?>"
                            alt="<?= e($produk['nama_produk']) ?>"
                            loading="lazy"
                            onerror="this.src='../upload/toku-americano.png';">
                        <button
                            type="button"
                            class="wishlist-btn <?= in_array((int)$produk['id'], $wishlistProduk, true) ? 'active' : '' ?>"
                            data-id="<?= e($produk['id']) ?>"
                            title="Tambahkan ke Wishlist">

                            <i class="<?= in_array((int)$produk['id'], $wishlistProduk, true) ? 'fas' : 'far' ?> fa-heart"></i>

                        </button>
                        <span class="product-category">

                            <?= e(
                                $produk['kategori']
                            ) ?>

                        </span>


                        <span
                            class="stock-badge <?= $stockClass ?>">

                            <?php if ($stok > 0): ?>

                                <i class="fas fa-box"></i>

                            <?php else: ?>

                                <i class="fas fa-circle-xmark"></i>

                            <?php endif; ?>

                            <?= e($stockText) ?>

                        </span>

                    </div>


                    <div class="product-content">

                        <h3>

                            <?= e(
                                $produk['nama_produk']
                            ) ?>

                        </h3>


                        <p>

                            <?= e(
                                $produk['deskripsi']
                                    ?: 'Nikmati minuman pilihan Toku Coffee dengan cita rasa yang khas.'
                            ) ?>

                        </p>


                        <div class="product-rating-summary">
                            <span class="stars" aria-label="Rating produk">
                                <?php
                                $ratingBintang = (int)round((float)($produk['average_rating'] ?? 0));
                                for ($b = 1; $b <= 5; $b++):
                                ?>
                                    <i class="<?= $b <= $ratingBintang ? 'fas' : 'far' ?> fa-star"></i>
                                <?php endfor; ?>
                            </span>
                            <span class="rating-number">
                                <?= number_format((float)($produk['average_rating'] ?? 0), 1, ',', '.') ?>
                            </span>
                            <span>
                                (<?= (int)($produk['total_reviews'] ?? 0) ?> ulasan)
                            </span>
                        </div>

                        <div class="product-bottom">

                            <span class="product-price">

                                <?= rupiah(
                                    $produk['harga']
                                ) ?>

                            </span>


                            <form
                                class="add-cart-form"
                                method="POST"
                                action=""
                                style="margin:0;">

                                <input
                                    type="hidden"
                                    name="action"
                                    value="tambah_keranjang">


                                <input
                                    type="hidden"
                                    name="id_produk"
                                    value="<?= e(
                                                $produk['id']
                                            ) ?>">


                                <input
                                    type="hidden"
                                    name="qty"
                                    value="1">


                                <button
                                    type="submit"
                                    class="add-cart-btn"

                                    <?= $stok <= 0
                                        ? 'disabled'
                                        : '' ?>>

                                    <?php if ($stok <= 0): ?>

                                        <i class="fas fa-ban"></i>

                                        Habis

                                    <?php else: ?>

                                        <i class="fas fa-cart-plus"></i>

                                        Tambah

                                    <?php endif; ?>

                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- NO PRODUCT -->

        <div
            class="no-product"
            id="noProduct">

            <i class="fas fa-mug-hot"></i>

            <h3>
                Menu tidak ditemukan
            </h3>

            <p>
                Coba gunakan nama menu atau kategori lain.
            </p>

        </div>

    </section>



    <div
        class="product-modal"
        id="productModal">

        <div class="modal-content">

            <button
                type="button"
                class="modal-close"
                id="modalClose">

                <i class="fas fa-times"></i>

            </button>


            <div class="modal-body">

                <div class="modal-image">

                    <img
                        id="modalImage"
                        src="../upload/toku-americano.png"
                        alt="Produk"
                        onerror="this.src='../upload/toku-americano.png';">

                </div>


                <div class="modal-info">

                    <div
                        class="modal-category"
                        id="modalCategory">
                    </div>


                    <h2
                        id="modalName">
                    </h2>


                    <p
                        id="modalDescription">
                    </p>


                    <div
                        class="modal-price"
                        id="modalPrice">
                    </div>


                    <div
                        class="modal-stock"
                        id="modalStock">
                    </div>

                    <!-- RATING DAN ULASAN PRODUK -->
                    <div class="rating-section" id="ratingSection">
                        <h3>Rating &amp; Ulasan Pelanggan</h3>

                        <div class="rating-overview">
                            <strong id="modalAverageRating">0.0</strong>
                            <div>
                                <div class="rating-stars" id="modalAverageStars">
                                    <i class="far fa-star"></i>
                                    <i class="far fa-star"></i>
                                    <i class="far fa-star"></i>
                                    <i class="far fa-star"></i>
                                    <i class="far fa-star"></i>
                                </div>
                                <span id="modalTotalReviews">Belum ada ulasan</span>
                            </div>
                        </div>

                        <form class="rating-form" id="ratingForm">
                            <input type="hidden" id="ratingProductId" name="product_id">

                            <label>Berikan rating kamu</label>
                            <div class="rating-input-stars" id="ratingInputStars">
                                <?php for ($star = 1; $star <= 5; $star++): ?>
                                    <button type="button" data-rating="<?= $star ?>" aria-label="Rating <?= $star ?> bintang">
                                        <i class="far fa-star"></i>
                                    </button>
                                <?php endfor; ?>
                            </div>

                            <input type="hidden" id="selectedRating" name="rating" value="0">

                            <label for="ratingReview">Tulis ulasan</label>
                            <textarea
                                id="ratingReview"
                                name="review"
                                maxlength="1000"
                                placeholder="Bagaimana rasa dan kualitas produk ini?"
                                required></textarea>

                            <button type="submit" class="rating-submit-btn" id="ratingSubmitBtn">
                                <i class="fas fa-paper-plane"></i>
                                Kirim Ulasan
                            </button>
                            <div class="rating-message" id="ratingMessage" role="status"></div>
                        </form>

                        <div class="review-list" id="reviewList">
                            <div class="rating-empty">Memuat ulasan...</div>
                        </div>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <div
        class="cart-toast"
        id="cartToast">
    </div>

    <div class="wishlist-popup-overlay" id="wishlistPopup">

        <div class="wishlist-popup">

            <button type="button"
                class="wishlist-popup-close"
                id="wishlistPopupClose"
                aria-label="Tutup">
                &times;
            </button>

            <div class="wishlist-popup-icon">
                <i class="fas fa-heart"></i>
            </div>

            <span class="wishlist-popup-label">
                TOKU COFFEE
            </span>

            <h2>Berhasil Disimpan!</h2>

            <p>
                Produk favoritmu berhasil ditambahkan ke Wishlist.
                Yuk, lihat kembali menu pilihanmu kapan saja!
            </p>

            <div class="wishlist-popup-actions">

                <a href="akun-pelanggan.php#wishlist"
                    class="wishlist-popup-view">
                    <i class="fas fa-heart"></i>
                    Lihat Wishlist
                </a>

                <button type="button"
                    class="wishlist-popup-later"
                    id="wishlistPopupLater">
                    Nanti Saja
                </button>

            </div>

            <div class="wishlist-popup-footer">
                <i class="fas fa-mug-hot"></i>
                Made with love by Toku Coffee
            </div>

        </div>

    </div>


    <!-- =====================================================
         BLOG TERBARU TOKU COFFEE
    ===================================================== -->
    <section class="home-blog-section" id="blog">
        <div class="home-blog-heading">
            <span class="blog-label">
                <i class="fas fa-newspaper"></i>
                BLOG &amp; BERITA
            </span>
            <h2>Cerita <span>Kopi</span> Toku</h2>
            <p>
                Temukan cerita, edukasi, tips menyeduh, dan informasi terbaru
                seputar kopi dari Toku Coffee.
            </p>
        </div>

        <div class="home-blog-grid">
            <?php if (!empty($blogTerbaru)): ?>
                <?php foreach ($blogTerbaru as $artikelBlog): ?>
                    <?php
                    $gambarBlog = trim((string)($artikelBlog['gambar'] ?? ''));
                    if (
                        $gambarBlog !== '' &&
                        strpos($gambarBlog, 'http://') !== 0 &&
                        strpos($gambarBlog, 'https://') !== 0 &&
                        strpos($gambarBlog, '../') !== 0
                    ) {
                        $gambarBlog = '../' . ltrim($gambarBlog, '/');
                    }

                    $tanggalBlog = !empty($artikelBlog['tanggal_terbit'])
                        ? date('d M Y', strtotime($artikelBlog['tanggal_terbit']))
                        : '';
                    ?>
                    <a
                        class="home-blog-card"
                        href="blog.php?slug=<?= urlencode($artikelBlog['slug']) ?>">

                        <div class="home-blog-image">
                            <?php if ($gambarBlog !== ''): ?>
                                <img
                                    src="<?= e($gambarBlog) ?>"
                                    alt="<?= e($artikelBlog['judul']) ?>"
                                    loading="lazy"
                                    onerror="this.style.display='none'">
                            <?php endif; ?>
                            <span class="home-blog-category">
                                <?= e($artikelBlog['kategori']) ?>
                            </span>
                        </div>

                        <div class="home-blog-body">
                            <div class="home-blog-meta">
                                <span>
                                    <i class="far fa-calendar"></i>
                                    <?= e($tanggalBlog) ?>
                                </span>
                            </div>

                            <h3><?= e($artikelBlog['judul']) ?></h3>

                            <p class="home-blog-excerpt">
                                <?= e($artikelBlog['ringkasan']) ?>
                            </p>

                            <span class="home-blog-more">
                                Baca selengkapnya
                                <i class="fas fa-arrow-right"></i>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="home-blog-empty">
                    Belum ada artikel yang diterbitkan.
                </div>
            <?php endif; ?>
        </div>

        <div class="home-blog-footer">
            <a href="blog.php" class="home-blog-all">
                Lihat Semua Artikel
                <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </section>

    <!-- FAQ SECTION TOKU COFFEE -->
    <section class="faq-section" id="faq">

        <div class="faq-header">
            <span class="faq-label">
                <i class="fas fa-circle-question"></i>
                Pusat Bantuan
            </span>

            <h2>Pertanyaan <span>Umum</span></h2>

            <p>
                Temukan jawaban atas pertanyaan seputar pemesanan,
                pembayaran, pengiriman, dan layanan Toku Coffee.
            </p>
        </div>

        <div class="faq-list">

            <div class="faq-item">
                <button class="faq-question">
                    Bagaimana cara memesan produk di Toku Coffee?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Pilih produk yang kamu inginkan, tambahkan ke keranjang,
                    kemudian lanjutkan ke checkout. Isi informasi pesanan
                    dan pilih metode pengiriman sebelum melakukan pembayaran.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Apakah harus login untuk melakukan pemesanan?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Ya, pelanggan harus login terlebih dahulu agar dapat
                    menggunakan fitur keranjang, checkout, pembayaran,
                    dan melihat riwayat pesanan.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Metode pembayaran apa saja yang tersedia?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Pilihan metode pembayaran dapat dilihat pada halaman
                    checkout atau pembayaran. Silakan pilih metode yang
                    tersedia pada sistem Toku Coffee.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Bagaimana jika pembayaran belum terkonfirmasi?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Periksa status pembayaran melalui halaman detail pesanan.
                    Jika pembayaran sudah dilakukan tetapi belum terkonfirmasi,
                    silakan hubungi pihak Toku Coffee dengan menyertakan
                    nomor pesanan.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Apakah Toku Coffee menyediakan layanan Delivery?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Ya, pelanggan dapat memilih layanan Delivery jika tersedia.
                    Biaya pengiriman akan ditampilkan sebelum pesanan dikonfirmasi.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Apakah tersedia pilihan Take Away?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Ya, pelanggan dapat memilih Take Away pada halaman checkout
                    untuk mengambil pesanan secara langsung.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Bagaimana cara melihat status pesanan?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Pelanggan dapat membuka menu Akun Saya atau halaman
                    detail pesanan untuk melihat status dan perkembangan pesanan.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Apakah pesanan dapat dibatalkan?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Pembatalan dapat dilakukan sesuai status dan ketentuan
                    pesanan yang berlaku. Periksa halaman detail pesanan
                    untuk mengetahui apakah opsi pembatalan tersedia.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Bagaimana cara menggunakan kode promo?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Masukkan kode promo pada bagian promo di halaman checkout.
                    Pastikan kode promo masih berlaku dan memenuhi persyaratan
                    minimum transaksi.
                </div>
            </div>

            <div class="faq-item">
                <button class="faq-question">
                    Bagaimana cara mengubah informasi akun?
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="faq-answer">
                    Buka menu Akun Saya untuk melihat dan mengelola
                    informasi akun pelanggan yang tersedia.
                </div>
            </div>

        </div>

        <div class="faq-contact">
            <h3>Masih Ada Pertanyaan?</h3>
            <p>
                Tim Toku Coffee siap membantu memberikan informasi
                dan pelayanan terbaik untuk pelanggan.
            </p>
            <a href="mailto:hallo@tokucoffee.id" class="faq-contact-btn">
                <i class="fas fa-envelope"></i> Hubungi Kami
            </a>
        </div>

    </section>

    <script>
        // FAQ Accordion
        document.querySelectorAll('.faq-question').forEach(button => {
            button.addEventListener('click', function() {
                const answer = this.nextElementSibling;
                const isOpen = answer.classList.contains('show');

                document.querySelectorAll('.faq-answer').forEach(item => {
                    item.classList.remove('show');
                });

                document.querySelectorAll('.faq-question').forEach(item => {
                    item.classList.remove('active');
                });

                if (!isOpen) {
                    answer.classList.add('show');
                    this.classList.add('active');
                }
            });
        });
    </script>

    <section class="terms-section" id="terms">
        <div class="terms-container">
            <div class="terms-heading">
                <span>SERVICE INFORMATION</span>
                <h2>Syarat dan Ketentuan</h2>
                <p>
                    Silakan membaca syarat dan ketentuan berikut sebelum
                    melakukan pemesanan di Toku Coffee.
                </p>
            </div>

            <div class="terms-content">
                <article class="terms-item">
                    <h3>1. Ketentuan Umum</h3>
                    <p>
                        Dengan menggunakan layanan Toku Coffee, pelanggan
                        dianggap telah membaca dan menyetujui seluruh
                        ketentuan yang berlaku.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>2. Pemesanan Produk</h3>
                    <p>
                        Pelanggan wajib memastikan produk, jumlah pesanan,
                        alamat pengiriman, dan informasi kontak sudah benar
                        sebelum menyelesaikan pemesanan.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>3. Pembayaran</h3>
                    <p>
                        Pelanggan wajib menyelesaikan pembayaran sesuai
                        metode yang tersedia pada halaman checkout.
                        Pesanan akan diproses setelah pembayaran
                        terkonfirmasi sesuai metode yang dipilih.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>4. Pengiriman dan Take Away</h3>
                    <p>
                        Untuk pesanan Delivery, pelanggan harus memberikan
                        alamat yang lengkap dan benar. Untuk Take Away,
                        pelanggan dapat mengambil pesanan sesuai informasi
                        yang diberikan oleh Toku Coffee.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>5. Pembatalan Pesanan</h3>
                    <p>
                        Permintaan pembatalan dapat diajukan kepada pihak
                        Toku Coffee. Persetujuan pembatalan dan pengembalian
                        dana mengikuti status pesanan serta kebijakan yang
                        berlaku.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>6. Promo dan Diskon</h3>
                    <p>
                        Setiap promo memiliki syarat dan ketentuan tersendiri,
                        seperti kode promo, minimum transaksi, dan batas
                        potongan harga. Promo tidak dapat digunakan apabila
                        sudah melewati masa berlakunya.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>7. Akun Pelanggan</h3>
                    <p>
                        Pelanggan bertanggung jawab menjaga kerahasiaan
                        informasi akun dan wajib memberikan data yang benar
                        saat melakukan pendaftaran.
                    </p>
                </article>

                <article class="terms-item">
                    <h3>8. Perubahan Ketentuan</h3>
                    <p>
                        Toku Coffee dapat memperbarui syarat dan ketentuan
                        apabila diperlukan. Perubahan akan ditampilkan
                        melalui halaman website.
                    </p>
                </article>
            </div>

            <div class="terms-contact">
                <h3>Masih Ada Pertanyaan?</h3>
                <p>Hubungi kami jika membutuhkan informasi lebih lanjut.</p>
                <a href="mailto:hallo@tokucoffee.id">
                    <i class="fas fa-envelope"></i> hallo@tokucoffee.id
                </a>
            </div>
        </div>
    </section>

    <!-- =====================================================
         FOOTER
    ===================================================== -->

    <section
        class="footer"
        id="footer">

        <div class="box-container">


            <div class="box">

                <h3>
                    Toku Coffee
                </h3>

                <a href="#home">
                    beranda
                </a>

                <a href="#menu">
                    menu
                </a>

                <a href="#about">
                    tentang kami
                </a>

            </div>


            <div class="box">

                <h3>
                    akun
                </h3>

                <a href="akun-pelanggan.php">

                    <i class="fas fa-user"></i>

                    Akun Saya

                </a>

                <a href="akun-pelanggan.php#riwayat">

                    <i class="fas fa-receipt"></i>

                    Pesanan Saya

                </a>

                <a href="akun-pelanggan.php#wishlist">

                    <i class="fas fa-heart"></i>

                    Wishlist

                </a>

                <a href="akun-pelanggan.php#reward">

                    <i class="fas fa-gift"></i>

                    Reward

                </a>

            </div>


            <div class="box">

                <h3>
                    menu
                </h3>

                <a href="#menu">

                    <i class="fas fa-mug-hot"></i>

                    Semua Menu

                </a>

                <a href="#menu">

                    <i class="fas fa-coffee"></i>

                    Kopi

                </a>

                <a href="#menu">

                    <i class="fas fa-glass-water"></i>

                    Non-Kopi

                </a>

                <a href="keranjang.php">

                    <i class="fas fa-shopping-bag"></i>

                    Keranjang
                    (<span id="footerCartCount">
                        <?= $jumlahKeranjang ?>
                    </span>)

                </a>

            </div>


            <div class="box">

                <h3>
                    bantuan
                </h3>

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

                <a href="wishlist.php">
                    <i class="fas fa-heart"></i>
                    Wishlist
                </a>

            </div>


            <div class="box">

                <h3>
                    hubungi kami
                </h3>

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

            &copy;

            <?= date('Y') ?>

            <span>
                Toku Coffee
            </span>

            | seluruh hak cipta dilindungi

        </div>

    </section>
    <script>
        const wishlistPopup = document.getElementById('wishlistPopup');
        const wishlistPopupClose = document.getElementById('wishlistPopupClose');
        const wishlistPopupLater = document.getElementById('wishlistPopupLater');

        function openWishlistPopup() {
            if (!wishlistPopup) return;

            wishlistPopup.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeWishlistPopup() {
            if (!wishlistPopup) return;

            wishlistPopup.classList.remove('active');
            document.body.style.overflow = '';
        }

        if (wishlistPopupClose) {
            wishlistPopupClose.addEventListener('click', closeWishlistPopup);
        }

        if (wishlistPopupLater) {
            wishlistPopupLater.addEventListener('click', closeWishlistPopup);
        }

        if (wishlistPopup) {
            wishlistPopup.addEventListener('click', function(e) {
                if (e.target === wishlistPopup) {
                    closeWishlistPopup();
                }
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && wishlistPopup?.classList.contains('active')) {
                closeWishlistPopup();
            }
        });



        document.addEventListener('click', async function(e) {

            const button = e.target.closest('.wishlist-btn');

            if (!button) return;

            e.preventDefault();
            e.stopPropagation();

            if (button.disabled) return;

            const produkId = button.dataset.id;
            const icon = button.querySelector('i');

            button.disabled = true;

            const formData = new FormData();
            formData.append('wishlist_action', 'toggle');
            formData.append('produk_id', produkId);

            try {

                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    alert(result.message || 'Wishlist gagal diproses.');
                    return;
                }

                if (result.status === 'added') {

                    button.classList.add('active');
                    icon.classList.remove('far');
                    icon.classList.add('fas');

                    openWishlistPopup();

                } else {

                    button.classList.remove('active');
                    icon.classList.remove('fas');
                    icon.classList.add('far');

                    showToast('Produk berhasil dihapus dari Wishlist.');

                }

            } catch (error) {

                console.error('Wishlist error:', error);
                alert('Terjadi kesalahan saat memproses Wishlist.');

            } finally {

                button.disabled = false;

            }

        });
    </script>


    <script>
        function copyPromo(kode) {

            if (navigator.clipboard) {

                navigator.clipboard.writeText(kode);

                alert(
                    'Kode promo ' +
                    kode +
                    ' berhasil disalin. Silakan gunakan di keranjang.'
                );

            } else {

                alert(
                    'Kode promo: ' + kode
                );

            }
        }
    </script>
    <script>
        const categoryButtons =
            document.querySelectorAll(
                '.category-btn'
            );

        const productCards =
            document.querySelectorAll(
                '.product-card'
            );

        const productSearch =
            document.querySelector(
                '#productSearch'
            );

        const noProduct =
            document.querySelector(
                '#noProduct'
            );

        let selectedCategory = 'Semua';


        function filterProducts() {

            const keyword =
                productSearch.value
                .toLowerCase()
                .trim();

            let jumlahTampil = 0;


            productCards.forEach(card => {

                const category =
                    card.dataset.category || '';

                const name =
                    card.dataset.name || '';


                const cocokKategori =
                    selectedCategory === 'Semua' ||
                    category === selectedCategory;


                const cocokSearch =
                    name.includes(keyword);


                if (
                    cocokKategori &&
                    cocokSearch
                ) {

                    card.style.display =
                        'block';

                    jumlahTampil++;

                } else {

                    card.style.display =
                        'none';

                }

            });


            if (noProduct) {

                noProduct.style.display =
                    jumlahTampil === 0 ?
                    'block' :
                    'none';

            }

        }


        categoryButtons.forEach(button => {

            button.addEventListener(
                'click',
                function() {

                    categoryButtons.forEach(item => {

                        item.classList.remove(
                            'active'
                        );

                    });


                    this.classList.add(
                        'active'
                    );


                    selectedCategory =
                        this.dataset.category;


                    filterProducts();

                }
            );

        });


        if (productSearch) {

            productSearch.addEventListener(
                'input',
                filterProducts
            );

        }


        const productModal =
            document.querySelector(
                '#productModal'
            );

        const modalClose =
            document.querySelector(
                '#modalClose'
            );

        const modalImage =
            document.querySelector(
                '#modalImage'
            );

        const modalName =
            document.querySelector(
                '#modalName'
            );

        const modalCategory =
            document.querySelector(
                '#modalCategory'
            );

        const modalDescription =
            document.querySelector(
                '#modalDescription'
            );

        const modalPrice =
            document.querySelector(
                '#modalPrice'
            );

        const modalStock =
            document.querySelector(
                '#modalStock'
            );


        const ratingProductId = document.querySelector('#ratingProductId');
        const ratingForm = document.querySelector('#ratingForm');
        const ratingInputStars = document.querySelector('#ratingInputStars');
        const selectedRating = document.querySelector('#selectedRating');
        const ratingReview = document.querySelector('#ratingReview');
        const ratingSubmitBtn = document.querySelector('#ratingSubmitBtn');
        const ratingMessage = document.querySelector('#ratingMessage');
        const reviewList = document.querySelector('#reviewList');
        const modalAverageRating = document.querySelector('#modalAverageRating');
        const modalAverageStars = document.querySelector('#modalAverageStars');
        const modalTotalReviews = document.querySelector('#modalTotalReviews');

        function setSelectedRating(value) {
            selectedRating.value = value;

            ratingInputStars.querySelectorAll('button').forEach(button => {
                const starValue = Number(button.dataset.rating);
                const icon = button.querySelector('i');

                button.classList.toggle('active', starValue <= value);
                icon.className = starValue <= value ?
                    'fas fa-star' :
                    'far fa-star';
            });
        }

        function renderAverageStars(value) {
            const rounded = Math.round(Number(value) || 0);
            modalAverageStars.innerHTML = '';

            for (let i = 1; i <= 5; i++) {
                const star = document.createElement('i');
                star.className = i <= rounded ? 'fas fa-star' : 'far fa-star';
                modalAverageStars.appendChild(star);
            }
        }

        async function loadProductRatings(productId) {
            reviewList.innerHTML = '<div class="rating-empty">Memuat ulasan...</div>';
            ratingMessage.textContent = '';

            const formData = new FormData();
            formData.append('rating_action', 'ambil');
            formData.append('product_id', productId);

            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const data = await response.json();

                if (!data.success) {
                    reviewList.innerHTML = '<div class="rating-empty">Ulasan belum dapat dimuat.</div>';
                    return;
                }

                const average = Number(data.average_rating || 0);
                modalAverageRating.textContent = average.toFixed(1);
                modalTotalReviews.textContent =
                    `${data.total_reviews} ulasan`;
                renderAverageStars(average);

                if (data.my_review) {
                    ratingReview.value = data.my_review.review;
                    setSelectedRating(Number(data.my_review.rating));
                    ratingSubmitBtn.innerHTML =
                        '<i class="fas fa-save"></i> Perbarui Ulasan';
                } else {
                    ratingReview.value = '';
                    setSelectedRating(0);
                    ratingSubmitBtn.innerHTML =
                        '<i class="fas fa-paper-plane"></i> Kirim Ulasan';
                }

                reviewList.innerHTML = '';

                if (!data.reviews || data.reviews.length === 0) {
                    reviewList.innerHTML =
                        '<div class="rating-empty">Belum ada ulasan untuk produk ini. Jadilah yang pertama memberikan ulasan!</div>';
                    return;
                }

                data.reviews.forEach(item => {
                    const reviewItem = document.createElement('div');
                    reviewItem.className = 'review-item';

                    const head = document.createElement('div');
                    head.className = 'review-item-head';

                    const name = document.createElement('strong');
                    name.textContent = item.nama_user;

                    const date = document.createElement('span');
                    date.className = 'review-item-date';
                    date.textContent = item.created_at;

                    head.appendChild(name);
                    head.appendChild(date);

                    const stars = document.createElement('div');
                    stars.className = 'rating-stars';

                    for (let i = 1; i <= 5; i++) {
                        const star = document.createElement('i');
                        star.className = i <= Number(item.rating) ?
                            'fas fa-star' :
                            'far fa-star';
                        stars.appendChild(star);
                    }

                    const text = document.createElement('p');
                    text.textContent = item.review;

                    reviewItem.appendChild(head);
                    reviewItem.appendChild(stars);
                    reviewItem.appendChild(text);
                    reviewList.appendChild(reviewItem);
                });

            } catch (error) {
                console.error('Gagal mengambil rating:', error);
                reviewList.innerHTML =
                    '<div class="rating-empty">Terjadi kesalahan saat mengambil ulasan.</div>';
            }
        }

        ratingInputStars.querySelectorAll('button').forEach(button => {
            button.addEventListener('click', () => {
                setSelectedRating(Number(button.dataset.rating));
            });
        });

        ratingForm.addEventListener('submit', async function(e) {
            e.preventDefault();

            const ratingValue = Number(selectedRating.value);
            const productId = ratingProductId.value;
            const reviewValue = ratingReview.value.trim();

            if (ratingValue < 1 || ratingValue > 5) {
                ratingMessage.textContent = 'Silakan pilih rating bintang terlebih dahulu.';
                return;
            }

            if (!reviewValue) {
                ratingMessage.textContent = 'Ulasan tidak boleh kosong.';
                return;
            }

            const formData = new FormData();
            formData.append('rating_action', 'simpan');
            formData.append('product_id', productId);
            formData.append('rating', ratingValue);
            formData.append('review', reviewValue);

            ratingSubmitBtn.disabled = true;
            ratingMessage.textContent = 'Menyimpan ulasan...';

            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const data = await response.json();
                ratingMessage.textContent = data.message || 'Permintaan selesai.';

                if (data.success) {
                    await loadProductRatings(productId);
                    showToast(data.message);
                }
            } catch (error) {
                console.error('Gagal menyimpan rating:', error);
                ratingMessage.textContent = 'Terjadi kesalahan saat menyimpan ulasan.';
            } finally {
                ratingSubmitBtn.disabled = false;
            }
        });


        productCards.forEach(card => {

            card.addEventListener(
                'click',
                function(e) {


                    if (
                        e.target.closest(
                            '.add-cart-form'
                        )
                    ) {

                        return;

                    }


                    const nama =
                        this.dataset.productName;

                    const kategori =
                        this.dataset.category;

                    const harga =
                        Number(
                            this.dataset.price
                        );

                    const stok =
                        Number(
                            this.dataset.stock
                        );

                    const gambar =
                        this.dataset.image;

                    const deskripsi =
                        this.dataset.description;


                    modalName.textContent =
                        nama;


                    modalCategory.textContent =
                        kategori;


                    modalDescription.textContent =
                        deskripsi ||
                        'Nikmati minuman pilihan Toku Coffee dengan cita rasa yang khas.';


                    modalPrice.textContent =
                        'Rp ' +
                        harga.toLocaleString(
                            'id-ID'
                        );


                    modalImage.src =
                        gambar ||
                        '../upload/toku-americano.png';


                    if (stok <= 0) {

                        modalStock.innerHTML =
                            '<span style="color:#b3261e;">' +
                            '<i class="fas fa-circle-xmark"></i> ' +
                            'Stok habis' +
                            '</span>';

                    } else if (stok <= 5) {

                        modalStock.innerHTML =
                            '<span style="color:#c77700;">' +
                            '<i class="fas fa-box"></i> ' +
                            'Stok tersisa: ' +
                            stok +
                            '</span>';

                    } else {

                        modalStock.innerHTML =
                            '<span style="color:#2e7d32;">' +
                            '<i class="fas fa-box"></i> ' +
                            'Stok tersedia: ' +
                            stok +
                            '</span>';

                    }


                    const productId = this.dataset.id || '';
                    ratingProductId.value = productId;

                    if (!/^\d+$/.test(productId)) {
                        ratingForm.style.display = 'none';
                        reviewList.innerHTML =
                            '<div class="rating-empty">Rating hanya tersedia untuk produk yang tersimpan di database.</div>';
                        modalAverageRating.textContent = '0.0';
                        modalTotalReviews.textContent = '0 ulasan';
                        renderAverageStars(0);
                    } else {
                        ratingForm.style.display = 'block';
                        loadProductRatings(productId);
                    }

                    productModal.classList.add(
                        'active'
                    );

                }
            );

        });


        if (modalClose) {

            modalClose.addEventListener(
                'click',
                () => {

                    productModal.classList.remove(
                        'active'
                    );

                }
            );

        }


        if (productModal) {

            productModal.addEventListener(
                'click',
                function(e) {

                    if (
                        e.target === productModal
                    ) {

                        productModal.classList.remove(
                            'active'
                        );

                    }

                }
            );

        }


        document.addEventListener(
            'keydown',
            function(e) {

                if (
                    e.key === 'Escape'
                ) {

                    if (productModal) {

                        productModal.classList.remove(
                            'active'
                        );

                    }

                }

            }
        );



        const cartForms =
            document.querySelectorAll(
                '.add-cart-form'
            );

        const cartCount =
            document.querySelector(
                '#cartCount'
            );

        const footerCartCount =
            document.querySelector(
                '#footerCartCount'
            );

        const cartToast =
            document.querySelector(
                '#cartToast'
            );


        function showToast(message) {

            if (!cartToast) {
                return;
            }


            cartToast.textContent =
                message;


            cartToast.classList.add(
                'show'
            );


            setTimeout(() => {

                cartToast.classList.remove(
                    'show'
                );

            }, 2500);

        }


        cartForms.forEach(form => {

            form.addEventListener(
                'submit',
                async function(e) {

                    e.preventDefault();


                    const button =
                        form.querySelector(
                            'button'
                        );


                    if (
                        !button ||
                        button.disabled
                    ) {

                        return;

                    }


                    const formData =
                        new FormData(form);


                    button.disabled = true;


                    try {

                        const response =
                            await fetch(
                                window.location.href, {
                                    method: 'POST',
                                    body: formData,
                                    headers: {
                                        'X-Requested-With': 'XMLHttpRequest'
                                    }
                                }
                            );


                        const data =
                            await response.json();


                        if (data.success) {


                            if (cartCount) {

                                cartCount.textContent =
                                    data.cart_count;


                                cartCount.style.display =
                                    data.cart_count > 0 ?
                                    'flex' :
                                    'none';

                            }



                            if (footerCartCount) {

                                footerCartCount.textContent =
                                    data.cart_count;

                            }


                            showToast(data.message);
                            if (data.status === 'added') {
                                const lihatWishlist = confirm(
                                    '❤️ Produk berhasil ditambahkan ke Wishlist!\n\nApakah kamu ingin melihat Wishlist sekarang?'
                                );

                                if (lihatWishlist) {
                                    window.location.href = 'akun-pelanggan.php#wishlist';
                                }
                            }

                        } else {

                            showToast(data.message);
                        }


                    } catch (error) {

                        console.error(
                            error
                        );


                        showToast(
                            'Terjadi kesalahan saat menambahkan produk.'
                        );

                    }


                    button.disabled = false;

                }
            );

        });
    </script>

</body>

</html>
