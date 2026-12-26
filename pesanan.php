<?php
/**
 * Pesanan saya: lihat, ubah (pop-up), dan batalkan pesanan milik pengguna yang login.
 */
require_once __DIR__ . '/session.php';
wajib_login();

$userId = (int) $_SESSION['user_id'];
$menu = db()->query('SELECT id, nama, harga FROM menu ORDER BY nama')->fetchAll();
$menuById = array_column($menu, null, 'id');
$errors = [];
$errorUbah = '';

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
        $errors[] = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif (!pesanan_milik($id, $userId)) {
        $errors[] = 'Pesanan itu tidak ditemukan di akunmu.';
    } elseif ($aksi === 'ubah') {
        $menuId = (int) ($_POST['menu_id'] ?? 0);
        $jumlah = (int) ($_POST['jumlah'] ?? 0);
        if (!isset($menuById[$menuId])) {
            $errorUbah = 'Pilih menu yang masih tersedia.';
        } elseif ($jumlah < 1 || $jumlah > 50) {
            $errorUbah = 'Jumlah harus antara 1 dan 50.';
        } else {
            $stmt = db()->prepare('UPDATE pesanan SET menu_id = ?, jumlah = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$menuId, $jumlah, $id, $userId]);
            flash("Pesanan #$id disimpan: {$jumlah}× {$menuById[$menuId]['nama']}.");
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

// Pop-up ubah dibuka otomatis bila ?ubah=ID (tanpa JS) atau validasi gagal.
$ubah = null;
if (isset($_GET['ubah'])) {
    $ubah = pesanan_milik((int) $_GET['ubah'], $userId);
} elseif ($errorUbah !== '') {
    $ubah = pesanan_milik((int) $_POST['id'], $userId);
    if ($ubah) {
        $ubah['menu_id'] = (int) ($_POST['menu_id'] ?? $ubah['menu_id']);
        $ubah['jumlah'] = (int) ($_POST['jumlah'] ?? $ubah['jumlah']);
    }
}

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

render_header('Pesanan saya', 'pesanan.php');
?>
<div class="kepala-halaman">
    <div>
        <h1>Pesanan saya</h1>
        <p>Salah pilih menu atau jumlah? Ubah atau batalkan di sini.</p>
    </div>
    <a href="pesan.php" class="btn btn-primary">Pesan lagi</a>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<dl class="ringkas">
    <div><dt>Pesanan</dt><dd><?= count($daftar) ?></dd></div>
    <div><dt>Total item</dt><dd><?= $totalItem ?></dd></div>
    <div><dt>Total belanja</dt><dd><?= rupiah($totalBelanja) ?></dd></div>
</dl>

<?php if (!$daftar): ?>
    <div class="kartu kosong">
        <p>Kamu belum punya pesanan.</p>
        <a href="pesan.php" class="btn btn-primary">Lihat menu</a>
    </div>
<?php else: ?>
    <div class="kartu tanpa-padding">
        <table class="tabel tabel-data">
            <thead>
            <tr><th>Menu</th><th class="angka">Jumlah</th><th class="angka">Subtotal</th><th>Waktu</th><th>Dicatat oleh</th><th><span class="hidden">Aksi</span></th></tr>
            </thead>
            <tbody>
            <?php foreach ($daftar as $p): ?>
                <tr>
                    <td><b><?= e($p['nama']) ?></b> <span class="redup kecil">#<?= (int) $p['id'] ?></span></td>
                    <td data-label="Jumlah" class="angka"><?= (int) $p['jumlah'] ?>×</td>
                    <td data-label="Subtotal" class="angka"><?= rupiah($p['harga'] * $p['jumlah']) ?></td>
                    <td data-label="Waktu"><?= e(date('d M Y, H:i', strtotime($p['dibuat_pada']))) ?></td>
                    <td data-label="Dicatat oleh"><span class="tag tag-server server-<?= e($p['server_id']) ?>">Barista <?= e($p['server_id']) ?></span></td>
                    <td class="aksi">
                        <div class="tombol-aksi">
                            <a href="pesanan.php?ubah=<?= (int) $p['id'] ?>" class="btn btn-ghost btn-sm js-ubah"
                               data-id="<?= (int) $p['id'] ?>" data-menu="<?= (int) $p['menu_id'] ?>" data-jumlah="<?= (int) $p['jumlah'] ?>">Ubah</a>
                            <form method="post" class="js-batal" data-nama="<?= e($p['nama']) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="batal">
                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Batalkan</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<dialog class="popup" id="popup-ubah" aria-labelledby="judul-ubah" <?= $ubah ? 'open data-buka="1"' : '' ?>>
    <form method="post" class="popup-isi">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="ubah">
        <input type="hidden" name="id" id="ubah-id" value="<?= (int) ($ubah['id'] ?? 0) ?>">
        <div class="popup-kepala">
            <h2 id="judul-ubah">Ubah pesanan <span id="ubah-label"><?= $ubah ? '#' . (int) $ubah['id'] : '' ?></span></h2>
            <button type="button" class="popup-tutup" data-tutup aria-label="Tutup">×</button>
        </div>
        <?php if ($errorUbah): ?><div class="alert alert-error"><?= e($errorUbah) ?></div><?php endif; ?>
        <label>Menu
            <select name="menu_id" id="ubah-menu">
                <?php foreach ($menu as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $ubah && (int) $m['id'] === (int) $ubah['menu_id'] ? 'selected' : '' ?>>
                        <?= e($m['nama']) ?>, <?= rupiah($m['harga']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Jumlah
            <input type="number" name="jumlah" id="ubah-jumlah" value="<?= (int) ($ubah['jumlah'] ?? 1) ?>" min="1" max="50" required>
        </label>
        <div class="popup-aksi">
            <button type="button" class="btn btn-ghost" data-tutup>Batal</button>
            <button type="submit" class="btn btn-primary">Simpan perubahan</button>
        </div>
    </form>
</dialog>

<dialog class="popup" id="popup-batal" aria-labelledby="judul-batal">
    <div class="popup-isi">
        <div class="popup-kepala">
            <h2 id="judul-batal">Batalkan pesanan?</h2>
            <button type="button" class="popup-tutup" data-tutup aria-label="Tutup">×</button>
        </div>
        <p id="teks-batal">Pesanan ini akan dihapus.</p>
        <div class="popup-aksi">
            <button type="button" class="btn btn-ghost" data-tutup>Jangan batalkan</button>
            <button type="button" class="btn btn-danger" id="konfirmasi-batal">Ya, batalkan</button>
        </div>
    </div>
</dialog>
<?php
$script = <<<'JS'
<script>
(function () {
    var ubah = document.getElementById('popup-ubah');
    var batal = document.getElementById('popup-batal');
    var formBatal = null;
    if (!ubah || typeof ubah.showModal !== 'function') return;

    document.querySelectorAll('dialog [data-tutup]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('dialog').close(); });
    });
    document.querySelectorAll('dialog.popup').forEach(function (d) {
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
    });

    document.querySelectorAll('.js-ubah').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            document.getElementById('ubah-id').value = a.dataset.id;
            document.getElementById('ubah-label').textContent = '#' + a.dataset.id;
            document.getElementById('ubah-menu').value = a.dataset.menu;
            document.getElementById('ubah-jumlah').value = a.dataset.jumlah;
            var err = ubah.querySelector('.alert'); if (err) err.remove();
            ubah.showModal();
            document.getElementById('ubah-menu').focus();
        });
    });

    document.querySelectorAll('.js-batal').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            formBatal = f;
            document.getElementById('teks-batal').textContent =
                'Pesanan ' + f.dataset.nama + ' akan dihapus dari daftarmu.';
            batal.showModal();
        });
    });
    document.getElementById('konfirmasi-batal').addEventListener('click', function () {
        if (formBatal) formBatal.submit();
    });

    if (ubah.dataset.buka) { ubah.close(); ubah.showModal(); }
})();
</script>
JS;
render_footer($script);
