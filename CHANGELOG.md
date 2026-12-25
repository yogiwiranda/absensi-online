# Changelog

Semua perubahan penting pada proyek ini didokumentasikan di file ini.
Format mengikuti [Keep a Changelog](https://keepachangelog.com/id/1.1.0/)
dan versi mengikuti [Semantic Versioning](https://semver.org/lang/id/).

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
