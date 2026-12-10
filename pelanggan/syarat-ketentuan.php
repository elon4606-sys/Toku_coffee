<?php

/**
 * Halaman Syarat dan Ketentuan (publik).
 * Klausul 1-8 sama dengan bagian #terms di index.php; klausul 9-12 melengkapi
 * hak kekayaan intelektual, batasan tanggung jawab, retur, dan hukum yang berlaku.
 */

require_once __DIR__ . '/partials/layout.php';

$klausul = [
    ['Ketentuan Umum', 'Dengan menggunakan layanan Toku Coffee, pelanggan dianggap telah membaca dan menyetujui seluruh ketentuan yang berlaku.'],
    ['Pemesanan Produk', 'Pelanggan wajib memastikan produk, jumlah pesanan, alamat pengiriman, dan informasi kontak sudah benar sebelum menyelesaikan pemesanan.'],
    ['Pembayaran', 'Pelanggan wajib menyelesaikan pembayaran sesuai metode yang tersedia pada halaman checkout. Pesanan akan diproses setelah pembayaran terkonfirmasi sesuai metode yang dipilih.'],
    ['Pengiriman dan Take Away', 'Untuk pesanan Delivery, pelanggan harus memberikan alamat yang lengkap dan benar. Untuk Take Away, pelanggan dapat mengambil pesanan sesuai informasi yang diberikan oleh Toku Coffee. Informasi lengkap tentang layanan antar dan COD tersedia pada halaman Delivery & COD.'],
    ['Pembatalan Pesanan', 'Permintaan pembatalan dapat diajukan kepada pihak Toku Coffee. Persetujuan pembatalan dan pengembalian dana mengikuti status pesanan serta kebijakan yang berlaku. Pesanan yang masih berstatus Menunggu dapat dibatalkan langsung dari halaman Akun Saya.'],
    ['Promo dan Diskon', 'Setiap promo memiliki syarat dan ketentuan tersendiri, seperti kode promo, minimum transaksi, dan batas potongan harga. Promo tidak dapat digunakan apabila sudah melewati masa berlakunya.'],
    ['Akun Pelanggan', 'Pelanggan bertanggung jawab menjaga kerahasiaan informasi akun dan wajib memberikan data yang benar saat melakukan pendaftaran.'],
    ['Perubahan Ketentuan', 'Toku Coffee dapat memperbarui syarat dan ketentuan apabila diperlukan. Perubahan akan ditampilkan melalui halaman website.'],
    ['Hak Kekayaan Intelektual', 'Seluruh konten pada website ini, termasuk nama dan logo Toku Coffee, desain tampilan, foto produk, teks, dan materi blog, adalah milik Toku Coffee atau digunakan dengan izin pemiliknya. Konten tidak boleh disalin, diperbanyak, didistribusikan, atau dimanfaatkan untuk kepentingan komersial tanpa izin tertulis dari Toku Coffee. Ulasan yang pelanggan kirimkan boleh ditampilkan di website ini sebagai testimoni.'],
    ['Batasan Tanggung Jawab', 'Toku Coffee berupaya menjaga ketersediaan website dan keakuratan informasi produk, harga, serta stok. Namun, Toku Coffee tidak bertanggung jawab atas kerugian yang timbul akibat gangguan layanan di luar kendali kami, seperti gangguan jaringan, gangguan penyedia pembayaran, keterlambatan kurir pihak ketiga, atau kesalahan data yang diberikan pelanggan. Tanggung jawab Toku Coffee atas suatu pesanan tidak melebihi nilai pesanan tersebut.'],
    ['Retur dan Penukaran', 'Pelanggan dapat mengajukan pengembalian atau penukaran untuk pesanan yang telah selesai, paling lambat 7 hari setelah pesanan selesai, apabila produk tidak sesuai, salah racik, tumpah, atau rusak saat pengiriman. Pengajuan dilakukan melalui halaman Retur & Penukaran dan akan ditinjau oleh tim kami. Persetujuan mengikuti hasil peninjauan, dan pengembalian dana dilakukan sesuai metode pembayaran yang digunakan.'],
    ['Hukum yang Berlaku', 'Syarat dan ketentuan ini tunduk pada hukum Republik Indonesia. Setiap perselisihan akan diupayakan diselesaikan secara musyawarah terlebih dahulu.'],
];

/* Tanggal tetap: ubah nilai ini setiap kali isi ketentuan diperbarui. */
const SYARAT_DIPERBARUI = '2026-12-06';

tkStart('Syarat dan Ketentuan', '', 'Syarat dan ketentuan penggunaan website dan layanan Toku Coffee.');
?>

<section class="tk-page">
    <div class="tk-narrow tk-legal">

        <div class="tk-heading">
            <span class="label"><i class="fas fa-file-contract"></i> Informasi Layanan</span>
            <h1>Syarat dan <span>Ketentuan</span></h1>
            <p>Silakan membaca syarat dan ketentuan berikut sebelum melakukan pemesanan di Toku Coffee.</p>
        </div>

        <div class="tk-legal-toc">
            <?php foreach ($klausul as $i => $k) { ?>
                <a href="#k<?= $i + 1 ?>"><?= $i + 1 ?>. <?= tkE($k[0]) ?></a>
            <?php } ?>
        </div>

        <?php foreach ($klausul as $i => $k) { ?>
            <div class="tk-card" id="k<?= $i + 1 ?>">
                <h2><span class="no"><?= $i + 1 ?>.</span> <?= tkE($k[0]) ?></h2>
                <p><?= tkE($k[1]) ?></p>
            </div>
        <?php } ?>

        <div class="tk-card" style="text-align:center;">
            <h2>Masih Ada Pertanyaan?</h2>
            <p>Hubungi kami jika membutuhkan informasi lebih lanjut.</p>
            <p style="margin-top:1.2rem;">
                <a class="tk-btn" href="mailto:hallo@tokucoffee.id"><i class="fas fa-envelope"></i> hallo@tokucoffee.id</a>
                <a class="tk-btn ghost" href="kebijakan-privasi.php"><i class="fas fa-shield-halved"></i> Kebijakan Privasi</a>
            </p>
        </div>

        <p class="updated">Terakhir diperbarui: <?= tkTanggal(SYARAT_DIPERBARUI) ?></p>
    </div>
</section>

<?php tkEnd(); ?>
