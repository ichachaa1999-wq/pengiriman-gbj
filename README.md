# Sistem Pengiriman GBJ

Aplikasi web pengelolaan stok Gudang Barang Jadi (GBJ), Surat Jalan, dan Stok Pelabuhan.
Dibangun untuk kebutuhan magang — PHP (PDO prepared statement) + MySQL + HTML/CSS/JS murni.

## Stack
- PHP 8.3 (Apache mod_php), MySQL 8 (db: db_pengiriman_gbj, user: gbj_app)
- Vanilla HTML/CSS/JS + Font Awesome (CDN)

## Cara Akses
Buka browser: http://<IP-PUBLIC>/pengiriman-gbj/
Login: admin / admin123  (password via password_hash)

## Struktur
config/ (koneksi DB) | includes/ (session, auth, functions, layout) |
assets/ (css, js) | pages/ (login, dashboard, stok_gbj, surat_jalan,
surat_jalan_detail, surat_jalan_konfirmasi, stok_pelabuhan, riwayat) |
index.php (router) | .htaccess (blok config/includes)

## Menu
1 Dashboard 2 Stok GBJ 3 Surat Jalan 4 Stok Pelabuhan 5 Riwayat 6 Logout
Monitoring Pengiriman, Konfirmasi Barang Tiba, dan Arsip = di dalam menu Surat Jalan.
Stok GBJ TIDAK punya fitur hapus.

## Keamanan
PDO prepared statement, password_hash/verify, CSRF, validasi input,
folder config & includes tidak bisa diakses web (403), user gbj_app (bukan root).
