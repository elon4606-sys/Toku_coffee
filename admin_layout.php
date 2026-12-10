<?php
require_once __DIR__ . '/config/fitur_tambahan.php';
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/config/session.php';
requireRole(['admin', 'staff']);

if (!function_exists('admE')) {

    function admE($v)
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    function admRp($angka)
    {
        return 'Rp ' . number_format((float) $angka, 0, ',', '.');
    }

    function admTgl($tgl, $dengan_jam = false)
    {
        $t = strtotime((string) $tgl);
        if (!$t) {
            return '-';
        }
        return date($dengan_jam ? 'd/m/Y H:i' : 'd/m/Y', $t);
    }

    function admCsrf()
    {
        if (empty($_SESSION['adm_csrf'])) {
            $_SESSION['adm_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['adm_csrf'];
    }

    function admCsrfCek()
    {
        return hash_equals($_SESSION['adm_csrf'] ?? '', (string) ($_POST['csrf'] ?? ''));
    }

    function admFlashSet($tipe, $pesan)
    {
        $_SESSION['adm_flash'] = [$tipe, $pesan];
    }

    function admFlashGet()
    {
        $f = $_SESSION['adm_flash'] ?? null;
        unset($_SESSION['adm_flash']);
        return $f;
    }

    function admStart($judul, $subjudul, $aktif)
    {
        $namaUser = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'Admin ERP');
        $roleUser = $_SESSION['role'] ?? 'Administrator';
        $avatarName = urlencode($namaUser);

        $menu = [
            'Menu Utama' => [
                ['dashboar.php', 'fa-chart-pie', 'Dashboard'],
                ['orders.php', 'fa-shopping-bag', 'Pesanan'],
                ['produk/products.php', 'fa-box', 'Produk'],
                ['bahan_baku.php', 'fa-boxes-packing', 'Bahan Baku'],
                ['customers.php', 'fa-users', 'Pelanggan'],
                ['sales.php', 'fa-truck-fast', 'Pengiriman'],
                ['returns.php', 'fa-rotate-left', 'Retur & Penukaran'],
            ],
            'Manajemen' => [
                ['inventory.php', 'fa-warehouse', 'Inventory'],
                ['suppliers.php', 'fa-truck', 'Supplier'],
                ['finance.php', 'fa-wallet', 'Keuangan'],
                ['laporan_keuangan.php', 'fa-scale-balanced', 'Laporan Keuangan'],
                ['reports.php', 'fa-file-lines', 'Laporan'],
                ['crm.php', 'fa-address-book', 'CRM'],
                ['analitik.php', 'fa-chart-line', 'Analitik'],
                ['blog_admin.php', 'fa-newspaper', 'Blog'],
            ],
        ];
?>
        <!DOCTYPE html>
        <html lang="id">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?= admE($judul) ?> - Toku Coffee ERP</title>
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@100;300;400;500;600&display=swap" rel="stylesheet">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
            <link rel="stylesheet" href="css/admin-tambahan.css">
        </head>

        <body>

            <aside class="sidebar" id="sidebar">
                <a href="dashboar.php" class="logo">
                    <i class="fas fa-mug-hot"></i>
                    TOKU COFFEE
                </a>

                <?php $i = 0;
                foreach ($menu as $judulMenu => $items) { ?>
                    <div class="menu-title" <?= $i > 0 ? 'style="margin-top:2rem;"' : '' ?>><?= admE($judulMenu) ?></div>
                    <?php foreach ($items as $m) { ?>
                        <a href="<?= $m[0] ?>" <?= $m[0] === $aktif ? 'class="active"' : '' ?>>
                            <i class="fas <?= $m[1] ?>"></i>
                            <?= admE($m[2]) ?>
                        </a>
                    <?php } ?>
                <?php $i++;
                } ?>

                <div class="menu-title" style="margin-top:2rem;">Sistem</div>
                <a href="settings.php"><i class="fas fa-gear"></i> Pengaturan</a>

                <div class="menu-title" style="margin-top:2rem;">Akun</div>
                <a href="login/logout.php" class="logout-menu"
                    onclick="return confirm('Apakah Anda yakin ingin keluar dari sistem?');">
                    <i class="fas fa-right-from-bracket"></i> Logout
                </a>
            </aside>

            <main class="main">

                <header class="topbar">
                    <div class="topbar-left">
                        <i class="fas fa-bars" id="menu-btn"></i>
                        <div class="page-title">
                            <h2><?= admE($judul) ?></h2>
                            <p><?= admE($subjudul) ?></p>
                        </div>
                    </div>
                    <div class="topbar-right">
                        <div class="profile">
                            <img src="https://ui-avatars.com/api/?name=<?= $avatarName ?>&background=443&color=fff" alt="Profile">
                            <div class="profile-info">
                                <h4><?= admE($namaUser) ?></h4>
                                <p><?= admE(ucfirst($roleUser)) ?></p>
                            </div>
                        </div>
                    </div>
                </header>

                <section class="content">
                <?php
            }

            function admEnd()
            {
                ?>
                </section>
            </main>

            <script>
                (function() {
                    var btn = document.getElementById('menu-btn');
                    var sb = document.getElementById('sidebar');
                    if (btn && sb) {
                        btn.addEventListener('click', function(e) {
                            e.stopPropagation();
                            sb.classList.toggle('active');
                        });
                        document.addEventListener('click', function(e) {
                            if (window.innerWidth <= 992 && !sb.contains(e.target) && e.target !== btn) {
                                sb.classList.remove('active');
                            }
                        });
                    }
                    document.querySelectorAll('.ad-modal').forEach(function(m) {
                        m.addEventListener('click', function(e) {
                            if (e.target === m) {
                                m.classList.remove('active');
                            }
                        });
                    });
                })();

                function adModal(id, tampil) {
                    var m = document.getElementById(id);
                    if (m) {
                        m.classList.toggle('active', tampil !== false);
                    }
                }
            </script>
        </body>

        </html>
<?php
            }
        }
