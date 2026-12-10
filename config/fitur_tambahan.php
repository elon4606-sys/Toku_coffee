<?php


if (!defined('FT_VERSION')) {
    define('FT_VERSION', '5');
}



if (!function_exists('ftTableExists')) {

    function ftTableExists($conn, $table)
    {
        $table = $conn->real_escape_string($table);
        $r = $conn->query("SHOW TABLES LIKE '{$table}'");
        return $r && $r->num_rows > 0;
    }

    function ftColumnExists($conn, $table, $column)
    {
        $table = $conn->real_escape_string($table);
        $column = $conn->real_escape_string($column);
        $r = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
        return $r && $r->num_rows > 0;
    }

    /** Jalankan satu perintah SQL; kegagalan dicatat ke log dan tidak menghentikan langkah lain. */
    function ftQ($conn, $sql)
    {
        try {
            return $conn->query($sql);
        } catch (Throwable $e) {
            error_log('fitur_tambahan: ' . $e->getMessage());
            return false;
        }
    }

    function ftAddColumn($conn, $table, $column, $definition)
    {
        try {
            if (ftTableExists($conn, $table) && !ftColumnExists($conn, $table, $column)) {
                ftQ($conn, "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        } catch (Throwable $e) {
            error_log('ftAddColumn: ' . $e->getMessage());
        }
    }
}

/* =========================================================
   ATURAN BISNIS (sama dengan halaman akun pelanggan)
========================================================= */

if (!function_exists('ftLevel')) {

    /** Level membership - identik dengan pelanggan/akun-pelanggan.php */
    function ftLevel($totalBelanja)
    {
        if ($totalBelanja >= 10000000) {
            return 'Platinum';
        }
        if ($totalBelanja >= 5000000) {
            return 'Gold';
        }
        if ($totalBelanja >= 2000000) {
            return 'Silver';
        }
        return 'Bronze';
    }

    /** 1 poin setiap Rp 10.000 - identik dengan pelanggan/akun-pelanggan.php */
    function ftPoin($totalBelanja)
    {
        return (int) floor($totalBelanja / 10000);
    }

    function ftRupiah($angka)
    {
        return 'Rp ' . number_format((float) $angka, 0, ',', '.');
    }

    function ftE($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

/* =========================================================
   SKEMA
========================================================= */

if (!function_exists('ftEnsureSchema')) {

    function ftEnsureSchema($conn)
    {
        /*
         * Skema lama (db/database.sql) tidak punya kolom berikut, padahal dipakai
         * checkout.php, pengiriman, dan laporan. Ditambahkan bila belum ada
         * (definisi sama dengan dump live if0_43109955_toku.sql).
         */
        ftAddColumn($conn, 'pesanan', 'metode_pembayaran', "VARCHAR(50) NOT NULL DEFAULT 'COD'");
        ftAddColumn($conn, 'pesanan', 'tipe_pesanan', "VARCHAR(20) NOT NULL DEFAULT 'Delivery'");
        ftAddColumn($conn, 'pesanan', 'kota', 'VARCHAR(100) NULL');
        ftAddColumn($conn, 'pesanan', 'ongkir', 'DECIMAL(15,2) NOT NULL DEFAULT 0');
        ftAddColumn($conn, 'users', 'phone', 'VARCHAR(30) NULL');
        ftAddColumn($conn, 'users', 'city', 'VARCHAR(100) NULL');
        ftAddColumn($conn, 'users', 'address', 'TEXT NULL');

        /* Tabel notifikasi (ada di dump live, tidak dibuat oleh kode mana pun) */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS notifications (
                id INT(11) NOT NULL AUTO_INCREMENT,
                user_id INT(11) NOT NULL,
                title VARCHAR(150) NOT NULL,
                message TEXT NOT NULL,
                type VARCHAR(30) NOT NULL DEFAULT 'system',
                icon VARCHAR(80) DEFAULT 'fa-bell',
                link VARCHAR(255) DEFAULT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_notifications_user_read (user_id, is_read),
                KEY idx_notifications_type (type),
                KEY idx_notifications_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Kolom yang sudah dipakai kode lama (bila dump SQL lama) ---- */
        ftAddColumn($conn, 'pesanan', 'status_pembayaran', "VARCHAR(30) NOT NULL DEFAULT 'Menunggu'");
        ftAddColumn($conn, 'pesanan', 'stok_dikembalikan', 'TINYINT(1) NOT NULL DEFAULT 0');
        ftAddColumn($conn, 'pesanan', 'midtrans_transaction_id', 'VARCHAR(100) NULL');
        ftAddColumn($conn, 'pesanan', 'midtrans_transaction_status', 'VARCHAR(50) NULL');
        ftAddColumn($conn, 'pesanan', 'snap_token', 'VARCHAR(255) NULL');
        ftAddColumn($conn, 'pesanan', 'snap_redirect_url', 'VARCHAR(500) NULL');

        /*
         * detail_pesanan.subtotal NOT NULL tanpa default: insert pesanan COD
         * (checkout.php tidak mengisinya) gagal di MySQL strict mode dan tersimpan
         * 0.00 di mode non-strict. Beri default agar insert selalu berhasil.
         */
        if (ftTableExists($conn, 'detail_pesanan') && ftColumnExists($conn, 'detail_pesanan', 'subtotal')) {
            $r = $conn->query("SHOW COLUMNS FROM detail_pesanan LIKE 'subtotal'");
            $c = $r ? $r->fetch_assoc() : null;
            if (
                $c && $c['Null'] === 'NO' && $c['Default'] === null
                && stripos((string) $c['Extra'], 'generated') === false
            ) {
                $conn->query("ALTER TABLE detail_pesanan MODIFY subtotal DECIMAL(15,2) NOT NULL DEFAULT 0");
            }
        }

        /* ---- Wishlist (dipakai index.php & akun-pelanggan.php) ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS wishlist (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                produk_id INT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_wishlist (user_id, produk_id),
                KEY idx_wishlist_produk (produk_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Ulasan produk / testimoni (dipakai pelanggan/index.php) ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS product_reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL,
                user_id INT NOT NULL,
                rating TINYINT NOT NULL DEFAULT 5,
                review TEXT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_review_user_produk (product_id, user_id),
                KEY idx_review_produk (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Blog / Berita ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS artikel (
                id INT AUTO_INCREMENT PRIMARY KEY,
                judul VARCHAR(200) NOT NULL,
                slug VARCHAR(220) NOT NULL,
                ringkasan VARCHAR(400) NULL,
                isi MEDIUMTEXT NOT NULL,
                kategori VARCHAR(60) NOT NULL DEFAULT 'Cerita Kopi',
                gambar VARCHAR(255) NULL,
                penulis VARCHAR(100) NOT NULL DEFAULT 'Tim Toku Coffee',
                status ENUM('terbit','draft') NOT NULL DEFAULT 'terbit',
                tanggal_terbit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_artikel_slug (slug),
                KEY idx_artikel_status (status, tanggal_terbit)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Retur & Penukaran (RMA) ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS retur_pesanan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nomor_retur VARCHAR(30) NOT NULL,
                pesanan_id INT NOT NULL,
                user_id INT NOT NULL,
                jenis ENUM('Pengembalian','Penukaran') NOT NULL DEFAULT 'Pengembalian',
                alasan VARCHAR(100) NOT NULL,
                keterangan TEXT NULL,
                status ENUM('Diajukan','Ditinjau','Disetujui','Ditolak','Selesai')
                    NOT NULL DEFAULT 'Diajukan',
                catatan_admin TEXT NULL,
                nominal_refund DECIMAL(15,2) NOT NULL DEFAULT 0,
                diproses_oleh INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_retur_nomor (nomor_retur),
                KEY idx_retur_pesanan (pesanan_id),
                KEY idx_retur_user (user_id),
                KEY idx_retur_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS retur_detail (
                id INT AUTO_INCREMENT PRIMARY KEY,
                retur_id INT NOT NULL,
                produk_id INT NOT NULL,
                jumlah INT NOT NULL DEFAULT 1,
                harga DECIMAL(15,2) NOT NULL DEFAULT 0,
                KEY idx_retur_detail (retur_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- CRM: riwayat interaksi ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS crm_interaksi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                tipe ENUM('Telepon','WhatsApp','Email','Tatap Muka','Catatan')
                    NOT NULL DEFAULT 'Catatan',
                judul VARCHAR(150) NOT NULL,
                catatan TEXT NULL,
                dibuat_oleh INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_crm_user (user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Analitik: kunjungan ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS pengunjung_log (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                tanggal DATE NOT NULL,
                halaman VARCHAR(120) NOT NULL,
                visitor_hash CHAR(32) NOT NULL,
                user_id INT NULL,
                perangkat VARCHAR(20) NOT NULL DEFAULT 'Desktop',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_kunjungan_tgl (tanggal),
                KEY idx_kunjungan_visitor (tanggal, visitor_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Keuangan: jurnal otomatis + manual ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS jurnal_keuangan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tanggal DATE NOT NULL,
                tipe ENUM('Pemasukan','Pengeluaran') NOT NULL,
                kategori VARCHAR(60) NOT NULL,
                deskripsi VARCHAR(255) NULL,
                jumlah DECIMAL(15,2) NOT NULL DEFAULT 0,
                ref_type VARCHAR(30) NULL,
                ref_id INT NULL,
                sumber ENUM('otomatis','manual') NOT NULL DEFAULT 'otomatis',
                dibuat_oleh INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_jurnal_ref (ref_type, ref_id, kategori),
                KEY idx_jurnal_tgl (tanggal),
                KEY idx_jurnal_tipe (tipe, tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* ---- Log integrasi stok (menjamin tidak dobel potong/kembali) ---- */
        ftQ($conn, "
            CREATE TABLE IF NOT EXISTS integrasi_stok_log (
                id INT AUTO_INCREMENT PRIMARY KEY,
                pesanan_id INT NOT NULL,
                tipe ENUM('keluar','kembali') NOT NULL,
                rincian TEXT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_stok_log (pesanan_id, tipe)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        try {
            ftSeedArtikel($conn);
            ftMigrasiGambarArtikel($conn);
        } catch (Throwable $e) {
            error_log('ftEnsureSchema artikel: ' . $e->getMessage());
        }
    }

    /**
     * Versi awal memakai gambar latar situs sebagai thumbnail. Ganti ke foto produk
     * hanya bila artikel masih memakai gambar bawaan (belum diubah admin).
     */
    function ftMigrasiGambarArtikel($conn)
    {
        $peta = [
            'mengenal-perbedaan-arabika-dan-robusta' => ['image/about-img.jpg', 'upload/produk_1790223301_bed02d3f6e.jpg'],
            'tips-menyeduh-kopi-yang-nikmat-di-rumah' => ['image/menu-bg.jpg', 'image/home-img-3.png'],
            'kisah-di-balik-racikan-toku-coffee' => ['image/home-bg.jpg', 'upload/produk_1790224360_93be21c9f5.jpg'],
            'kopi-dan-susu-kombinasi-yang-tak-pernah-salah' => ['image/book-bg.jpg', 'upload/produk_1790223565_30ddfd33d2.jpg'],
            'promo-akhir-tahun-lebih-hemat-lebih-hangat' => ['image/home-img-1.png', 'upload/produk_1790223492_8aa4cb736b.jpg'],
            'cara-menjaga-kualitas-biji-kopi-tetap-segar' => ['image/home-img-2.png', 'upload/produk_1790224334_3cf04ac44d.jpg'],
        ];
        $stmt = $conn->prepare("UPDATE artikel SET gambar = ? WHERE slug = ? AND gambar = ?");
        if (!$stmt) {
            return;
        }
        foreach ($peta as $slug => $g) {
            $stmt->bind_param('sss', $g[1], $slug, $g[0]);
            $stmt->execute();
        }
        $stmt->close();
    }

    function ftSeedArtikel($conn)
    {
        $r = $conn->query("SELECT COUNT(*) c FROM artikel");
        $row = $r ? $r->fetch_assoc() : null;
        if ($row && (int) $row['c'] > 0) {
            return;
        }

        $data = [
            [
                'Mengenal Perbedaan Arabika dan Robusta',
                'mengenal-perbedaan-arabika-dan-robusta',
                'Dua jenis biji kopi paling populer punya karakter rasa yang sangat berbeda. Yuk kenali sebelum memilih menu favoritmu.',
                "Arabika dan robusta adalah dua jenis biji kopi yang paling banyak dinikmati di dunia. Arabika dikenal dengan rasa yang lebih halus, aroma floral, dan tingkat keasaman yang menyenangkan. Robusta cenderung lebih pahit, bertubuh tebal, dan memiliki kandungan kafein yang lebih tinggi.\n\nDi Toku Coffee, kami memadukan karakter keduanya sesuai selera. Jika kamu menyukai kopi yang ringan dan manis, pilih menu berbasis susu seperti latte. Jika kamu ingin sensasi kopi yang tegas, americano dan kopi hitam bisa jadi pilihan.\n\nTidak ada yang paling benar, karena selera adalah soal kebiasaan. Cobalah beberapa menu berbeda dan temukan rasa yang paling cocok untukmu.",
                'Edukasi Kopi',
                'upload/produk_1790223301_bed02d3f6e.jpg',
                '-14 days'
            ],
            [
                'Tips Menyeduh Kopi yang Nikmat di Rumah',
                'tips-menyeduh-kopi-yang-nikmat-di-rumah',
                'Tidak perlu alat mahal. Dengan beberapa langkah sederhana, kopi buatan rumah bisa terasa seperti buatan barista.',
                "Rasa kopi yang enak dimulai dari biji yang segar. Simpan biji kopi dalam wadah tertutup rapat, jauhkan dari panas dan cahaya langsung, lalu giling sesaat sebelum diseduh agar aromanya tetap terjaga.\n\nPerhatikan juga suhu air. Suhu sekitar 90 sampai 96 derajat Celsius umumnya menghasilkan ekstraksi yang seimbang. Air yang terlalu panas membuat kopi pahit, sedangkan air yang terlalu dingin membuat rasanya hambar.\n\nTerakhir, gunakan perbandingan yang konsisten. Mulailah dari satu bagian kopi dengan lima belas sampai enam belas bagian air, lalu sesuaikan dengan seleramu.",
                'Tips & Trik',
                'image/home-img-3.png',
                '-10 days'
            ],
            [
                'Kisah Di Balik Racikan Toku Coffee',
                'kisah-di-balik-racikan-toku-coffee',
                'Setiap cangkir punya cerita. Kenali semangat di balik menu-menu hangat yang kami sajikan setiap hari.',
                "Toku Coffee lahir dari kesukaan sederhana pada kopi yang hangat dan mudah dinikmati siapa saja. Kami ingin menghadirkan tempat yang nyaman, dengan minuman yang konsisten rasanya dan harga yang bersahabat.\n\nSetiap menu diracik dengan takaran yang dijaga, mulai dari kopi susu klasik hingga varian rasa seperti vanilla latte, caramel, dan butterscotch. Kami terus mendengar masukan pelanggan untuk memperbaiki rasa dan layanan.\n\nTerima kasih sudah menjadi bagian dari cerita kami. Sampai bertemu di cangkir berikutnya.",
                'Cerita Kopi',
                'upload/produk_1790224360_93be21c9f5.jpg',
                '-7 days'
            ],
            [
                'Kopi dan Susu: Kombinasi yang Tak Pernah Salah',
                'kopi-dan-susu-kombinasi-yang-tak-pernah-salah',
                'Kopi susu menjadi favorit banyak orang. Ini alasan mengapa perpaduan keduanya begitu disukai.',
                "Susu menyeimbangkan rasa pahit kopi dan memberi tekstur yang lembut di lidah. Karena itu kopi susu menjadi pintu masuk yang ramah bagi mereka yang baru mulai menikmati kopi.\n\nPerpaduan ini juga fleksibel. Tambahkan sirup vanila untuk rasa manis yang harum, karamel untuk sentuhan gurih manis, atau gula aren untuk karakter yang lebih khas Nusantara.\n\nSaat memesan, kamu bisa menyesuaikan tingkat manis dan es sesuai selera agar tiap tegukan terasa pas.",
                'Edukasi Kopi',
                'upload/produk_1790223565_30ddfd33d2.jpg',
                '-4 days'
            ],
            [
                'Promo Akhir Tahun: Lebih Hemat, Lebih Hangat',
                'promo-akhir-tahun-lebih-hemat-lebih-hangat',
                'Nikmati berbagai promo dan potongan harga selama musim hujan. Cek halaman promo untuk kode terbarunya.',
                "Musim hujan adalah waktu terbaik untuk menikmati minuman hangat. Untuk menemani harimu, Toku Coffee menghadirkan beragam promo dan potongan harga yang dapat digunakan saat checkout.\n\nPastikan kamu membaca syarat setiap promo, seperti minimum belanja dan masa berlaku. Kode promo dapat dimasukkan pada halaman checkout sebelum pembayaran.\n\nPantau terus halaman promo dan blog kami untuk informasi terbaru.",
                'Promo & Info',
                'upload/produk_1790223492_8aa4cb736b.jpg',
                '-2 days'
            ],
            [
                'Cara Menjaga Kualitas Biji Kopi Tetap Segar',
                'cara-menjaga-kualitas-biji-kopi-tetap-segar',
                'Biji kopi yang disimpan dengan benar akan menjaga rasa dan aroma lebih lama.',
                "Udara, kelembapan, panas, dan cahaya adalah musuh utama biji kopi. Simpan biji kopi dalam wadah kedap udara di tempat sejuk dan kering. Hindari menyimpannya di lemari es karena kelembapan dapat merusak aroma.\n\nBeli dalam jumlah secukupnya sesuai pemakaian dua sampai tiga minggu. Biji yang baru disangrai biasanya mencapai rasa terbaiknya beberapa hari setelah proses sangrai.\n\nDengan penyimpanan yang tepat, kopi di rumahmu akan tetap harum dan nikmat.",
                'Tips & Trik',
                'upload/produk_1790224334_3cf04ac44d.jpg',
                '-1 days'
            ],
        ];

        $stmt = $conn->prepare("
            INSERT IGNORE INTO artikel
                (judul, slug, ringkasan, isi, kategori, gambar, status, tanggal_terbit)
            VALUES (?, ?, ?, ?, ?, ?, 'terbit', ?)
        ");
        if (!$stmt) {
            return;
        }
        foreach ($data as $a) {
            $tgl = date('Y-m-d H:i:s', strtotime($a[6]));
            $stmt->bind_param('sssssss', $a[0], $a[1], $a[2], $a[3], $a[4], $a[5], $tgl);
            $stmt->execute();
        }
        $stmt->close();
    }
}

/* =========================================================
   BOOT (dipanggil dari config/koneksi.php)
========================================================= */

if (!function_exists('ftBoot')) {

    function ftBoot($conn)
    {
        static $sudah = false;
        if ($sudah) {
            return;
        }
        $sudah = true;

        try {
            $versi = null;
            try {
                $r = $conn->query("SELECT v FROM ft_meta WHERE k = 'versi' LIMIT 1");
                $row = $r ? $r->fetch_assoc() : null;
                $versi = $row ? $row['v'] : null;
            } catch (Throwable $e) {
                $versi = null; /* tabel ft_meta belum ada: jalankan penyelarasan */
            }

            if ($versi !== FT_VERSION) {
                ftEnsureSchema($conn);
                ftQ($conn, "
                    CREATE TABLE IF NOT EXISTS ft_meta (
                        k VARCHAR(40) NOT NULL PRIMARY KEY,
                        v VARCHAR(40) NOT NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
                ftQ($conn, "REPLACE INTO ft_meta (k, v) VALUES ('versi', '" . FT_VERSION . "')");
            }

            ftCatatKunjungan($conn);
        } catch (Throwable $e) {
            error_log('ftBoot: ' . $e->getMessage());
        }
    }
}

/* =========================================================
   ANALITIK: CATAT KUNJUNGAN HALAMAN PELANGGAN
========================================================= */

if (!function_exists('ftCatatKunjungan')) {

    function ftCatatKunjungan($conn)
    {
        if (php_sapi_name() === 'cli') {
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }

        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (strpos($script, '/pelanggan/') === false && strpos($script, '/login/') === false) {
            return;
        }
        if (strpos($script, 'notifikasi-midtrans') !== false) {
            return;
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|curl|wget|monitor/i', $ua)) {
            return;
        }

        $perangkat = 'Desktop';
        if (preg_match('/ipad|tablet/i', $ua)) {
            $perangkat = 'Tablet';
        } elseif (preg_match('/mobile|android|iphone/i', $ua)) {
            $perangkat = 'Mobile';
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $hash = md5($ip . '|' . $ua . '|' . date('Y-m-d'));
        $halaman = substr(basename($script), 0, 120);
        $tanggal = date('Y-m-d');
        $userId = null;
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
            $userId = (int) $_SESSION['user_id'];
        }

        $stmt = $conn->prepare("
            INSERT INTO pengunjung_log (tanggal, halaman, visitor_hash, user_id, perangkat)
            VALUES (?, ?, ?, ?, ?)
        ");
        if ($stmt) {
            $stmt->bind_param('sssis', $tanggal, $halaman, $hash, $userId, $perangkat);
            $stmt->execute();
            $stmt->close();
        }
    }
}

/* =========================================================
   INTEGRASI INVENTARIS OTOMATIS
========================================================= */

if (!function_exists('ftLogAda')) {

    function ftLogAda($conn, $pesananId, $tipe)
    {
        $stmt = $conn->prepare(
            "SELECT 1 FROM integrasi_stok_log WHERE pesanan_id = ? AND tipe = ? LIMIT 1"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $pesananId, $tipe);
        $stmt->execute();
        $ada = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ada;
    }

    function ftLogTulis($conn, $pesananId, $tipe, $rincian)
    {
        $json = json_encode($rincian);
        $stmt = $conn->prepare(
            "INSERT IGNORE INTO integrasi_stok_log (pesanan_id, tipe, rincian) VALUES (?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param('iss', $pesananId, $tipe, $json);
            $stmt->execute();
            $stmt->close();
        }
    }

    function ftDetailPesanan($conn, $pesananId)
    {
        $rows = [];
        $stmt = $conn->prepare(
            "SELECT produk_id, jumlah FROM detail_pesanan WHERE pesanan_id = ?"
        );
        if ($stmt) {
            $stmt->bind_param('i', $pesananId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $stmt->close();
        }
        return $rows;
    }

    function ftInvoice($conn, $pesananId)
    {
        $stmt = $conn->prepare("SELECT invoice FROM pesanan WHERE id = ? LIMIT 1");
        $inv = '#' . $pesananId;
        if ($stmt) {
            $stmt->bind_param('i', $pesananId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $inv = $row['invoice'];
            }
            $stmt->close();
        }
        return $inv;
    }

    function ftMutasi($conn, $produkId, $gudangId, $tipe, $jumlah, $sebelum, $sesudah, $ket)
    {
        $stmt = $conn->prepare("
            INSERT INTO mutasi_stok
                (produk_id, gudang_id, user_id, tipe, jumlah, stok_sebelum, stok_sesudah, keterangan)
            VALUES (?, ?, NULL, ?, ?, ?, ?, ?)
        ");
        if ($stmt) {
            $stmt->bind_param('iisiiis', $produkId, $gudangId, $tipe, $jumlah, $sebelum, $sesudah, $ket);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Kurangi tabel inventory (per gudang) + catat mutasi_stok untuk penjualan.
     * produk.stok TIDAK disentuh karena sudah dikurangi oleh kode checkout lama.
     */
    function ftInventoryKeluar($conn, $pesananId)
    {
        try {
            $pesananId = (int) $pesananId;
            if ($pesananId <= 0 || ftLogAda($conn, $pesananId, 'keluar')) {
                return false;
            }

            $invoice = ftInvoice($conn, $pesananId);
            $rincian = [];

            foreach (ftDetailPesanan($conn, $pesananId) as $d) {
                $produkId = (int) $d['produk_id'];
                $butuh = (int) $d['jumlah'];

                $stmt = $conn->prepare("
                    SELECT id, gudang_id, stok
                    FROM inventory
                    WHERE produk_id = ? AND stok > 0
                    ORDER BY gudang_id ASC
                ");
                if (!$stmt) {
                    continue;
                }
                $stmt->bind_param('i', $produkId);
                $stmt->execute();
                $res = $stmt->get_result();
                $baris = [];
                while ($r = $res->fetch_assoc()) {
                    $baris[] = $r;
                }
                $stmt->close();

                $totalSebelum = 0;
                foreach ($baris as $b) {
                    $totalSebelum += (int) $b['stok'];
                }

                foreach ($baris as $b) {
                    if ($butuh <= 0) {
                        break;
                    }
                    $ambil = min((int) $b['stok'], $butuh);
                    $sebelum = (int) $b['stok'];
                    $sesudah = $sebelum - $ambil;

                    $up = $conn->prepare("UPDATE inventory SET stok = stok - ? WHERE id = ?");
                    if ($up) {
                        $invId = (int) $b['id'];
                        $up->bind_param('ii', $ambil, $invId);
                        $up->execute();
                        $up->close();
                    }

                    ftMutasi(
                        $conn,
                        $produkId,
                        (int) $b['gudang_id'],
                        'Keluar',
                        $ambil,
                        $sebelum,
                        $sesudah,
                        'Penjualan ' . $invoice
                    );

                    $rincian[] = [
                        'inventory_id' => (int) $b['id'],
                        'gudang_id' => (int) $b['gudang_id'],
                        'produk_id' => $produkId,
                        'jumlah' => $ambil
                    ];
                    $butuh -= $ambil;
                }

                ftPeringatanStok($conn, $produkId, $totalSebelum, $butuh);
            }

            ftLogTulis($conn, $pesananId, 'keluar', $rincian);
            return true;
        } catch (Throwable $e) {
            error_log('ftInventoryKeluar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Pesanan COD: checkout.php menyimpan pesanan tanpa memotong stok sama sekali.
     * Fungsi ini memotong produk.stok (dengan pengecekan stok cukup) lalu
     * inventory + mutasi_stok. Dipanggil di dalam transaksi checkout, sehingga
     * melempar Exception (-> rollback & pesan error) bila stok tidak mencukupi.
     */
    function ftPotongStokPenjualan($conn, $pesananId)
    {
        $pesananId = (int) $pesananId;
        foreach (ftDetailPesanan($conn, $pesananId) as $d) {
            $produkId = (int) $d['produk_id'];
            $jumlah = (int) $d['jumlah'];

            $up = $conn->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND stok >= ?");
            $up->bind_param('iii', $jumlah, $produkId, $jumlah);
            $up->execute();
            $berhasil = $up->affected_rows === 1;
            $up->close();

            if (!$berhasil) {
                $nama = 'Produk';
                $q = $conn->prepare("SELECT nama_produk FROM produk WHERE id = ? LIMIT 1");
                $q->bind_param('i', $produkId);
                $q->execute();
                $row = $q->get_result()->fetch_assoc();
                $q->close();
                if ($row) {
                    $nama = $row['nama_produk'];
                }
                throw new Exception('Stok ' . $nama . ' tidak mencukupi.');
            }
        }

        /* Isi subtotal baris pesanan COD (kolom ini tidak diisi oleh checkout.php) */
        $sub = $conn->prepare("UPDATE detail_pesanan SET subtotal = jumlah * harga WHERE pesanan_id = ? AND subtotal = 0");
        $sub->bind_param('i', $pesananId);
        $sub->execute();
        $sub->close();

        ftInventoryKeluar($conn, $pesananId);
    }

    /** Notifikasi admin bila stok melewati batas minimum akibat penjualan. */
    function ftPeringatanStok($conn, $produkId, $totalSebelum, $sisaButuh)
    {
        try {
            $stmt = $conn->prepare("
                SELECT p.nama_produk, p.stok_minimum,
                       COALESCE((SELECT SUM(stok) FROM inventory WHERE produk_id = p.id), 0) AS total
                FROM produk p WHERE p.id = ? LIMIT 1
            ");
            if (!$stmt) {
                return;
            }
            $stmt->bind_param('i', $produkId);
            $stmt->execute();
            $p = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$p) {
                return;
            }

            $min = (int) $p['stok_minimum'];
            $total = (int) $p['total'];
            if ($min > 0 && $totalSebelum > $min && $total <= $min) {
                $notif = __DIR__ . '/notifikasi.php';
                if (is_file($notif)) {
                    require_once $notif;
                }
                if (function_exists('createNotification')) {
                    $habis = $total <= 0;
                    createNotification(
                        $conn,
                        $habis ? 'Stok Habis' : 'Stok Menipis',
                        $p['nama_produk'] . ($habis
                            ? ' telah habis.'
                            : ' tersisa ' . $total . ' (batas minimum ' . $min . ').'),
                        'stock',
                        'fa-triangle-exclamation',
                        'inventory.php'
                    );
                }
            }
        } catch (Throwable $e) {
            error_log('ftPeringatanStok: ' . $e->getMessage());
        }
    }

    /** Kembalikan inventory (per gudang) sesuai rincian pemotongan awal. */
    function ftInventoryKembali($conn, $pesananId)
    {
        try {
            $pesananId = (int) $pesananId;
            if ($pesananId <= 0 || !ftLogAda($conn, $pesananId, 'keluar')) {
                return false;
            }
            if (ftLogAda($conn, $pesananId, 'kembali')) {
                return false;
            }

            $stmt = $conn->prepare(
                "SELECT rincian FROM integrasi_stok_log WHERE pesanan_id = ? AND tipe = 'keluar' LIMIT 1"
            );
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('i', $pesananId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $rincian = $row ? json_decode((string) $row['rincian'], true) : [];
            if (!is_array($rincian)) {
                $rincian = [];
            }

            $invoice = ftInvoice($conn, $pesananId);

            foreach ($rincian as $r) {
                $invId = (int) $r['inventory_id'];
                $jumlah = (int) $r['jumlah'];

                $cek = $conn->prepare("SELECT stok FROM inventory WHERE id = ? LIMIT 1");
                if (!$cek) {
                    continue;
                }
                $cek->bind_param('i', $invId);
                $cek->execute();
                $inv = $cek->get_result()->fetch_assoc();
                $cek->close();
                if (!$inv) {
                    continue;
                }

                $sebelum = (int) $inv['stok'];
                $up = $conn->prepare("UPDATE inventory SET stok = stok + ? WHERE id = ?");
                if ($up) {
                    $up->bind_param('ii', $jumlah, $invId);
                    $up->execute();
                    $up->close();
                }

                ftMutasi(
                    $conn,
                    (int) $r['produk_id'],
                    (int) $r['gudang_id'],
                    'Masuk',
                    $jumlah,
                    $sebelum,
                    $sebelum + $jumlah,
                    'Pembatalan ' . $invoice
                );
            }

            ftLogTulis($conn, $pesananId, 'kembali', $rincian);
            return true;
        } catch (Throwable $e) {
            error_log('ftInventoryKembali: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Pembatalan pesanan: kembalikan produk.stok (bila belum oleh kode lama)
     * dan inventory. Aman dipanggil berulang.
     */
    function ftBatalStok($conn, $pesananId)
    {
        try {
            $pesananId = (int) $pesananId;
            if ($pesananId <= 0) {
                return;
            }

            $stmt = $conn->prepare(
                "SELECT stok_dikembalikan, metode_pembayaran FROM pesanan WHERE id = ? LIMIT 1"
            );
            if (!$stmt) {
                return;
            }
            $stmt->bind_param('i', $pesananId);
            $stmt->execute();
            $p = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$p) {
                return;
            }

            /*
             * produk.stok hanya dikembalikan bila memang pernah dipotong:
             * - pesanan setelah fitur ini aktif  : ada log 'keluar'
             * - pesanan lama non-COD (online)    : dipotong oleh pembayaran.php
             * Pesanan COD lama tidak pernah memotong stok, jadi tidak dikembalikan.
             */
            $produkTerpotong = ftLogAda($conn, $pesananId, 'keluar')
                || strtoupper(trim((string) $p['metode_pembayaran'])) !== 'COD';

            if ((int) $p['stok_dikembalikan'] !== 1 && $produkTerpotong) {
                foreach (ftDetailPesanan($conn, $pesananId) as $d) {
                    $up = $conn->prepare("UPDATE produk SET stok = stok + ? WHERE id = ?");
                    if ($up) {
                        $jml = (int) $d['jumlah'];
                        $pid = (int) $d['produk_id'];
                        $up->bind_param('ii', $jml, $pid);
                        $up->execute();
                        $up->close();
                    }
                }
                $fl = $conn->prepare("UPDATE pesanan SET stok_dikembalikan = 1 WHERE id = ?");
                if ($fl) {
                    $fl->bind_param('i', $pesananId);
                    $fl->execute();
                    $fl->close();
                }
            }

            ftInventoryKembali($conn, $pesananId);
        } catch (Throwable $e) {
            error_log('ftBatalStok: ' . $e->getMessage());
        }
    }
}

/* =========================================================
   INTEGRASI KEUANGAN & PEMBUKUAN OTOMATIS
========================================================= */

if (!function_exists('ftSyncJurnal')) {

    /**
     * Sinkronkan jurnal otomatis dari data transaksi.
     * Pendapatan diakui saat pesanan dikonfirmasi (Diproses/Dikirim/Selesai).
     * Idempotent: entri otomatis selalu mengikuti data sumber.
     */
    function ftSyncJurnal($conn)
    {
        try {
            /* Pemasukan: penjualan */
            $conn->query("
                INSERT INTO jurnal_keuangan
                    (tanggal, tipe, kategori, deskripsi, jumlah, ref_type, ref_id, sumber)
                SELECT DATE(COALESCE(p.tanggal_pesanan, p.created_at)), 'Pemasukan', 'Penjualan',
                       CONCAT('Penjualan ', p.invoice), p.total, 'pesanan', p.id, 'otomatis'
                FROM pesanan p
                WHERE p.status IN ('Diproses', 'Dikirim', 'Selesai')
                ON DUPLICATE KEY UPDATE
                    tanggal = VALUES(tanggal),
                    jumlah = VALUES(jumlah),
                    deskripsi = VALUES(deskripsi)
            ");
            $conn->query("
                DELETE j FROM jurnal_keuangan j
                LEFT JOIN pesanan p ON p.id = j.ref_id
                WHERE j.ref_type = 'pesanan' AND j.sumber = 'otomatis'
                  AND (p.id IS NULL OR p.status NOT IN ('Diproses', 'Dikirim', 'Selesai'))
            ");

            /* Pengeluaran: pembelian bahan dari supplier (diterima) */
            if (ftTableExists($conn, 'pembelian')) {
                $conn->query("
                    INSERT INTO jurnal_keuangan
                        (tanggal, tipe, kategori, deskripsi, jumlah, ref_type, ref_id, sumber)
                    SELECT b.tanggal_pembelian, 'Pengeluaran', 'Pembelian Bahan',
                           CONCAT('Pembelian ', b.nomor_pembelian), b.total, 'pembelian', b.id, 'otomatis'
                    FROM pembelian b
                    WHERE b.status = 'Diterima'
                    ON DUPLICATE KEY UPDATE
                        tanggal = VALUES(tanggal),
                        jumlah = VALUES(jumlah),
                        deskripsi = VALUES(deskripsi)
                ");
                $conn->query("
                    DELETE j FROM jurnal_keuangan j
                    LEFT JOIN pembelian b ON b.id = j.ref_id
                    WHERE j.ref_type = 'pembelian' AND j.sumber = 'otomatis'
                      AND (b.id IS NULL OR b.status <> 'Diterima')
                ");
            }

            /* Pengeluaran: refund retur yang telah selesai */
            $conn->query("
                INSERT INTO jurnal_keuangan
                    (tanggal, tipe, kategori, deskripsi, jumlah, ref_type, ref_id, sumber)
                SELECT DATE(r.updated_at), 'Pengeluaran', 'Refund Retur',
                       CONCAT('Refund ', r.nomor_retur), r.nominal_refund, 'retur', r.id, 'otomatis'
                FROM retur_pesanan r
                WHERE r.status = 'Selesai' AND r.jenis = 'Pengembalian' AND r.nominal_refund > 0
                ON DUPLICATE KEY UPDATE
                    jumlah = VALUES(jumlah),
                    deskripsi = VALUES(deskripsi)
            ");
            $conn->query("
                DELETE j FROM jurnal_keuangan j
                LEFT JOIN retur_pesanan r ON r.id = j.ref_id
                WHERE j.ref_type = 'retur' AND j.sumber = 'otomatis'
                  AND (r.id IS NULL OR r.status <> 'Selesai' OR r.jenis <> 'Pengembalian'
                       OR r.nominal_refund <= 0)
            ");
        } catch (Throwable $e) {
            error_log('ftSyncJurnal: ' . $e->getMessage());
        }
    }

    /** Dipanggil setiap status pesanan berubah (admin, Midtrans, pembatalan). */
    function ftSetelahStatusPesanan($conn, $pesananId, $statusBaru)
    {
        try {
            if ($statusBaru === 'Dibatalkan') {
                ftBatalStok($conn, $pesananId);
            }
            ftSyncJurnal($conn);
        } catch (Throwable $e) {
            error_log('ftSetelahStatusPesanan: ' . $e->getMessage());
        }
    }
}

/* =========================================================
   RETUR: NOTIFIKASI KE PELANGGAN
========================================================= */

if (!function_exists('ftNotifAdmin')) {

    /** Notifikasi untuk admin; tidak pernah melempar error ke halaman pemanggil. */
    function ftNotifAdmin($conn, $judul, $pesan, $link)
    {
        try {
            $notif = __DIR__ . '/notifikasi.php';
            if (is_file($notif)) {
                require_once $notif;
            }
            if (function_exists('createNotification')) {
                createNotification($conn, $judul, $pesan, 'system', 'fa-rotate-left', $link);
            }
        } catch (Throwable $e) {
            error_log('ftNotifAdmin: ' . $e->getMessage());
        }
    }
}

if (!function_exists('ftNotifPelanggan')) {

    function ftNotifPelanggan($conn, $userId, $judul, $pesan, $link)
    {
        try {
            $notif = __DIR__ . '/notifikasi.php';
            if (is_file($notif)) {
                require_once $notif;
            }
            if (function_exists('createNotification')) {
                createNotification($conn, $judul, $pesan, 'system', 'fa-rotate-left', $link, (int) $userId);
            }
        } catch (Throwable $e) {
            error_log('ftNotifPelanggan: ' . $e->getMessage());
        }
    }
}
