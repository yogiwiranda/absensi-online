# AGENTS.md — Absensi Online

## Project

Custom PHP 8.3+ MVC app untuk **absensi online karyawan berbasis mobile view**: clock in / clock out dengan foto kamera & GPS, data master karyawan + divisi + upah harian, registrasi akun terpadu dengan data karyawan, kalkulasi & slip gaji harian, serta pengajuan cuti/izin/sakit & lembur. Bukan framework — DIY MVC dibangun dari nol (tanpa Laravel/Symfony). Namespace `Programmerkeren\AbsensiOnline\`. Deps: monolog + phpdotenv + dompdf (slip gaji PDF) + phpspreadsheet (export rekap opsional) (prod), phpunit (dev). Frontend: **Tailwind CSS + vanilla JS** (tanpa jQuery/DataTables/Adminator), **mobile-first** (UI difokuskan untuk layar ponsel: `max-w-md`/viewport meta, bottom navigation, tombol sentuh ≥ 44px). Aset lokal: `public/css/app.css`, `public/js/app.js`, `public/js/sweetalert2.min.js` (toast flash).

Dokumen terkait: `README.md` (gambaran umum) dan `docs/logika-bisnis.puml` (diagram logika bisnis).

## Commands

```bash
composer install                          # install deps
php -l <file>                             # lint (pakai PHP 8.3)
php scripts/seed.php                      # migrateSchema() idempotent + seed master + permissions + admin (prod)
php scripts/seed.php test                 # sama untuk DB test
vendor/bin/phpunit                        # jalankan seluruh suite
vendor/bin/phpunit --filter=NamaTest      # jalankan satu test
composer test                             # = seed test + phpunit
php -S 127.0.0.1:8000 -t public public/router.php   # dev server (WAJIB router script; lihat catatan)
php scripts/build-deploy.php              # zip deploy hosting -> Desktop (self-verify root-level + BOM-free)
php scripts/build-deploy.php --out="D:\path\custom.zip"  # override lokasi output
npx @redocly/cli lint absensi-openapi.json                 # validasi spec (jalankan dari salinan tanpa "#" di path; lihat catatan deploy/lint)
```

## Deploy (zip shared hosting: InfinityFree / Hostinger)

- `php scripts/build-deploy.php` (staging temp → `composer install --no-dev` → **strip UTF-8 BOM** semua file teks → zip entries **di root**, forward slash → self-verify; gagal = exit non-zero). **File baru/wajib deploy (`.htaccess` root, panduan, script) harus di-commit TANPA BOM** — builder hanya men-strip di staging, repo harus bersih.
- Verifikasi bawaan builder: top-level = `app config docs public scripts storage vendor` + `.env.example .gitignore .htaccess composer.json composer.lock PANDUAN-DEPLOY-HOSTING.md absensi-openapi.json` (tanpa wrapper/`./`/backslash); `.htaccess` root & `public/.htaccess` bebas BOM (cek byte dari dalam zip), root `.htaccess` tanpa baris komentar `;`; tanpa `.env`/tests/logs/backup-zip; `APP_VERSION` sesuai; spec JSON valid; `uploads/Logs` hanya `.gitkeep`, `storage/backups` kosong.
- `.htaccess` root: blok `app|config|docs|scripts|storage|vendor|tests` + rewrite semua request → `public/` (docroot hosting = htdocs/public_html, tak bisa arahkan vhost ke `public/`). **Tanpa install.php** — boot self-heal migrate+seed cukup isi `.env` lalu buka domain (panduan: `PANDUAN-DEPLOY-HOSTING.md`). Asset rilis: `gh release upload <tag> <zip> --clobber`.

> **PENTING (dev server & Apache/Laragon)**: `php -S` **wajib** menyertakan `public/router.php` — tanpa itu file statis nyata bisa 404 dan route tak konsisten. Di Apache/Laragon `public/.htaccess` me-rewrite non-file/non-dir ke `index.php`; `Router::run()` membaca path dari `PATH_INFO` **dengan fallback `parse_url(REQUEST_URI, PHP_URL_PATH)`** — logika yang sama dipakai `app/View/header.php` untuk deteksi path (navbar active). **Document root vhost harus mengarah ke folder `public/`**.

> **PENTING (lint OpenAPI)**: `npx @redocly/cli lint` harus dijalankan dari salinan spec di path **tanpa karakter `#`** (workspace ini ada di `#PROGRAMMING`, yang dibaca redocly sebagai fragment URI → warning palsu). Salin `absensi-openapi.json` + `redocly.yaml` ke folder temp lalu lint di sana; target 0 error/0 warning.

> **PENTING (kamera & GPS)**: kamera (`getUserMedia`) dan `navigator.geolocation` browser **hanya berjalan di secure context** (HTTPS atau `localhost`/`127.0.0.1`). Saat dev di HP fisik via LAN (`http://192.168.x.x`) kamera/GPS diblokir browser — pakai `localhost` di perangkat atau HTTPS tunnel. **Tidak ada fallback** upload foto/koordinat manual; absensi web wajib mengambil foto dari kamera (`window.AbsCamera`) + GPS, validasi tetap di server (data URL foto + haversine radius).

## Architecture

```
public/index.php (boot: self-heal migrate+seed → auto backup) → app/routes.php → Router::run()
```

- **Boot** (`public/index.php`): `require` autoload → self-heal `migrateSchema/seedMasterData/seedPermissions/seedAdminUser` + `backfillEmployeesForUsers()` (akun lama tanpa karyawan dibuatkan karyawan placeholder idempotent; update file-only di hosting tanpa SSH aman; kegagalan hanya di-log) → `BackupService::maybeAutoBackup()` (backup harian lazy) → `require app/routes.php`. `scripts/seed.php` menjalankan urutan yang sama untuk CLI.
- **Router** (`app/App/Router.php`): static route registry; route path dikompilasi sebagai regex `#^...$#`, first-match wins. Middleware chain berjalan sebelum method controller. Semua **POST** divalidasi CSRF (`Csrf::validate($_POST["_csrf"] ?? "")`) → gagal `View::renderError(419)`. Route tak dikenal → **404**; `\Throwable` tak tertangani → log `app.log` + **500** (mode test tetap rethrow). Entry middleware bisa `Class::class` atau `[Class::class, ...args]` (didukung nested).
- **Views**: `View::render($name, $model)` untuk halaman ber-login — `extract()` + render `app/View/header.php` (topbar + bottom-nav mobile, sidebar/offcanvas) → view → `footer.php`, output di-buffer lalu `Csrf::injectForms()` (**auto-inject `_csrf` ke semua form `method=post`**, tanpa mengubah view). `View::renderAuth()` untuk login/register (layout auth terpisah, CSRF ditulis manual di form). `View::renderError($code)` halaman error mandiri. `View::redirect()` / `download()` / `json()` no-op di mode test.
- **Models**: Request DTO (`app/Model/`), Domain (`app/Domain/`). **Repository** raw PDO per tabel. **Service** validasi + transaksi + logika bisnis.
- **REST API v1** (`/api/v1`): controller tipis di `app/Controller/Api/` (base `ApiController`: `input()` JSON, serializer domain, `fail()/notFound()/validation()`), memakai Service/Repository yang sama dengan web. Auth header `X-API-Key` = **API client key** (`absk_` + 64 hex) dari tabel `api_clients`; **tidak ada endpoint login API** — key dibuat admin di menu **API Client** (`/api-clients`, permission `api_client.manage`), hanya ditampilkan sekali, disimpan sebagai **hash SHA-256** (`token_hash CHAR(64) UNIQUE`). Client terikat user pemilik (`user_id`, FK cascade); middleware `ApiAuth(?permission)` memvalidasi key (aktif, belum kedaluwarsa, pemilik aktif) lalu hak efektif = **irisan scope client ∩ hak pemilik** (`PermissionService::userHas`). Token sesi web (64 hex polos) **ditolak** di API. Router: path `/api/*` melewati CSRF, 404/500 JSON, dan berhenti bila `ApiAuth::denied()`. `View::json()` tidak `exit()` di mode test (rekam `View::$lastJson/$lastStatus`); `ApiController::$rawBody` = hook test pengganti `php://input`. Spesifikasi `absensi-openapi.json` (OAS 3.1.2) + `redocly.yaml`. **Dokumentasi**: Swagger UI statis di `public/docs/` (aset vendored di `public/docs/swagger/`, URL `/docs/`) memuat spec dari route publik `GET /openapi` (`DocsController`). **Route di `public/` jangan berekstensi `.json`** — `public/.htaccess` memblokir semua request `*.json` sehingga route tidak pernah tercapai (403); file fisik spec tetap `absensi-openapi.json` di root, hanya dibaca PHP. Ikon buku di topbar `header.php` dan tautan dashboard hanya tampil untuk superadmin; `/docs/` dan `/openapi` tetap publik.
- **API Client (web)**: `GET/POST /api-clients` + toggle/regenerate/delete (`ApiClientController`, service `ApiClientService`, repo `ApiClientRepository`) di bawah permission `api_client.manage` (modul Pengaturan, default admin). Form membuat key sekali tampil (`ApiClient/created.php`, tombol copy `data-copy-target` di `app.js`); key disimpan hanya sebagai hash SHA-256. Pemilik client = admin pembuat; `expires_at` disimpan sebagai akhir hari (23:59:59) atau NULL.
- **Middleware**: interface `before(): void`; `MustLogin` (redirect /login), `MustNotLogin` (redirect `/`), `MustPermission` (menerima key permission → 403 via `View::renderError`).
- **Session**: cookie `ABS-SESSION`, 5h (18000s), row di tabel `sessions` (id 64-hex, user_id, expires_at, csrf_token). `SessionService::current()` baca `$_COOKIE`, tolak user non-aktif.
- **Flash**: cookie `ABS-FLASH`, 30s; **modal alert** di tengah layar ala Bootstrap (overlay gelap, kartu putih, ikon status berwarna, auto-close 4 dtk, tutup tombol/Esc/klik luar) dirender `app.js` di `footer.php`; `window.absToast` = toast kecil SweetAlert2 untuk error kamera/GPS; `Flasher::getFlash()` menghapus cookie setelah dibaca (one-shot).
- **Logging**: Monolog `StreamHandler` → `app/Logs/<name>.log` (`app.log`, `backup.log`, `auth.log`).

## DB (MySQL via PDO singleton)

`Database::getConnection(string $env = "test")` — singleton PDO per process (call pertama menentukan env; boot `index.php` memanggil `"prod"`). `Database::freshConnection($env)` untuk paksa koneksi baru (dipakai test). Config dari `config/database.php` (`$_ENV` dgn fallback): host 127.0.0.1:3306 root/blank; prod `absensi_online`, test `absensi_online_test` (bisa dioverride `.env`).

Tabel: `users` (`email` UNIQUE VARCHAR 254, role `superadmin/admin/user`, `is_active`), `sessions`, `api_clients` (`token_hash` SHA-256 UNIQUE, `scopes` comma-separated permission keys, `expires_at` BIGINT NULL, `is_active`, `user_id` FK users CASCADE), `permissions` + `role_permissions` (RBAC, PK `role+permission_key`, FK cascade ke `permissions`), `app_settings` (key-value: `allow_registration`, `office_latitude`, `office_longitude`, `attendance_radius_m` default 100, `work_start_time` default `08:00`, `late_tolerance_min` default 15, `overtime_rate_per_hour` default 0, `seed_version`), `login_attempts` (scope `username/ip`, unique scope+key, `locked_until`), `divisions` (`name` VARCHAR 80 UNIQUE, `is_active`), `employees` (`user_id` FK users SET NULL UNIQUE NULL — akun login karyawan, `division_id` FK divisions SET NULL NULL, `nip` VARCHAR 30 UNIQUE, `name`, `category` ENUM `tetap/kontrak/harian`, `position`, `phone`, `join_date`, `is_active`, `is_dummy`), `daily_wages` (`employee_id` FK employees CASCADE **NULL = berlaku semua**, `amount` DECIMAL 14,2, `effective_from` DATE, `effective_to` DATE NULL, `is_active`, `created_by` SET NULL; upah efektif tanggal = baris perorangan aktif lebih diprioritaskan daripada baris global), `attendances` (`employee_id` FK CASCADE, `attendance_date` DATE, `clock_in_at` DATETIME NULL, `clock_out_at` DATETIME NULL, `clock_in_lat/lng` & `clock_out_lat/lng` DECIMAL(10,7), `clock_in_distance_m`/`clock_out_distance_m` INT, `clock_in_photo`/`clock_out_photo` VARCHAR NULL, `status` ENUM `hadir/terlambat/cuti/izin/sakit/alpha`, `notes`, UNIQUE (`employee_id`,`attendance_date`)), `leave_requests` (`employee_id` FK CASCADE, `type` ENUM `cuti/izin/sakit`, `start_date`, `end_date`, `reason`, `attachment` VARCHAR NULL, `status` ENUM `pending/approved/rejected` default `pending`, `reviewed_by` FK users SET NULL, `reviewed_at` DATETIME NULL, `review_note` VARCHAR NULL), `overtime_requests` (`employee_id` FK CASCADE, `overtime_date` DATE, `start_time` TIME, `end_time` TIME, `duration_minutes` INT, `description`, `status` ENUM `pending/approved/rejected`, `reviewed_by`, `reviewed_at`, `review_note`), `payroll_periods` (`id`, `start_date`, `end_date`, `status` ENUM `draft/final`, `generated_at`, `generated_by` FK users SET NULL, UNIQUE (`start_date`,`end_date`)), `daily_payslips` (`period_id` FK payroll_periods CASCADE, `employee_id` FK employees RESTRICT, snapshot `employee_name`, `employee_code`, `category`, `daily_wage` DECIMAL 14,2, `days_present` INT, `base_total` DECIMAL 14,2, `overtime_minutes` INT, `overtime_total` DECIMAL 14,2, `deduction` DECIMAL 14,2, `take_home_pay` DECIMAL 14,2, `details` JSON/TEXT, UNIQUE (`period_id`,`employee_id`)). Semua migrasi idempotent via `migrateSchema()` + `ensureColumn()` di `scripts/seed.php` (CREATE TABLE → ensureColumn → seed master → seed admin).

- **Migrasi hapus wajah (v1.3.0)**: `migrateSchema()` memanggil `dropColumn()` (helper idempotent `scripts/seed.php`) untuk `employees.face_descriptor`, `employees.face_photo`, `attendances.clock_in_face_score`, `attendances.clock_out_face_score` + `DELETE FROM app_settings WHERE setting_key = 'face_match_threshold'`. `employees.is_dummy` di-`ensureColumn` `AFTER is_active`.

## Aturan Bisnis Absensi & Penggajian

- **Karyawan & kategori**: `tetap`, `kontrak`, `harian`. Hanya karyawan `harian` yang dihitung gaji harian & mendapat slip gaji periode; karyawan `tetap`/`kontrak` tetap bisa absensi & mengajukan cuti/lembur tetapi tidak masuk payroll harian.
- **Master divisi** (`DivisionService`): CRUD `/divisions` di bawah permission `employee.manage`; nama wajib/unik (case-insensitive), divisi nonaktif tetap tercatat pada karyawan lama tetapi tidak dapat dipilih untuk penugasan baru, divisi yang masih direferensikan karyawan tidak dapat dihapus.
- **Registrasi terpadu & backfill** (`UserService`, `EmployeeService`): registrasi publik dan tambah pengguna admin menerima data akun + karyawan dan menyimpannya atomik (`users` + `employees`); NIP wajib, unik, maks 30 karakter; divisi wajib ada & aktif untuk penugasan baru; registrasi publik membuat akun nonaktif. `toggleActive` user menyinkronkan `employees.is_active` dalam transaksi. Akun lama tanpa karyawan di-backfill idempotent (`USR-<id>`, `harian`, divisi `Umum`) saat boot/seed.
- **Setting upah harian** (`WageService`): baris `daily_wages` dengan `employee_id = NULL` berlaku untuk **semua** karyawan harian; baris perorangan (`employee_id` terisi) **mengalahkan** baris global untuk tanggal berlaku. Validasi: nominal > 0, `effective_to` ≥ `effective_from`, tidak boleh ada rentang aktif perorangan yang overlap untuk karyawan yang sama; menonaktifkan/menghapus tidak mengubah slip yang sudah di-generate (snapshot).
- **Absensi (clock in/out)** (`AttendanceService`):
  - UI satu langkah: kamera disiapkan otomatis saat halaman dibuka (`window.AbsCamera` di `app.js`); tombol Clock In/Out mengambil foto (`photo_data` data URL JPEG) + GPS (`navigator.geolocation`) sekaligus lalu mengirim ke server. Tidak ada upload file/manual koordinat.
  - Satu baris per karyawan per tanggal (UNIQUE `employee_id+attendance_date`); `attendance_date` = tanggal lokal Asia/Jakarta saat clock in.
  - **Foto kamera**: `Image::fromDataUrl()` validasi data URL + MIME gambar nyata (JPEG/PNG/WEBP, maks 2 MB) lalu simpan acak di `public/uploads/attendance/`. Web: foto **wajib** (`$requirePhoto = true`). API: `photo` opsional (`$requirePhoto = false`); field lama `descriptor` diabaikan. `clock_in_photo`/`clock_out_photo` menyimpan path relatif `attendance/<file>`; file dihapus bila insert/update DB gagal.
  - **GPS**: kirim lat/lng dari `navigator.geolocation`; server hitung haversine ke `office_latitude/office_longitude`; tolak bila `distance > attendance_radius_m` (default 100 m). Simpan koordinat + jarak. Validasi server-side wajib (jangan percaya klaim klien).
  - **Clock in**: hanya sekali per tanggal; status `terlambat` bila waktu clock in > `work_start_time + late_tolerance_min` (default 08:00 + 15 menit), selain itu `hadir`.
  - **Clock out**: hanya setelah clock in dan sekali per tanggal; validasi foto + GPS sama; mengisi `clock_out_at`. Tanpa clock out tetap dihitung hadir pada draft, tetapi periode belum dapat difinalkan sampai clock out lengkap.
- **Kalkulasi gaji harian** (`PayrollService::generate()`):
  - Periode dari `start_date` s.d. `end_date` (inklusif). Hanya karyawan `harian` aktif (kecuali ditentukan lain) yang dihitung.
  - `days_present` = jumlah `attendances` status `hadir`/`terlambat` dalam periode. `cuti/izin/sakit` **tidak** dihitung sebagai hari berbayar (default; dapat diubah lewat setting jika dibutuhkan). `alpha` tidak berbayar.
  - `daily_wage` = upah efektif karyawan (perorangan > global) pada tanggal-tanggal periode; bila upah berubah di tengah periode, `base_total` = Σ (upah efektif tanggal × status hadir pada tanggal itu), `daily_wage` slip = upah pada hari terakhir berbayar atau rata-rata tertimbang (detail per hari disimpan di `details` JSON).
  - `overtime_total` = Σ menit `overtime_requests` berstatus `approved` pada periode × (`overtime_rate_per_hour` / 60); bila `overtime_rate_per_hour` = 0 → 0.
  - `take_home_pay = base_total + overtime_total − deduction`. Generate menyimpan snapshot (tidak berubah walau master diubah). Upsert per `(period_id, employee_id)` saat regenerate periode `draft`.
  - **Finalisasi** (`PayrollService::setStatus(..., "final")` + `finalizeIssues()`): ditolak bila belum ada slip, total `days_present` = 0, snapshot rincian slip memuat hari berbayar tanpa clock in/out, atau `attendances` terkini milik karyawan dalam slip masih `hadir`/`terlambat` tanpa `clock_out_at`. Cuti/izin/sakit/alpha diabaikan. Bila clock out dilengkapi setelah generate, regenerate draft dulu. UI menampilkan daftar penghalang dan menonaktifkan tombol Finalkan; validasi server tetap penentu utama.
- **Slip gaji** (`PayrollController`): tampilan mobile + **PDF Dompdf** (`View/Payroll/payslip_pdf.php`) per karyawan per periode; **print/cetak semua** atau per karyawan. **Karyawan harian (role `user` yang tertaut ke `employees.user_id`) hanya bisa melihat & mencetak slip gajinya sendiri yang periodenya berstatus `final`** — route `GET /payslips` memfilter `employee_id = current employee` + `periods.status = final`; akses slip orang lain → **403**; akses langsung slip periode `draft` milik sendiri (detail/PDF/API) → **403** pesan masih draft; admin/superadmin dengan permission `payroll.generate`/`payroll.print` bisa semua status (draft & final). API v1 mengikuti aturan sama: non-manager hanya menerima periode/slip `final` (`/api/v1/payroll/periods`, `/api/v1/payslips`, detail, dan `periods/{id}/slips` draft → 403), serializer slip menyertakan `period_status`.
- **Pengajuan cuti/izin/sakit** (`LeaveService`): karyawan membuat pengajuan (`type`, rentang tanggal, alasan, lampiran opsional); validasi tanggal tidak mundur, `end_date ≥ start_date`, tidak overlap dengan pengajuan `pending/approved` lain. Status awal `pending` → admin/superadmin (`leave.approve`) approve/reject (+ catatan). Bila **approved**, sistem menandai `attendances` tanggal-tanggal tersebut dengan status `cuti`/`izin`/`sakit` (hanya tanggal yang belum ada clock in; bila sudah ada absensi → tolak/lewati dan catat di review_note). Reject tidak mengubah absensi. Pengajuan milik sendiri tidak boleh di-approve sendiri.
- **Pengajuan lembur** (`OvertimeService`): karyawan membuat (`overtime_date`, `start_time`, `end_time`, uraian); validasi `end_time > start_time`, durasi dihitung server (`duration_minutes`), tidak overlap dengan lembur `pending/approved` lain. Approval admin/superadmin (`overtime.approve`); hanya yang `approved` masuk ke payroll.
- **Nomor/format**: tidak ada nomor dokumen khusus; ID slip = `period_id + employee_id` (atau `SLIP-YYYYMM-<employee_code>` untuk tampilan).

## RBAC

- `PermissionService::PERMISSIONS` (module → key): Dashboard `dashboard.view`; Absensi `attendance.view`, `attendance.clock`, `attendance.manage`; Karyawan `employee.view`, `employee.manage`; Upah `wage.manage`; Gaji `payroll.view`, `payroll.generate`, `payroll.print`, `payslip.view.own`; Pengajuan `leave.view`, `leave.create`, `leave.approve`, `overtime.view`, `overtime.create`, `overtime.approve`; Laporan `report.view`, `report.export`; Pengaturan `user.manage`, `permissions.manage`, `api_client.manage`, `backup.manage`.
- Default (di `PermissionService::DEFAULTS`, di-seed via `ensureSeeded(APP_VERSION)` dan di-gate `app_settings.seed_version`): `superadmin` = semua (`*`); `admin` = semua kecuali `permissions.manage` (dan `api_client.manage`); `user` = `dashboard.view, attendance.clock, attendance.view, leave.view, leave.create, overtime.view, overtime.create, payslip.view.own` (plus `payroll.view` **dibatasi server-side hanya slip milik sendiri** lewat tautan `employees.user_id`).
- Halaman `/permissions` (superadmin) mengelola tab per role + toggle `allow_registration` + setting absensi (koordinat kantor, radius, jam masuk, toleransi, tarif lembur).
- `MustPermission` di setiap route (`app/routes.php`). Middleware dapat nested, mis. `[MustLogin::class, [MustPermission::class, "attendance.view"]]`.
- Scope data (row-level): role `user` hanya melihat data miliknya (`attendances`, `leave_requests`, `overtime_requests`, `daily_payslips` milik `employee` yang tertaut ke `users.id`, dan `daily_payslips` hanya dari periode `final`); controller/service wajib cek kepemilikan — jangan hanya andalkan permission.
- Master divisi memakai permission `employee.manage`; tautan/ikon API Docs di UI khusus role `superadmin` (bukan permission terpisah), sedangkan route `/docs/` dan `/openapi` tetap publik.

## Pengguna & Keamanan

- Tautan akun login ↔ karyawan via `employees.user_id` (1:1, nullable). Karyawan tanpa akun tetap ada di master (diinput admin). Registrasi publik dan tambah pengguna admin membuat akun + karyawan tertaut secara atomik; aktivasi/nonaktivasi akun menyinkronkan status karyawan tertaut. Menghapus user membiarkan karyawan tetap ada tanpa tautan akun (`ON DELETE SET NULL`).
- Registrasi publik → role `user`, `is_active = 0`, dan karyawan tertaut juga nonaktif (harus diaktifkan admin). `allow_registration = 0` → link & route register disembunyikan (403). NIP wajib unik (maks 30) dan divisi baru wajib aktif; divisi nonaktif tetap boleh dipertahankan saat mengedit karyawan lama.
- Login **rate limiting** (`LoginThrottleService`): 5 percobaan gagal/email & 20/IP dalam jendela 15 menit → kunci 15 menit (`login_attempts`, pesan "Terlalu banyak", scope internal `username` menyimpan email — data lock lama tetap valid). `recordFailure` hanya saat "Email atau password salah" (akun nonaktif tidak dihitung); `reset` scope email setelah login sukses.
- Proteksi user: admin tak bisa ubah self, tak bisa ubah/hapus superadmin, minimal 1 superadmin aktif.
- **CSRF**: session-bound `sessions.csrf_token` (di-backfill oleh boot) + cookie `ABS-CSRF` untuk anonim; auto-inject semua form POST; validasi di Router → 419. GET destruktif (`/logout`, `/.../delete`, `/.../toggle`) sengaja dibiarkan tanpa CSRF (backlog).
- Upload: foto absensi/lampiran disimpan di `public/uploads/...` dengan nama acak + whitelist ekstensi/mime + batas ukuran (2 MB); jangan pernah percaya nama file asli.
- Foto absensi: `photo_data`/`photo` berupa data URL base64 dari kamera; server memvalidasi regex data URL + ukuran (2 MB) + `getimagesizefromstring` MIME (JPEG/PNG/WEBP) sebelum disimpan dengan nama acak di `public/uploads/attendance/`. Tidak ada layanan eksternal. Radius & pengaturan absensi diubah superadmin di `/permissions`.

## Backup & Restore

- `BackupService`: dump SQL lengkap (DROP+CREATE per tabel + INSERT chunk, `FOREIGN_KEY_CHECKS` off) + folder `public/uploads` → **`.zip`** (`storage/backups/`), fallback `.sql`. `splitSql()` = parser semikolon quote-aware (mendukung `' "` `` ` `` dan komentar `--`/`#`/`/* */`, mempertahankan teks komentar).
- Auto backup harian lazy di boot (00:00 WIB, `flock` anti-dobel, `backup_auto_enabled` + `backup_last_run` di app_settings), retensi 14 hari. Restore: bikin `prerestore-*` dulu, eksekusi SQL via `splitSql` per statement, salin uploads kembali. Log `backup.log`. Route `/settings/backup*` = permission `backup.manage`.

## Front End Baseline (Tailwind CSS + Vanilla JS, Mobile View)

- **Mobile-first**: target utama layar ponsel (lebar 360–430px); layout memakai kontainer `max-w-md mx-auto`, padding nyaman, bottom navigation (Beranda, Absensi, Pengajuan, Slip, Profil) + topbar ringkas (judul, toggle tema opsional). Tabel diganti daftar kartu/`divide-y`; form full-width, label di atas, tombol ≥ 44px.
- Tailwind: CSS hasil build di `public/css/app.css` (Tailwind CLI/standalone di build dev; tidak memuat CDN di produksi agar offline-friendly). Kelas util langsung di markup view; komponen berulang (kartu, badge status, tombol) boleh memakai `@apply` di `public/css/src.css` (source) → build ke `public/css/app.css`.
- `public/js/app.js` (vanilla): modul aksi `data-confirm` (konfirmasi hapus/approve), flash modal + `window.absToast` (toast kecil SweetAlert2 untuk error kamera/GPS), toggle password `.pw-wrap`, combobox/autocomplete `.search-combo` (bila diperlukan), countdown/denyut jam, submit dinonaktifkan saat memproses, dan `window.AbsCamera` (`request`/`stop`/`captureDataUrl`) untuk kamera. Halaman Absensi menyiapkan kamera otomatis dan mengirim foto + GPS (`navigator.geolocation`) dalam satu tombol Clock In/Out (tanpa upload file/koordinat manual).
- Halaman login/register memakai `View::renderAuth()` — layout auth terpisah dari shell utama; `auth_header.php` hanya butuh variabel `authHint` yang **wajib dikirim controller**.
- Badge status konsisten: `hadir` hijau, `terlambat` kuning, `cuti/izin/sakit` biru, `alpha` merah, `pending` abu, `approved` hijau, `rejected` merah — satu helper `statusBadge()` di view/helper.
- Print: PDF slip gaji di-render Dompdf dari `app/View/Payroll/payslip_pdf.php` dengan CSS inline minimal (A5/struk-friendly); halaman `@media print` di `app.css` untuk tampilan cetak ringkas.
- Deteksi path di `header.php` (bottom-nav active): baca `PATH_INFO` fallback `REQUEST_URI` — mirror `Router::run()`.

## Testing

- PHPUnit 12 via `phpunit.xml` (bootstrap `tests/bootstrap.php`). Autoload-dev PSR-4 `Programmerkeren\AbsensiOnline\` → `tests/`.
- `tests/bootstrap.php` = `putenv("mode=test")` + autoload + `tests/Helper/helper.php` (override `header()`/`setcookie(array|int $expires_or_options)` di namespace `App`).
- `tests/TestCase.php`: static `$pdo` via `Database::freshConnection("test")`, panggil `migrateSchema/seedMasterData/seedPermissions/seedAdminUser` sekali; `wipe()` membersihkan `daily_payslips → payroll_periods → overtime_requests → leave_requests → attendances → daily_wages → employees → divisions → login_attempts → users (kecuali admin) → role_permissions → app_settings` (agar seed deterministik); `adminId()` ambil id admin; `defaultDivisionId()` ambil divisi aktif default. Backfill user tidak dijalankan otomatis di TestCase. Helper `photoDataUrl()` = JPEG 1×1 valid untuk argumen foto `AttendanceService::clockIn/clockOut`; `tearDown()` + awal `wipe()` menghapus file `uploads/attendance/*` yang tercatat di baris `attendances` agar test tidak meninggalkan file.
- Fokus test service: `AttendanceService`, `PayrollService`, `WageService`, `LeaveService`/`OvertimeService`, `PermissionService`, `DivisionService` (validasi, toggle, proteksi hapus), `UserService` (registrasi atomik, NIP/divisi, sinkronisasi aktivasi), `BackfillEmployeeTest` (idempotensi), `RoleScopeTest`, `Csrf`, `Backup`, API.
- Fakta penting: route param selalu **string** → signature controller `(int|string $id)` + cast `(int)` di dalam (strict_types). PhpSpreadsheet 3.x **menghapus** `setCellValueByColumnAndRow()` — pakai letter addressing bila export Excel.

## Key Conventions

- PSR-4, `declare(strict_types=1)`, tanpa framework; route GET+POST per endpoint didefinisikan di `app/routes.php`.
- `.gitignore`: vendor/, .env, *.log, uploads/, storage/backups/, .idea/. `config/app.php` konstanta (APP_NAME "Absensi Online", APP_SHORT "Absensi", APP_VERSION, SESSION_COOKIE "ABS-SESSION", FLASH_COOKIE "ABS-FLASH", CSRF_COOKIE "ABS-CSRF", SESSION_DURATION 18000, UPLOAD_PATH, BACKUP_PATH) via composer `files` (selalu tersedia).
- Transaksi hanya untuk alur multi-tulis (`Database::beginTransaction/commitTransaction/rollbackTransaction`), mis. approve cuti (update request + tandai attendances), generate payroll (period + slip), restore.
- `.env.example` = template env (DB_* + varian `_TEST`), tidak di-commit versi asli.
- Dokumen pengguna: `PANDUAN-DEPLOY-HOSTING.md`; gambaran aplikasi `README.md`; logika bisnis `docs/logika-bisnis.puml`.
- `scripts/sample_*` (data dummy) TIDAK ikut paket deploy.

## Versioning Aplikasi

- Semantik `MAJOR.MINOR.PATCH`; perbarui `APP_VERSION` di `config/app.php` sebelum commit release; **git tag** `vX.Y.Z` + push; release notes GitHub berisi changelog (diff PR sebelum vs sesudah).

## Workflow GitHub (WAJIB — urutan tidak boleh dilompati)

1. **GitHub Issue** (wajib pertama) — setiap planning final / temuan bug dibuatkan issue via `gh issue create` mengikuti template `.github/ISSUE_TEMPLATE/issue.md` (latar, keputusan desain/akar masalah, file terdampak, langkah, verifikasi). Tanpa issue, pengerjaan tidak dimulai. **Body WAJIB ditulis ke file `.md` temp lalu `--body-file` (bukan argumen inline)** — PowerShell merusak newline inline & memakan backtick.
2. **Branch** dari `main`: `git checkout main && git pull origin main; git checkout -b fix/... | feat/... | chore/...` — kerjakan hanya di branch.
3. **Pull Request & Merge**: implementasi → `php -l` + `vendor/bin/phpunit` + smoke test → commit (`close #n` di pesan) → `git push -u origin <branch>` → `gh pr create --title "..." --body "close #n"` → merge squash. Setelah merged, update AGENTS.md Work State.
   **Bersih-bersih branch (WAJIB, standar repo: hanya `main` yang hidup di lokal & remote)** — setelah PR merged, pastikan fix sudah di `main` (`git diff main <branch> --stat` tidak menampilkan file unik branch), lalu: `git checkout main && git pull origin main; git branch -D <branch>; git push origin --delete <branch>; git fetch --prune`. Pakai `-D` (bukan `-d`) karena merge squash memutus ancestry sehingga `-d` menolak; abaikan error `--delete` bila GitHub sudah auto-hapus head branch (ref basi dibersihkan `prune`).
4. **Bump Version + Changelog + Tag + Release** (di `main` setelah PR merged): update `APP_VERSION` + entri AGENTS.md Work State + CHANGELOG.md (Keep-a-Changelog) → commit terpisah `chore: bump versi ke vX.Y.Z` → push → `git tag vX.Y.Z && git push origin vX.Y.Z` → `gh release create vX.Y.Z`.

## Work State

**Rilis v1.3.0 selesai (2026-12-28).** Fitur issue #11 terimplementasi & teruji:
absensi web cukup foto kamera + GPS otomatis (verifikasi/template/threshold wajah, upload foto manual,
koordinat manual, route enrollment, `face.js`, dan data wajah terkait dihapus); API v1 clock-in/out
menerima `lat`/`lng` wajib + `photo` opsional (`descriptor` diabaikan); UI absensi disederhanakan.
Verifikasi: `php -l` 0 error; `node --check public/js/app.js` + inline script lolos; Tailwind rebuild;
**PHPUnit lulus 161 test, 851 assertion**; `npx @redocly/cli lint` 0 error/0 warning (spec 1.2.0);
smoke web + API (login, form kamera, foto wajib ditolak tanpa foto, clock-in/out web & API tanpa foto,
404 route/aset wajah, halaman terkait bersih) lulus; kolom wajah + setting terhapus di DB prod & test.
Workflow GitHub: issue #11 → branch `feat/absensi-foto-gps-saja` → PR #12 → merge squash `1c16a95`
di `main` → branch lokal/remote dihapus → bump `APP_VERSION` 1.3.0 + CHANGELOG + tag/release `v1.3.0`.
**Build deploy terverifikasi:** `php scripts/build-deploy.php` → `Desktop/absensi-online-v1.3.0-deploy.zip`
(1372 file, 6.564.222 byte, 0 BOM tersisa, semua self-verify lulus).

## Next Move (opsional / menunggu keputusan user):

- Operasional hosting mengikuti `PANDUAN-DEPLOY-HOSTING.md` (ekstrak zip v1.3.0 ke `htdocs`, isi `.env`,
  buka domain — boot menjalankan migrasi + seed + backfill karyawan otomatis termasuk drop kolom wajah;
  login `admin@local.com`/`admin123`, ganti password, atur koordinat/radius/jam masuk, aktifkan HTTPS
  untuk kamera/GPS).
- Fitur lanjutan opsional: ekspor rekap Excel (PhpSpreadsheet sudah terpasang), dark mode, atau penyesuaian
  kebijakan cuti berbayar bila dibutuhkan.
