<?php
/**
 * Kelola menu: tambah, lihat, ubah, dan hapus menu kafe (CRUD tabel `menu`).
 * Hanya untuk akun dengan peran 'barista'.
 */
require_once __DIR__ . '/session.php';
wajib_barista();

$errors = [];
$form = ['nama' => '', 'harga' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $form['nama'] = trim($_POST['nama'] ?? '');
    $form['harga'] = trim($_POST['harga'] ?? '');

    if (!csrf_valid()) {
        $errors[] = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } elseif ($aksi === 'tambah' || $aksi === 'ubah') {
        $harga = (int) preg_replace('/\D/', '', $form['harga']);
        if ($form['nama'] === '' || strlen($form['nama']) > 100) {
            $errors[] = 'Nama menu wajib diisi (maks. 100 karakter).';
        }
        if ($form['harga'] === '' || $harga < 1000 || $harga > 1000000) {
            $errors[] = 'Harga harus antara Rp 1.000 dan Rp 1.000.000.';
        }
        if (!$errors) {
            if ($aksi === 'tambah') {
                db()->prepare('INSERT INTO menu (nama, harga) VALUES (?, ?)')->execute([$form['nama'], $harga]);
                flash('Menu "' . $form['nama'] . '" ditambahkan.');
            } else {
                db()->prepare('UPDATE menu SET nama = ?, harga = ? WHERE id = ?')->execute([$form['nama'], $harga, $id]);
                flash('Menu "' . $form['nama'] . '" diperbarui.');
            }
            header('Location: menu.php');
            exit;
        }
    } elseif ($aksi === 'hapus') {
        $stmt = db()->prepare('SELECT COUNT(*) FROM pesanan WHERE menu_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'Menu ini sudah pernah dipesan, jadi tidak bisa dihapus. Ubah nama atau harganya saja.';
        } else {
            try {
                db()->prepare('DELETE FROM menu WHERE id = ?')->execute([$id]);
                flash('Menu dihapus.', 'info');
                header('Location: menu.php');
                exit;
            } catch (PDOException $ex) {
                $errors[] = 'Menu tidak bisa dihapus karena masih dipakai data lain.';
            }
        }
    }
}

$menu = db()->query(
    'SELECT m.id, m.nama, m.harga, COUNT(p.id) AS dipesan
     FROM menu m LEFT JOIN pesanan p ON p.menu_id = m.id
     GROUP BY m.id, m.nama, m.harga ORDER BY m.nama'
)->fetchAll();

$ubahId = isset($_GET['ubah']) ? (int) $_GET['ubah'] : ((($_POST['aksi'] ?? '') === 'ubah') ? (int) ($_POST['id'] ?? 0) : 0);
$ubah = null;
foreach ($menu as $m) {
    if ((int) $m['id'] === $ubahId) {
        $ubah = $m;
    }
}
if ($ubah && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $form = ['nama' => $ubah['nama'], 'harga' => (string) $ubah['harga']];
}

render_header('Kelola menu', 'menu.php');
?>
<div class="kepala-halaman">
    <div>
        <h1>Kelola menu</h1>
        <p>Menu yang kamu simpan di sini langsung tampil untuk pelanggan, di kedua server.</p>
    </div>
    <span class="tag tag-barista">Masuk sebagai barista</span>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="layout-menu">
    <form method="post" class="kartu form-menu" id="form-menu">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="<?= $ubah ? 'ubah' : 'tambah' ?>">
        <?php if ($ubah): ?><input type="hidden" name="id" value="<?= (int) $ubah['id'] ?>"><?php endif; ?>
        <h2><?= $ubah ? 'Ubah ' . e($ubah['nama']) : 'Tambah menu' ?></h2>
        <label>Nama menu
            <input type="text" name="nama" value="<?= e($form['nama']) ?>" required maxlength="100" placeholder="mis. Es Kopi Susu">
        </label>
        <label>Harga (Rp)
            <input type="number" name="harga" value="<?= e($form['harga']) ?>" required min="1000" max="1000000" step="500" placeholder="mis. 22000">
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= $ubah ? 'Simpan perubahan' : 'Tambah menu' ?></button>
        <?php if ($ubah): ?>
            <a href="menu.php" class="btn btn-ghost btn-block mt">Batal</a>
        <?php endif; ?>
    </form>

    <div class="kartu tanpa-padding">
        <?php if (!$menu): ?>
            <p class="kosong">Belum ada menu. Tambahkan yang pertama lewat formulir di samping.</p>
        <?php else: ?>
            <table class="tabel tabel-data">
                <thead><tr><th>Menu</th><th class="angka">Harga</th><th class="angka">Dipesan</th><th><span class="hidden">Aksi</span></th></tr></thead>
                <tbody>
                <?php foreach ($menu as $m): ?>
                    <tr class="<?= $ubah && (int) $ubah['id'] === (int) $m['id'] ? 'baris-aktif' : '' ?>">
                        <td><b><?= e($m['nama']) ?></b></td>
                        <td data-label="Harga" class="angka"><?= rupiah($m['harga']) ?></td>
                        <td data-label="Dipesan" class="angka"><?= (int) $m['dipesan'] ?>×</td>
                        <td class="aksi"><div class="tombol-aksi">
                            <a href="menu.php?ubah=<?= (int) $m['id'] ?>#form-menu" class="btn btn-ghost btn-sm">Ubah</a>
                            <?php if ((int) $m['dipesan'] === 0): ?>
                                <form method="post" onsubmit="return confirm('Hapus menu <?= e(addslashes($m['nama'])) ?>?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="hapus">
                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            <?php else: ?>
                                <button type="button" class="btn btn-danger btn-sm" disabled title="Sudah pernah dipesan, tidak bisa dihapus">Hapus</button>
                            <?php endif; ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
<?php render_footer();
