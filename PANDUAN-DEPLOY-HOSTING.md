# Panduan Deploy Absensi Online ke Shared Hosting

Target: **InfinityFree** atau **Hostinger** (shared hosting, docroot = `htdocs` / `public_html`, tanpa SSH).
Arsip deploy dibuat dengan:

```bash
php scripts/build-deploy.php
# default: Desktop/absensi-online-v<versi>-deploy.zip
# opsi:    php scripts/build-deploy.php --out="D:\path\custom.zip" --version=1.1.0
```

Arsip sudah berisi `vendor/` (prod-only, tanpa PHPUnit), `.htaccess` root + `public/.htaccess`,
seluruh folder **di root zip** (tanpa folder pembungkus), tanpa `.env`, tests, log, backup, maupun data upload dev.

---

## 1. Siapkan Database

1. Buat database MySQL + user di panel hosting (InfinityFree: menu **MySQL Databases**; Hostinger: **Databases**).
2. Catat: host DB, nama DB, username, password.
   - InfinityFree: host biasanya `sqlXXX.infinityfree.com` (bukan `localhost`).
   - Hostinger: biasanya `localhost` + user `uXXXXXXX_...`.

Tabel **tidak perlu diimpor manual**. Saat domain pertama kali dibuka, `public/index.php`
menjalankan self-heal: `migrateSchema()` (CREATE TABLE idempotent + ensureColumn),
`seedMasterData()`, `seedPermissions()`, `seedAdminUser()`, dan `backfillEmployeesForUsers()`
(membuat data karyawan untuk user lama yang belum tertaut, sekali saja). Cukup isi `.env` dengan benar lalu buka domain.

## 2. Upload & Ekstrak Zip

1. Upload isi zip ke folder docroot (`htdocs` untuk InfinityFree, `public_html` untuk Hostinger).
   Disarankan upload file zip ke docroot lalu ekstrak via **File Manager panel hosting**,
   supaya file tersembunyi seperti `.htaccess` dan `.env.example` ikut terekstrak.
   - Jika mengekstrak di komputer lalu upload manual, pastikan `.htaccess`, `public/.htaccess`,
     dan `.env.example` ikut terunggah (file titik tersembunyi).
2. **Hapus file zip dari docroot** setelah ekstrak.
3. Pastikan struktur root docroot berisi: `app/ config/ docs/ public/ scripts/ storage/ vendor/`,
   `.htaccess`, `absensi-openapi.json`, `composer.json`, `composer.lock`, `.env.example`.

> Jangan mengarahkan docroot ke `public/` — shared hosting memakai root sebagai docroot.
> `.htaccess` root meneruskan semua request ke `public/` dan memblokir akses langsung ke
> `app|config|docs|scripts|storage|vendor|tests`.

## 3. Buat `.env`

Salin `.env.example` menjadi `.env` di root, lalu sesuaikan:

```dotenv
APP_ENV=production
APP_DEBUG=false

DB_HOST=sqlXXX.infinityfree.com
DB_PORT=3306
DB_NAME=if0_XXXXXXXX_absensi
DB_USER=if0_XXXXXXXX
DB_PASS=password_db_anda
# opsional (tidak dipakai di produksi)
DB_NAME_TEST=absensi_online_test
```

- `config/app.php` sudah menetapkan zona waktu `Asia/Jakarta` (tanggal absensi mengikuti WIB).
- Jangan gunakan tanda kutip ganda di nilai `.env` bila tidak perlu; hindari spasi di sekitar `=`.

## 4. Buka Domain & Login Awal

1. Buka `https://domain-anda.com` — self-heal membuat tabel + seed data awal.
2. Login superadmin default:
   - Email: `admin@local.com`
   - Password: `admin123`
3. **Segera ganti password** lewat menu **Profil** (atau menu Pengguna).

Jika halaman menampilkan pesan error koneksi DB, periksa `.env` (host/user/pass/nama DB)
dan pastikan database sudah dibuat di panel. Detail error ada di `app/Logs/app-*.log`.

## 5. Konfigurasi Aplikasi (Superadmin)

Semua pengaturan ada di menu **Pengaturan / Permissions** (`/permissions`) dan menu master:

- **Lokasi kantor**: `office_latitude`, `office_longitude` — ganti dari placeholder (-6.2088, 106.8456).
- **Radius GPS**: `attendance_radius_m` (default 100 meter).
- **Jam masuk & toleransi terlambat**: `work_start_time` (default 08:00), `late_tolerance_min` (default 15).
- **Threshold verifikasi wajah**: `face_match_threshold` (default 0.6).
- **Tarif lembur per jam**: `overtime_rate_per_hour` (default 0).
- **Registrasi publik**: `allow_registration` (default nonaktif).
- **Divisi**: kelola master divisi di menu **Divisi** (default: Umum, Keuangan, Produksi, Logistik).
  Divisi nonaktif tidak dapat dipilih untuk karyawan baru; divisi yang masih dipakai tidak dapat dihapus.
- **Karyawan**: tambah karyawan (NIP dan divisi wajib) + enrollment wajah (kamera atau unggah foto) di menu Karyawan.
  Karyawan `harian` dihitung payroll; `tetap`/`kontrak` tetap bisa absensi & mengajukan cuti/lembur.
- **Registrasi publik**: bila `allow_registration` diaktifkan, pendaftar mengisi akun + data karyawan (NIP, kategori, divisi)
  sekaligus; akun & karyawan dibuat nonaktif dan diaktifkan admin lewat menu Pengguna. Aktivasi/nonaktivasi akun
  otomatis menyinkronkan status karyawan tertaut. Tambah pengguna admin juga membuat data karyawan sekaligus.
- **Upah harian**: atur upah global (`employee_id = NULL`) atau perorangan (mengalahkan global).
- **Finalisasi payroll**: tombol Finalkan hanya aktif jika periode memiliki slip dengan minimal satu hari berbayar dan semua absensi hadir/terlambat sudah lengkap clock in & clock out. Jika belum lengkap, daftar penghalang ditampilkan; lengkapi clock out lalu generate ulang periode draft sebelum finalisasi.
- **Akun login karyawan**: pembuatan akun baru otomatis membuat karyawan tertaut; untuk menautkan akun yang sudah ada
  ke karyawan yang ada, gunakan kolom akun login di form Karyawan (`employees.user_id`).

## 6. Keamanan Wajib

- **HTTPS aktif** (InfinityFree: menu SSL/TLS → Let's Encrypt; Hostinger: aktifkan SSL di panel).
  Kamera (`getUserMedia`) dan GPS (`navigator.geolocation`) browser **hanya jalan di HTTPS**.
  Tanpa HTTPS, absensi wajah/GPS tidak dapat digunakan di HP.
- Ganti password superadmin default dan hapus/nonaktifkan akun uji yang tidak dipakai.
- Folder harus writable untuk PHP (biasanya default 755 di shared hosting):
  `storage/backups/`, `public/uploads/` (beserta subfolder `attendance`, `faces`, `leave` dibuat otomatis),
  `app/Logs/`. Jika bermasalah, set permission folder ke `755` (file `644`) lewat File Manager.
- `.env` tidak ikut zip dan dilindungi `.htaccess` root; jangan commit/unggah ke repo publik.
- **API Client** (`/api-clients`): key `absk_...` hanya tampil sekali; simpan aman. API memakai header
  `X-API-Key`. Dokumentasi Swagger UI: `https://domain-anda.com/docs/` (spec dibaca dari `absensi-openapi.json`
  lewat route `/openapi`; jangan hapus file tersebut). Tautan **API Docs** di ikon topbar dan dashboard hanya tampil
  untuk superadmin; URL `/docs/` dapat dibuka langsung oleh siapa pun yang mengetahui alamatnya.

## 7. Backup & Restore

- Backup manual: menu **Backup** (permission `backup.manage`) → tombol buat backup;
  hasil `.zip` berisi dump SQL + folder uploads di `storage/backups/`.
- Auto backup harian: aktif secara lazy (tanpa cron) pada request pertama tiap hari (00:00 WIB),
  retensi 14 hari; status diatur di menu Backup.
- Restore dibuat otomatis backup `prerestore-*` terlebih dahulu; tetap unduh backup terbaru ke komputer
  sebelum restore besar.
- Unduh berkala backup dari hosting ke komputer sebagai cadangan eksternal.

## 8. Update Versi (File-Only, Tanpa Install Ulang)

1. Buat zip rilis baru dengan `php scripts/build-deploy.php`.
2. Backup dulu via menu Backup (unduh `.zip`).
3. Upload & ekstrak zip baru menimpa file lama di docroot, **kecuali**:
   - `.env` (jangan ditimpa/ dihapus)
   - `storage/backups/` (data backup)
   - `public/uploads/` (foto wajah & bukti absensi)
   - `app/Logs/` (log)
4. Buka domain — self-heal menjalankan migrasi kolom/tabel baru dan seed permission secara idempotent.
5. Cek versi terbaru di bagian profil pada sidebar/drawer menu (`vX.Y.Z`).

## 9. Troubleshooting

| Gejala | Penyebab & solusi |
|---|---|
| HTTP 500 setelah ekstrak | Pastikan `.htaccess` root diekstrak utuh (bukan ber-BOM, tidak ada komentar `;`). Zip builder sudah memverifikasi bebas BOM. Coba rename `.htaccess` sementara untuk mengisolasi masalah mod_rewrite; pastikan hosting mengaktifkan `mod_rewrite`. |
| Halaman putih / 500 tanpa detail | Set `.env` `APP_DEBUG=true` sementara, buka lagi, cek `app/Logs/app-*.log`, lalu kembalikan `APP_DEBUG=false`. |
| Koneksi DB gagal | Cek `DB_HOST` (InfinityFree bukan `localhost`), nama DB, user, pass di panel. Pastikan database sudah dibuat. |
| 403 di `/docs/` atau aset | Pastikan `public/docs/` ikut terunggah dan `absensi-openapi.json` ada di root (dibaca route `/openapi`). |
| Kamera/GPS tidak jalan di HP | Pastikan akses via `https://` (bukan `http://`), izin kamera & lokasi diberikan; gunakan Chrome/Safari terbaru. Fallback: unggah foto + isi koordinat manual di halaman dev (validasi tetap server-side). |
| Tidak bisa login setelah ganti password | Reset via database atau buat ulang admin dengan `php scripts/seed.php` di lingkungan lokal; di hosting hubungi admin DB. |
| File `.env` / `.htaccess` hilang saat upload | File titik tersembunyi tidak terlihat di File Manager; aktifkan opsi tampilkan file tersembunyi atau ekstrak zip langsung di hosting. |

## 10. Catatan Pengembangan (bukan untuk hosting)

- Dev server: `php -S 127.0.0.1:8000 -t public public/router.php` (**wajib** `public/router.php`).
- Lint/validasi: `php -l <file>`, `vendor/bin/phpunit`, lint OpenAPI `npx @redocly/cli lint` dari salinan
  di path tanpa karakter `#` (lihat `AGENTS.md`).
- Build CSS (jika view berubah): `npx --yes tailwindcss@3.4.17 -c tailwind.config.js -i public/css/src.css -o public/css/app.css --minify`.
