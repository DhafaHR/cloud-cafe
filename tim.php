<?php
require_once __DIR__ . '/session.php';
wajib_login();

$anggota = ambil_anggota();

render_header('Tim', 'tim.php');
?>
<div class="kepala-halaman">
    <div>
        <h1>Tim Cloud Café</h1>
        <p>Data anggota diambil dari tabel <code>anggota</code> di database server.</p>
    </div>
</div>
<?php render_tim_grid($anggota); ?>
<?php render_footer();
