<?php


require_once __DIR__ . '/admin_layout.php';

$TIPE = ['Telepon', 'WhatsApp', 'Email', 'Tatap Muka', 'Catatan'];
$LEVEL = ['Bronze', 'Silver', 'Gold', 'Platinum'];
$SEGMEN = ['Baru', 'Aktif', 'Setia', 'Berisiko'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $kembali = 'crm.php?' . http_build_query([
        'q' => $_POST['q'] ?? '',
        'level' => $_POST['level'] ?? '',
        'segmen' => $_POST['segmen'] ?? '',
        'page' => $_POST['page'] ?? '',
    ]);

    if (!admCsrfCek()) {
        admFlashSet('err', 'Sesi formulir tidak valid. Muat ulang halaman.');
        header('Location: ' . $kembali);
        exit;
    }

    $userId = (int) ($_POST['user_id'] ?? 0);
    $tipe = (string) ($_POST['tipe'] ?? '');
    $judul = trim((string) ($_POST['judul'] ?? ''));
    $catatan = trim((string) ($_POST['catatan'] ?? ''));

    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer'");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $ada = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    if (!$ada) {
        admFlashSet('err', 'Pelanggan tidak ditemukan.');
    } elseif (!in_array($tipe, $TIPE, true)) {
        admFlashSet('err', 'Tipe interaksi tidak valid.');
    } elseif ($judul === '' || mb_strlen($judul) > 150) {
        admFlashSet('err', 'Judul wajib diisi (maksimal 150 karakter).');
    } else {
        $adminId = (int) ($_SESSION['user_id'] ?? 0);
        $stmt = $conn->prepare("
            INSERT INTO crm_interaksi (user_id, tipe, judul, catatan, dibuat_oleh)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('isssi', $userId, $tipe, $judul, $catatan, $adminId);
        $stmt->execute();
        $stmt->close();
        admFlashSet('ok', 'Interaksi berhasil dicatat.');
    }

    header('Location: ' . $kembali);
    exit;
}

/* =========================================================
   DATA PELANGGAN + ANALISIS
========================================================= */
$res = $conn->query("
    SELECT u.id, COALESCE(NULLIF(u.full_name, ''), u.username) AS nama, u.email, u.phone, u.city, u.created_at,
           COUNT(CASE WHEN p.status <> 'Dibatalkan' THEN 1 END) AS n_pesanan,
           COALESCE(SUM(CASE WHEN p.status <> 'Dibatalkan' THEN p.total END), 0) AS total_belanja,
           MAX(CASE WHEN p.status <> 'Dibatalkan' THEN p.tanggal_pesanan END) AS terakhir,
           (SELECT COUNT(*) FROM crm_interaksi ci WHERE ci.user_id = u.id) AS n_interaksi
    FROM users u
    LEFT JOIN pesanan p ON p.user_id = u.id
    WHERE u.role = 'customer'
    GROUP BY u.id
");
$semua = [];
$sekarang = time();
while ($r = $res->fetch_assoc()) {
    $r['total_belanja'] = (float) $r['total_belanja'];
    $r['n_pesanan'] = (int) $r['n_pesanan'];
    $r['level'] = ftLevel($r['total_belanja']);
    $r['poin'] = ftPoin($r['total_belanja']);
    $hariSejak = $r['terakhir'] ? (int) floor(($sekarang - strtotime($r['terakhir'])) / 86400) : null;
    $r['hari_sejak'] = $hariSejak;
    if ($r['n_pesanan'] === 0) {
        $r['segmen'] = 'Baru';
    } elseif ($hariSejak > 60) {
        $r['segmen'] = 'Berisiko';
    } elseif ($r['n_pesanan'] >= 3) {
        $r['segmen'] = 'Setia';
    } else {
        $r['segmen'] = 'Aktif';
    }
    $semua[] = $r;
}

/* Ringkasan */
$jumlahLevel = array_fill_keys($LEVEL, 0);
$jumlahSegmen = array_fill_keys($SEGMEN, 0);
$totalSemua = 0;
$pelangganBeli = 0;
foreach ($semua as $r) {
    $jumlahLevel[$r['level']]++;
    $jumlahSegmen[$r['segmen']]++;
    $totalSemua += $r['total_belanja'];
    if ($r['n_pesanan'] > 0) {
        $pelangganBeli++;
    }
}
$rataBelanja = $pelangganBeli > 0 ? $totalSemua / $pelangganBeli : 0;
$totalPelanggan = count($semua);

/* Filter */
$fCari = trim((string) ($_GET['q'] ?? ''));
$fLevel = in_array($_GET['level'] ?? '', $LEVEL, true) ? $_GET['level'] : '';
$fSegmen = in_array($_GET['segmen'] ?? '', $SEGMEN, true) ? $_GET['segmen'] : '';

$daftar = array_values(array_filter($semua, function ($r) use ($fCari, $fLevel, $fSegmen) {
    if ($fLevel !== '' && $r['level'] !== $fLevel) {
        return false;
    }
    if ($fSegmen !== '' && $r['segmen'] !== $fSegmen) {
        return false;
    }
    if ($fCari !== '') {
        $hay = strtolower($r['nama'] . ' ' . $r['email'] . ' ' . $r['phone']);
        if (strpos($hay, strtolower($fCari)) === false) {
            return false;
        }
    }
    return true;
}));
usort($daftar, function ($a, $b) {
    return $b['total_belanja'] <=> $a['total_belanja'];
});

$perHalaman = 15;
$totalHalaman = max(1, (int) ceil(count($daftar) / $perHalaman));
$halaman = min(max(1, (int) ($_GET['page'] ?? 1)), $totalHalaman);
$tampil = array_slice($daftar, ($halaman - 1) * $perHalaman, $perHalaman);

/* Riwayat interaksi untuk modal */
$interaksi = [];
if ($tampil) {
    $ids = implode(',', array_map('intval', array_column($tampil, 'id')));
    $res = $conn->query("
        SELECT ci.user_id, ci.tipe, ci.judul, ci.catatan, ci.created_at,
               COALESCE(NULLIF(a.full_name, ''), a.username, '-') AS petugas
        FROM crm_interaksi ci
        LEFT JOIN users a ON a.id = ci.dibuat_oleh
        WHERE ci.user_id IN ({$ids})
        ORDER BY ci.created_at DESC, ci.id DESC
    ");
    while ($r = $res->fetch_assoc()) {
        if (count($interaksi[$r['user_id']] ?? []) < 10) {
            $interaksi[$r['user_id']][] = $r;
        }
    }
}

function crmUrl($p)
{
    $q = array_filter($p, function ($v) {
        return $v !== '' && $v !== null;
    });
    return 'crm.php' . ($q ? '?' . http_build_query($q) : '');
}

$flash = admFlashGet();
admStart('CRM', 'Segmentasi, tiering, dan riwayat interaksi pelanggan', 'crm.php');
?>

<?php if ($flash) { ?>
    <div class="ad-alert <?= $flash[0] ?>"><?= admE($flash[1]) ?></div>
<?php } ?>

<div class="stats">
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-users"></i></div>
        <div>
            <h3><?= $totalPelanggan ?></h3>
            <p>Total Pelanggan</p><small><i class="fas fa-user-check"></i> <?= $pelangganBeli ?> pernah belanja</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-fire"></i></div>
        <div>
            <h3><?= $jumlahSegmen['Aktif'] + $jumlahSegmen['Setia'] ?></h3>
            <p>Pelanggan Aktif</p><small><i class="fas fa-heart"></i> <?= $jumlahSegmen['Setia'] ?> pelanggan setia</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-triangle-exclamation"></i></div>
        <div>
            <h3><?= $jumlahSegmen['Berisiko'] ?></h3>
            <p>Berisiko Pergi</p><small><i class="fas fa-clock"></i> Tidak order &gt; 60 hari</small>
        </div>
    </div>
    <div class="stat">
        <div class="stat-icon"><i class="fas fa-wallet"></i></div>
        <div>
            <h3><?= admRp($rataBelanja) ?></h3>
            <p>Rata-rata Belanja</p><small><i class="fas fa-chart-simple"></i> Per pelanggan aktif beli</small>
        </div>
    </div>
</div>

<div class="ad-grid-2">
    <div class="panel">
        <div class="panel-header">
            <h2>Segmentasi Level (Tiering)</h2>
        </div>
        <?php foreach ($LEVEL as $lv) {
            $pct = $totalPelanggan > 0 ? ($jumlahLevel[$lv] / $totalPelanggan) * 100 : 0;
        ?>
            <div class="ad-hbar">
                <div class="top"><span><span class="ad-badge <?= strtolower($lv) ?>"><?= $lv ?></span></span><b><?= $jumlahLevel[$lv] ?> pelanggan</b></div>
                <div class="track">
                    <div class="fill" style="width:<?= round($pct) ?>%;"></div>
                </div>
            </div>
        <?php } ?>
        <p class="ad-hint">Bronze &lt; Rp 2 jt &middot; Silver &ge; Rp 2 jt &middot; Gold &ge; Rp 5 jt &middot; Platinum &ge; Rp 10 jt.
            Poin: 1 poin per Rp 10.000 belanja (sama dengan halaman Akun pelanggan).</p>
    </div>

    <div class="panel">
        <div class="panel-header">
            <h2>Analisis Perilaku Pelanggan</h2>
        </div>
        <?php
        $ketSegmen = [
            'Baru' => 'Belum pernah belanja',
            'Aktif' => 'Order dalam 60 hari terakhir',
            'Setia' => '3+ pesanan dan masih aktif',
            'Berisiko' => 'Terakhir order lebih dari 60 hari lalu',
        ];
        $warna = ['Baru' => 'blue', 'Aktif' => '', 'Setia' => 'green', 'Berisiko' => ''];
        foreach ($SEGMEN as $sg) {
            $pct = $totalPelanggan > 0 ? ($jumlahSegmen[$sg] / $totalPelanggan) * 100 : 0;
        ?>
            <div class="ad-hbar">
                <div class="top"><span><span class="ad-badge <?= strtolower($sg) ?>"><?= $sg ?></span>
                        <small style="color:var(--gray);"> <?= $ketSegmen[$sg] ?></small></span><b><?= $jumlahSegmen[$sg] ?></b></div>
                <div class="track">
                    <div class="fill <?= $warna[$sg] ?>" style="width:<?= round($pct) ?>%;"></div>
                </div>
            </div>
        <?php } ?>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h2>Database Pelanggan</h2>
    </div>

    <div class="ad-toolbar">
        <form method="get">
            <input class="ad-input" type="text" name="q" value="<?= admE($fCari) ?>" placeholder="Cari nama / email / telepon">
            <select class="ad-select" name="level">
                <option value="">Semua level</option>
                <?php foreach ($LEVEL as $lv) { ?>
                    <option <?= $fLevel === $lv ? 'selected' : '' ?>><?= $lv ?></option>
                <?php } ?>
            </select>
            <select class="ad-select" name="segmen">
                <option value="">Semua segmen</option>
                <?php foreach ($SEGMEN as $sg) { ?>
                    <option <?= $fSegmen === $sg ? 'selected' : '' ?>><?= $sg ?></option>
                <?php } ?>
            </select>
            <button class="btn" type="submit"><i class="fas fa-filter"></i> Filter</button>
            <?php if ($fCari !== '' || $fLevel !== '' || $fSegmen !== '') { ?>
                <a class="ad-btn-sm" href="crm.php">Reset</a>
            <?php } ?>
        </form>
    </div>

    <?php if (!$tampil) { ?>
        <div class="empty"><i class="fas fa-address-book"></i>
            <h3>Tidak ada pelanggan</h3>
            <p>Tidak ada pelanggan yang cocok dengan filter.</p>
        </div>
    <?php } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead>
                    <tr>
                        <th>Pelanggan</th>
                        <th>Level</th>
                        <th class="num">Poin</th>
                        <th class="num">Pesanan</th>
                        <th class="num">Total Belanja</th>
                        <th>Order Terakhir</th>
                        <th>Segmen</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tampil as $r) { ?>
                        <tr>
                            <td><b><?= admE($r['nama']) ?></b><br><small style="color:var(--gray);"><?= admE($r['email']) ?></small></td>
                            <td><span class="ad-badge <?= strtolower($r['level']) ?>"><?= $r['level'] ?></span></td>
                            <td class="num"><?= number_format($r['poin'], 0, ',', '.') ?></td>
                            <td class="num"><?= $r['n_pesanan'] ?></td>
                            <td class="num"><?= admRp($r['total_belanja']) ?></td>
                            <td><?= $r['terakhir'] ? admTgl($r['terakhir']) . ' <small style="color:var(--gray);">(' . $r['hari_sejak'] . ' hari)</small>' : '-' ?></td>
                            <td><span class="ad-badge <?= strtolower($r['segmen']) ?>"><?= $r['segmen'] ?></span></td>
                            <td>
                                <button class="ad-btn-sm" type="button" onclick="adModal('crm-<?= (int) $r['id'] ?>')">
                                    <i class="fas fa-comments"></i> Interaksi (<?= (int) $r['n_interaksi'] ?>)
                                </button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalHalaman > 1) { ?>
            <div class="ad-toolbar" style="justify-content:center;margin-top:2rem;">
                <?php for ($i = 1; $i <= $totalHalaman; $i++) { ?>
                    <a class="<?= $i === $halaman ? 'btn' : 'ad-btn-sm' ?>"
                        href="<?= crmUrl(['q' => $fCari, 'level' => $fLevel, 'segmen' => $fSegmen, 'page' => $i > 1 ? $i : '']) ?>"><?= $i ?></a>
                <?php } ?>
            </div>
        <?php } ?>
    <?php } ?>
</div>

<?php foreach ($tampil as $r) { ?>
    <div class="ad-modal" id="crm-<?= (int) $r['id'] ?>">
        <div class="ad-modal-box">
            <div class="ad-modal-head">
                <h2><?= admE($r['nama']) ?></h2>
                <button class="ad-modal-close" type="button" onclick="adModal('crm-<?= (int) $r['id'] ?>', false)">&times;</button>
            </div>

            <dl class="ad-kv">
                <dt>Level / Poin</dt>
                <dd><span class="ad-badge <?= strtolower($r['level']) ?>"><?= $r['level'] ?></span> &middot; <?= number_format($r['poin'], 0, ',', '.') ?> poin</dd>
                <dt>Kontak</dt>
                <dd><?= admE($r['email']) ?><?= $r['phone'] ? ' &middot; ' . admE($r['phone']) : '' ?></dd>
                <dt>Kota</dt>
                <dd><?= admE($r['city'] ?: '-') ?></dd>
                <dt>Bergabung</dt>
                <dd><?= admTgl($r['created_at']) ?></dd>
                <dt>Total belanja</dt>
                <dd><?= admRp($r['total_belanja']) ?> (<?= $r['n_pesanan'] ?> pesanan)</dd>
                <dt>Segmen</dt>
                <dd><span class="ad-badge <?= strtolower($r['segmen']) ?>"><?= $r['segmen'] ?></span></dd>
            </dl>

            <h3 style="font-size:1.6rem;margin-bottom:1.2rem;">Riwayat Interaksi</h3>
            <?php if (empty($interaksi[$r['id']])) { ?>
                <p class="ad-hint" style="margin-bottom:2rem;">Belum ada interaksi tercatat.</p>
            <?php } else { ?>
                <div style="margin-bottom:2.2rem;">
                    <?php foreach ($interaksi[$r['id']] as $it) { ?>
                        <div style="border-left:.3rem solid var(--orange);padding:.6rem 1.4rem;margin-bottom:1.2rem;">
                            <div style="font-size:1.35rem;"><b><?= admE($it['judul']) ?></b>
                                <span class="ad-badge aktif" style="margin-left:.6rem;"><?= admE($it['tipe']) ?></span>
                            </div>
                            <?php if ($it['catatan']) { ?>
                                <div style="font-size:1.3rem;margin-top:.4rem;"><?= nl2br(admE($it['catatan'])) ?></div>
                            <?php } ?>
                            <div class="ad-hint"><?= admTgl($it['created_at'], true) ?> &middot; <?= admE($it['petugas']) ?></div>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>

            <h3 style="font-size:1.6rem;margin-bottom:1.2rem;">Catat Interaksi Baru</h3>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
                <input type="hidden" name="user_id" value="<?= (int) $r['id'] ?>">
                <input type="hidden" name="q" value="<?= admE($fCari) ?>">
                <input type="hidden" name="level" value="<?= admE($fLevel) ?>">
                <input type="hidden" name="segmen" value="<?= admE($fSegmen) ?>">
                <input type="hidden" name="page" value="<?= $halaman > 1 ? $halaman : '' ?>">

                <div class="ad-field">
                    <label>Tipe</label>
                    <select class="ad-select" name="tipe">
                        <?php foreach ($TIPE as $t) { ?>
                            <option><?= $t ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="ad-field">
                    <label>Judul</label>
                    <input class="ad-input" type="text" name="judul" maxlength="150" required placeholder="Contoh: Follow-up promo akhir tahun">
                </div>
                <div class="ad-field">
                    <label>Catatan</label>
                    <textarea class="ad-textarea" name="catatan" placeholder="Isi pembicaraan atau tindak lanjut..."></textarea>
                </div>
                <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Simpan Interaksi</button>
            </form>
        </div>
    </div>
<?php } ?>

<?php admEnd(); ?>
