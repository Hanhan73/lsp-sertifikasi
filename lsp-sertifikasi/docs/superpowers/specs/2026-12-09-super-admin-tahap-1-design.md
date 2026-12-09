# Super Admin Tahap 1: Kelola Akun, Audit Log, Login Sebagai

Tanggal: 2026-12-09 · Status: disetujui (pendekatan B + isi tahap 1)

## Intent

Ada akun pemeliharaan sistem yang bisa mengurus hal-hal yang selama ini harus lewat seeder,
database, atau script tinker: akun staf, jejak siapa melakukan apa, dan masuk ke akun user lain
untuk keperluan support.

## Pendekatan (dipilih: B)

| | Pendekatan | Trade-off |
|---|---|---|
| A | Role baru `super_admin` yang lolos semua route admin | Semua pengecekan `role === 'admin'`/`isAdmin()` harus ditelusuri; satu terlewat berarti 403 atau salah redirect |
| **B** | **Akun admin + kolom `is_super_admin`** | Kode admin tidak berubah; role `super_admin` di enum tetap tidak terpakai |
| C | Role terpisah tanpa akses menu admin | Paling bersih, tapi merepotkan untuk support harian |

## Goals

1. **Kelola akun** (`/super-admin/akun`)
   - Daftar semua user: filter role/status, cari nama/email, kolom login terakhir.
   - Buat akun **staf** (admin, direktur, manajer_sertifikasi, bendahara). TUK, asesor, dan asesi
     tetap dibuat lewat menu masing-masing karena butuh data pendukung.
   - Ubah nama/email untuk semua user. Ganti role hanya di antara role staf.
   - Reset password: password sementara acak ditampilkan sekali, `password_changed_at = null`
     (wajib ganti saat login berikutnya).
   - Aktif/nonaktif. Akun nonaktif **langsung terlogout** di request berikutnya (middleware web).
2. **Audit log** (`/super-admin/audit`): tabel `audit_logs`, tanpa package.
   - Kolom: user (pelaku), impersonator (bila sedang "login sebagai"), action, subject
     (type+id), description, properties (json), ip, created_at.
   - Filter: aksi, pelaku, rentang tanggal, cari teks.
   - Dicatat di tahap 1:
     - Aksi kelola akun (buat, ubah, reset password, aktif/nonaktif)
     - Login sebagai (mulai/selesai)
     - Lompat tahap simulasi
     - Reset password asesi & asesor
     - Verifikasi surveilans
     - Setujui/tolak jadwal oleh Direktur
     - Generate/approve SK Hasil Ujikom
     - Pembayaran honor dibuat
     - Distribusi sertifikat
3. **Login sebagai**
   - Super admin bisa masuk ke user mana pun kecuali super admin lain dan dirinya sendiri.
   - Memakai mekanisme yang sudah ada: session `impersonate_original_id`, banner, dan route kembali.
   - Impersonate admin→asesi yang sudah ada tetap, tapi ikut dicatat.

## Non-goals / anti-goals

- Super admin **tidak** mendapat kemampuan approve Direktur, bayar honor, atau melewati alur bisnis.
  Untuk itu ia harus "login sebagai" user yang berwenang, dan itu tercatat.
- Tidak ada hapus akun permanen.
- `is_super_admin` tidak bisa diubah lewat aplikasi. Hanya lewat `scripts/tinker/set_super_admin.php`.
- Super admin tidak bisa menonaktifkan/mereset/mengubah dirinya sendiri atau super admin lain
  lewat halaman ini, supaya tidak terkunci dan tidak saling ambil alih.

## Konstruksi

- **Migration:** `users.is_super_admin` bool default false; `users.last_login_at` timestamp
  nullable; tabel `audit_logs`.
- **Middleware:**
  - `super.admin` (alias): `auth` + role admin + `is_super_admin`, selain itu 403.
  - `EnsureUserIsActive` di grup web: user login yang `is_active = false` → logout, redirect login
    dengan pesan. Pengecualian: saat impersonate, tetap berlaku untuk user yang sedang dipakai.
- **Login:** `last_login_at = now()` (tidak diisi saat impersonate).
- **Audit:** `App\Services\AuditLogger::log(string $action, ?Model $subject, string $description,
  array $properties = [])`, dipanggil setelah aksi berhasil. Kegagalan menulis log tidak
  menggagalkan aksi utama (try/catch + Log::error).
- **Sidebar admin:** seksi "SUPER ADMIN" (Kelola Akun, Audit Log) hanya bila `is_super_admin`.
- **Script:** `scripts/tinker/set_super_admin.php` dengan env `SUPER_EMAIL` dan `SUPER_OFF=1`
  untuk mencabut.

## Testing

- Akses: admin biasa 403 ke `/super-admin/*`; super admin 200.
- Kelola akun: buat staf, validasi email unik, role di luar staf ditolak; reset password
  menghasilkan password sementara yang bisa dipakai login; nonaktif → sesi user itu terlogout di
  request berikutnya; tidak bisa mengubah diri sendiri atau super admin lain.
- Audit: setiap aksi di daftar tercatat dengan pelaku dan subject; saat impersonate,
  `impersonator_id` terisi.
- Login sebagai: ke direktur/bendahara berhasil dan kembali; ke super admin lain 403; admin biasa
  hanya bisa lewat fitur lama (asesi) dan fitur simulasi (dummy).
