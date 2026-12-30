# Changelog

Semua perubahan penting pada proyek ini didokumentasikan di file ini.
Format mengikuti [Keep a Changelog](https://keepachangelog.com/id/1.1.0/)
dan versi mengikuti [Semantic Versioning](https://semver.org/lang/id/).

## [1.8.0] - 2026-12-30

### Added
- Fitur **revisi absensi** untuk koreksi jam masuk/pulang (mis. lupa clock in atau clock out):
  karyawan mengajukan `shift`, `clock_in_at`, `clock_out_at` (kedua jam final wajib), dan alasan wajib
  (maks. 500 karakter); tanggal absensi dihitung server mengikuti aturan tanggal mulai shift (Shift 3
  dini hari memakai tanggal kemarin). Satu pengajuan `pending` per tanggal; ditolak bila tanggal masuk
  periode payroll `final`, absensi berstatus cuti/izin/sakit, atau ada pengajuan pending lain.
- Halaman web **Revisi Absensi** (`/attendance-revisions`, `/attendance-revisions/create`, approve/reject)
  dengan filter status, perbandingan sebelum/sesudah, catatan review, dan shortcut **Ajukan Revisi** dari
  riwayat absensi (prefill tanggal) serta menu Pengajuan.
- Halaman review admin/superadmin: approve transaksional membuat baris absensi baru (tanpa foto/GPS) atau
  memperbarui baris yang ada (shift, jam, status, catatan `Revisi #<id>`) dengan menyimpan snapshot
  `previous_*` tanpa menghapus foto/GPS/jarak/waktu arsip cloud; status `hadir`/`terlambat` dihitung ulang
  server. Reject tidak mengubah absensi. Pengajuan milik sendiri tidak dapat diproses sendiri.
- Permission baru `revision.view`, `revision.create`, `revision.approve` (default `user`: view+create,
  `admin`: ketiganya, `superadmin`: semua) yang diseed otomatis; total permission menjadi 26.
- REST API v1: `GET/POST /api/v1/attendance-revisions` dan `POST /api/v1/attendance-revisions/{id}/approve|reject`
  dengan scope data sesuai permission (non-approver hanya milik sendiri, API tidak menandai `result_seen_at`);
  `absensi-openapi.json` diperbarui ke versi 1.3.0.
- Badge dashboard **Revisi Absensi**: approver menghitung pengajuan `pending`, karyawan menghitung hasil
  `approved`/`rejected` yang belum dilihat; pembukaan daftar oleh non-approver menandai `result_seen_at`.
- Tombol **Generate Ulang Draft** (`POST /payroll/generate`) dan tautan ke revisi absensi pada halaman
  detail periode payroll saat finalisasi terblokir.
- Test baru `AttendanceRevisionTest` (validasi & derivasi Shift 3/final/cuti/pending, approve existing
  mempertahankan foto/GPS/cloud, approve baris baru, self-approval/reject/resubmit, stale payroll draft +
  regenerate + final, alur web/RBAC/badge/shortcut, API + OpenAPI).

### Changed
- Finalisasi payroll menolak snapshot slip `draft` yang basi terhadap absensi terbaru (hari berbayar
  hilang/baru atau jam masuk/pulang/status berbeda) dan meminta generate ulang draft; revisi absensi pada
  periode draft tidak otomatis meregenerasi slip.
- Skema DB menambah tabel `attendance_revisions` (idempotent via `migrateSchema()`; tanpa perubahan kolom
  tabel lain dan tanpa setting baru). `README.md`, `AGENTS.md`, dan `docs/logika-bisnis.puml` diperbarui.
- Verifikasi rilis: `php -l` 0 error; PHPUnit lulus 249 test, 1562 assertion; OpenAPI Redocly 0 error/0 warning.

## [1.7.0] - 2026-12-29

### Added
- Pilihan **shift kerja** saat clock in: `Non Shift` (default, mengikuti pengaturan `work_start_time`–`work_end_time`), `Shift 1` (06:00–15:00), `Shift 2` (14:00–23:00), `Shift 3` (22:00–07:00 lintas hari), dan `WFA` (Work From Anywhere). Shift tersimpan pada kolom baru `attendances.shift` (default `non_shift` untuk data lama) dan terkunci saat clock out.
- **Aturan Shift 3 lintas hari**: absensi dini hari (< 12:00 WIB) dicatat pada tanggal mulai shift kemarin; clock out mencari absensi terbuka terbaru (maks. 36 jam) sehingga Shift 3 dapat pulang keesokan hari.
- **WFA**: tidak dibatasi radius kantor, tetapi foto kamera dan koordinat GPS tetap wajib diambil (web) / opsional foto (API) dan jarak tetap disimpan; jam masuk mengikuti Non Shift, jam pulang bebas.
- **Alasan pulang cepat**: untuk Non Shift/Shift 1–3, clock out sebelum jam selesai shift wajib mengisi alasan (maks. 180 karakter) yang disimpan di `notes` sebagai `Pulang cepat (HH:MM): alasan`; status `hadir`/`terlambat` tidak berubah.
- Setting baru `work_end_time` (default `17:00`) untuk jam pulang Non Shift/WFA di halaman `/permissions`, beserta penanda jadwal shift tetap.
- UI absensi menampilkan dropdown shift (wajib saat clock in), informasi jadwal/radius per shift, field alasan pulang cepat, badge shift, catatan pulang cepat, serta pesan status cuti/izin/sakit/alpha; riwayat absensi mendapat filter dan badge shift.
- API v1: field opsional `shift` (default `non_shift`) pada clock in, field opsional `early_out_reason` pada clock out, dan field `shift` pada serializer absensi; dokumentasi `absensi-openapi.json` dan `docs/logika-bisnis.puml` diperbarui.
- Test baru `AttendanceShiftTest` (opsi shift, jadwal & keterlambatan per shift, Shift 3 lintas hari/dini hari, WFA, validasi radius, pulang cepat, filter shift, route web/API/OpenAPI) — total suite menjadi 242 test, 1400 assertion.

### Changed
- Absensi hari ini di halaman Absensi dan dashboard memakai absensi terbuka terbaru (bukan hanya tanggal hari ini) agar Shift 3 semalam tetap dapat di-clock out.
- Perhitungan keterlambatan memakai jam mulai shift masing-masing + `late_tolerance_min`; `attendance_date` mengikuti tanggal mulai shift.

## [1.6.0] - 2026-12-29

### Added
- Logo perusahaan pada halaman login/register dan sidebar (drawer) menggantikan ikon kamera bawaan;
  bila logo belum diunggah, tampilan tetap memakai ikon kamera default seperti sebelumnya (ikon menu
  Absensi dan bottom navigation tidak berubah).
- Seksi **Logo Perusahaan** di halaman `/permissions` (permission `permissions.manage`): unggah logo
  JPG/PNG/WEBP (maks 1 MB, maks 25 MP), pratinjau logo aktif, dan hapus logo untuk kembali ke default.
  Logo di-resize proporsional maks 256 px (tanpa upscale) lalu dikonversi ke WebP kualitas 80 (alpha
  dipertahankan) dan disimpan sebagai `public/uploads/branding/company-logo.webp` dengan setting
  `company_logo` di `app_settings`.
- Favicon browser mengikuti logo perusahaan via route publik `GET /favicon` (menyajikan WebP logo, atau
  default `public/favicon.svg` ikon kamera bila belum ada logo) dan link `<link rel="icon">` pada
  halaman aplikasi, halaman login, halaman error, serta dokumentasi API statis (`/docs/`).
- Logo perusahaan tidak pernah masuk arsip Backblaze B2 karena arsip hanya memproses foto absensi
  (`attendances`, path `attendance/*`); logo tetap ikut backup ZIP database+uploads agar restore
  mempertahankan branding.

## [1.5.1] - 2026-12-28

### Changed
- Dokumentasi `docs/logika-bisnis.puml` diselaraskan dengan aplikasi v1.5.0: urutan validasi GPS
  sebelum foto pada absensi, aturan registrasi (`allow_registration`, password minimal 6, NIP/divisi),
  throttle login (akun nonaktif tidak dicatat), proteksi aktivasi/hapus user, batas batch arsip B2 per
  sisi foto (`attempted`), aturan generate/finalisasi/hapus periode payroll draft, validasi pengajuan
  cuti & lembur, serta penambahan diagram baru **Alur Badge Notifikasi Dashboard** (badge tile Menu,
  mark-as-read `result_seen_at`/`seen_at`, backfill migrasi).
- ER diagram diperbarui: kolom `leave_requests.result_seen_at`, `overtime_requests.result_seen_at`,
  `daily_payslips.seen_at`, koreksi tipe/panjang/nullable/UNIQUE sesuai `scripts/seed.php`, serta
  perilaku FK penting (`daily_payslips.period_id` CASCADE, `employee_id` RESTRICT).
- Tidak ada perubahan kode aplikasi, skema DB, API v1, maupun OpenAPI.

## [1.5.0] - 2026-12-28

### Added
- Hapus periode payroll berstatus **draft** beserta seluruh slipnya lewat tombol Hapus di daftar `/payroll` dan
  header detail `/payroll/{id}` (`POST /payroll/{id}/delete`, permission `payroll.generate`); periode `final`
  selalu ditolak, penghapusan berjalan dalam transaksi setelah `SELECT ... FOR UPDATE`, dan tidak menyentuh data
  absensi/karyawan/upah/lembur.
- Badge jumlah notifikasi pada tile Menu dashboard: Cuti/Izin & Lembur (approver menghitung `pending`; karyawan
  menghitung pengajuan miliknya berstatus `approved`/`rejected` yang belum dibaca), serta Slip Gaji (karyawan
  menghitung slip periode `final` miliknya yang belum dibaca); badge tersembunyi bila 0 dan tampil `99+` bila >99.
- Penanda baca: kolom `leave_requests.result_seen_at`, `overtime_requests.result_seen_at`, dan
  `daily_payslips.seen_at` (migrasi idempotent via `ensureColumn` yang kini mengembalikan `bool`; backfill sekali
  untuk data lama berstatus selesai/final); membuka daftar Pengajuan/Slip menandai data terkait sebagai dibaca,
  dan review pengajuan mereset `result_seen_at = NULL`.
- Test baru `PayrollDeleteDraftTest` dan `DashboardNotificationTest` — total suite menjadi 213 test, 1189 assertion.

### Changed
- Tile Slip Gaji di dashboard hanya tampil bila pengguna memiliki permission `payroll.view`.

## [1.4.0] - 2026-12-28

### Added
- Kompres foto absensi baru ke **WebP** (maks sisi panjang 1280 px tanpa upscale, kualitas 80; guard >25 MP,
  fallback JPEG kualitas 78 bila `imagewebp` tidak tersedia/gagal); foto lama tetap format aslinya.
- Arsip otomatis foto absensi berumur >`photo_archive_days` (default 90, rentang 7–3650 hari) ke **Backblaze B2**
  bucket private memakai Native API v3 via cURL tanpa SDK: `B2Client` (auth v3 fallback v4/top-level, upload raw
  binary + `X-Bz-Content-Sha1`, verifikasi `fileId`/`contentLength`/`contentSha1`, retry auth 401 sekali & upload
  5xx/timeout maks 3x dengan URL upload baru, URL unduh bertoken singkat, tes koneksi non-destruktif) dan
  `PhotoArchiveService` (batch maks 50 file / 10 dtk auto, berhenti setelah 5 gagal beruntun, file lokal dihapus
  hanya setelah upload terverifikasi; gagal upload = file lokal utuh + flag arsip NULL).
- Kolom `attendances.clock_in_cloud_at` & `clock_out_cloud_at` (migrasi idempotent via `ensureColumn`); setting
  `photo_archive_enabled` (default nonaktif), `photo_archive_days` (default 90), `photo_archive_last_run`.
- Kredensial B2 hanya di `.env` (`B2_KEY_ID`, `B2_APPLICATION_KEY`, `B2_BUCKET_NAME`, `B2_BUCKET_ID`, opsional
  `B2_AUTH_BASE_URL` untuk mock) — tidak ikut dump SQL/zip backup.
- Menu **Backup** (`/settings/backup`): kartu arsip foto (status, pending/terarsip, cutoff, simpan pengaturan,
  tes koneksi B2, jalankan sekarang) + handler `POST /settings/backup/archive/settings|test|run` (permission
  `backup.manage`).
- Route foto terproteksi `GET /attendances/{id}/photo/(in|out)` (pemilik atau `attendance.manage`): sajikan file
  lokal (`Content-Type` sesuai ekstensi, `Cache-Control: private`, `X-Content-Type-Options: nosniff`) atau redirect
  ke URL unduh B2 bertoken (TTL 300 dtk, `Referrer-Policy: no-referrer`); riwayat absensi memakai route ini.
- Auto arsip lazy harian di boot (sebelum auto backup, `flock`, diam bila nonaktif/tanpa kredensial); JS kamera
  membatasi canvas maks 1280 px sebelum `toDataURL`.
- Test baru `ImageWebpTest`, `B2ClientTest`, `PhotoArchiveTest` — total suite menjadi 195 test, 1075 assertion.

### Changed
- Dokumentasi (`.env.example`, `PANDUAN-DEPLOY-HOSTING.md` termasuk setup bucket/key/capabilities/lifecycle B2,
  `README.md`, `AGENTS.md`, `docs/logika-bisnis.puml`) dan spesifikasi OpenAPI dinaikkan ke 1.2.2.

## [1.3.1] - 2026-12-28

### Fixed
- Slip gaji periode **draft** tidak lagi dapat dilihat/dicetak oleh role `user` (non-manager): daftar `/payslips`
  hanya menampilkan slip milik sendiri dari periode `final`, dan akses langsung detail/PDF slip draft milik
  sendiri menghasilkan **403** dengan pesan bahwa slip masih draft.
- API v1 mengikuti aturan yang sama: non-manager hanya menerima periode/slip `final`; detail slip draft dan
  `GET /api/v1/payroll/periods/{id}/slips` untuk periode draft menghasilkan **403**. Serializer slip menambahkan
  field `period_status`; spesifikasi OpenAPI dinaikkan ke 1.2.1.
- Admin/pengelola payroll (permission `payroll.generate`/`payroll.print`) tetap dapat melihat dan mencetak
  slip berstatus draft maupun final.
- Test baru untuk cakupan web (`RoleScopeTest`) dan API (`ApiPayrollScopeTest`) — total suite menjadi
  167 test, 910 assertion.

## [1.3.0] - 2026-12-28

### Added
- Absensi web kini **wajib foto dari kamera** (`photo_data` data URL JPEG) + GPS otomatis (`navigator.geolocation`)
  dalam satu ketukan; `window.AbsCamera` (`request`/`stop`/`captureDataUrl`) tersedia di `public/js/app.js`.
- `Image::fromDataUrl()` memvalidasi dan menyimpan foto data URL (JPEG/PNG/WEBP, maks 2 MB) ke `public/uploads/attendance/`.
- API v1 `POST /api/v1/attendances/clock-in` dan `clock-out`: `lat`/`lng` wajib, `photo` opsional; field lama
  `descriptor` diabaikan. Spesifikasi OpenAPI dinaikkan ke 1.2.0.
- Test foto kamera (wajib di web, opsional di API, validasi data URL) — total suite menjadi 161 test, 851 assertion.

### Removed
- Verifikasi/template wajah: kolom `employees.face_descriptor`, `employees.face_photo`,
  `attendances.clock_in_face_score`, `attendances.clock_out_face_score`, setting `face_match_threshold`,
  route enrollment wajah (`/employees/{id}/face*`), menu/ikon terkait, `public/js/face.js`, dan
  `app/View/Employee/face.php` (migrasi `dropColumn` + hapus setting idempotent di `migrateSchema()`).
- Opsi unggah foto manual (`capture="user"`) dan isian koordinat manual; tidak ada fallback tanpa HTTPS/localhost.
- Field wajah/skor wajah dari respons API (`has_face_template`, `face_photo`, `clock_in_face_score`,
  `clock_out_face_score`).

### Changed
- UI halaman Absensi disederhanakan: kartu preview kamera dengan tombol Clock In/Out, bingkai panduan,
  tombol aktifkan ulang kamera, tanpa card lokasi terpisah; riwayat/profil/karyawan/pengaturan dibersihkan
  dari data wajah.
- Dokumentasi (`README.md`, `PANDUAN-DEPLOY-HOSTING.md`, `AGENTS.md`, `docs/logika-bisnis.puml`, `composer.json`)
  diperbarui.

## [1.2.2] - 2026-12-26

### Changed
- Flash notification server (`Flasher`) kini tampil sebagai modal alert di tengah layar ala Bootstrap:
  overlay gelap transparan, kartu putih dengan ikon status berwarna, animasi fade + zoom, serta tombol Tutup.
  Modal hilang otomatis setelah 4 detik atau manual lewat tombol Tutup, klik area luar, atau tombol `Esc`.
- `window.absToast` untuk pesan error kamera/GPS tetap berupa toast kecil dengan posisi safe-area.

## [1.2.1] - 2026-12-26

### Fixed
- Posisi toast notifikasi flash kini tampil di bawah topbar dan memperhitungkan area aman perangkat mobile
  dengan `top: calc(env(safe-area-inset-top, 0px) + 4.5rem)`, sehingga tidak lagi mepet atau menutupi topbar.

## [1.2.0] - 2026-12-26

### Added
- Validasi **finalisasi periode penggajian**: periode hanya dapat difinalkan bila sudah ada slip dengan
  minimal satu hari kerja berbayar (`hadir`/`terlambat`) dan seluruh absensi berbayar karyawan pada slip
  di rentang periode sudah lengkap `clock_in_at` dan `clock_out_at`.
- Daftar penghalang finalisasi (`PayrollService::finalizeIssues()`) ditampilkan di halaman detail periode;
  tombol Finalkan dinonaktifkan bila ada penghalang, dengan validasi server sebagai penentu utama.
- Test validasi finalisasi payroll (total suite menjadi 161 test, 849 assertion).

### Changed
- Bila clock out dilengkapi setelah generate, admin diarahkan generate ulang periode draft agar snapshot
  slip memuat jam kerja lengkap sebelum finalisasi; cuti/izin/sakit/alpha diabaikan dari pemeriksaan.
- Dokumentasi (`README.md`, `PANDUAN-DEPLOY-HOSTING.md`, `AGENTS.md`, `docs/logika-bisnis.puml`) diperbarui.

## [1.1.0] - 2026-12-26

### Added
- Master **divisi** (`/divisions`, permission `employee.manage`): tambah/edit, aktif/nonaktif, dan hapus.
  Divisi nonaktif tetap tersimpan pada karyawan lama tetapi tidak dapat dipilih untuk penugasan baru;
  divisi yang masih dipakai karyawan tidak dapat dihapus.
- **Registrasi publik dan tambah pengguna terpadu**: form akun + data karyawan (nama, NIP, kategori,
  divisi, jabatan, telepon, tanggal masuk) disimpan dalam satu transaksi `users` + `employees`.
  NIP wajib, unik, maksimal 30 karakter; divisi wajib ada dan aktif untuk penugasan baru.
- **Backfill karyawan otomatis** (idempotent) untuk akun lama tanpa data karyawan: NIP placeholder
  `USR-<id>`, kategori `harian`, divisi default `Umum`; dijalankan saat boot dan `scripts/seed.php`.
- Aktivasi/nonaktivasi akun pengguna kini menyinkronkan status karyawan tertaut dalam transaksi.
- Absensi **satu langkah**: kamera disiapkan otomatis saat halaman Absensi dibuka, tombol Clock In/Out
  mengambil foto, descriptor wajah, dan GPS sekaligus (fallback unggah foto dan koordinat manual tetap ada).
- Field divisi pada API karyawan, dashboard, dan profil `/api/v1/me`; spesifikasi OpenAPI dinaikkan ke 1.1.0.
- Test baru untuk `DivisionService`, backfill karyawan, dan sinkronisasi status user-karyawan
  (total suite menjadi 155 test, 822 assertion).

### Changed
- Tautan/ikon API Docs di topbar dan dashboard hanya tampil untuk **superadmin**; route dokumentasi
  `/docs/` dan `/openapi` tetap dapat diakses publik.
- Tampilan karyawan, dashboard, profil, form pengguna, dan absensi disesuaikan untuk data divisi
  serta validasi NIP maksimal 30 karakter.
- Dokumentasi (`README.md`, `PANDUAN-DEPLOY-HOSTING.md`, `docs/logika-bisnis.puml`) diperbarui.

### Fixed
- Variabel `submitting` yang tidak dideklarasikan pada skrip halaman Absensi.
- Unggah hasil kamera tidak lagi memicu pemrosesan file ganda pada `public/js/face.js`.

## [1.0.0] - 2026-12-26

### Added
- Aplikasi **Absensi Online** mobile-first (PHP 8.3+, DIY MVC, namespace `Programmerkeren\AbsensiOnline\`).
- Autentikasi: login, logout, registrasi publik (default nonaktif, akun perlu aktivasi admin),
  ubah profil & password, rate limiting login per email (5 gagal) dan per IP (20 gagal) dengan kunci 15 menit.
- RBAC 3 role (`superadmin`, `admin`, `user`) dengan 23 permission key; halaman `/permissions` untuk
  mengatur role permission + setting absensi (koordinat kantor, radius GPS, jam masuk, toleransi
  terlambat, threshold wajah, tarif lembur, registrasi).
- Master karyawan: CRUD, kategori `tetap`/`kontrak`/`harian`, tautan akun login (`employees.user_id`),
  enrollment wajah 128-d (kamera `getUserMedia` atau unggah foto) + foto wajah.
- Absensi mobile: clock in / clock out dengan verifikasi wajah (jarak Euclidean ≤ threshold) dan
  GPS (haversine ≤ radius kantor), validasi server-side, foto bukti, status `hadir`/`terlambat`,
  satu absensi per karyawan per tanggal, riwayat absensi.
- Upah harian: upah global (semua karyawan harian) dan perorangan (mengalahkan global) dengan
  rentang berlaku `effective_from`/`effective_to` + validasi overlap.
- Penggajian: generate periode (`PayrollService`) untuk karyawan `harian` aktif, kalkulasi upah
  efektif per tanggal, lembur approved saja, snapshot slip (tidak berubah walau master diubah),
  periode `draft`/`final`, cetak slip HTML & PDF (Dompdf), filter karyawan hanya slip sendiri.
- Pengajuan cuti/izin/sakit: form karyawan, validasi tanggal & overlap, approve/reject admin,
  penandaan absensi untuk pengajuan approved, larangan approve pengajuan sendiri.
- Pengajuan lembur: form karyawan, validasi waktu & overlap, approve/reject admin; hanya approved
  yang dihitung payroll.
- Backup & Restore: dump SQL + uploads dalam `.zip` (fallback `.sql`), auto backup harian lazy
  (retensi 14 hari), restore dengan pre-restore backup otomatis.
- REST API v1 (`/api/v1/*`) dengan API Key (`X-API-Key`, hash SHA-256), scope permission per client,
  masa berlaku, manajemen API Client di web.
- Dokumentasi API: `absensi-openapi.json` (OpenAPI 3.1.2) + Swagger UI statis di `/docs/`.
- UI Tailwind CSS + vanilla JS: layout mobile (`max-w-md`, bottom navigation), SweetAlert2 toast,
  komponen kartu/form/table responsif.
- Script deploy `scripts/build-deploy.php`: whitelist file, `composer install --no-dev`,
  strip UTF-8 BOM, zip root-level, self-verify (tanpa `.env`/tests/log/upload dev, folder runtime
  bersih, versi sesuai, spec OpenAPI ikut).
- `PANDUAN-DEPLOY-HOSTING.md` untuk InfinityFree/Hostinger.
- Test suite PHPUnit (145 test, 734 assertion): Attendance, Wage, Payroll, Leave, Overtime,
  Permission, LoginThrottle, Csrf, Backup, ApiClient, ApiAuth, RoleScope, UserService.

### Changed
- `.htaccess` root memakai komentar `#` yang valid untuk Apache (bukan `;`), rewrite semua request
  ke `public/`, blokir akses folder internal (`app|config|docs|scripts|storage|vendor|tests`).
- `public/.htaccess` memblokir file `*.json` langsung (spec API hanya dilayani lewat route `/openapi`).

### Fixed
- Checkbox `is_active` pada form user yang sebelumnya tidak tampil.
- `payslip_pdf.php` memuat helper view (`e()`, `formatRupiah()`) agar PDF tidak gagal dirender.

### Security
- Password user di-hash (`password_hash`), sesi disimpan di DB dengan cookie `ABS-SESSION` (5 jam),
  CSRF token per sesi/anonim, auto-inject `_csrf` ke semua form POST (419 bila gagal).
- API key disimpan sebagai hash SHA-256, hanya tampil sekali saat dibuat, terikat pemilik & scope.
- Validasi upload (ekstensi/mime whitelist, ukuran maks 2 MB, nama file acak).
- Verifikasi wajah & GPS selalu dihitung ulang di server.
