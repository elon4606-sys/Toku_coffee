<?php



require_once __DIR__ . '/admin_layout.php';

$KATEGORI = ['Cerita Kopi', 'Edukasi Kopi', 'Tips & Trik', 'Promo & Info', 'Berita'];

function buatSlug($conn, $judul, $abaikanId = 0)
{
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $judul), '-'));
    if ($slug === '') {
        $slug = 'artikel';
    }
    $slug = substr($slug, 0, 180);
    $kandidat = $slug;
    $n = 2;
    while (true) {
        $stmt = $conn->prepare("SELECT id FROM artikel WHERE slug = ? AND id <> ? LIMIT 1");
        $stmt->bind_param('si', $kandidat, $abaikanId);
        $stmt->execute();
        $ada = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if (!$ada) {
            return $kandidat;
        }
        $kandidat = $slug . '-' . $n++;
    }
}

/* Daftar gambar yang tersedia untuk saran */
$gambarTersedia = [];
foreach (['image', 'upload'] as $dir) {
    foreach (glob(__DIR__ . '/' . $dir . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [] as $f) {
        $gambarTersedia[] = $dir . '/' . basename($f);
    }
}

/* =========================================================
   AKSI
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!admCsrfCek()) {
        admFlashSet('err', 'Sesi formulir tidak valid. Muat ulang halaman.');
        header('Location: blog_admin.php');
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($aksi === 'hapus') {
        $stmt = $conn->prepare("DELETE FROM artikel WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        admFlashSet('ok', 'Artikel dihapus.');
    } elseif ($aksi === 'toggle') {
        $stmt = $conn->prepare("UPDATE artikel SET status = IF(status = 'terbit', 'draft', 'terbit') WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        admFlashSet('ok', 'Status artikel diperbarui.');
    } elseif ($aksi === 'simpan') {
        $judul = trim((string) ($_POST['judul'] ?? ''));
        $kategori = trim((string) ($_POST['kategori'] ?? ''));
        $ringkasan = trim((string) ($_POST['ringkasan'] ?? ''));
        $isi = trim((string) ($_POST['isi'] ?? ''));
        $gambar = trim((string) ($_POST['gambar'] ?? ''));
        $penulis = trim((string) ($_POST['penulis'] ?? '')) ?: 'Tim Toku Coffee';
        $status = ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'terbit';
        $tglIn = (string) ($_POST['tanggal'] ?? '');
        $tgl = date('Y-m-d H:i:s', strtotime($tglIn) ?: time());

        if ($judul === '' || mb_strlen($judul) > 200) {
            admFlashSet('err', 'Judul wajib diisi (maksimal 200 karakter).');
        } elseif ($kategori === '' || mb_strlen($kategori) > 60) {
            admFlashSet('err', 'Kategori wajib diisi (maksimal 60 karakter).');
        } elseif ($isi === '') {
            admFlashSet('err', 'Isi artikel wajib diisi.');
        } elseif (mb_strlen($ringkasan) > 400) {
            admFlashSet('err', 'Ringkasan maksimal 400 karakter.');
        } elseif ($gambar !== '' && !preg_match('#^(https?://|[A-Za-z0-9_\-./]+$)#', $gambar)) {
            admFlashSet('err', 'Alamat gambar tidak valid.');
        } else {
            if ($ringkasan === '') {
                $ringkasan = mb_substr(preg_replace('/\s+/', ' ', $isi), 0, 160);
            }
            if ($id > 0) {
                $stmt = $conn->prepare("
                    UPDATE artikel SET judul = ?, kategori = ?, ringkasan = ?, isi = ?, gambar = ?,
                           penulis = ?, status = ?, tanggal_terbit = ?
                    WHERE id = ?
                ");
                $stmt->bind_param('ssssssssi', $judul, $kategori, $ringkasan, $isi, $gambar, $penulis, $status, $tgl, $id);
                $stmt->execute();
                $stmt->close();
                admFlashSet('ok', 'Artikel diperbarui.');
            } else {
                $slug = buatSlug($conn, $judul);
                $stmt = $conn->prepare("
                    INSERT INTO artikel (judul, slug, ringkasan, isi, kategori, gambar, penulis, status, tanggal_terbit)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param('sssssssss', $judul, $slug, $ringkasan, $isi, $kategori, $gambar, $penulis, $status, $tgl);
                $stmt->execute();
                $stmt->close();
                admFlashSet('ok', 'Artikel ditambahkan.');
            }
        }
    }

    header('Location: blog_admin.php');
    exit;
}

/* =========================================================
   DATA
========================================================= */
$edit = null;
$editId = (int) ($_GET['edit'] ?? 0);
if ($editId > 0) {
    $stmt = $conn->prepare("SELECT * FROM artikel WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $edit = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$daftar = $conn->query("
    SELECT id, judul, slug, kategori, status, penulis, tanggal_terbit
    FROM artikel ORDER BY tanggal_terbit DESC, id DESC
")->fetch_all(MYSQLI_ASSOC);

$flash = admFlashGet();
admStart('Blog', 'Kelola artikel dan berita Toku Coffee', 'blog_admin.php');
?>

<?php if ($flash) { ?>
    <div class="ad-alert <?= $flash[0] ?>"><?= admE($flash[1]) ?></div>
<?php } ?>

<div class="panel">
    <div class="panel-header">
        <h2><?= $edit ? 'Edit Artikel' : 'Tambah Artikel' ?></h2>
        <?php if ($edit) { ?><a href="blog_admin.php">Batal edit</a><?php } ?>
    </div>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= $edit ? (int) $edit['id'] : 0 ?>">

        <div class="ad-grid-2" style="margin-bottom:0;">
            <div>
                <div class="ad-field">
                    <label>Judul</label>
                    <input class="ad-input" type="text" name="judul" maxlength="200" required value="<?= admE($edit['judul'] ?? '') ?>">
                </div>
                <div class="ad-field">
                    <label>Kategori</label>
                    <input class="ad-input" type="text" name="kategori" list="listKategori" maxlength="60" required
                        value="<?= admE($edit['kategori'] ?? 'Cerita Kopi') ?>">
                    <datalist id="listKategori">
                        <?php foreach ($KATEGORI as $k) { ?><option value="<?= admE($k) ?>"><?php } ?>
                    </datalist>
                </div>
                <div class="ad-field">
                    <label>Gambar (thumbnail)</label>
                    <input class="ad-input" type="text" name="gambar" list="listGambar" placeholder="image/home-bg.jpg atau https://..."
                        value="<?= admE($edit['gambar'] ?? '') ?>">
                    <datalist id="listGambar">
                        <?php foreach ($gambarTersedia as $g) { ?><option value="<?= admE($g) ?>"><?php } ?>
                    </datalist>
                    <div class="ad-hint">Pilih dari gambar yang ada di folder image/ dan upload/, atau isi alamat URL gambar.</div>
                </div>
                <div class="ad-field">
                    <label>Penulis</label>
                    <input class="ad-input" type="text" name="penulis" maxlength="100" value="<?= admE($edit['penulis'] ?? 'Tim Toku Coffee') ?>">
                </div>
                <div class="ad-field">
                    <label>Tanggal Terbit</label>
                    <input class="ad-input" type="datetime-local" name="tanggal"
                        value="<?= date('Y-m-d\TH:i', strtotime($edit['tanggal_terbit'] ?? 'now')) ?>">
                </div>
                <div class="ad-field">
                    <label>Status</label>
                    <select class="ad-select" name="status">
                        <option value="terbit" <?= ($edit['status'] ?? 'terbit') === 'terbit' ? 'selected' : '' ?>>Terbit</option>
                        <option value="draft" <?= ($edit['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft (tidak tampil)</option>
                    </select>
                </div>
            </div>
            <div>
                <div class="ad-field">
                    <label>Ringkasan</label>
                    <textarea class="ad-textarea" name="ringkasan" maxlength="400" style="min-height:8rem;"
                        placeholder="Kosongkan untuk dibuat otomatis dari isi artikel"><?= admE($edit['ringkasan'] ?? '') ?></textarea>
                </div>
                <div class="ad-field">
                    <label>Isi Artikel</label>
                    <textarea class="ad-textarea" name="isi" required style="min-height:26rem;"><?= admE($edit['isi'] ?? '') ?></textarea>
                    <div class="ad-hint">Pisahkan paragraf dengan satu baris kosong.</div>
                </div>
            </div>
        </div>

        <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> <?= $edit ? 'Simpan Perubahan' : 'Tambah Artikel' ?></button>
    </form>
</div>

<div class="panel">
    <div class="panel-header"><h2>Daftar Artikel (<?= count($daftar) ?>)</h2></div>
    <?php if (!$daftar) { ?>
        <div class="empty"><i class="fas fa-newspaper"></i><h3>Belum ada artikel</h3><p>Tambahkan artikel pertama melalui formulir di atas.</p></div>
    <?php } else { ?>
        <div class="table-wrapper">
            <table class="ad-table">
                <thead><tr><th>Judul</th><th>Kategori</th><th>Penulis</th><th>Tanggal</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($daftar as $a) { ?>
                        <tr>
                            <td class="wrap"><b><?= admE($a['judul']) ?></b></td>
                            <td><?= admE($a['kategori']) ?></td>
                            <td><?= admE($a['penulis']) ?></td>
                            <td><?= admTgl($a['tanggal_terbit']) ?></td>
                            <td><span class="ad-badge <?= $a['status'] ?>"><?= $a['status'] === 'terbit' ? 'Terbit' : 'Draft' ?></span></td>
                            <td>
                                <div style="display:flex;gap:.6rem;flex-wrap:wrap;">
                                    <a class="ad-btn-sm" href="pelanggan/blog.php?slug=<?= urlencode($a['slug']) ?>" target="_blank"><i class="fas fa-eye"></i></a>
                                    <a class="ad-btn-sm" href="blog_admin.php?edit=<?= (int) $a['id'] ?>"><i class="fas fa-pen"></i></a>
                                    <form method="post">
                                        <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
                                        <input type="hidden" name="aksi" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                        <button class="ad-btn-sm" type="submit"><?= $a['status'] === 'terbit' ? 'Jadikan Draft' : 'Terbitkan' ?></button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Hapus artikel ini?');">
                                        <input type="hidden" name="csrf" value="<?= admE(admCsrf()) ?>">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                        <button class="ad-btn-sm danger" type="submit"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>

<?php admEnd(); ?>
