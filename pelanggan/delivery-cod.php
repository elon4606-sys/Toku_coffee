<?php
require_once __DIR__ . '/partials/layout.php';

if (!function_exists('ftTableExists')) {
    function ftTableExists($conn, $table)
    {
        if (!($conn instanceof mysqli)) {
            return false;
        }

        if ($table !== 'jasa_pengiriman') {
            return false;
        }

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
}

const TK_ONGKIR_DELIVERY = 10000;


$user = tkUser();

$alamat = null;
if ($user) {
    $stmt = $conn->prepare("SELECT full_name, phone, address, city FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $user['id']);
    $stmt->execute();
    $alamat = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}


$kurir = [];
if (ftTableExists($conn, 'jasa_pengiriman')) {
    $res = $conn->query("
        SELECT nama_jasa, MAX(kendaraan) AS kendaraan
        FROM jasa_pengiriman
        WHERE status = 'aktif'
        GROUP BY nama_jasa
        ORDER BY nama_jasa
    ");
    while ($res && ($r = $res->fetch_assoc())) {
        $kurir[] = $r;
    }
}


$subtotalKeranjang = 0;
if (!empty($_SESSION['keranjang']) && is_array($_SESSION['keranjang'])) {
    foreach ($_SESSION['keranjang'] as $item) {
        $subtotalKeranjang += (float) ($item['harga'] ?? 0) * (int) ($item['qty'] ?? $item['jumlah'] ?? 0);
    }
}

tkStart('Delivery & COD', '', 'Pilihan Take Away dan Delivery, biaya antar, serta ketentuan bayar di tempat (COD) Toku Coffee.');
?>

<section class="tk-page">
    <div class="tk-wrap">

        <div class="tk-heading">
            <span class="label"><i class="fas fa-motorcycle"></i> Layanan Antar</span>
            <h1>Delivery &amp; <span>COD</span></h1>
            <p>Ambil sendiri atau antar ke alamatmu. Bayar online atau langsung di tempat saat pesanan tiba.</p>
        </div>


        <div class="tk-two">
            <div class="tk-card tk-method">
                <div class="ico"><i class="fas fa-bag-shopping"></i></div>
                <div>
                    <h3>Take Away</h3>
                    <p>Pesan lebih dulu, ambil di kedai sesuai informasi dari Toku Coffee tanpa biaya antar.</p>
                    <p style="margin-top:.8rem;"><b>Biaya: Gratis</b></p>
                </div>
            </div>
            <div class="tk-card tk-method">
                <div class="ico"><i class="fas fa-motorcycle"></i></div>
                <div>
                    <h3>Delivery</h3>
                    <p>Pesanan diantar sampai ke alamat yang kamu isi saat checkout.</p>
                    <p style="margin-top:.8rem;"><b>Biaya antar: <?= tkRupiah(TK_ONGKIR_DELIVERY) ?></b></p>
                </div>
            </div>
        </div>

        <?php if ($kurir) { ?>
            <div class="tk-card">
                <h2><i class="fas fa-truck-fast" style="color:#a87942;"></i> Mitra Pengantaran</h2>
                <p style="margin-bottom:1.2rem;">Pesanan Delivery dikirim melalui mitra berikut yang sedang aktif:</p>
                <div class="tk-chips" style="justify-content:flex-start;margin-bottom:0;">
                    <?php foreach ($kurir as $k) { ?>
                        <span class="tk-chip"><i class="fas fa-motorcycle"></i> <?= tkE($k['nama_jasa']) ?>
                            <?= $k['kendaraan'] ? '(' . tkE($k['kendaraan']) . ')' : '' ?></span>
                    <?php } ?>
                </div>
                <p style="margin-top:1.2rem;">Kamu bisa memantau perjalanan pesanan di halaman
                    <a href="tracking.php" style="color:#a87942;">Lacak Pesanan</a>.
                </p>
            </div>
        <?php } ?>

        <div class="tk-card">
            <h2><i class="fas fa-hand-holding-dollar" style="color:#a87942;"></i> Bayar di Tempat (COD)</h2>
            <p style="margin-bottom:1rem;">COD tersedia untuk pesanan <b>Take Away</b> maupun <b>Delivery</b>. Pilih
                <i>COD / Bayar di Tempat</i> pada langkah pembayaran di halaman checkout.
            </p>
            <ul>
                <li>Siapkan uang pas sebesar total pesanan (produk + biaya antar) saat pesanan diterima atau diambil.</li>
                <li>Pesanan COD dikonfirmasi dan diproses oleh tim Toku Coffee setelah pesanan masuk.</li>
                <li>Pastikan alamat, nomor telepon, dan kota sudah benar agar pesanan tiba tepat waktu.</li>
                <li>Pesanan yang masih berstatus Menunggu dapat dibatalkan dari halaman Akun Saya.</li>
            </ul>
        </div>

        <div class="tk-card">
            <h2><i class="fas fa-location-dot" style="color:#a87942;"></i> Alamat Pengiriman</h2>
            <?php if ($alamat && trim((string) $alamat['address']) !== '') { ?>
                <p><b><?= tkE($alamat['full_name']) ?></b><?= $alamat['phone'] ? ' &middot; ' . tkE($alamat['phone']) : '' ?></p>
                <p><?= tkE($alamat['address']) ?><?= $alamat['city'] ? ', ' . tkE($alamat['city']) : '' ?></p>
                <p style="margin-top:1.2rem;">
                    <a class="tk-btn ghost sm" href="akun-pelanggan.php"><i class="fas fa-pen"></i> Ubah Alamat di Akun Saya</a>
                </p>
            <?php } elseif ($user) { ?>
                <p>Kamu belum menyimpan alamat pengiriman. Lengkapi alamatmu agar checkout lebih cepat.</p>
                <p style="margin-top:1.2rem;">
                    <a class="tk-btn sm" href="akun-pelanggan.php"><i class="fas fa-plus"></i> Tambah Alamat</a>
                </p>
            <?php } else { ?>
                <p>Masuk ke akunmu untuk melihat dan mengelola alamat pengiriman.</p>
                <p style="margin-top:1.2rem;">
                    <a class="tk-btn sm" href="../login/login.php"><i class="fas fa-right-to-bracket"></i> Masuk</a>
                </p>
            <?php } ?>
        </div>


        <div class="tk-card tk-form">
            <h2><i class="fas fa-calculator" style="color:#a87942;"></i> Simulasi Total Pembayaran</h2>
            <div class="tk-two">
                <div class="field">
                    <label for="simSubtotal">Subtotal belanja (Rp)</label>
                    <input type="number" id="simSubtotal" min="0" step="1000" value="<?= (int) $subtotalKeranjang ?>">
                    <?php if ($subtotalKeranjang > 0) { ?>
                        <div class="hint">Diisi otomatis dari keranjangmu.</div>
                    <?php } ?>
                </div>
                <div class="field">
                    <label for="simMetode">Metode pesanan</label>
                    <select id="simMetode">
                        <option value="Take Away">Take Away</option>
                        <option value="Delivery" selected>Delivery</option>
                    </select>
                </div>
            </div>

            <div class="tk-result">
                <div class="row"><span>Subtotal</span><span id="simSub">Rp 0</span></div>
                <div class="row"><span>Biaya antar</span><span id="simOngkir">Rp 0</span></div>
                <div class="row total"><span>Total dibayar (online atau COD)</span><span id="simTotal">Rp 0</span></div>
            </div>
            <p class="hint" style="margin-top:1rem;font-size:1.2rem;color:#999;">
                Simulasi belum memperhitungkan potongan promo. Rincian akhir tampil di halaman checkout.</p>

            <p style="margin-top:1.8rem;">
                <a class="tk-btn" href="keranjang.php"><i class="fas fa-shopping-bag"></i> Lanjut ke Keranjang</a>
                <a class="tk-btn ghost" href="sales-promo.php"><i class="fas fa-tags"></i> Lihat Promo</a>
            </p>
        </div>

    </div>
</section>

<script>
    (function() {
        var ONGKIR = <?= (int) TK_ONGKIR_DELIVERY ?>;
        var sub = document.getElementById('simSubtotal');
        var met = document.getElementById('simMetode');

        function rp(n) {
            return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function hitung() {
            var s = Math.max(0, parseFloat(sub.value) || 0);
            var o = met.value === 'Delivery' ? ONGKIR : 0;
            document.getElementById('simSub').textContent = rp(s);
            document.getElementById('simOngkir').textContent = o === 0 ? 'Gratis' : rp(o);
            document.getElementById('simTotal').textContent = rp(s + o);
        }
        sub.addEventListener('input', hitung);
        met.addEventListener('change', hitung);
        hitung();
    })();
</script>

<?php tkEnd(); ?>
