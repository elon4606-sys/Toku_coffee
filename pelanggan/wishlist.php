<?php

require_once __DIR__ . '/partials/layout.php';

$user = tkWajibLogin();
$userId = $user['id'];

if (empty($_SESSION['tk_csrf'])) {
    $_SESSION['tk_csrf'] = bin2hex(random_bytes(16));
}

/** Pindahkan satu produk wishlist ke keranjang sesi. @return array [bool, string] */
function wishlistPindah($conn, $userId, $produkId)
{
    $stmt = $conn->prepare("
        SELECT id, nama_produk, harga, gambar, deskripsi, stok
        FROM produk WHERE id = ? AND status = 'aktif' LIMIT 1
    ");
    $stmt->bind_param('i', $produkId);
    $stmt->execute();
    $p = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$p) {
        return [false, 'Produk sudah tidak tersedia.'];
    }

    $stok = (int) $p['stok'];
    $key = (string) $p['id'];
    $diKeranjang = (int) ($_SESSION['keranjang'][$key]['qty'] ?? 0);

    if ($stok <= 0) {
        return [false, $p['nama_produk'] . ' sedang habis.'];
    }
    if ($diKeranjang + 1 > $stok) {
        return [false, 'Jumlah ' . $p['nama_produk'] . ' di keranjang sudah mencapai stok tersedia.'];
    }

    if (isset($_SESSION['keranjang'][$key])) {
        $_SESSION['keranjang'][$key]['qty'] = $diKeranjang + 1;
    } else {
        $_SESSION['keranjang'][$key] = [
            'id' => (int) $p['id'],
            'nama_produk' => $p['nama_produk'],
            'harga' => (float) $p['harga'],
            'gambar' => $p['gambar'],
            'deskripsi' => $p['deskripsi'] ?? '',
            'qty' => 1,
        ];
    }

    $del = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND produk_id = ?");
    $del->bind_param('ii', $userId, $produkId);
    $del->execute();
    $del->close();

    return [true, $p['nama_produk'] . ' dipindahkan ke keranjang.'];
}

/* =========================================================
   AKSI (POST -> redirect)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['tk_csrf'], $token)) {
        $_SESSION['tk_flash'] = ['err', 'Sesi formulir tidak valid. Silakan coba lagi.'];
        header('Location: wishlist.php');
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';
    $produkId = (int) ($_POST['produk_id'] ?? 0);

    if ($aksi === 'pindah' && $produkId > 0) {
        list($ok, $pesan) = wishlistPindah($conn, $userId, $produkId);
        $_SESSION['tk_flash'] = [$ok ? 'ok' : 'err', $pesan];
    } elseif ($aksi === 'hapus' && $produkId > 0) {
        $stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND produk_id = ?");
        $stmt->bind_param('ii', $userId, $produkId);
        $stmt->execute();
        $stmt->close();
        $_SESSION['tk_flash'] = ['ok', 'Produk dihapus dari wishlist.'];
    } elseif ($aksi === 'pindah_semua') {
        $stmt = $conn->prepare("
            SELECT w.produk_id FROM wishlist w
            INNER JOIN produk p ON p.id = w.produk_id AND p.status = 'aktif' AND p.stok > 0
            WHERE w.user_id = ?
        ");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $ids = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'produk_id');
        $stmt->close();

        $berhasil = 0;
        foreach ($ids as $pid) {
            list($ok) = wishlistPindah($conn, $userId, (int) $pid);
            if ($ok) {
                $berhasil++;
            }
        }
        $_SESSION['tk_flash'] = $berhasil > 0
            ? ['ok', $berhasil . ' produk dipindahkan ke keranjang.']
            : ['err', 'Tidak ada produk yang bisa dipindahkan.'];
    }

    header('Location: wishlist.php');
    exit;
}

$flash = $_SESSION['tk_flash'] ?? null;
unset($_SESSION['tk_flash']);

/* =========================================================
   DATA
========================================================= */
$stmt = $conn->prepare("
    SELECT p.id, p.nama_produk, p.harga, p.gambar, p.stok, p.status, w.created_at
    FROM wishlist w
    INNER JOIN produk p ON p.id = w.produk_id
    WHERE w.user_id = ?
    ORDER BY w.created_at DESC, w.id DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$tersedia = 0;
foreach ($items as $it) {
    if ($it['status'] === 'aktif' && (int) $it['stok'] > 0) {
        $tersedia++;
    }
}

tkStart('Wishlist', '', 'Daftar menu favorit yang kamu simpan di Toku Coffee.');
?>

<section class="tk-page">
    <div class="tk-wrap">

        <div class="tk-heading">
            <span class="label"><i class="fas fa-heart"></i> Menu Favorit</span>
            <h1>Wishlist <span>Saya</span></h1>
            <p>Simpan menu yang kamu suka, lalu pindahkan ke keranjang kapan pun kamu siap memesan.</p>
        </div>

        <?php if ($flash) { ?>
            <div class="tk-alert <?= $flash[0] ?>"><?= tkE($flash[1]) ?></div>
        <?php } ?>

        <?php if (!$items) { ?>
            <div class="tk-empty">
                <i class="far fa-heart"></i>
                <h3>Wishlist kamu masih kosong</h3>
                <p>Tekan ikon hati pada menu favoritmu di halaman beranda untuk menyimpannya di sini.</p>
                <a class="tk-btn" href="index.php#menu"><i class="fas fa-mug-hot"></i> Lihat Menu</a>
            </div>
        <?php } else { ?>

            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:2rem;">
                <p style="font-size:1.4rem;color:#777;"><?= count($items) ?> produk tersimpan</p>
                <?php if ($tersedia > 0) { ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= tkE($_SESSION['tk_csrf']) ?>">
                        <input type="hidden" name="aksi" value="pindah_semua">
                        <button class="tk-btn" type="submit">
                            <i class="fas fa-cart-plus"></i> Pindahkan Semua ke Keranjang
                        </button>
                    </form>
                <?php } ?>
            </div>

            <div class="tk-wish-grid">
                <?php foreach ($items as $it) {
                    $habis = (int) $it['stok'] <= 0;
                    $nonaktif = $it['status'] !== 'aktif';
                    $bisa = !$habis && !$nonaktif;
                    ?>
                    <div class="tk-wish-card">
                        <div class="img">
                            <img src="<?= tkE(tkGambarProduk($it['gambar'])) ?>" alt="<?= tkE($it['nama_produk']) ?>" loading="lazy">
                        </div>
                        <div class="body">
                            <h3><?= tkE($it['nama_produk']) ?></h3>
                            <div class="price"><?= tkRupiah($it['harga']) ?></div>
                            <?php if ($nonaktif) { ?>
                                <div class="stock out">Tidak tersedia</div>
                            <?php } elseif ($habis) { ?>
                                <div class="stock out">Stok habis</div>
                            <?php } else { ?>
                                <div class="stock">Stok tersedia: <?= (int) $it['stok'] ?></div>
                            <?php } ?>

                            <div class="actions">
                                <?php if ($bisa) { ?>
                                    <form method="post">
                                        <input type="hidden" name="csrf" value="<?= tkE($_SESSION['tk_csrf']) ?>">
                                        <input type="hidden" name="aksi" value="pindah">
                                        <input type="hidden" name="produk_id" value="<?= (int) $it['id'] ?>">
                                        <button class="tk-btn sm" type="submit">
                                            <i class="fas fa-cart-plus"></i> Ke Keranjang
                                        </button>
                                    </form>
                                <?php } ?>
                                <form method="post" onsubmit="return confirm('Hapus produk ini dari wishlist?');">
                                    <input type="hidden" name="csrf" value="<?= tkE($_SESSION['tk_csrf']) ?>">
                                    <input type="hidden" name="aksi" value="hapus">
                                    <input type="hidden" name="produk_id" value="<?= (int) $it['id'] ?>">
                                    <button class="tk-btn danger sm" type="submit">
                                        <i class="fas fa-trash"></i> Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            </div>

        <?php } ?>
    </div>
</section>

<?php tkEnd(); ?>
