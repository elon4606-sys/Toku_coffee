<?php



require_once __DIR__ . '/partials/layout.php';


function blogGambar($g)
{
    $g = trim((string) $g);

    if ($g === '') {
        return '';
    }

    if (
        strpos($g, 'http://') === 0 ||
        strpos($g, 'https://') === 0
    ) {
        return $g;
    }

    if (strpos($g, '../') === 0) {
        return $g;
    }

    return '../upload/' . basename($g);
}
function blogMenitBaca($panjang)
{
    return max(1, (int) ceil(((int) $panjang) / 1000));
}

function blogUrl($params)
{
    $params = array_filter($params, function ($v) {
        return $v !== '' && $v !== null && $v !== 1;
    });
    return 'blog.php' . ($params ? '?' . http_build_query($params) : '');
}

function blogImg($src, $alt, $lazy = true)
{
    $s = blogGambar($src);
    if ($s === '') {
        return '';
    }
    return '<img src="' . tkE($s) . '" alt="' . tkE($alt) . '"' . ($lazy ? ' loading="lazy"' : '')
        . ' onerror="this.style.display=\'none\'">';
}

function blogKartu($a)
{
?>
    <a class="bl-card" href="blog.php?slug=<?= urlencode($a['slug']) ?>">
        <div class="thumb">
            <?= blogImg($a['gambar'], $a['judul']) ?>
            <span class="cat"><?= tkE($a['kategori']) ?></span>
        </div>
        <div class="body">
            <div class="bl-meta">
                <span><i class="far fa-calendar"></i><?= tkTanggal($a['tanggal_terbit']) ?></span>
                <span><i class="far fa-clock"></i><?= blogMenitBaca($a['panjang']) ?> menit baca</span>
            </div>
            <h3><?= tkE($a['judul']) ?></h3>
            <p class="bl-excerpt"><?= tkE($a['ringkasan']) ?></p>
            <span class="bl-more">Baca selengkapnya <i class="fas fa-arrow-right"></i></span>
        </div>
    </a>
<?php
}

function blogPager($halaman, $total, $params)
{
    if ($total <= 1) {
        return;
    }
    $nomor = [1];
    for ($i = $halaman - 1; $i <= $halaman + 1; $i++) {
        if ($i > 1 && $i < $total) {
            $nomor[] = $i;
        }
    }
    $nomor[] = $total;
    $nomor = array_values(array_unique($nomor));
?>
    <nav class="tk-pager" aria-label="Navigasi halaman">
        <?php if ($halaman > 1) { ?>
            <a href="<?= blogUrl($params + ['page' => $halaman - 1]) ?>" aria-label="Sebelumnya"><i class="fas fa-chevron-left"></i></a>
        <?php } else { ?>
            <span class="off"><i class="fas fa-chevron-left"></i></span>
        <?php } ?>

        <?php $prev = 0;
        foreach ($nomor as $n) {
            if ($n - $prev > 1) { ?>
                <span class="off">&hellip;</span>
            <?php }
            if ($n === $halaman) { ?>
                <span class="cur"><?= $n ?></span>
            <?php } else { ?>
                <a href="<?= blogUrl($params + ['page' => $n]) ?>"><?= $n ?></a>
        <?php }
            $prev = $n;
        } ?>

        <?php if ($halaman < $total) { ?>
            <a href="<?= blogUrl($params + ['page' => $halaman + 1]) ?>" aria-label="Berikutnya"><i class="fas fa-chevron-right"></i></a>
        <?php } else { ?>
            <span class="off"><i class="fas fa-chevron-right"></i></span>
        <?php } ?>
    </nav>
<?php
}

function blogCta()
{
?>
    <div class="tk-cta">
        <h2>Tertarik Mencoba Racikan Kami?</h2>
        <p>Pilih menu favoritmu, lalu pesan untuk Take Away atau Delivery.</p>
        <a class="tk-btn" href="index.php#menu"><i class="fas fa-mug-hot"></i> Lihat Menu</a>
        <a class="tk-btn ghost" href="sales-promo.php"><i class="fas fa-tags"></i> Lihat Promo</a>
    </div>
    <?php
}

$slug = trim((string) ($_GET['slug'] ?? ''));

if ($slug !== '') {

    $stmt = $conn->prepare("
        SELECT id, judul, slug, ringkasan, isi, kategori, gambar, penulis, tanggal_terbit,
               CHAR_LENGTH(isi) AS panjang
        FROM artikel
        WHERE slug = ? AND status = 'terbit'
        LIMIT 1
    ");
    $stmt->bind_param('s', $slug);
    $stmt->execute();
    $artikel = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$artikel) {
        http_response_code(404);
        tkStart('Artikel Tidak Ditemukan', 'blog');
    ?>
        <section class="tk-page">
            <div class="tk-narrow">
                <div class="tk-empty">
                    <i class="fas fa-newspaper"></i>
                    <h3>Artikel tidak ditemukan</h3>
                    <p>Artikel yang kamu cari tidak tersedia atau sudah dihapus.</p>
                    <a class="tk-btn" href="blog.php"><i class="fas fa-arrow-left"></i> Kembali ke Blog</a>
                </div>
            </div>
        </section>
    <?php
        tkEnd();
        exit;
    }

    $terkait = [];
    $idArtikel = (int) $artikel['id'];
    $kat = $artikel['kategori'];
    $stmt = $conn->prepare("
        SELECT judul, slug, ringkasan, kategori, gambar, tanggal_terbit, CHAR_LENGTH(isi) AS panjang
        FROM artikel
        WHERE status = 'terbit' AND id <> ?
        ORDER BY (kategori = ?) DESC, tanggal_terbit DESC
        LIMIT 3
    ");
    $stmt->bind_param('is', $idArtikel, $kat);
    $stmt->execute();
    $terkait = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $paragraf = preg_split("/\n{2,}/", trim(str_replace("\r", '', $artikel['isi'])));

    $skema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $path = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/pelanggan/blog.php'), '?');
    $urlArtikel = $skema . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $path . '?slug=' . urlencode($artikel['slug']);
    $teksShare = $artikel['judul'] . ' - Toku Coffee ' . $urlArtikel;

    tkStart($artikel['judul'], 'blog', (string) $artikel['ringkasan']);
    ?>

    <section class="tk-page">
        <div class="tk-wrap">

            <nav class="bl-crumb" aria-label="Breadcrumb">
                <a href="index.php">Beranda</a><i class="fas fa-chevron-right sep"></i>
                <a href="blog.php">Blog</a><i class="fas fa-chevron-right sep"></i>
                <a href="<?= blogUrl(['kategori' => $artikel['kategori']]) ?>"><?= tkE($artikel['kategori']) ?></a>
            </nav>

            <article class="bl-article">
                <header class="bl-head">
                    <span class="bl-tag"><i class="fas fa-mug-hot"></i> <?= tkE($artikel['kategori']) ?></span>
                    <h1><?= tkE($artikel['judul']) ?></h1>
                    <div class="bl-meta">
                        <span><i class="far fa-calendar"></i><?= tkTanggal($artikel['tanggal_terbit']) ?></span>
                        <span><i class="far fa-user"></i><?= tkE($artikel['penulis']) ?></span>
                        <span><i class="far fa-clock"></i><?= blogMenitBaca($artikel['panjang']) ?> menit baca</span>
                    </div>
                </header>

                <?php if (blogGambar($artikel['gambar']) !== '') { ?>
                    <div class="bl-cover"><?= blogImg($artikel['gambar'], $artikel['judul'], false) ?></div>
                <?php } else { ?>
                    <div style="height:3rem;"></div>
                <?php } ?>

                <div class="bl-content">
                    <?php foreach ($paragraf as $p) { ?>
                        <p><?= nl2br(tkE($p)) ?></p>
                    <?php } ?>
                </div>

                <div class="bl-share">
                    <strong><i class="fas fa-share-nodes" style="color:#a87942;margin-right:.7rem;"></i>Bagikan artikel ini</strong>
                    <div class="acts">
                        <button type="button" class="tk-btn ghost sm" id="salinTautan" data-url="<?= tkE($urlArtikel) ?>">
                            <i class="far fa-copy"></i> <span>Salin Tautan</span>
                        </button>
                        <a class="tk-btn sm" target="_blank" rel="noopener"
                            href="https://wa.me/?text=<?= rawurlencode($teksShare) ?>">
                            <i class="fab fa-whatsapp"></i> WhatsApp
                        </a>
                    </div>
                </div>
            </article>

            <?php if ($terkait) { ?>
                <div class="bl-related">
                    <h2>Artikel <span>Lainnya</span></h2>
                    <div class="bl-grid">
                        <?php foreach ($terkait as $t) {
                            blogKartu($t);
                        } ?>
                    </div>
                </div>
            <?php } ?>

            <p style="text-align:center;margin-top:3.5rem;">
                <a class="tk-btn ghost" href="blog.php"><i class="fas fa-arrow-left"></i> Kembali ke Semua Artikel</a>
            </p>

            <?php blogCta(); ?>
        </div>
    </section>

    <script>
        (function() {
            var btn = document.getElementById('salinTautan');
            if (!btn) return;
            btn.addEventListener('click', function() {
                var url = btn.getAttribute('data-url');
                var label = btn.querySelector('span');

                function selesai() {
                    label.textContent = 'Tautan Tersalin';
                    setTimeout(function() {
                        label.textContent = 'Salin Tautan';
                    }, 2000);
                }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(url).then(selesai);
                } else {
                    var t = document.createElement('textarea');
                    t.value = url;
                    document.body.appendChild(t);
                    t.select();
                    try {
                        document.execCommand('copy');
                        selesai();
                    } catch (e) {}
                    document.body.removeChild(t);
                }
            });
        })();
    </script>

<?php
    tkEnd();
    exit;
}

/* =========================================================
   DAFTAR ARTIKEL
========================================================= */
$perHalaman = 6;
$kategori = trim((string) ($_GET['kategori'] ?? ''));
$cari = trim((string) ($_GET['q'] ?? ''));
$halaman = max(1, (int) ($_GET['page'] ?? 1));
$tanpaFilter = ($kategori === '' && $cari === '');

/* Artikel unggulan = terbaru, hanya pada tampilan tanpa filter */
$unggulan = null;
if ($tanpaFilter) {
    $r = $conn->query("
        SELECT id, judul, slug, ringkasan, kategori, gambar, penulis, tanggal_terbit, CHAR_LENGTH(isi) AS panjang
        FROM artikel WHERE status = 'terbit'
        ORDER BY tanggal_terbit DESC, id DESC LIMIT 1
    ");
    $unggulan = $r ? $r->fetch_assoc() : null;
}

$where = "status = 'terbit'";
$types = '';
$vals = [];
if ($unggulan) {
    $where .= ' AND id <> ?';
    $types .= 'i';
    $vals[] = (int) $unggulan['id'];
}
if ($kategori !== '') {
    $where .= ' AND kategori = ?';
    $types .= 's';
    $vals[] = $kategori;
}
if ($cari !== '') {
    $where .= ' AND (judul LIKE ? OR ringkasan LIKE ? OR isi LIKE ?)';
    $types .= 'sss';
    $like = '%' . $cari . '%';
    array_push($vals, $like, $like, $like);
}

$stmt = $conn->prepare("SELECT COUNT(*) c FROM artikel WHERE {$where}");
if ($types !== '') {
    $stmt->bind_param($types, ...$vals);
}
$stmt->execute();
$total = (int) $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$totalHalaman = max(1, (int) ceil($total / $perHalaman));
$halaman = min($halaman, $totalHalaman);
$offset = ($halaman - 1) * $perHalaman;

$stmt = $conn->prepare("
    SELECT judul, slug, ringkasan, kategori, gambar, penulis, tanggal_terbit, CHAR_LENGTH(isi) AS panjang
    FROM artikel
    WHERE {$where}
    ORDER BY tanggal_terbit DESC, id DESC
    LIMIT {$perHalaman} OFFSET {$offset}
");
if ($types !== '') {
    $stmt->bind_param($types, ...$vals);
}
$stmt->execute();
$daftar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Kategori + jumlah artikel */
$kategoriList = [];
$semuaJumlah = 0;
$res = $conn->query("SELECT kategori, COUNT(*) n FROM artikel WHERE status = 'terbit' GROUP BY kategori ORDER BY kategori");
while ($res && ($r = $res->fetch_assoc())) {
    $kategoriList[] = $r;
    $semuaJumlah += (int) $r['n'];
}

$paramFilter = ['kategori' => $kategori, 'q' => $cari];

tkStart('Blog', 'blog', 'Cerita, edukasi, tips, dan kabar terbaru seputar kopi dari Toku Coffee.');
?>

<section class="tk-page">
    <div class="tk-wrap">

        <div class="tk-heading">
            <span class="label"><i class="fas fa-newspaper"></i> Blog &amp; Berita</span>
            <h1>Cerita <span>Kopi</span> Toku</h1>
            <p>Edukasi, tips menyeduh, kisah di balik racikan kami, dan kabar terbaru dari Toku Coffee.</p>
        </div>

        <form method="get" class="tk-search" role="search">
            <?php if ($kategori !== '') { ?>
                <input type="hidden" name="kategori" value="<?= tkE($kategori) ?>">
            <?php } ?>
            <i class="fas fa-search"></i>
            <input type="text" name="q" value="<?= tkE($cari) ?>" placeholder="Cari artikel yang ingin kamu baca..." maxlength="80">
            <button type="submit">Cari</button>
        </form>

        <div class="tk-chips">
            <a class="tk-chip <?= $kategori === '' ? 'active' : '' ?>" href="<?= blogUrl(['q' => $cari]) ?>">
                Semua<em><?= $semuaJumlah ?></em>
            </a>
            <?php foreach ($kategoriList as $k) { ?>
                <a class="tk-chip <?= $kategori === $k['kategori'] ? 'active' : '' ?>"
                    href="<?= blogUrl(['kategori' => $k['kategori'], 'q' => $cari]) ?>">
                    <?= tkE($k['kategori']) ?><em><?= (int) $k['n'] ?></em>
                </a>
            <?php } ?>
        </div>

        <?php if (!$tanpaFilter) { ?>
            <div class="bl-info">
                <span>
                    <?= $total ?> artikel ditemukan
                    <?= $cari !== '' ? 'untuk &ldquo;' . tkE($cari) . '&rdquo;' : '' ?>
                    <?= $kategori !== '' ? 'di kategori <b>' . tkE($kategori) . '</b>' : '' ?>
                </span>
                <a href="blog.php"><i class="fas fa-xmark"></i> Hapus filter</a>
            </div>
        <?php } ?>

        <?php if ($unggulan && $halaman === 1) { ?>
            <a class="bl-featured" href="blog.php?slug=<?= urlencode($unggulan['slug']) ?>">
                <div class="media"><?= blogImg($unggulan['gambar'], $unggulan['judul'], false) ?></div>
                <div class="body">
                    <span class="bl-tag dark"><i class="fas fa-star"></i> Artikel Terbaru</span>
                    <div class="bl-meta">
                        <span><i class="fas fa-tag"></i><?= tkE($unggulan['kategori']) ?></span>
                        <span><i class="far fa-calendar"></i><?= tkTanggal($unggulan['tanggal_terbit']) ?></span>
                        <span><i class="far fa-clock"></i><?= blogMenitBaca($unggulan['panjang']) ?> menit baca</span>
                    </div>
                    <h2><?= tkE($unggulan['judul']) ?></h2>
                    <p class="bl-excerpt"><?= tkE($unggulan['ringkasan']) ?></p>
                    <span class="bl-more">Baca artikel <i class="fas fa-arrow-right"></i></span>
                </div>
            </a>
        <?php } ?>

        <?php if (!$daftar && !($unggulan && $halaman === 1)) { ?>
            <div class="tk-empty">
                <i class="fas fa-newspaper"></i>
                <h3>Belum ada artikel</h3>
                <p>Tidak ada artikel yang cocok dengan pencarianmu. Coba kata kunci lain.</p>
                <a class="tk-btn" href="blog.php">Lihat Semua Artikel</a>
            </div>
        <?php } elseif ($daftar) { ?>
            <div class="bl-grid">
                <?php foreach ($daftar as $a) {
                    blogKartu($a);
                } ?>
            </div>
            <?php blogPager($halaman, $totalHalaman, $paramFilter); ?>
        <?php } ?>

        <?php blogCta(); ?>
    </div>
</section>

<?php tkEnd(); ?>
