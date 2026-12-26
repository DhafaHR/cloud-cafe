<?php
/**
 * Halaman utama setelah login: pilih menu, atur jumlah, lalu pesan.
 * Satu kali "Pesan" bisa berisi beberapa menu (satu baris `pesanan` per menu).
 */
require_once __DIR__ . '/session.php';
wajib_login();

$menu = db()->query('SELECT id, nama, harga FROM menu ORDER BY nama')->fetchAll();
$menuById = array_column($menu, null, 'id');
$errors = [];
$qtyLama = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qtyInput = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
    $items = [];

    if (!csrf_valid()) {
        $errors[] = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    }
    foreach ($qtyInput as $menuId => $jumlah) {
        $menuId = (int) $menuId;
        $jumlah = (int) $jumlah;
        $qtyLama[$menuId] = $jumlah;
        if ($jumlah <= 0) {
            continue;
        }
        if (!isset($menuById[$menuId])) {
            $errors[] = 'Ada menu yang sudah tidak tersedia. Muat ulang halaman.';
            continue;
        }
        if ($jumlah > 50) {
            $errors[] = 'Jumlah per menu maksimal 50.';
            continue;
        }
        $items[$menuId] = $jumlah;
    }
    if (!$items && !$errors) {
        $errors[] = 'Pilih minimal satu menu dulu ya.';
    }

    if (!$errors) {
        $pdo = db();
        $stmt = $pdo->prepare(
            'INSERT INTO pesanan (user_id, menu_id, jumlah, server_id, dibuat_pada) VALUES (?, ?, ?, ?, NOW())'
        );
        $pdo->beginTransaction();
        try {
            $totalItem = 0;
            $totalHarga = 0;
            foreach ($items as $menuId => $jumlah) {
                $stmt->execute([$_SESSION['user_id'], $menuId, $jumlah, SERVER_ID]);
                $totalItem += $jumlah;
                $totalHarga += $menuById[$menuId]['harga'] * $jumlah;
            }
            $pdo->commit();
            flash(sprintf(
                'Pesanan diterima! %d item, total %s. Dicatat oleh Barista %s.',
                $totalItem, rupiah($totalHarga), SERVER_ID
            ));
            header('Location: pesanan.php');
            exit;
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Pesanan gagal disimpan. Coba lagi.';
        }
    }
}

render_header('Pesan', 'pesan.php');
?>
<div class="pesan-kepala">
    <div>
        <h1>Mau ngopi apa hari ini, <?= e(explode(' ', $_SESSION['nama'])[0]) ?>?</h1>
        <p class="muted">Tekan <b>+</b> pada menu yang kamu mau, cek ringkasan, lalu tekan <b>Pesan sekarang</b>.</p>
    </div>
    <?php if ($menu): ?>
        <label class="cari">
            <span aria-hidden="true">🔍</span>
            <input type="search" id="cari-menu" placeholder="Cari menu…" aria-label="Cari menu">
        </label>
    <?php endif; ?>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<?php if (!$menu): ?>
    <div class="kartu kosong">
        Belum ada menu. <a href="menu.php">Tambahkan menu</a> terlebih dahulu.
    </div>
<?php else: ?>
<form method="post" class="layout-order" id="form-order">
    <?= csrf_field() ?>
    <div class="grid-menu" id="grid-menu">
        <?php foreach ($menu as $m): $id = (int) $m['id']; ?>
            <div class="kartu menu-item" data-nama="<?= e(strtolower($m['nama'])) ?>">
                <div class="menu-ikon" aria-hidden="true"><?= ikon_menu($m['nama']) ?></div>
                <div class="menu-info">
                    <h3><?= e($m['nama']) ?></h3>
                    <div class="harga"><?= rupiah($m['harga']) ?></div>
                </div>
                <div class="stepper" data-harga="<?= (int) $m['harga'] ?>" data-nama="<?= e($m['nama']) ?>">
                    <button type="button" class="step-btn" data-step="-1" aria-label="Kurangi <?= e($m['nama']) ?>">−</button>
                    <input type="number" name="qty[<?= $id ?>]" value="<?= max(0, (int) ($qtyLama[$id] ?? 0)) ?>"
                           min="0" max="50" inputmode="numeric" aria-label="Jumlah <?= e($m['nama']) ?>">
                    <button type="button" class="step-btn" data-step="1" aria-label="Tambah <?= e($m['nama']) ?>">+</button>
                </div>
            </div>
        <?php endforeach; ?>
        <p class="kosong hidden" id="tidak-ketemu">Menu tidak ditemukan.</p>
    </div>

    <aside class="kartu ringkasan" id="ringkasan">
        <h3>Ringkasan pesanan</h3>
        <ul class="ringkasan-list" id="ringkasan-list">
            <li class="muted ringkasan-kosong">Belum ada menu dipilih.</li>
        </ul>
        <div class="ringkasan-total">
            <span>Total</span>
            <b id="total-harga">Rp 0</b>
        </div>
        <button type="submit" class="btn btn-primary btn-block" id="tombol-pesan">Pesan sekarang</button>
        <p class="muted kecil">Pesanan dicatat oleh <b>Barista <?= e(SERVER_ID) ?></b>. Bisa diubah atau dibatalkan di <a href="pesanan.php">Pesanan Saya</a>.</p>
    </aside>
</form>
<?php endif; ?>
<?php
$script = <<<'JS'
<script>
(function () {
    var form = document.getElementById('form-order');
    if (!form) return;
    var rupiah = function (n) { return 'Rp ' + n.toLocaleString('id-ID'); };
    var list = document.getElementById('ringkasan-list');
    var total = document.getElementById('total-harga');
    var tombol = document.getElementById('tombol-pesan');

    function hitung() {
        var sum = 0, count = 0, html = '';
        form.querySelectorAll('.stepper').forEach(function (s) {
            var input = s.querySelector('input');
            var q = Math.max(0, Math.min(50, parseInt(input.value, 10) || 0));
            s.closest('.menu-item').classList.toggle('dipilih', q > 0);
            if (q > 0) {
                var h = parseInt(s.dataset.harga, 10) * q;
                sum += h; count += q;
                var nama = document.createElement('span');
                nama.textContent = q + '× ' + s.dataset.nama;
                html += '<li>' + nama.outerHTML + '<span>' + rupiah(h) + '</span></li>';
            }
        });
        list.innerHTML = html || '<li class="muted ringkasan-kosong">Belum ada menu dipilih.</li>';
        total.textContent = rupiah(sum);
        tombol.textContent = count ? 'Pesan sekarang · ' + count + ' item' : 'Pesan sekarang';
        tombol.disabled = count === 0;
    }

    form.addEventListener('click', function (e) {
        var b = e.target.closest('.step-btn');
        if (!b) return;
        var input = b.parentNode.querySelector('input');
        input.value = Math.max(0, Math.min(50, (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10)));
        hitung();
    });
    form.addEventListener('input', hitung);

    var cari = document.getElementById('cari-menu');
    if (cari) cari.addEventListener('input', function () {
        var q = cari.value.trim().toLowerCase(), ada = false;
        document.querySelectorAll('.menu-item').forEach(function (el) {
            var cocok = el.dataset.nama.indexOf(q) !== -1;
            el.classList.toggle('hidden', !cocok);
            ada = ada || cocok;
        });
        document.getElementById('tidak-ketemu').classList.toggle('hidden', ada);
    });
    hitung();
})();
</script>
JS;
render_footer($script);
