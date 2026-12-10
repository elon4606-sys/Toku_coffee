

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";




CREATE TABLE `detail_pembelian` (
  `id` int(11) NOT NULL,
  `pembelian_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL,
  `harga_beli` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `detail_pesanan` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL,
  `harga` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `detail_pesanan` (`id`, `pesanan_id`, `produk_id`, `jumlah`, `harga`, `subtotal`) VALUES
(62, 46, 33, 1, '16000.00', '0.00'),
(63, 47, 33, 3, '16000.00', '0.00'),
(64, 48, 33, 1, '16000.00', '0.00'),
(65, 49, 33, 2, '16000.00', '0.00'),
(66, 50, 32, 1, '16000.00', '0.00'),
(67, 51, 32, 1, '16000.00', '0.00'),
(68, 52, 26, 10, '15000.00', '0.00'),
(69, 53, 32, 2, '16000.00', '0.00'),
(70, 54, 31, 1, '16000.00', '0.00'),
(71, 55, 1, 1, '15000.00', '0.00'),
(72, 55, 7, 1, '15000.00', '0.00'),
(73, 56, 26, 1, '15000.00', '0.00'),
(74, 56, 7, 1, '15000.00', '0.00'),
(75, 56, 1, 2, '15000.00', '0.00'),
(76, 57, 33, 1, '16000.00', '0.00'),
(77, 58, 8, 1, '15000.00', '0.00'),
(78, 58, 9, 1, '12000.00', '0.00'),
(79, 58, 33, 1, '16000.00', '0.00'),
(80, 58, 31, 1, '16000.00', '0.00'),
(81, 58, 29, 1, '15000.00', '0.00'),
(82, 59, 33, 1, '16000.00', '0.00'),
(83, 59, 31, 1, '16000.00', '0.00'),
(84, 59, 28, 1, '15000.00', '0.00'),
(85, 59, 29, 1, '15000.00', '0.00'),
(86, 59, 27, 1, '15000.00', '0.00'),
(87, 59, 26, 1, '15000.00', '0.00'),
(88, 59, 9, 1, '12000.00', '0.00'),
(89, 60, 28, 1, '15000.00', '0.00'),
(90, 61, 29, 1, '15000.00', '0.00'),
(91, 62, 33, 1, '16000.00', '0.00');


CREATE TABLE `gudang` (
  `id` int(11) NOT NULL,
  `nama_gudang` varchar(100) NOT NULL,
  `alamat` text DEFAULT NULL,
  `penanggung_jawab` varchar(150) DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



INSERT INTO `gudang` (`id`, `nama_gudang`, `alamat`, `penanggung_jawab`, `status`, `created_at`) VALUES
(1, 'Gudang Utama', 'Jakarta', 'Admin Gudang', 'aktif', '2026-09-18 04:45:54'),
(2, 'Gudang Jakarta', 'Jakarta Selatan', 'Staff Gudang', 'aktif', '2026-09-18 04:45:54'),
(3, 'Gudang Bandung', 'Bandung', 'Staff Gudang', 'aktif', '2026-09-18 04:45:54');



CREATE TABLE `inventory` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `gudang_id` int(11) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `stok_minimum` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO `inventory` (`id`, `produk_id`, `gudang_id`, `stok`, `stok_minimum`, `updated_at`) VALUES
(1, 1, 1, 128, 30, '2026-09-18 04:45:54'),
(7, 7, 3, 93, 20, '2026-09-18 04:45:54'),
(8, 8, 1, 7, 5, '2026-09-18 04:45:54'),
(9, 9, 2, 215, 50, '2026-09-18 04:45:54');



CREATE TABLE `jasa_pengiriman` (
  `id` int(11) NOT NULL,
  `kategori_id` int(11) NOT NULL,
  `nama_jasa` varchar(100) NOT NULL,
  `telepon` varchar(30) DEFAULT NULL,
  `kendaraan` varchar(100) DEFAULT NULL,
  `plat_nomor` varchar(30) DEFAULT NULL,
  `tarif_dasar` decimal(15,2) DEFAULT 0.00,
  `gps_terdaftar` tinyint(1) DEFAULT 0,
  `gps_device_id` varchar(100) DEFAULT NULL,
  `gps_status` enum('online','offline') DEFAULT 'offline',
  `gps_lat` decimal(10,7) DEFAULT NULL,
  `gps_lng` decimal(10,7) DEFAULT NULL,
  `gps_update` datetime DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



INSERT INTO `jasa_pengiriman` (`id`, `kategori_id`, `nama_jasa`, `telepon`, `kendaraan`, `plat_nomor`, `tarif_dasar`, `gps_terdaftar`, `gps_device_id`, `gps_status`, `gps_lat`, `gps_lng`, `gps_update`, `status`, `created_at`, `updated_at`) VALUES
(265, 1, 'GoSend', NULL, 'Motor', 'B-1234-TKU', '10000.00', 1, 'GOSEND-TOKU-001', 'online', '-6.2000000', '106.8166660', '2026-11-18 19:19:53', 'aktif', '2026-10-06 13:00:57', '2026-11-19 03:19:53'),
(266, 1, 'ShopeeFood', NULL, 'Motor', 'B-2345-TKU', '10000.00', 1, 'SHOPEEFOOD-TOKU-001', 'online', '-6.2088000', '106.8456000', '2026-11-18 19:19:53', 'aktif', '2026-10-06 13:00:57', '2026-11-19 03:19:53'),
(267, 1, 'GoFood', NULL, 'Motor', 'B-3456-TKU', '10000.00', 1, 'GOFOOD-TOKU-001', 'online', '-6.1754000', '106.8272000', '2026-11-18 19:19:53', 'aktif', '2026-10-06 13:00:57', '2026-11-19 03:19:53'),
(268, 1, 'GrabExpress', NULL, 'Motor', 'B-4567-TKU', '12000.00', 1, 'GRABEXPRESS-TOKU-001', 'online', '-6.2297000', '106.6894000', '2026-11-18 19:19:53', 'aktif', '2026-10-06 13:00:57', '2026-11-19 03:19:53'),
(269, 1, 'GoSend', '1500702', 'Motor', NULL, '10000.00', 1, 'GOSEND-TOKU-001', 'offline', NULL, NULL, NULL, 'aktif', '2026-10-06 13:01:00', '2026-10-06 13:01:06');



CREATE TABLE `kategori` (
  `id` int(11) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



INSERT INTO `kategori` (`id`, `nama_kategori`, `deskripsi`, `status`, `created_at`) VALUES
(1, 'Kopi', 'Produk kopi Toku Coffee', 'aktif', '2026-09-18 04:45:54'),
(2, 'Non Kopi', 'Berbagai jenis minuman', 'aktif', '2026-09-18 04:45:54'),
(4, 'Aksesoris', 'Aksesoris kopi', 'aktif', '2026-09-18 04:45:54');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kategori_pengiriman`
--

CREATE TABLE `kategori_pengiriman` (
  `id` int(11) NOT NULL,
  `kode` varchar(20) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `ikon` varchar(100) DEFAULT 'fa-truck',
  `estimasi` varchar(100) DEFAULT '1-2 hari',
  `tarif_mulai` decimal(15,2) DEFAULT 0.00,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `kategori_pengiriman`
--

INSERT INTO `kategori_pengiriman` (`id`, `kode`, `nama_kategori`, `deskripsi`, `ikon`, `estimasi`, `tarif_mulai`, `status`, `created_at`, `updated_at`) VALUES
(1, 'REG', 'Reguler', 'Pengiriman standar dengan harga ekonomis', 'fa-box', '1-2 hari', '10000.00', 'aktif', '2026-10-06 11:56:40', '2026-10-06 13:04:05'),
(2, 'EXP', 'Express', 'Pengiriman cepat untuk pesanan prioritas', 'fa-bolt', '1-2 hari', '20000.00', 'aktif', '2026-10-06 11:56:40', '2026-10-06 11:56:40'),
(3, 'SAM', 'Same Day', 'Pengiriman pada hari yang sama', 'fa-motorcycle', 'Hari yang sama', '30000.00', 'aktif', '2026-10-06 11:56:40', '2026-10-06 11:56:40');

-- --------------------------------------------------------

--
-- Struktur dari tabel `keranjang`
--

CREATE TABLE `keranjang` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `mutasi_stok`
--

CREATE TABLE `mutasi_stok` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `gudang_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `tipe` enum('Masuk','Keluar','Penyesuaian','Transfer') NOT NULL,
  `jumlah` int(11) NOT NULL,
  `stok_sebelum` int(11) NOT NULL DEFAULT 0,
  `stok_sesudah` int(11) NOT NULL DEFAULT 0,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(30) NOT NULL DEFAULT 'system',
  `icon` varchar(80) DEFAULT 'fa-bell',
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pembayaran`
--

CREATE TABLE `pembayaran` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `metode_pembayaran` enum('Cash','Transfer Bank','QRIS','E-Wallet','COD') NOT NULL,
  `jumlah` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` enum('Menunggu','Dibayar','Gagal','Dikembalikan') DEFAULT 'Menunggu',
  `tanggal_pembayaran` datetime DEFAULT NULL,
  `bukti_pembayaran` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pembelian`
--

CREATE TABLE `pembelian` (
  `id` int(11) NOT NULL,
  `nomor_pembelian` varchar(50) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `tanggal_pembelian` date NOT NULL,
  `total` decimal(15,2) DEFAULT 0.00,
  `status` enum('Draft','Dipesan','Diterima','Dibatalkan') DEFAULT 'Draft',
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengiriman_sales`
--

CREATE TABLE `pengiriman_sales` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `jasa_id` int(11) NOT NULL,
  `ditugaskan_oleh` int(11) DEFAULT NULL,
  `status` enum('Dijadwalkan','Dalam Perjalanan','Terkirim','Dibatalkan') DEFAULT 'Dijadwalkan',
  `catatan` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `resi` varchar(80) DEFAULT NULL,
  `estimasi_tiba` date DEFAULT NULL,
  `kurir_nama` varchar(100) DEFAULT NULL,
  `kurir_telepon` varchar(30) DEFAULT NULL,
  `tujuan_lat` decimal(10,7) DEFAULT NULL,
  `tujuan_lng` decimal(10,7) DEFAULT NULL,
  `tujuan_label` varchar(255) DEFAULT NULL,
  `picked_up_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pengiriman_sales`
--

INSERT INTO `pengiriman_sales` (`id`, `pesanan_id`, `jasa_id`, `ditugaskan_oleh`, `status`, `catatan`, `created_at`, `updated_at`, `resi`, `estimasi_tiba`, `kurir_nama`, `kurir_telepon`, `tujuan_lat`, `tujuan_lng`, `tujuan_label`, `picked_up_at`, `delivered_at`) VALUES
(2, 46, 267, 8, 'Terkirim', '', '2026-10-06 13:05:10', '2026-10-06 13:24:17', 'TKU-20261006150510-334766', '2026-10-08', 'GoFood', NULL, NULL, NULL, 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', '2026-10-06 20:23:11', '2026-10-06 20:24:17'),
(3, 47, 267, 8, 'Terkirim', '', '2026-10-06 13:22:53', '2026-10-06 13:24:09', 'TKU-20261006152253-AE4DB0', '2026-10-08', 'GoFood', NULL, NULL, NULL, 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', '2026-10-06 20:23:05', '2026-10-06 20:24:09'),
(4, 49, 267, 8, 'Dalam Perjalanan', '', '2026-10-07 10:00:43', '2026-10-08 05:55:34', 'TKU-20261007060042-3D4D3F', '2026-10-09', 'GoFood', NULL, NULL, NULL, '', '2026-10-07 22:55:34', NULL),
(5, 51, 267, 8, 'Dalam Perjalanan', 'Hama', '2026-10-07 10:01:44', '2026-10-09 01:46:11', 'TKU-20261007060144-7F214C', '2026-10-09', 'GoFood', NULL, NULL, NULL, 'Cileungsi, Kabupaten Bogor, Jawa Barat', '2026-10-08 18:46:11', NULL),
(6, 52, 267, 8, 'Terkirim', 'Oke siap kami antar', '2026-10-07 10:12:11', '2026-10-07 10:13:13', 'TKU-20261007061211-FE47F5', '2026-10-09', 'GoFood', NULL, NULL, NULL, 'Unindra', '2026-10-07 03:12:54', '2026-10-07 03:13:13'),
(7, 55, 267, 8, 'Dijadwalkan', '', '2026-10-07 12:29:51', '2026-10-07 12:29:51', 'TKU-20261007082951-276CE6', '2026-10-09', 'GoFood', NULL, NULL, NULL, '', NULL, NULL),
(8, 53, 267, 8, 'Dalam Perjalanan', 'Sabar', '2026-10-07 12:42:28', '2026-10-07 12:42:47', 'TKU-20261007084227-795A79', '2026-10-09', 'GoFood', NULL, NULL, NULL, 'UNINDRA', '2026-10-07 05:42:47', NULL),
(9, 57, 267, 8, 'Terkirim', '', '2026-10-07 12:46:00', '2026-10-07 16:43:25', 'TKU-20261007084600-9854F5', '2026-10-09', 'GoFood', NULL, NULL, NULL, 'raffles', '2026-10-07 05:46:09', '2026-10-07 09:43:25'),
(10, 62, 267, 8, 'Dijadwalkan', 'Ditunggu', '2026-11-18 09:13:11', '2026-11-18 09:13:11', 'TKU-20261118041310-213115', '2026-11-20', 'GoFood', NULL, NULL, NULL, 'Jakarta Timur', NULL, NULL),
(11, 61, 266, 8, 'Dijadwalkan', '.', '2026-11-18 09:14:48', '2026-11-18 09:14:48', 'TKU-20261118041447-5F63FA', '2026-11-20', 'ShopeeFood', NULL, NULL, NULL, '', NULL, NULL);

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengiriman_tracking`
--

CREATE TABLE `pengiriman_tracking` (
  `id` int(11) NOT NULL,
  `pengiriman_id` int(11) NOT NULL,
  `status` varchar(50) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `lokasi` varchar(255) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `waktu_event` datetime NOT NULL DEFAULT current_timestamp(),
  `dibuat_oleh` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pengiriman_tracking`
--

INSERT INTO `pengiriman_tracking` (`id`, `pengiriman_id`, `status`, `judul`, `keterangan`, `lokasi`, `latitude`, `longitude`, `waktu_event`, `dibuat_oleh`, `created_at`) VALUES
(1, 2, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261006150510-334766', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:05:10', 8, '2026-10-06 13:05:10'),
(2, 3, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261006152253-AE4DB0', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:22:53', 8, '2026-10-06 13:22:53'),
(3, 3, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Status pengiriman diperbarui oleh admin/staff.', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:22:59', 8, '2026-10-06 13:22:59'),
(4, 3, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:23:06', 8, '2026-10-06 13:23:06'),
(5, 2, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:23:11', 8, '2026-10-06 13:23:11'),
(6, 3, 'Terkirim', 'Paket telah terkirim', 'Status pengiriman diperbarui oleh admin/staff.', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:24:09', 8, '2026-10-06 13:24:09'),
(7, 2, 'Terkirim', 'Paket telah terkirim', 'Status pengiriman diperbarui oleh admin/staff.', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', NULL, NULL, '2026-10-06 20:24:17', 8, '2026-10-06 13:24:17'),
(8, 4, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261007060042-3D4D3F', NULL, NULL, NULL, '2026-10-07 03:00:43', 8, '2026-10-07 10:00:43'),
(9, 5, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261007060144-7F214C', 'Cileungsi, Kabupaten Bogor, Jawa Barat', NULL, NULL, '2026-10-07 03:01:44', 8, '2026-10-07 10:01:44'),
(10, 6, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261007061211-FE47F5', 'Unindra', NULL, NULL, '2026-10-07 03:12:11', 8, '2026-10-07 10:12:11'),
(11, 6, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', 'Unindra', NULL, NULL, '2026-10-07 03:12:54', 8, '2026-10-07 10:12:54'),
(12, 6, 'Terkirim', 'Paket telah terkirim', 'Status pengiriman diperbarui oleh admin/staff.', 'Unindra', NULL, NULL, '2026-10-07 03:13:13', 8, '2026-10-07 10:13:13'),
(13, 7, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261007082951-276CE6', NULL, NULL, NULL, '2026-10-07 05:29:51', 8, '2026-10-07 12:29:51'),
(14, 8, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261007084227-795A79', 'UNINDRA', NULL, NULL, '2026-10-07 05:42:28', 8, '2026-10-07 12:42:28'),
(15, 8, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', 'UNINDRA', NULL, NULL, '2026-10-07 05:42:47', 8, '2026-10-07 12:42:47'),
(16, 4, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-10-07 05:44:51', 8, '2026-10-07 12:44:51'),
(17, 5, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-10-07 05:44:51', 8, '2026-10-07 12:44:51'),
(18, 7, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-10-07 05:44:51', 8, '2026-10-07 12:44:51'),
(19, 8, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-10-07 05:44:51', 8, '2026-10-07 12:44:51'),
(20, 9, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261007084600-9854F5', 'raffles', NULL, NULL, '2026-10-07 05:46:00', 8, '2026-10-07 12:46:00'),
(21, 9, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', 'raffles', NULL, NULL, '2026-10-07 05:46:09', 8, '2026-10-07 12:46:09'),
(22, 9, 'Terkirim', 'Paket telah terkirim', 'Status pengiriman diperbarui oleh admin/staff.', 'raffles', NULL, NULL, '2026-10-07 09:43:25', 8, '2026-10-07 16:43:25'),
(23, 4, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', NULL, NULL, NULL, '2026-10-07 22:55:34', 8, '2026-10-08 05:55:34'),
(24, 5, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Status pengiriman diperbarui oleh admin/staff.', 'Cileungsi, Kabupaten Bogor, Jawa Barat', NULL, NULL, '2026-10-07 22:55:41', 8, '2026-10-08 05:55:41'),
(25, 5, 'Dalam Perjalanan', 'Paket dalam perjalanan', 'Status pengiriman diperbarui oleh admin/staff.', 'Cileungsi, Kabupaten Bogor, Jawa Barat', NULL, NULL, '2026-10-08 18:46:11', 8, '2026-10-09 01:46:11'),
(26, 10, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa GoFood ditugaskan ke pesanan. Resi: TKU-20261118041310-213115', 'Jakarta Timur', NULL, NULL, '2026-11-18 01:13:11', 8, '2026-11-18 09:13:11'),
(27, 4, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-11-18 01:13:46', 8, '2026-11-18 09:13:46'),
(28, 5, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-11-18 01:13:46', 8, '2026-11-18 09:13:46'),
(29, 7, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-11-18 01:13:46', 8, '2026-11-18 09:13:46'),
(30, 8, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-11-18 01:13:46', 8, '2026-11-18 09:13:46'),
(31, 10, 'GPS', 'Lokasi kurir diperbarui', 'Koordinat GPS kurir diperbarui melalui halaman Sales.', 'GPS -6.1754000, 106.8272000', '-6.1754000', '106.8272000', '2026-11-18 01:13:46', 8, '2026-11-18 09:13:46'),
(32, 11, 'Dijadwalkan', 'Pengiriman dijadwalkan', 'Jasa ShopeeFood ditugaskan ke pesanan. Resi: TKU-20261118041447-5F63FA', NULL, NULL, NULL, '2026-11-18 01:14:48', 8, '2026-11-18 09:14:48');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pesanan`
--

CREATE TABLE `pesanan` (
  `id` int(11) NOT NULL,
  `invoice` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `tanggal_pesanan` datetime DEFAULT current_timestamp(),
  `total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `metode_pembayaran` varchar(50) NOT NULL DEFAULT 'COD',
  `tipe_pesanan` varchar(20) NOT NULL DEFAULT 'Delivery',
  `kota` varchar(100) DEFAULT NULL,
  `status` enum('Menunggu','Diproses','Dikirim','Selesai','Dibatalkan') DEFAULT 'Menunggu',
  `alamat_pengiriman` text DEFAULT NULL,
  `ongkir` decimal(15,2) NOT NULL DEFAULT 0.00,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `pesanan`
--

INSERT INTO `pesanan` (`id`, `invoice`, `user_id`, `tanggal_pesanan`, `total`, `metode_pembayaran`, `tipe_pesanan`, `kota`, `status`, `alamat_pengiriman`, `ongkir`, `catatan`, `created_at`, `updated_at`) VALUES
(46, 'TOKU-20261006150432-0FA88C', 10, '2026-10-06 20:04:34', '26000.00', 'QRIS', 'Delivery', 'Jakarta Selatan', 'Selesai', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', '10000.00', NULL, '2026-10-06 13:04:34', '2026-10-06 13:24:17'),
(47, 'TOKU-20261006152228-69DB2D', 10, '2026-10-06 20:22:33', '58000.00', 'E-Wallet', 'Delivery', 'Jakarta Selatan', 'Selesai', 'Jl. Tengah. RT.11/RW.10,Gedong Kec.Pasar rebo, Kota Jakarta Timur\r\nJl. Tengah No.03A, RT.11/RW.10. Gedong, Kec. Ps. Rebo, Kota Jakarta Timur, Daerah Khusus Ibukota Jakarta 13760, Indonesia', '10000.00', NULL, '2026-10-06 13:22:33', '2026-10-06 13:24:09'),
(48, 'TOKU-20261007052659-767050', 12, '2026-10-07 02:26:59', '26000.00', 'COD', 'Delivery', 'KAB. BOGOR', 'Dibatalkan', 'Cileungsi', '10000.00', NULL, '2026-10-07 09:26:59', '2026-10-07 09:29:06'),
(49, 'TOKU-20261007052807-A311C3', 11, '2026-10-07 02:28:12', '32000.00', 'QRIS', 'Take Away', '', 'Dikirim', '', '0.00', NULL, '2026-10-07 09:28:12', '2026-10-07 10:01:08'),
(50, 'TOKU-20261007052747-FCA144', 12, '2026-10-07 02:28:15', '26000.00', 'QRIS', 'Delivery', 'KAB. BOGOR', 'Dibatalkan', 'Cileungsi', '10000.00', NULL, '2026-10-07 09:28:15', '2026-10-07 09:28:46'),
(51, 'TOKU-20261007060053-D147E5', 12, '2026-10-07 03:00:58', '26000.00', 'QRIS', 'Delivery', 'KAB. BOGOR', 'Dikirim', 'Cileungsi, Kabupaten Bogor, Jawa Barat', '10000.00', NULL, '2026-10-07 10:00:58', '2026-10-09 01:46:11'),
(52, 'TOKU-20261007061046-E54262', 13, '2026-10-07 03:11:08', '145000.00', 'Transfer Bank', 'Delivery', 'Jayapura', 'Selesai', 'Unindra', '10000.00', NULL, '2026-10-07 10:11:08', '2026-10-07 10:13:13'),
(53, 'TOKU-20261007063246-8B868D', 11, '2026-10-07 03:32:47', '42000.00', 'COD', 'Delivery', 'Jakarta', 'Dikirim', 'UNINDRA', '10000.00', NULL, '2026-10-07 10:32:47', '2026-10-07 12:42:47'),
(54, 'TOKU-20261007064507-36B74A', 11, '2026-10-07 03:45:07', '16000.00', 'COD', 'Take Away', '', 'Dibatalkan', '', '0.00', NULL, '2026-10-07 10:45:07', '2026-10-07 12:11:17'),
(55, 'TOKU-20261007082518-B718AE', 11, '2026-10-07 05:25:26', '30000.00', 'QRIS', 'Take Away', '', 'Diproses', '', '0.00', NULL, '2026-10-07 12:25:26', '2026-10-07 12:29:51'),
(56, 'TOKU-20261007084055-3F739B', 14, '2026-10-07 05:40:55', '70000.00', 'COD', 'Delivery', 'Salatiga', 'Selesai', 'Margosari II', '10000.00', NULL, '2026-10-07 12:40:55', '2026-10-07 12:47:40'),
(57, 'TOKU-20261007084414-510EA4', 15, '2026-10-07 05:44:21', '26000.00', 'QRIS', 'Delivery', 'depok', 'Selesai', 'raffles', '10000.00', NULL, '2026-10-07 12:44:21', '2026-10-07 15:38:08'),
(58, 'TOKU-20261007113554-6CAA2E', 15, '2026-10-07 08:35:59', '74000.00', 'COD', 'Take Away', '', 'Selesai', '', '0.00', NULL, '2026-10-07 15:35:59', '2026-10-07 16:16:04'),
(59, 'TOKU-20261007121419-D9A038', 15, '2026-10-07 09:14:39', '104000.00', 'QRIS', 'Delivery', 'depok', 'Selesai', 'raffles', '10000.00', NULL, '2026-10-07 16:14:39', '2026-10-07 16:17:44'),
(60, 'TOKU-20261007204456-9B965B', 11, '2026-10-07 17:45:00', '25000.00', 'QRIS', 'Delivery', 'Jakarta', 'Diproses', 'UNINDRA', '10000.00', NULL, '2026-10-08 00:45:00', '2026-10-09 01:42:44'),
(61, 'TOKU-20261020024423-250CEC', 11, '2026-10-19 23:44:23', '15000.00', 'COD', 'Take Away', '', 'Diproses', '', '0.00', NULL, '2026-10-20 06:44:23', '2026-10-20 06:45:26'),
(62, 'TOKU-20261118040928-A30EBA', 11, '2026-11-18 01:09:41', '26000.00', 'Transfer Bank', 'Delivery', 'Jakarta', 'Diproses', 'Jakarta Timur', '10000.00', NULL, '2026-11-18 09:09:41', '2026-11-18 09:13:11');

-- --------------------------------------------------------

--
-- Struktur dari tabel `produk`
--

CREATE TABLE `produk` (
  `id` int(11) NOT NULL,
  `kategori_id` int(11) NOT NULL,
  `sku` varchar(50) NOT NULL,
  `nama_produk` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `harga` decimal(15,2) NOT NULL DEFAULT 0.00,
  `harga_beli` decimal(15,2) NOT NULL DEFAULT 0.00,
  `stok` int(11) NOT NULL DEFAULT 0,
  `stok_minimum` int(11) NOT NULL DEFAULT 0,
  `satuan` varchar(30) DEFAULT 'Pcs',
  `gambar` varchar(255) DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `produk`
--

INSERT INTO `produk` (`id`, `kategori_id`, `sku`, `nama_produk`, `deskripsi`, `harga`, `harga_beli`, `stok`, `stok_minimum`, `satuan`, `gambar`, `status`, `created_at`, `updated_at`) VALUES
(1, 1, 'SKU-001', 'To\'ku Vanilla Latte', 'Perpaduan espresso, susu, dan vanilla yang memberikan rasa creamy dan lembut. Aroma vanilla membuat minuman ini terasa lebih harum dan ringan.', '15000.00', '10000.00', 20, 50, 'Pcs', 'produk_1790223565_30ddfd33d2.jpg', 'aktif', '2026-09-18 04:45:54', '2026-09-24 04:19:25'),
(7, 1, 'SKU-002', 'To\'ku Caramel Latte', 'Perpaduan kopi, susu, dan caramel dengan rasa manis serta creamy. Cocok bagi yang ingin menikmati kopi dengan rasa caramel yang ringan dan nyaman.', '15000.00', '10000.00', 40, 50, 'Pcs', 'produk_1790223492_8aa4cb736b.jpg', 'aktif', '2026-09-18 04:45:54', '2026-10-01 03:40:40'),
(8, 1, 'SKU-003', 'To\'ku Butterscotch', 'Kopi susu dengan tambahan rasa butterscotch yang manis dan sedikit buttery. Cocok untuk yang menyukai kopi dengan rasa manis dan aroma yang lebih kuat', '15000.00', '10000.00', 35, 50, 'Pcs', 'produk_1790223383_3419b1c832.jpg', 'aktif', '2026-09-18 04:45:54', '2026-09-24 04:20:08'),
(9, 1, 'SKU-004', 'To\'ku Americanpo', 'Perpaduan espresso dan air yang menghasilkan rasa kopi lebih kuat dan bold. Cocok untuk yang menyukai cita rasa kopi yang lebih pekat tanpa tambahan susu.', '12000.00', '8000.00', 100, 50, 'Pcs', 'produk_1790223301_bed02d3f6e.jpg', 'aktif', '2026-09-18 04:45:54', '2026-09-24 04:20:14'),
(26, 1, 'SKU-005', 'To\'ku Salted Caramel', 'Kopi susu dengan perpaduan caramel manis dan sedikit rasa asin. Kombinasi rasa manis dan gurihnya memberikan sensasi yang lebih seimbang.', '15000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790223722_e1190c79c4.jpg', 'aktif', '2026-09-24 04:21:39', '2026-09-24 04:22:02'),
(27, 1, 'SKU-006', 'To\'ku Pandan', 'Kopi susu dengan perpaduan aroma pandan yang khas dan rasa manis yang lembut. Memberikan cita rasa unik dengan aroma pandan yang cukup menonjol.', '15000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790223832_c3e6eca913.jpg', 'aktif', '2026-09-24 04:23:43', '2026-09-24 04:23:52'),
(28, 1, 'SKU-007', 'To\'ku Hazelnut', 'Kopi susu dengan tambahan rasa hazelnut yang gurih dan sedikit manis. Aroma kacang hazelnut membuat rasa kopi menjadi lebih lembut dan menarik.', '15000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790223913_0a9abcb080.jpg', 'aktif', '2026-09-24 04:25:04', '2026-09-24 04:25:13'),
(29, 1, 'SKU-008', 'To\'ku Palm Sugar', 'Perpaduan kopi, susu, dan gula aren dengan rasa manis yang khas. Memiliki aroma kopi yang tetap terasa dengan sensasi creamy yang lembut.', '15000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790223988_c66bfed24e.jpg', 'aktif', '2026-09-24 04:26:20', '2026-09-24 04:26:28'),
(30, 2, 'SKU-009', 'Pure Matcha', 'Minuman berbahan dasar matcha dengan rasa earthy dan sedikit pahit yang menjadi ciri khas matcha. Cocok untuk penikmat matcha dengan rasa yang lebih kuat dan autentik.', '15000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790224370_712b120d8a.jpg', 'aktif', '2026-09-24 04:28:52', '2026-09-24 04:32:50'),
(31, 2, 'SKU-010', 'Pure Chocolate', 'Minuman cokelat dengan rasa manis dan cokelat yang cukup kuat. Cocok untuk yang menyukai minuman cokelat dengan cita rasa yang lebih pekat.', '16000.00', '9000.00', 50, 100, 'Pcs', 'produk_1790224360_93be21c9f5.jpg', 'aktif', '2026-09-24 04:29:51', '2026-09-24 04:32:40'),
(32, 2, 'SKU-111', 'Matcha Latte', 'Perpaduan matcha dan susu yang menghasilkan rasa lebih creamy dan lembut. Rasa pahit khas matcha menjadi lebih seimbang dengan rasa gurih dari susu.', '16000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790224348_df07f3fe6f.jpg', 'aktif', '2026-09-24 04:30:59', '2026-09-24 04:32:28'),
(33, 2, 'SKU-112', 'Chocolate with milk', 'Perpaduan cokelat dan susu yang menghasilkan rasa manis, creamy, dan lembut. Pilihan yang cocok untuk menikmati cokelat dengan rasa yang lebih ringan dan nyaman.', '16000.00', '10000.00', 50, 100, 'Pcs', 'produk_1790224334_3cf04ac44d.jpg', 'aktif', '2026-09-24 04:32:03', '2026-09-24 04:32:14');

-- --------------------------------------------------------

--
-- Struktur dari tabel `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'nama_toko', 'Toku Coffee', '2026-09-18 07:10:12'),
(2, 'email_toko', 'admin@tokucoffee.com', '2026-09-18 07:10:12'),
(3, 'telepon_toko', '0812-3456-7890', '2026-09-18 07:10:12'),
(4, 'alamat_toko', 'Jl. Coffee Nusantara No. 10, Indonesia', '2026-09-18 07:10:12'),
(5, 'website_toko', 'www.tokucoffee.com', '2026-09-18 07:10:12'),
(6, 'security_login_protection', '1', '2026-09-18 07:10:12'),
(7, 'security_activity_log', '1', '2026-09-18 07:10:12'),
(8, 'security_extra_verification', '0', '2026-09-18 07:10:12'),
(9, 'notification_new_order', '0', '2026-09-30 22:36:32'),
(10, 'notification_low_stock', '0', '2026-09-30 22:36:32'),
(11, 'notification_payment', '0', '2026-09-30 22:36:32');

-- --------------------------------------------------------

--
-- Struktur dari tabel `supplier`
--

CREATE TABLE `supplier` (
  `id` int(11) NOT NULL,
  `nama_supplier` varchar(150) NOT NULL,
  `kontak` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `supplier`
--

INSERT INTO `supplier` (`id`, `nama_supplier`, `kontak`, `email`, `alamat`, `status`, `created_at`) VALUES
(1, 'PT Kopi Nusantara', '081234567890', 'info@kopinusantara.com', 'Jakarta', 'aktif', '2026-09-18 04:45:54'),
(2, 'CV Bahan Kopi Indonesia', '081298765432', 'info@bahankopi.com', 'Bandung', 'aktif', '2026-09-18 04:45:54'),
(3, 'PT Peralatan Coffee', '082112223333', 'sales@peralatancoffee.com', 'Surabaya', 'aktif', '2026-09-18 04:45:54');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff','customer') NOT NULL DEFAULT 'customer',
  `status` enum('active','inactive','blocked') NOT NULL DEFAULT 'active',
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `phone` varchar(30) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `password`, `role`, `status`, `failed_attempts`, `created_at`, `updated_at`, `phone`, `city`, `address`) VALUES
(7, 'Delon\'58', 'Admin1', 'admin1@tokucoffee.com', '$2y$10$Uz228802kgPEmIlHT29M0ObZmzSNqslQjpYLI/w6eBSnIywRcH3eq', 'customer', 'active', 0, '2026-09-18 08:49:18', '2026-09-18 08:49:18', NULL, NULL, NULL),
(8, 'Delon\'58', 'admin58', 'admin58@tokucoffee.com', '$2y$10$IwdvNPx5uY5h9EcDUCjj4uExTZkcUpwf3ils1zdsDX299u2ZBzvAu', 'admin', 'active', 0, '2026-09-18 09:02:05', '2026-09-18 09:02:05', NULL, NULL, NULL),
(9, 'elon58', 'customer11', 'elon4606@gmail.com', '$2y$10$icWN9vsPBPkd5EZJikoMaeaYKaaRpb7qbQZIyyBhKcr03fbbe9keC', 'customer', 'active', 1, '2026-09-22 03:36:33', '2026-11-19 02:59:02', NULL, NULL, NULL),
(10, 'zein', 'zein11', 'cobacoba12@gmail.com', '$2y$10$.8tmR.7BF4pIj.wJG65Sy.uIEm94qaDQ4Lzewj3wIiHMZdI1dsRjO', 'customer', 'active', 0, '2026-10-01 04:44:05', '2026-10-07 10:03:34', NULL, NULL, NULL),
(11, 'Ripalboy', 'Ipal123', 'ipalaja@gmail.com', '$2y$12$fQ6OLq1VRyLYG2Zzs9jzBe5kIvFLySQ0hyTk/m61WERFfmxrKQAg.', 'customer', 'active', 0, '2026-10-07 09:23:15', '2026-10-07 09:23:15', NULL, NULL, NULL),
(12, 'Ahmad Zakki', 'Zachive.105@gmail.com', 'Zachive.105@gmail.com', '$2y$12$oukXUBMz0xnTa2gDWT0jfeGwhl/01JmjWTjtJYYQj9J5w0X7XZ/RS', 'customer', 'active', 0, '2026-10-07 09:25:41', '2026-10-07 10:00:08', NULL, NULL, NULL),
(13, 'ripal', 'ripal', 'ripal@gmail.com', '$2y$12$9eKzPxa34zow9kIf2OKNqe5qof10vhe/h8kfuVLhyji.uufcvewB.', 'customer', 'active', 0, '2026-10-07 10:05:09', '2026-10-07 10:05:09', NULL, NULL, NULL),
(14, 'MultiLoza', 'MultiLoza', 'Jeonmulhyu@gmail.com', '$2y$12$D44q8Pj7gyXBqj56utbKOutzDZsfPL7o3ez9JNnrUe52PVdDw65nS', 'customer', 'active', 0, '2026-10-07 12:36:10', '2026-10-07 12:36:10', NULL, NULL, NULL),
(15, 'cassa', 'cassa', 'cassa@gmail.com', '$2y$12$taer8Q.v5MBZyT7HOWqHUeGIIh67smFzeeknr5e8MahAAn/5Git1i', 'customer', 'active', 0, '2026-10-07 12:42:35', '2026-11-18 03:23:08', NULL, NULL, NULL),
(16, 'miquella', 'miquella01', 'naufaldwi87@gmail.com', '$2y$12$iD3i3FMTH89VPa.bAhc01OpjUmqzamXfS8Xq/mYOYv2pQLdupMq/C', 'customer', 'active', 0, '2026-11-11 08:44:16', '2026-11-11 08:44:16', NULL, NULL, NULL),
(17, 'Bjir01', 'bjir01', 'auahhahaja@gmail.com', '$2y$12$V9Z8JeCvF1nXGO9BhiXPMe8Hw6WzuL3z6uEADpPyvztL48T9M4Q6K', 'customer', 'active', 0, '2026-11-14 05:58:49', '2026-11-14 05:58:49', NULL, NULL, NULL),
(18, 'Auah01', 'auah01', 'uauauaua@gmail.com', '$2y$12$VVKMQjiCmXUlczuANJO7feBl/z9d7w0n8e/5maY3xDpKXbJnL5/Ca', 'customer', 'active', 0, '2026-11-17 02:32:55', '2026-11-17 02:32:55', NULL, NULL, NULL),
(19, 'Agnie D', 'agnie', 'agniedamaiatii@gmail.com', '$2y$12$dq4casyxc8aLbIN78fc7mujuoCcm1vkvrQ54gS6PZaw76quXy.vHm', 'customer', 'active', 0, '2026-11-18 12:18:49', '2026-11-18 12:18:49', NULL, NULL, NULL),
(20, 'elonloza58', 'elon58', 'pg4036106@gmail.com', '$2y$12$TfzqkAqAQwbxqN9kuP0OvO/Ur60l9oI6Csb8tBAHs/KpqFoPZ1LXy', 'customer', 'active', 0, '2026-11-19 03:06:10', '2026-11-19 03:06:10', NULL, NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `detail_pembelian`
--
ALTER TABLE `detail_pembelian`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_detail_pembelian` (`pembelian_id`),
  ADD KEY `fk_detail_pembelian_produk` (`produk_id`);

--
-- Indeks untuk tabel `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_detail_pesanan` (`pesanan_id`),
  ADD KEY `fk_detail_produk` (`produk_id`);

--
-- Indeks untuk tabel `gudang`
--
ALTER TABLE `gudang`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_inventory` (`produk_id`,`gudang_id`),
  ADD KEY `fk_inventory_gudang` (`gudang_id`);

--
-- Indeks untuk tabel `jasa_pengiriman`
--
ALTER TABLE `jasa_pengiriman`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_jasa_kategori` (`kategori_id`);

--
-- Indeks untuk tabel `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `kategori_pengiriman`
--
ALTER TABLE `kategori_pengiriman`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode` (`kode`);

--
-- Indeks untuk tabel `keranjang`
--
ALTER TABLE `keranjang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_cart` (`user_id`,`produk_id`),
  ADD KEY `fk_keranjang_produk` (`produk_id`);

--
-- Indeks untuk tabel `mutasi_stok`
--
ALTER TABLE `mutasi_stok`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_mutasi_produk` (`produk_id`),
  ADD KEY `fk_mutasi_gudang` (`gudang_id`),
  ADD KEY `fk_mutasi_user` (`user_id`);

--
-- Indeks untuk tabel `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user_read` (`user_id`,`is_read`),
  ADD KEY `idx_notifications_type` (`type`),
  ADD KEY `idx_notifications_created` (`created_at`);

--
-- Indeks untuk tabel `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_pembayaran_pesanan` (`pesanan_id`);

--
-- Indeks untuk tabel `pembelian`
--
ALTER TABLE `pembelian`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nomor_pembelian` (`nomor_pembelian`),
  ADD KEY `fk_pembelian_supplier` (`supplier_id`);

--
-- Indeks untuk tabel `pengiriman_sales`
--
ALTER TABLE `pengiriman_sales`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_pengiriman_pesanan` (`pesanan_id`),
  ADD KEY `fk_pengiriman_jasa` (`jasa_id`),
  ADD KEY `fk_pengiriman_user` (`ditugaskan_oleh`);

--
-- Indeks untuk tabel `pengiriman_tracking`
--
ALTER TABLE `pengiriman_tracking`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_tracking_user` (`dibuat_oleh`),
  ADD KEY `idx_tracking_pengiriman_waktu` (`pengiriman_id`,`waktu_event`);

--
-- Indeks untuk tabel `pesanan`
--
ALTER TABLE `pesanan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice` (`invoice`),
  ADD KEY `fk_pesanan_user` (`user_id`);

--
-- Indeks untuk tabel `produk`
--
ALTER TABLE `produk`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD KEY `fk_produk_kategori` (`kategori_id`);

--
-- Indeks untuk tabel `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indeks untuk tabel `supplier`
--
ALTER TABLE `supplier`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `detail_pembelian`
--
ALTER TABLE `detail_pembelian`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=92;

--
-- AUTO_INCREMENT untuk tabel `gudang`
--
ALTER TABLE `gudang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `inventory`
--
ALTER TABLE `inventory`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `jasa_pengiriman`
--
ALTER TABLE `jasa_pengiriman`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=270;

--
-- AUTO_INCREMENT untuk tabel `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `kategori_pengiriman`
--
ALTER TABLE `kategori_pengiriman`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=859;

--
-- AUTO_INCREMENT untuk tabel `keranjang`
--
ALTER TABLE `keranjang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `mutasi_stok`
--
ALTER TABLE `mutasi_stok`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pembayaran`
--
ALTER TABLE `pembayaran`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `pembelian`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;


ALTER TABLE `pengiriman_sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;


ALTER TABLE `pengiriman_tracking`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

ALTER TABLE `pesanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=63;


ALTER TABLE `produk`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;


ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;


ALTER TABLE `supplier`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;



ALTER TABLE `detail_pembelian`
  ADD CONSTRAINT `fk_detail_pembelian` FOREIGN KEY (`pembelian_id`) REFERENCES `pembelian` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_detail_pembelian_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`);


ALTER TABLE `detail_pesanan`
  ADD CONSTRAINT `fk_detail_pesanan` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_detail_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`);


ALTER TABLE `inventory`
  ADD CONSTRAINT `fk_inventory_gudang` FOREIGN KEY (`gudang_id`) REFERENCES `gudang` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_inventory_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE;


ALTER TABLE `jasa_pengiriman`
  ADD CONSTRAINT `fk_jasa_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori_pengiriman` (`id`) ON UPDATE CASCADE;


ALTER TABLE `keranjang`
  ADD CONSTRAINT `fk_keranjang_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_keranjang_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `mutasi_stok`
  ADD CONSTRAINT `fk_mutasi_gudang` FOREIGN KEY (`gudang_id`) REFERENCES `gudang` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_mutasi_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_mutasi_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;


ALTER TABLE `pembayaran`
  ADD CONSTRAINT `fk_pembayaran_pesanan` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE;


ALTER TABLE `pembelian`
  ADD CONSTRAINT `fk_pembelian_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`id`);


ALTER TABLE `pengiriman_sales`
  ADD CONSTRAINT `fk_pengiriman_jasa` FOREIGN KEY (`jasa_id`) REFERENCES `jasa_pengiriman` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengiriman_pesanan` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengiriman_user` FOREIGN KEY (`ditugaskan_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;


ALTER TABLE `pengiriman_tracking`
  ADD CONSTRAINT `fk_tracking_pengiriman` FOREIGN KEY (`pengiriman_id`) REFERENCES `pengiriman_sales` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tracking_user` FOREIGN KEY (`dibuat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;


ALTER TABLE `pesanan`
  ADD CONSTRAINT `fk_pesanan_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);


ALTER TABLE `produk`
  ADD CONSTRAINT `fk_produk_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON UPDATE CASCADE;
COMMIT;

