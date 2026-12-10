<?php



require_once __DIR__ . '/partials/layout.php';

const PRIVASI_DIPERBARUI = '2026-12-06';

$ringkasan = [
    ['fa-lock', 'Kata Sandi Terlindungi', 'Kata sandi disimpan dalam bentuk hash, bukan teks asli.'],
    ['fa-credit-card', 'Pembayaran Aman', 'Pembayaran online diproses Midtrans. Kami tidak menyimpan nomor kartu atau OTP.'],
    ['fa-hand', 'Data Tidak Dijual', 'Data pribadimu hanya dipakai untuk melayani pesanan dan tidak dijual ke pihak mana pun.'],
];

$bagian = [
    ['fa-database', 'Data yang Kami Kumpulkan', [
        'Data akun: nama lengkap, username, alamat email, nomor telepon, dan kata sandi (disimpan dalam bentuk terenkripsi/hash, bukan teks asli).',
        'Data pesanan: produk yang dibeli, alamat pengiriman, kota, catatan pesanan, metode pembayaran, serta riwayat dan status pesanan.',
        'Data interaksi: ulasan produk, daftar wishlist, pengajuan retur atau penukaran, dan pesan yang pelanggan kirimkan kepada kami.',
        'Data teknis kunjungan: halaman yang dibuka, jenis perangkat (desktop, tablet, atau mobile), dan tanggal kunjungan.',
    ], null, ''],
    ['fa-bullseye', 'Cara Kami Menggunakan Data', [
        'Memproses pesanan, pembayaran, pengiriman, dan layanan purna jual seperti retur dan penukaran.',
        'Mengelola akun, level membership, dan poin reward pelanggan.',
        'Menghubungi pelanggan terkait status pesanan, promo yang relevan, atau pertanyaan layanan.',
        'Memahami penggunaan website secara agregat untuk meningkatkan menu, tampilan, dan layanan.',
    ], null, ''],
    ['fa-cookie-bite', 'Cookies dan Sesi', [
        'Kami memakai cookie sesi agar pelanggan tetap masuk (login) dan isi keranjang belanja tetap tersimpan selama menjelajah.',
        'Cookie sesi dihapus saat pelanggan logout. Pelanggan juga dapat menghapusnya kapan saja melalui pengaturan browser.',
        'Pencatatan kunjungan bersifat anonim: kami tidak menyimpan alamat IP asli, melainkan kode acak harian yang hanya dipakai untuk menghitung jumlah pengunjung unik.',
    ], null, ''],
    ['fa-credit-card', 'Pembayaran', [
        'Pembayaran non-tunai diproses oleh penyedia pembayaran pihak ketiga (Midtrans). Toku Coffee tidak menyimpan nomor kartu, PIN, atau kode OTP pelanggan.',
        'Kami hanya menerima status transaksi (misalnya berhasil, menunggu, atau gagal) untuk memperbarui status pesanan.',
    ], null, ''],
    ['fa-share-nodes', 'Berbagi Data dengan Pihak Ketiga', [
        'Kami hanya membagikan data seperlunya kepada kurir atau layanan antar (nama, nomor telepon, dan alamat pengiriman) serta penyedia pembayaran untuk menyelesaikan pesanan.',
        'Kami tidak menjual data pribadi pelanggan kepada pihak mana pun.',
    ], null, ''],
    ['fa-shield-halved', 'Penyimpanan dan Keamanan', [
        'Kata sandi disimpan dalam bentuk hash, sehingga tidak dapat dibaca kembali oleh siapa pun, termasuk tim kami.',
        'Data disimpan pada basis data yang akses administratifnya dibatasi berdasarkan peran (admin dan pelanggan).',
        'Data pesanan disimpan selama diperlukan untuk keperluan layanan, pembukuan, dan kewajiban hukum.',
    ], 'Kami menerapkan langkah pengamanan yang wajar. Namun, tidak ada sistem yang sepenuhnya bebas risiko, sehingga pelanggan juga diminta ikut menjaga keamanan akunnya.', ''],
    ['fa-key', 'Tips Menjaga Keamanan Akun', [
        'Gunakan kata sandi yang unik dan tidak sama dengan akun lain.',
        'Jangan membagikan kata sandi kepada siapa pun. Tim Toku Coffee tidak pernah meminta kata sandi atau kode OTP melalui chat, telepon, maupun email.',
        'Selalu logout setelah memakai perangkat bersama atau perangkat umum.',
        'Waspadai pesan yang mengatasnamakan Toku Coffee dan meminta data pribadi atau transfer ke rekening yang tidak dikenal.',
    ], null, 'tips'],
    ['fa-user-shield', 'Hak Pelanggan', [
        'Pelanggan dapat melihat dan memperbarui data profil melalui halaman Akun Saya.',
        'Pelanggan dapat meminta penghapusan akun atau data pribadi dengan menghubungi kami melalui email. Data yang wajib kami simpan untuk pembukuan atau kewajiban hukum dapat dipertahankan sesuai ketentuan.',
    ], null, ''],
    ['fa-rotate', 'Perubahan Kebijakan', [
        'Kebijakan ini dapat diperbarui sewaktu-waktu. Perubahan akan ditampilkan pada halaman ini beserta tanggal pembaruan terakhir.',
    ], null, ''],
];

tkStart('Kebijakan Privasi', '', 'Kebijakan privasi Toku Coffee: data yang dikumpulkan, penggunaan, cookies, dan keamanan informasi pribadi.');
?>

<section class="tk-page">
    <div class="tk-wrap">

        <div class="tk-heading">
            <span class="label"><i class="fas fa-shield-halved"></i> Perlindungan Data</span>
            <h1>Kebijakan <span>Privasi</span></h1>
            <p>Toku Coffee menghargai privasi pelanggan. Halaman ini menjelaskan data apa yang kami kumpulkan, bagaimana kami menggunakannya, dan bagaimana kami menjaganya.</p>
            <span class="pv-updated"><i class="far fa-calendar-check"></i> Terakhir diperbarui: <?= tkTanggal(PRIVASI_DIPERBARUI) ?></span>
        </div>

        <div class="pv-highlights">
            <?php foreach ($ringkasan as $r) { ?>
                <div class="pv-hl">
                    <div class="pv-ic"><i class="fas <?= $r[0] ?>"></i></div>
                    <div>
                        <h3><?= tkE($r[1]) ?></h3>
                        <p><?= tkE($r[2]) ?></p>
                    </div>
                </div>
            <?php } ?>
        </div>

        <div class="pv-layout">

            <aside class="pv-toc" aria-label="Daftar isi">
                <h3><i class="fas fa-list-ul"></i> Daftar Isi</h3>
                <nav id="pvToc">
                    <?php foreach ($bagian as $i => $b) { ?>
                        <a href="#p<?= $i + 1 ?>" data-target="p<?= $i + 1 ?>">
                            <span class="n"><?= $i + 1 ?></span>
                            <span><?= tkE($b[1]) ?></span>
                        </a>
                    <?php } ?>
                </nav>
            </aside>

            <div class="pv-main">
                <?php foreach ($bagian as $i => $b) { ?>
                    <article class="pv-card <?= $b[4] ?>" id="p<?= $i + 1 ?>">
                        <h2>
                            <span class="pv-ic"><i class="fas <?= $b[0] ?>"></i></span>
                            <span><small>Bagian <?= $i + 1 ?></small><?= tkE($b[1]) ?></span>
                        </h2>
                        <?php if (count($b[2]) === 1) { ?>
                            <p><?= tkE($b[2][0]) ?></p>
                        <?php } else { ?>
                            <ul>
                                <?php foreach ($b[2] as $butir) { ?>
                                    <li><?= tkE($butir) ?></li>
                                <?php } ?>
                            </ul>
                        <?php } ?>
                        <?php if ($b[3]) { ?>
                            <div class="pv-note"><?= tkE($b[3]) ?></div>
                        <?php } ?>
                    </article>
                <?php } ?>

                <div class="tk-cta" style="margin-top:3rem;max-width:none;">
                    <h2>Pertanyaan tentang Privasi?</h2>
                    <p>Hubungi kami dan kami akan membantu secepatnya.</p>
                    <a class="tk-btn" href="mailto:hallo@tokucoffee.id"><i class="fas fa-envelope"></i> hallo@tokucoffee.id</a>
                    <a class="tk-btn ghost" href="syarat-ketentuan.php"><i class="fas fa-file-contract"></i> Syarat &amp; Ketentuan</a>
                </div>
            </div>
        </div>

    </div>
</section>

<script>
    (function() {
        var links = document.querySelectorAll('#pvToc a');
        var cards = [];
        links.forEach(function(a) {
            var el = document.getElementById(a.getAttribute('data-target'));
            if (el) cards.push({
                el: el,
                link: a
            });
        });
        if (!cards.length || !('IntersectionObserver' in window)) return;

        function aktifkan(id) {
            links.forEach(function(a) {
                a.classList.toggle('active', a.getAttribute('data-target') === id);
            });

            var aktif = document.querySelector('#pvToc a.active');
            var nav = document.getElementById('pvToc');
            if (aktif && nav && nav.scrollWidth > nav.clientWidth) {
                nav.scrollLeft = aktif.offsetLeft - nav.clientWidth / 2 + aktif.clientWidth / 2;
            }
        }

        var obs = new IntersectionObserver(function(entries) {
            entries.forEach(function(e) {
                if (e.isIntersecting) aktifkan(e.target.id);
            });
        }, {
            rootMargin: '-25% 0px -60% 0px',
            threshold: 0
        });
        cards.forEach(function(c) {
            obs.observe(c.el);
        });
        aktifkan(cards[0].el.id);
    })();
</script>

<?php tkEnd(); ?>
