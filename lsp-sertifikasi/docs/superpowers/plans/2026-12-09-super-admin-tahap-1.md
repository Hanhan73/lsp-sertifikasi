# Super Admin Tahap 1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Akun admin bertanda `is_super_admin` dapat mengelola akun, melihat audit log, dan login sebagai user lain; aksi penting tercatat.

**Architecture:** Kolom flag di `users` (role tetap `admin`), middleware `super.admin`, middleware web `EnsureUserIsActive`, service `AuditLogger` yang dipanggil dari controller yang sudah ada, dan dua halaman baru di prefix `/super-admin`.

**Tech Stack:** Laravel 11, PHP 8.2, MySQL, Blade/Bootstrap 5/SweetAlert2, PHPUnit (`DB_CONNECTION=mysql DB_DATABASE=lsp_sertifikasi_test php artisan test`).

**Spec:** `docs/superpowers/specs/2026-12-09-super-admin-tahap-1-design.md`

## Global Constraints

- Role staf yang bisa dibuat/diganti: `admin`, `direktur`, `manajer_sertifikasi`, `bendahara`.
- `is_super_admin` tidak pernah masuk `$fillable`; diset hanya oleh `scripts/tinker/set_super_admin.php`.
- Super admin tidak bisa mengubah/mereset/menonaktifkan/impersonate dirinya sendiri atau super admin lain.
- Session impersonate: `impersonate_original_id`, `impersonate_original_role` (mekanisme yang sudah ada).
- Penulisan audit tidak boleh menggagalkan aksi utama.
- Jangan edit file lewat PowerShell.

## Review Focus

- User dinonaktifkan saat sedang impersonate oleh super admin → sesi tetap bisa "Kembali ke Admin" (route stop tidak diblok middleware aktif).
- Email diubah ke email yang sudah dipakai (beda kapitalisasi) → ditolak; email disimpan lowercase seperti login.
- Super admin "login sebagai" admin biasa lalu membuka `/super-admin` → 403 (flag milik akun yang sedang login).
- Audit saat impersonate mencatat `user_id` = akun yang dipakai, `impersonator_id` = super admin.
- Reset password admin lain → admin itu wajib ganti password; middleware first-login hanya untuk asesi, jadi untuk staf cukup `password_changed_at = null` (tidak memblok).

---

### Task 1: Fondasi (migration, flag, middleware, login terakhir, script)

**Files:** migration `2026_12_09_100000_add_super_admin_and_audit_logs.php`; `app/Models/User.php` (`is_super_admin`, `last_login_at` casts; `isSuperAdmin(): bool`); `app/Models/AuditLog.php`; `app/Http/Middleware/EnsureSuperAdmin.php`; `app/Http/Middleware/EnsureUserIsActive.php`; `bootstrap/app.php` (alias `super.admin`, append `EnsureUserIsActive` ke grup web); `AuthController::login` (`last_login_at`); `scripts/tinker/set_super_admin.php`.
**Test:** `tests/Feature/SuperAdmin/FondasiTest.php`: non-super admin 403 ke route super; user nonaktif yang sedang login ter-logout dan diarahkan ke login; login mengisi `last_login_at`.

### Task 2: AuditLogger + pencatatan di aksi yang ada

**Files:** `app/Services/AuditLogger.php` (`log(string $action, ?Model $subject = null, string $description = '', array $properties = []): void`); panggilan di: `AsesmenController::resetPasswordAsesi`, `impersonate`, `stopImpersonate`; `AdminAsesorController::resetPassword`; `Admin\ImpersonateController::start`; `SimulasiController::lompat`, `setujuiJadwal`; `Admin\SurveilansController::verifikasi`; `DirekturScheduleController::approve`, `reject`; `AdminSkUjikomController::store`; `ManajerSertifikasi\SkUjikomController::store`; `DirekturSkUjikomController::approve`; `HonorAsesorController::store`; `SertifikatDistribusiController::distributeBatch`, `distributeIndividual`.
Action keys: `akun.*`, `impersonate.mulai`, `impersonate.selesai`, `simulasi.lompat`, `simulasi.setujui_jadwal`, `password.reset_asesi`, `password.reset_asesor`, `surveilans.verifikasi`, `jadwal.setujui`, `jadwal.tolak`, `sk.generate`, `sk.ajukan`, `sk.setujui`, `honor.bayar`, `sertifikat.distribusi`.
**Test:** `AuditTest.php`: log berisi pelaku/subject/ip; saat impersonate `impersonator_id` terisi; error tulis log tidak menggagalkan aksi; reset password asesi & verifikasi surveilans menghasilkan log.

### Task 3: Kelola Akun

**Files:** `app/Http/Controllers/SuperAdmin/AkunController.php` (index, store, update, resetPassword, toggleActive, impersonate); `resources/views/super-admin/akun/index.blade.php` (tabel + modal buat/ubah); routes prefix `super-admin` name `super-admin.` middleware `auth`, `role:admin`, `super.admin`.
**Test:** `AkunTest.php`: daftar & filter; buat staf (role non-staf ditolak, email unik case-insensitive); ubah; reset password → bisa login dengan password sementara; nonaktif/aktif; aksi ke diri sendiri / super admin lain ditolak; impersonate direktur lalu kembali; impersonate super admin lain 403; semua tercatat di audit.

### Task 4: Halaman Audit Log + sidebar

**Files:** `app/Http/Controllers/SuperAdmin/AuditLogController.php` (index, paginate 50, filter `action`, `user_id`, `dari`, `sampai`, `q`); `resources/views/super-admin/audit/index.blade.php`; `resources/views/admin/partials/sidebar.blade.php` (seksi SUPER ADMIN bila `auth()->user()->isSuperAdmin()`).
**Test:** filter bekerja; sidebar hanya tampil untuk super admin.

### Task 5: Verifikasi

- [ ] Full suite hijau; coba di DB demo lewat browser; laporkan; commit bila diminta.
