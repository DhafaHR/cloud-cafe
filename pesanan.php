<?php
/**
 * Pesanan Saya: lihat, ubah, dan batalkan pesanan milik pengguna yang login.
 */
require_once __DIR__ . '/session.php';
wajib_login();

$userId = (int) $_SESSION['user_id'];
$menu = db()->query('SELECT id, nama, harga FROM menu ORDER BY nama')->fetchAll();
$menuById = array_column($menu, null, 'id');
$errors = [];

/** Ambil satu pesanan milik user ini, atau null. */
function pesanan_milik(int $id, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM pesanan WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    return $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if (!csrf_valid()) {
        $errors[] = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } elseif (!pesanan_milik($id, $userId)) {
        $errors[] = 'Pesanan tidak ditemukan.';
    } elseif ($aksi === 'ubah') {
        $menuId = (int) ($_POST['menu_id'] ?? 0);
        $jumlah = (int) ($_POST['jumlah'] ?? 0);
        if (!isset($menuById[$menuId])) {
            $errors[] = 'Pilih menu yang tersedia.';
        } elseif ($jumlah < 1 || $jumlah > 50) {
            $errors[] = 'Jumlah harus antara 1 dan 50.';
        } else {
            $stmt = db()->prepare('UPDATE pesanan SET menu_id = ?, jumlah = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$menuId, $jumlah, $id, $userId]);
            flash("Pesanan #$id berhasil diubah.");
            header('Location: pesanan.php');
            exit;
        }
    } elseif ($aksi === 'batal') {
        $stmt = db()->prepare('DELETE FROM pesanan WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        flash("Pesanan #$id dibatalkan.", 'info');
        header('Location: pesanan.php');
        exit;
    }
}

if (isset($_GET['ubah'])) {
    $ubahId = (int) $_GET['ubah'];
} elseif (($_POST['aksi'] ?? '') === 'ubah') {
    $ubahId = (int) ($_POST['id'] ?? 0);   // tampilkan lagi form bila validasi gagal
} else {
    $ubahId = 0;
}
$ubah = $ubahId ? pesanan_milik($ubahId, $userId) : null;

$stmt = db()->prepare(
    'SELECT p.id, p.menu_id, p.jumlah, p.server_id, p.dibuat_pada, m.nama, m.harga
     FROM pesanan p JOIN menu m ON m.id = p.menu_id
     WHERE p.user_id = ? ORDER BY p.id DESC'
);
$stmt->execute([$userId]);
$daftar = $stmt->fetchAll();
$totalBelanja = 0;
$totalItem = 0;
foreach ($daftar as $p) {
    $totalBelanja += $p['harga'] * $p['jumlah'];
    $totalItem += $p['jumlah'];
}

render_header('Pesanan Saya', 'pesanan.php');
?>
<div class="pesan-kepala">
    <div>
        <h1>Pesanan saya</h1>
        <p class="muted">Ubah jumlah atau menu, atau batalkan pesanan yang belum jadi.</p>
    </div>
    <a href="pesan.php" class="btn btn-primary">+ Pesan lagi</a>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<?php if ($ubah): ?>
    <form method="post" class="kartu form-ubah">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="ubah">
        <input type="hidden" name="id" value="<?= (int) $ubah['id'] ?>">
        <h3>Ubah pesanan #<?= (int) $ubah['id'] ?></h3>
        <div class="baris-form">
            <label class="lebar">Menu
                <select name="menu_id">
                    <?php foreach ($menu as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === (int) $ubah['menu_id'] ? 'selected' : '' ?>>
                            <?= e($m['nama']) ?> — <?= rupiah($m['harga']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Jumlah
                <input type="number" name="jumlah" value="<?= (int) $ubah['jumlah'] ?>" min="1" max="50" required>
            </label>
            <div class="aksi-form">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="pesanan.php" class="btn btn-ghost">Batal</a>
            </div>
        </div>
    </form>
<?php endif; ?>

<section class="grid grid-3 statistik-mini">
    <div class="kartu stat"><div class="label">Jumlah pesanan</div><div class="angka-besar"><?= count($daftar) ?></div></div>
    <div class="kartu stat"><div class="label">Total item</div><div class="angka-besar"><?= $totalItem ?></div></div>
    <div class="kartu stat"><div class="label">Total belanja</div><div class="angka-besar angka-sedang"><?= rupiah($totalBelanja) ?></div></div>
</section>

<?php if (!$daftar): ?>
    <div class="kartu kosong">
        <div class="ikon-besar">🧾</div>
        Kamu belum punya pesanan. <a href="pesan.php">Pesan sekarang</a>
    </div>
<?php else: ?>
    <div class="kartu tanpa-padding">
        <table class="tabel tabel-data">
            <thead>
            <tr><th>Menu</th><th>Jumlah</th><th>Subtotal</th><th>Waktu</th><th>Dicatat</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($daftar as $p): ?>
                <tr class="<?= $ubah && (int) $ubah['id'] === (int) $p['id'] ? 'baris-aktif' : '' ?>">
                    <td data-label="Menu"><span class="ikon-kecil"><?= ikon_menu($p['nama']) ?></span> <b><?= e($p['nama']) ?></b> <small class="muted">#<?= (int) $p['id'] ?></small></td>
                    <td data-label="Jumlah"><?= (int) $p['jumlah'] ?>×</td>
                    <td data-label="Subtotal"><?= rupiah($p['harga'] * $p['jumlah']) ?></td>
                    <td data-label="Waktu"><?= e(date('d M Y H:i', strtotime($p['dibuat_pada']))) ?></td>
                    <td data-label="Dicatat"><span class="tag tag-server server-<?= e($p['server_id']) ?>">Barista <?= e($p['server_id']) ?></span></td>
                    <td class="aksi">
                        <a href="pesanan.php?ubah=<?= (int) $p['id'] ?>" class="btn btn-ghost btn-sm">Ubah</a>
                        <form method="post" onsubmit="return confirm('Batalkan pesanan <?= e(addslashes($p['nama'])) ?>?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="batal">
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Batalkan</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php render_footer();
