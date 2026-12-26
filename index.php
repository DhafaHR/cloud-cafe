<?php
require_once __DIR__ . '/session.php';

// Pengguna yang sudah login langsung diarahkan ke halaman pemesanan.
// Tambahkan ?beranda=1 untuk tetap membuka beranda.
if (sudah_login() && !isset($_GET['beranda'])) {
    header('Location: pesan.php');
    exit;
}

$jumlahMenu = 0;
$papanMenu = [];
try {
    $jumlahMenu = (int) db()->query('SELECT COUNT(*) FROM menu')->fetchColumn();
    $papanMenu = db()->query('SELECT nama, harga FROM menu ORDER BY id LIMIT 7')->fetchAll();
} catch (PDOException $ex) {
    // Beranda tetap tampil walau query menu gagal.
}
$anggota = ambil_anggota();

render_header('Beranda', 'index.php');
?>
<section class="hero">
    <div>
        <div class="server-pill server-<?= e(SERVER_ID) ?>">
            <span class="titik"></span> Halaman ini dilayani oleh <b>Barista <?= e(SERVER_ID) ?></b>
        </div>
        <h1>Ngopi dulu. Pesannya dari sini saja.</h1>
        <p class="lead">Pilih menu, atur jumlah, dan pesananmu langsung masuk ke barista. Riwayatnya bisa kamu ubah atau batalkan kapan saja.</p>
        <div class="hero-aksi">
            <?php if (sudah_login()): ?>
                <a href="pesan.php" class="btn btn-primary">Lihat menu</a>
                <a href="pesanan.php" class="btn btn-ghost">Pesanan saya</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-primary">Masuk untuk memesan</a>
                <?php if (!buat_akun_terkunci()): ?>
                    <a href="buat_akun.php" class="btn btn-ghost">Buat akun</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="papan" aria-label="Papan menu">
        <p class="papan-judul">Menu hari ini</p>
        <p class="papan-sub"><?= $jumlahMenu ?> pilihan tersedia</p>
        <?php if ($papanMenu): ?>
            <ul class="papan-list">
                <?php foreach ($papanMenu as $m): ?>
                    <li><span><?= e($m['nama']) ?></span><span class="titik-titik"></span><span class="harga-kapur"><?= e(harga_singkat((int) $m['harga'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($jumlahMenu > count($papanMenu)): ?>
                <p class="papan-kaki">dan <?= $jumlahMenu - count($papanMenu) ?> menu lainnya</p>
            <?php endif; ?>
        <?php else: ?>
            <p class="papan-kaki">Menu sedang disiapkan.</p>
        <?php endif; ?>
    </div>
</section>

<section class="seksi" id="tim">
    <div class="seksi-kepala">
        <h2>Orang di balik Cloud Café</h2>
        <p>Kami bertiga menjalankan kafe ini, sekaligus server tempat website ini berjalan.</p>
    </div>
    <?php render_tim_grid($anggota); ?>
</section>
<?php render_footer();
