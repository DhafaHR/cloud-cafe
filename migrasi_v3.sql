-- Migrasi Cloud Café v3: tambah peran akun (pelanggan / barista).
-- Aman untuk data yang sudah ada: hanya MENAMBAH kolom, tidak menghapus apa pun.
-- Semua akun lama otomatis menjadi 'pelanggan'.
-- Jalankan SEKALI di server database, SEBELUM git pull di web server:
--   mysql -u root -p cloudcafe < migrasi_v3.sql
-- Kalau muncul "Duplicate column name 'peran'", artinya migrasi sudah pernah dijalankan.

ALTER TABLE users ADD COLUMN peran VARCHAR(20) NOT NULL DEFAULT 'pelanggan';

-- Lihat daftar akun untuk memilih siapa yang dijadikan barista:
SELECT id, username, nama, peran FROM users;
