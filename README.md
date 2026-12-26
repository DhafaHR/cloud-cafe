# ☕ Cloud Café

Website kafe sederhana untuk Tugas Besar Komputasi Awan.
Berjalan di **2 web server** (Ubuntu 24.04 + Apache + PHP) di belakang **Application Load Balancer**, dengan **1 MySQL bersama**.
Setiap halaman menampilkan *"Dilayani oleh Barista 1/2"* sesuai server yang melayani.

## Struktur

| File | Fungsi |
|---|---|
| `config.php` | Memuat `/etc/cloudcafe/db.php`, membaca `/etc/cloudcafe/server_id`, koneksi PDO, flag kunci pendaftaran |
| `session.php` | Custom session handler: sesi disimpan di tabel `sessions` (login tetap saat pindah server) + helper CSRF |
| `layout.php` | Header/navbar & footer bersama (penanda server) |
| `index.php` | Beranda: penanda server + jumlah menu dari DB. Jika sudah login dialihkan ke `pesan.php`; buka `index.php?beranda=1` untuk tetap melihat beranda |
| `buat_akun.php`, `login.php`, `logout.php` | Autentikasi (`password_hash` / `password_verify`) |
| `pesan.php` | **Halaman utama setelah login.** Pilih beberapa menu (tombol +/−), ringkasan & total otomatis, lalu pesan (Create). `server_id` diambil dari file lokal server |
| `pesanan.php` | Pesanan saya: lihat (Read), ubah menu/jumlah lewat pop-up (Update), batalkan (Delete) |
| `menu.php` | Kelola menu: tambah, lihat, ubah, hapus menu (CRUD tabel `menu`). **Khusus akun peran `barista`** |
| `migrasi_v3.sql` | Migrasi v3: menambah kolom `users.peran` tanpa menghapus data |
| `assets/tim/<NIM>.jpg` | Foto anggota tim; dicocokkan dengan kolom `nim` di tabel `anggota` |
| `assets/fonts/` | Font lokal (Bricolage Grotesque, Caveat), tanpa CDN |
| `dashboard.php` | Dialihkan ke `pesan.php` (kompatibilitas tautan lama) |
| `tim.php` | Daftar anggota (dengan foto) dari tabel `anggota`; juga tampil di beranda |
| `statistik.php` | Jumlah pesanan per server (tautan "Info server" di footer) |
| `health.php` | Health check ALB: `OK` (200) bila DB terhubung, `DB ERROR` (500) bila tidak |
| `assets/style.css` | Satu CSS bersama, tanpa dependency eksternal |
| `schema.sql` | Referensi skema database (opsional) |

## File lokal di tiap server (TIDAK di-commit)

```bash
sudo mkdir -p /etc/cloudcafe
echo "1" | sudo tee /etc/cloudcafe/server_id      # di server kedua: "2"

sudo tee /etc/cloudcafe/db.php > /dev/null <<'PHP'
<?php
define('DB_HOST', 'ALAMAT_MYSQL');
define('DB_USER', 'USER_DB');
define('DB_PASS', 'PASSWORD_DB');
define('DB_NAME', 'cloudcafe');
PHP

sudo chown root:www-data /etc/cloudcafe/db.php
sudo chmod 640 /etc/cloudcafe/db.php
sudo chmod 644 /etc/cloudcafe/server_id
```

## Deploy pertama (di kedua server)

```bash
sudo apt install -y apache2 php libapache2-mod-php php-mysql git
sudo rm -rf /var/www/html/*
sudo git clone https://github.com/DhafaHR/cloud-caf-.git /var/www/html
sudo systemctl restart apache2
curl http://localhost/health.php   # harus: OK
```

## Update kode (di kedua server)

```bash
cd /var/www/html && sudo git pull
```

## Target group ALB

- Health check path: `/health.php`
- Success code: `200`

## Mengunci halaman buat akun

Pilih salah satu:

1. **Tanpa commit** — jalankan di kedua server:
   ```bash
   sudo touch /etc/cloudcafe/buat_akun_terkunci
   ```
   (hapus file itu untuk membuka lagi)
2. **Lewat kode** — ubah di `config.php`:
   ```php
   define('BUAT_AKUN_TERKUNCI', true);
   ```
   lalu commit dan `git pull` di kedua server.

## Peran akun

- Semua akun baru (dan akun lama setelah migrasi) berperan `pelanggan`: bisa memesan, melihat, mengubah, dan membatalkan pesanannya sendiri.
- Akun `barista` juga bisa membuka **Kelola menu**. Peran tidak bisa dipilih saat mendaftar; admin menetapkannya lewat database:

```sql
UPDATE users SET peran = 'barista' WHERE username = 'USERNAME_BARISTA';
-- mengembalikan: UPDATE users SET peran = 'pelanggan' WHERE username = '...';
```

Perubahan peran langsung berlaku tanpa login ulang.

## Fitur CRUD

| Data | Create | Read | Update | Delete |
|---|---|---|---|---|
| Pesanan | `pesan.php` | `pesanan.php` | `pesanan.php` → Ubah | `pesanan.php` → Batalkan |
| Menu (barista) | `menu.php` | `menu.php`, `pesan.php` | `menu.php` → Ubah | `menu.php` → Hapus (hanya menu yang belum pernah dipesan) |

## Uji load balancing & sesi bersama

1. Buka URL ALB, muat ulang beberapa kali: label *Barista 1/2* berganti.
2. Login, lalu muat ulang dashboard: tetap login walau server berganti (sesi di tabel `sessions`).
3. Buat beberapa pesanan, lalu buka **Info server** (`statistik.php`): pesanan terbagi per server.
4. Matikan Apache di salah satu server: ALB hanya mengirim ke server yang sehat.
