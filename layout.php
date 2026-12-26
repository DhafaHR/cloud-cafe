<?php
/** Template bersama: header (navbar) dan footer (penanda server). */

function logo_svg(int $size = 30): string
{
    // Cangkir kopi dengan uap berbentuk awan.
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 48 48" aria-hidden="true">'
        . '<path d="M15 16.5a5.5 5.5 0 015.6-5.4 7.2 7.2 0 0113.6 2.2 4.4 4.4 0 01-.9 8.7H16.4a3.9 3.9 0 01-1.4-5.5z" fill="#d9c4a0"/>'
        . '<path d="M9 26h28v5.5C37 38.4 31.4 44 24.5 44h-3C14.6 44 9 38.4 9 31.5V26z" fill="#f4f2ec"/>'
        . '<path d="M37 28.5h2a4.5 4.5 0 010 9h-2.6" fill="none" stroke="#f4f2ec" stroke-width="3" stroke-linecap="round"/>'
        . '</svg>';
}

function render_header(string $judul, string $aktif = ''): void
{
    if (sudah_login()) {
        $menu = ['pesan.php' => 'Menu', 'pesanan.php' => 'Pesanan saya'];
        if (barista()) {
            $menu['menu.php'] = 'Kelola menu';
        }
        $menu['tim.php'] = 'Tim';
    } else {
        $menu = ['index.php' => 'Beranda', 'index.php#tim' => 'Tim', 'login.php' => 'Masuk'];
        if (!buat_akun_terkunci()) {
            $menu['buat_akun.php'] = 'Daftar';
        }
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($judul) ?> · Cloud Café</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>☕</text></svg>">
    <link rel="preload" href="assets/fonts/bricolage-grotesque.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= asset('assets/style.css') ?>">
</head>
<body>
<header class="nav">
    <div class="wrap nav-inner">
        <a class="brand" href="<?= sudah_login() ? 'pesan.php' : 'index.php' ?>"><?= logo_svg() ?><span>Cloud Café</span></a>
        <input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Buka menu navigasi">
        <label for="nav-toggle" class="nav-burger" aria-hidden="true"><span></span></label>
        <nav class="nav-links" aria-label="Navigasi utama">
            <?php foreach ($menu as $href => $label): ?>
                <a href="<?= $href ?>" class="<?= $aktif === $href ? 'aktif' : '' ?>" <?= $aktif === $href ? 'aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
            <?php if (sudah_login()): ?>
                <form method="post" action="logout.php" class="nav-logout">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm">Keluar</button>
                </form>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="wrap konten">
    <?php foreach (ambil_flash() as $f): ?>
        <div class="alert alert-<?= e($f['tipe']) ?>" role="status"><?= e($f['pesan']) ?></div>
    <?php endforeach; ?>
<?php
}

function render_footer(string $scriptTambahan = ''): void
{
    ?>
</main>
<footer class="footer">
    <div class="wrap footer-inner">
        <div class="server-badge server-<?= e(SERVER_ID) ?>" title="Web server yang melayani halaman ini">
            <span class="titik"></span> Dilayani oleh <b>Barista <?= e(SERVER_ID) ?></b>
        </div>
        <div class="footer-link">
            <span>Cloud Café, tugas besar Komputasi Awan <?= date('Y') ?></span>
            <?php if (sudah_login()): ?><a href="statistik.php">Info server</a><?php endif; ?>
        </div>
    </div>
</footer>
<?= $scriptTambahan ?>
</body>
</html>
<?php
}

/** Ambil anggota tim dari tabel `anggota` (array kosong bila gagal). */
function ambil_anggota(): array
{
    try {
        return db()->query('SELECT nama, nim, peran_cafe, peran_cloud FROM anggota ORDER BY id')->fetchAll();
    } catch (PDOException $ex) {
        return [];
    }
}

/** Kartu foto anggota tim; dipakai di beranda dan tim.php. */
function render_tim_grid(array $anggota): void
{
    if (!$anggota) {
        echo '<div class="kartu kosong">Data tim belum ada di tabel <code>anggota</code>.</div>';
        return;
    }
    echo '<div class="tim-grid">';
    foreach ($anggota as $a) {
        $foto = foto_anggota((string) $a['nim']);
        ?>
        <figure class="anggota">
            <div class="anggota-foto">
                <?php if ($foto): ?>
                    <img src="<?= e($foto) ?>" alt="Foto <?= e($a['nama']) ?>, <?= e($a['peran_cafe']) ?>" loading="lazy" width="640" height="800">
                <?php else: ?>
                    <div class="inisial" aria-hidden="true"><?= e(inisial($a['nama'])) ?></div>
                <?php endif; ?>
            </div>
            <figcaption>
                <h3><?= e($a['nama']) ?></h3>
                <div class="nim">NIM <?= e($a['nim']) ?></div>
                <div class="peran">
                    <span class="tag tag-kafe">Di kafe: <?= e($a['peran_cafe']) ?></span>
                    <span class="tag tag-cloud">Di cloud: <?= e($a['peran_cloud']) ?></span>
                </div>
            </figcaption>
        </figure>
        <?php
    }
    echo '</div>';
}
