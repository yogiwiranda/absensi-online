# Absensi Online

Aplikasi absensi karyawan berbasis web dengan **UI mobile view** untuk clock in / clock out yang terverifikasi **foto kamera** dan **GPS**, lengkap dengan pengelolaan data karyawan, upah harian, kalkulasi & slip gaji harian, serta pengajuan cuti/izin/sakit, lembur, dan revisi absensi.

> Namespace PHP: `Programmerkeren\AbsensiOnline\` · PHP 8.3+ · DIY MVC (tanpa framework) · Tailwind CSS + vanilla JS

## Daftar Isi

- [Gambaran Umum](#gambaran-umum)
- [Fitur](#fitur)
- [Peran Pengguna (RBAC)](#peran-pengguna-rbac)
- [Teknologi](#teknologi)
- [Struktur Proyek](#struktur-proyek)
- [Instalasi & Menjalankan](#instalasi--menjalankan)
- [Konfigurasi](#konfigurasi)
- [Aturan Bisnis Ringkas](#aturan-bisnis-ringkas)
- [Dokumentasi Terkait](#dokumentasi-terkait)
- [Status Pengembangan](#status-pengembangan)

## Gambaran Umum

Absensi Online dirancang untuk karyawan yang bekerja di lapangan maupun kantor. Antarmuka **difokuskan untuk layar ponsel** (mobile-first) sehingga karyawan dapat melakukan absensi langsung dari browser ponsel: kamera untuk mengambil foto absensi, GPS untuk memastikan lokasi, dan tombol sentuh yang nyaman.

- **Backend**: PHP 8.3+ dengan arsitektur MVC buatan sendiri (Router, Controller, Service, Repository, Domain, View) — tanpa Laravel/Symfony.
- **Frontend**: Tailwind CSS + JavaScript vanilla (tanpa jQuery/DataTables), aset lokal agar aplikasi dapat berjalan offline/ramah hosting.
- **Fokus utama**: absensi berbasis foto kamera & lokasi, kalkulasi gaji harian otomatis, slip gaji per periode, dan alur persetujuan pengajuan.

## Fitur

### 1. UI Mobile View
- Layout mobile-first (viewport ponsel 360–430px, kontainer `max-w-md mx-auto`).
- Bottom navigation (Beranda, Absensi, Pengajuan, Slip, Profil) + topbar ringkas.
- Daftar kartu menggantikan tabel; form full-width; tombol sentuh minimal 44px.
- Badge status konsisten (hadir, terlambat, cuti/izin/sakit, alpha, pending/approved/rejected).

### 2. Absensi Karyawan (Inti)
- **Satu langkah**: cukup tekan **Clock In / Clock Out**; halaman menyiapkan kamera otomatis, mengambil foto dan koordinat GPS saat tombol ditekan (tanpa langkah verifikasi terpisah).
- **Pilih shift**: karyawan memilih shift saat clock in (`Non Shift`, `Shift 1` 06:00–15:00, `Shift 2` 14:00–23:00, `Shift 3` 22:00–07:00 lintas hari, atau `WFA` / Work From Anywhere). Shift tersimpan pada absensi dan terkunci saat clock out. Shift 3 yang dimulai dini hari (< 12:00) dicatat pada tanggal mulai shift sebelumnya; clock out Shift 3 dapat dilakukan keesokan hari.
- **WFA**: jam masuk mengikuti pengaturan Non Shift, tetapi radius kantor tidak membatasi (foto & GPS tetap wajib diambil dan jarak tetap dicatat); jam pulang bebas.
- **Pulang cepat**: untuk selain WFA, clock out sebelum jam selesai shift wajib mengisi alasan (maks. 180 karakter) yang dicatat di `notes` sebagai `Pulang cepat (HH:MM): alasan`; status `hadir`/`terlambat` tidak berubah.
- **Clock in** dan **clock out** satu kali per shift/tanggal per karyawan.
- **Foto & lokasi GPS**: kamera (`getUserMedia`) mengambil foto sebagai bukti absensi (canvas maks 1280 px); koordinat dari `navigator.geolocation`, server menghitung jarak (haversine) ke lokasi kantor dan menolak bila di luar radius (kecuali WFA). Absensi web wajib menyertakan foto dari kamera; API menerima foto opsional. Tidak ada fallback upload foto atau isian koordinat manual — validasi akhir selalu di server.
- **Kompresi WebP**: foto absensi baru disimpan server sebagai WebP (maks 1280 px, kualitas 80; fallback JPEG bila ekstensi WebP tidak tersedia) sehingga hemat penyimpanan; foto lama tetap format aslinya.
- **Arsip cloud opsional**: foto lebih tua dari masa arsip (default 90 hari) dapat diunggah otomatis ke Backblaze B2 (bucket private, kredensial di `.env`), lalu file lokal dihapus setelah upload terverifikasi. Foto arsip tetap bisa dibuka lewat route terproteksi (`/attendances/{id}/photo/{in|out}`) yang mengarah ke URL unduh B2 bertoken singkat.
- Status otomatis: `hadir` atau `terlambat` berdasarkan jam mulai shift + toleransi (Non Shift/WFA memakai pengaturan jam masuk, Shift 1–3 memakai jadwal tetap).
- Riwayat absensi: admin melihat semua, karyawan melihat riwayat sendiri; tersedia filter shift dan badge shift.
- **Revisi absensi**: karyawan dapat mengajukan koreksi jam masuk/pulang (mis. lupa clock in atau clock out) dengan memilih shift, mengisi kedua jam final dan alasan (wajib, maks. 500 karakter). Satu pengajuan `pending` per tanggal; revisi ditolak untuk tanggal berstatus cuti/izin/sakit atau yang sudah tercakup periode payroll `final`. Bila disetujui admin/superadmin (tidak boleh menyetujui pengajuan sendiri), jam absensi dan status `hadir`/`terlambat` dihitung ulang server tanpa menghapus foto/GPS yang ada; tanggal yang belum punya absensi dibuatkan baris baru (tanpa foto/GPS). Revisi pada periode payroll `draft` memerlukan **Generate Ulang Draft** sebelum finalisasi. Tersedia di web, menu **Pengajuan → Revisi Absensi**, dan REST API v1.

### 3. Data Master & Akun
- **Divisi**: CRUD master divisi (aktif/nonaktif). Divisi nonaktif tidak dapat dipilih untuk penugasan baru, tetapi karyawan yang sudah berada di divisi tersebut tetap dapat disimpan. Divisi yang masih dipakai karyawan tidak dapat dihapus.
- **Data karyawan**: NIP/kode (wajib, unik, maks. 30 karakter), nama, **divisi** (wajib), kategori (**Tetap**, **Kontrak**, **Harian**), jabatan, kontak, tanggal masuk, status aktif, akun login (opsional, tertaut 1:1).
- **Registrasi & tambah pengguna terpadu**: formulir registrasi publik maupun tambah pengguna admin sekaligus membuat akun + data karyawan yang tertaut dalam satu transaksi (NIP, kategori, dan divisi wajib). Registrasi publik menghasilkan akun & karyawan nonaktif sampai diaktifkan admin; aktivasi/nonaktivasi akun menyinkronkan status karyawan.
- **Backfill otomatis**: user lama yang belum punya data karyawan dibuatkan karyawan aktif/nonaktif mengikuti akunnya dengan NIP sementara `USR-<id>` (idempotent saat boot/seed).
- **Setting upah harian**:
  - Berlaku **untuk semua** karyawan harian (upah global), atau
  - Berlaku **perorangan** (spesifik satu karyawan), dengan rentang tanggal berlaku (`effective_from`–`effective_to`).
  - Prioritas: upah perorangan mengalahkan upah global pada tanggal yang berlaku.
  - Validasi: nominal > 0, rentang tidak overlap untuk karyawan yang sama.

### 4. Penggajian Harian
- **Auto kalkulasi gaji harian** hanya untuk karyawan berkategori **Harian** (Tetap & Kontrak tidak masuk payroll harian).
- Perhitungan per periode:
  - Gaji pokok = jumlah hari hadir/terlambat × upah harian efektif tanggal bersangkutan.
  - Lembur = menit lembur **approved** × tarif lembur per jam.
  - Gaji bersih = gaji pokok + lembur − potongan.
  - Data disimpan sebagai **snapshot** (tidak berubah walau master diubah).
- **Finalisasi periode** hanya dapat dilakukan jika sudah ada slip dengan minimal satu hari kerja berbayar (hadir/terlambat), seluruh absensi berbayar pada periode sudah lengkap **clock in & clock out**, dan snapshot slip `draft` masih sesuai dengan data absensi terbaru (tanggal, jam masuk/pulang, status). Bila absensi dilengkapi atau direvisi setelah generate, gunakan tombol **Generate Ulang Draft** di halaman periode lalu finalkan.
- **Print slip gaji** per karyawan per periode (PDF via Dompdf), bisa cetak semua atau per karyawan.
- **Karyawan harian hanya dapat melihat & mencetak slip gajinya sendiri dari periode berstatus final**; slip periode draft dan akses slip karyawan lain ditolak (403). Admin/pengelola payroll (`payroll.generate`/`payroll.print`) tetap dapat melihat semua status.

### 5. Pengajuan (Fitur Lanjutan)
- **Cuti / Ijin / Sakit**: pengajuan dengan rentang tanggal, alasan, dan lampiran opsional. Alur `pending → approved/rejected` oleh admin/superadmin. Bila disetujui, tanggal terlibat ditandai pada absensi (hanya tanggal yang belum ada clock in). Pengajuan sendiri tidak dapat disetujui sendiri.
- **Lembur**: pengajuan tanggal, jam mulai/selesai, durasi dihitung server, uraian pekerjaan. Alur `pending → approved/rejected`. Hanya lembur yang disetujui yang masuk perhitungan gaji.
- **Revisi Absensi**: pengajuan koreksi jam masuk/pulang untuk tanggal absensi tertentu (shift, `clock_in_at`, `clock_out_at`, alasan). Alur `pending → approved/rejected` oleh admin/superadmin; pengajuan sendiri tidak dapat diproses sendiri. Persetujuan memperbarui/membuat baris absensi dan menghitung ulang status; penolakan tidak mengubah absensi. Badge dashboard menandai pending untuk approver dan hasil baru (belum dilihat) untuk karyawan.

### 6. RBAC (Role-Based Access Control)
Tiga peran tersedia: **superadmin**, **admin**, **user**. Hak akses diatur per permission key dan dapat dikelola di halaman Hak Akses (superadmin).

### 7. Pendukung
- Autentikasi dengan rate limiting percobaan login, CSRF protection, sesi aman.
- Setting absensi (koordinat kantor, radius, jam masuk & jam pulang Non Shift/WFA, toleransi keterlambatan, tarif lembur).
- Backup & restore (dump SQL + uploads), backup otomatis harian dengan retensi.
- Arsip foto absensi ke Backblaze B2: aktif/nonaktif + masa arsip + Tes Koneksi B2 + Jalankan Sekarang di menu **Backup**; proses otomatis harian lazy tanpa cron.
- REST API v1 dengan API client key + dokumentasi Swagger UI (OpenAPI 3.1); tautan **API Docs** di ikon topbar dan dashboard hanya tampil untuk **superadmin**, sedangkan URL `/docs/` tetap tersedia langsung.
- Pengguna: kelola akun (sekaligus data karyawan), profil, ganti password; aktivasi akun menyinkronkan karyawan tertaut.

## Peran Pengguna (RBAC)

| Modul | Permission | superadmin | admin | user |
|-------|-----------|:---:|:---:|:---:|
| Dashboard | `dashboard.view` | ✅ | ✅ | ✅ |
| Absensi | `attendance.view`, `attendance.clock`, `attendance.manage` | ✅ | ✅ | view + clock |
| Karyawan & Divisi | `employee.view`, `employee.manage` | ✅ | ✅ | — |
| Upah | `wage.manage` | ✅ | ✅ | — |
| Gaji | `payroll.view`, `payroll.generate`, `payroll.print` | ✅ | ✅ | lihat slip sendiri |
| Pengajuan | `leave.view`, `leave.create`, `leave.approve`, `overtime.view`, `overtime.create`, `overtime.approve`, `revision.view`, `revision.create`, `revision.approve` | ✅ | ✅ | view + create |
| Laporan | `report.view`, `report.export` | ✅ | ✅ | — |
| Pengaturan | `user.manage`, `permissions.manage`, `api_client.manage`, `backup.manage` | ✅ | semua kecuali `permissions.manage` | — |

- **superadmin**: seluruh hak akses (`*`).
- **admin**: seluruh hak akses kecuali kelola hak akses (`permissions.manage`).
- **user**: dashboard, absensi (clock in/out + lihat milik sendiri), pengajuan cuti/lembur/revisi absensi (buat + lihat milik sendiri), dan slip gaji milik sendiri yang periodenya sudah **final**.

## Teknologi

| Lapisan | Teknologi |
|---------|-----------|
| Bahasa | PHP 8.3+ (`declare(strict_types=1)`, PSR-4) |
| Arsitektur | DIY MVC tanpa framework |
| Database | MySQL via PDO |
| Frontend | Tailwind CSS + vanilla JS (aset lokal) |
| PDF | Dompdf (slip gaji) |
| Excel (opsional) | PhpSpreadsheet (export rekap) |
| Logging | Monolog |
| Env | vlucas/phpdotenv |
| Testing | PHPUnit 12 |
| API | REST API v1 + OpenAPI 3.1 + Swagger UI statis |

## Struktur Proyek

```
app/
  App/            Router, View, Csrf, Flasher, Logging, Image
  Config/         Database (PDO singleton)
  Controller/     Controller web (+ Api/ untuk REST API)
  Domain/         Entity/DTO domain
  Exception/      ValidationException
  Middleware/     MustLogin, MustNotLogin, MustPermission, ApiAuth
  Model/          Request DTO
  Repository/     Akses data per tabel (raw PDO)
  Service/        Validasi + transaksi + logika bisnis
  View/           Template mobile (header bottom-nav, footer, modul)
  routes.php      Definisi seluruh route
config/           app.php (konstanta), b2.php (env B2), database.php
public/           Document root: index.php, router.php, css/, js/, uploads/, docs/
scripts/          seed.php (migrasi + seed), build-deploy.php
storage/backups/  Hasil backup
tests/            PHPUnit tests
docs/             logika-bisnis.puml (diagram logika bisnis)
```

## Instalasi & Menjalankan

> Status: aplikasi sudah diimplementasikan dan dirilis; lihat `CHANGELOG.md` serta bagian *Work State* di `AGENTS.md`.

```bash
# 1. Install dependensi
composer install

# 2. Salin .env.example ke .env lalu sesuaikan koneksi database
#    DB_NAME=absensi_online, DB_NAME_TEST=absensi_online_test

# 3. Migrasi + seed data awal (admin, permission, setting)
php scripts/seed.php

# 4. Jalankan dev server (WAJIB dengan router script)
php -S 127.0.0.1:8000 -t public public/router.php

# 5. Jalankan test
composer test
```

> **Catatan kamera & GPS**: browser hanya mengizinkan `getUserMedia` dan `navigator.geolocation` pada secure context (HTTPS atau `localhost`/`127.0.0.1`). Untuk pengujian di HP fisik gunakan `localhost` atau HTTPS tunnel. Tanpa itu kamera & GPS diblokir browser sehingga absensi web tidak dapat dilakukan (tidak ada fallback upload/koordinat manual).

## Konfigurasi

- `config/app.php` — konstanta aplikasi: `APP_NAME`, `APP_SHORT`, `APP_VERSION`, cookie `ABS-SESSION`, `ABS-FLASH`, `ABS-CSRF`, durasi sesi, path upload & backup.
- `config/database.php` — koneksi PDO dari `$_ENV` (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_NAME_TEST`).
- `config/b2.php` — kredensial Backblaze B2 dari `.env` (`B2_KEY_ID`, `B2_APPLICATION_KEY`, `B2_BUCKET_NAME`, `B2_BUCKET_ID`; opsional `B2_AUTH_BASE_URL` untuk mock server). Kredensial tidak disimpan di database/backup.
- Setting runtime di `app_settings`: koordinat kantor, radius absensi (default 100 m), jam masuk Non Shift/WFA (default 08:00), jam pulang Non Shift/WFA (default 17:00), toleransi keterlambatan (default 15 menit), tarif lembur per jam, izin registrasi publik (dikelola superadmin di `/permissions`), serta arsip foto (`photo_archive_enabled` default nonaktif, `photo_archive_days` default 90, `photo_archive_last_run` — dikelola di menu **Backup**).

## Aturan Bisnis Ringkas

1. **Absensi per tanggal mulai shift**: satu baris per karyawan per tanggal; clock out hanya setelah clock in. Shift 3 lintas hari dicatat pada tanggal mulai shift.
2. **Foto kamera & GPS wajib lolos di server**: foto kamera valid (wajib di web, opsional di API) dan jarak lokasi ≤ radius kantor bagi Non Shift/Shift 1–3; WFA bebas radius tetapi koordinat & jarak tetap dicatat.
3. **Keterlambatan**: clock in setelah jam mulai shift + toleransi → status `terlambat`, selain itu `hadir`.
4. **Pulang cepat**: clock out sebelum jam selesai shift (selain WFA) wajib alasan (maks. 180 karakter) yang dicatat di `notes`; status absensi tidak berubah.
5. **Upah efektif**: baris perorangan aktif > baris global aktif pada tanggal tersebut.
6. **Karyawan & divisi**: NIP dan divisi wajib; NIP unik maks. 30 karakter. Divisi nonaktif tidak dapat dipakai untuk penugasan baru. Registrasi publik dan tambah pengguna admin membuat akun + karyawan secara atomik; aktivasi akun menyinkronkan status karyawan.
7. **Hanya karyawan Harian** yang dihitung gaji harian dan mendapat slip; karyawan Tetap/Kontrak tetap bisa absensi dan mengajukan cuti/lembur.
8. **Hari berbayar default**: `hadir` dan `terlambat`. `cuti/izin/sakit` dan `alpha` tidak berbayar (default).
9. **Lembur**: hanya pengajuan berstatus `approved` yang dihitung.
10. **Snapshot**: slip gaji menyimpan salinan nama, kode, kategori, dan nominal saat generate sehingga perubahan master tidak mengubah slip lama.
11. **Persetujuan**: pengajuan cuti/izin/sakit & lembur disetujui admin/superadmin; tidak boleh menyetujui pengajuan sendiri.
12. **Akses slip**: role `user` yang tertaut ke data karyawan hanya bisa melihat slip miliknya sendiri dan hanya bila periode penggajian sudah berstatus `final` (draft → 403); admin/pengelola payroll tetap melihat semua status.
13. **Dokumentasi API**: tautan API Docs hanya untuk superadmin; URL `/docs/` tetap dapat diakses langsung.
14. **Foto WebP & arsip B2**: foto absensi baru disimpan sebagai WebP (maks 1280 px); bila arsip B2 aktif, foto lebih tua dari masa arsip diunggah ke B2, ditandai `clock_in_cloud_at`/`clock_out_cloud_at`, lalu file lokal dihapus hanya setelah upload terverifikasi. File lokal yang gagal diunggah tetap utuh. Akses foto wajib login (pemilik atau pengelola absensi).
15. **Revisi absensi**: karyawan hanya mengajukan untuk dirinya sendiri; shift dikenal, kedua jam final wajib (keluar > masuk, durasi maks. 24 jam, tidak di masa depan), alasan wajib maks. 500 karakter. Tanggal hasil revisi mengikuti aturan tanggal mulai shift (Shift 3 dini hari memakai tanggal kemarin). Hanya satu pengajuan `pending` per tanggal; ditolak bila tanggal masuk periode payroll `final` atau absensi berstatus cuti/izin/sakit. Approve bersifat all-or-nothing dan menghitung ulang status dari jam masuk + toleransi tanpa menghapus foto/GPS; penolakan tidak mengubah absensi. Revisi pada periode `draft` tidak otomatis memperbarui slip - lakukan Generate Ulang Draft sebelum finalisasi.

Lihat diagram lengkap di `docs/logika-bisnis.puml`.

## Dokumentasi Terkait

- [`AGENTS.md`](AGENTS.md) — konvensi teknis, arsitektur, skema DB, aturan bisnis, RBAC, workflow pengembangan.
- [`docs/logika-bisnis.puml`](docs/logika-bisnis.puml) — diagram PlantUML: alur login/RBAC, absensi, kalkulasi gaji & slip, approval pengajuan, dan ER database.
- [`PANDUAN-DEPLOY-HOSTING.md`](PANDUAN-DEPLOY-HOSTING.md) — panduan deploy ke shared hosting, termasuk setup arsip foto Backblaze B2.

## Status Pengembangan

Aplikasi sudah berjalan stabil dan teruji dengan PHPUnit (`vendor/bin/phpunit`). Riwayat rilis, perubahan fitur, dan status pekerjaan terbaru ada di `CHANGELOG.md` dan bagian *Work State* pada `AGENTS.md`.
