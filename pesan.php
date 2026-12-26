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
        $errors[] = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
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
        $errors[] = 'Belum ada menu yang dipilih. Tekan Tambah pada menu yang kamu mau.';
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
                'Pesanan masuk: %d item, total %s. Dicatat oleh Barista %s.',
                $totalItem, rupiah($totalHarga), SERVER_ID
            ));
            header('Location: pesanan.php');
            exit;
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Pesanan belum tersimpan karena database menolak. Coba lagi.';
        }
    }
}

render_header('Menu', 'pesan.php');
?>
<div class="kepala-halaman">
    <div>
        <h1>Mau minum apa, <?= e(explode(' ', $_SESSION['nama'])[0]) ?>?</h1>
        <p>Tekan Tambah pada menu yang kamu mau. Totalnya langsung muncul di struk.</p>
    </div>
    <?php if ($menu): ?>
        <label class="cari">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="search" id="cari-menu" placeholder="Cari menu" aria-label="Cari menu" autocomplete="off">
        </label>
    <?php endif; ?>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<?php if (!$menu): ?>
    <div class="kartu kosong">Menu belum tersedia. Barista sedang menyiapkannya.</div>
<?php else: ?>
<form method="post" class="layout-order" id="form-order">
    <?= csrf_field() ?>
    <ul class="daftar-menu" id="daftar-menu">
        <?php foreach ($menu as $m): $id = (int) $m['id']; $q = max(0, (int) ($qtyLama[$id] ?? 0)); ?>
            <li class="menu-item<?= $q > 0 ? ' dipilih' : '' ?>" data-cari="<?= e(strtolower($m['nama'])) ?>"
                data-harga="<?= (int) $m['harga'] ?>" data-nama="<?= e($m['nama']) ?>">
                <div class="menu-info">
                    <h3><?= e($m['nama']) ?></h3>
                    <div class="harga"><?= rupiah($m['harga']) ?></div>
                </div>
                <div class="menu-aksi">
                    <button type="button" class="btn btn-ghost btn-tambah" data-step="1">Tambah</button>
                    <div class="stepper">
                        <button type="button" data-step="-1" aria-label="Kurangi <?= e($m['nama']) ?>">−</button>
                        <input type="number" name="qty[<?= $id ?>]" value="<?= $q ?>" min="0" max="50"
                               inputmode="numeric" aria-label="Jumlah <?= e($m['nama']) ?>">
                        <button type="button" data-step="1" aria-label="Tambah <?= e($m['nama']) ?>">+</button>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
        <li class="tidak-ketemu" id="tidak-ketemu" hidden>Tidak ada menu dengan nama itu.</li>
    </ul>

    <aside class="struk" aria-live="polite">
        <h2>Struk pesanan</h2>
        <div class="struk-meta">Atas nama <?= e($_SESSION['nama']) ?>, dicatat Barista <?= e(SERVER_ID) ?></div>
        <ul class="struk-list" id="struk-list">
            <li class="struk-kosong">Belum ada menu.</li>
        </ul>
        <div class="struk-total"><span>Total</span><b id="total-harga">Rp 0</b></div>
        <button type="submit" class="btn btn-primary btn-block" id="tombol-pesan">Pesan sekarang</button>
    </aside>
</form>
<?php endif; ?>
<?php
$script = <<<'JS'
<script>
(function () {
    var form = document.getElementById('form-order');
    if (!form) return;
    document.documentElement.classList.add('js');
    var rupiah = function (n) { return 'Rp ' + n.toLocaleString('id-ID'); };
    var list = document.getElementById('struk-list');
    var total = document.getElementById('total-harga');
    var tombol = document.getElementById('tombol-pesan');
    var items = Array.prototype.slice.call(form.querySelectorAll('.menu-item'));

    function hitung() {
        var sum = 0, count = 0;
        list.textContent = '';
        items.forEach(function (item) {
            var input = item.querySelector('input');
            var q = Math.max(0, Math.min(50, parseInt(input.value, 10) || 0));
            item.classList.toggle('dipilih', q > 0);
            if (q > 0) {
                var sub = parseInt(item.dataset.harga, 10) * q;
                sum += sub; count += q;
                var li = document.createElement('li');
                var a = document.createElement('span'); a.textContent = q + '× ' + item.dataset.nama;
                var b = document.createElement('span'); b.textContent = rupiah(sub);
                li.appendChild(a); li.appendChild(b); list.appendChild(li);
            }
        });
        if (!count) {
            var kosong = document.createElement('li');
            kosong.className = 'struk-kosong'; kosong.textContent = 'Belum ada menu.';
            list.appendChild(kosong);
        }
        total.textContent = rupiah(sum);
        tombol.textContent = count ? 'Pesan ' + count + ' item' : 'Pesan sekarang';
        tombol.disabled = count === 0;
    }

    form.addEventListener('click', function (e) {
        var b = e.target.closest('[data-step]');
        if (!b) return;
        var item = b.closest('.menu-item');
        var input = item.querySelector('input');
        var baru = Math.max(0, Math.min(50, (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10)));
        input.value = baru;
        hitung();
        if (b.classList.contains('btn-tambah')) item.querySelector('.stepper [data-step="1"]').focus();
        if (baru === 0) item.querySelector('.btn-tambah').focus();
    });
    form.addEventListener('input', hitung);

    var cari = document.getElementById('cari-menu');
    var kosong = document.getElementById('tidak-ketemu');
    function saring() {
        var q = cari.value.trim().toLowerCase(), ada = false;
        items.forEach(function (item) {
            var cocok = item.dataset.cari.indexOf(q) !== -1;
            item.hidden = !cocok;
            if (cocok) ada = true;
        });
        kosong.hidden = ada;
    }
    cari.addEventListener('input', saring);
    cari.addEventListener('search', saring);
    cari.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    hitung();
})();
</script>
JS;
render_footer($script);
