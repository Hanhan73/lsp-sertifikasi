# Akun Simulasi Checkpoint Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman admin "Akun Simulasi" untuk memantau akun dummy, melompatkan asesi dummy ke checkpoint dengan data lengkap, login sebagai akun dummy, dan memastikan data dummy tidak masuk SK/honor/keuangan/Direktur.

**Architecture:** `DummyCheckpointService` membangun ulang asesi dummy dari nol sampai checkpoint target dengan memakai service yang sudah ada (`DummyAccountResetService`, `DummySimulationService`, `PraAsesmenLspService`). Scope `bukanDummy()` di `Asesmen` dan `Schedule` dipasang di query honor/keuangan/SK/Direktur. Impersonate berbasis session `impersonator_id`.

**Tech Stack:** Laravel 11, PHP 8.2, MySQL, Blade + Bootstrap 5 + SweetAlert2, PHPUnit (`DB_CONNECTION=mysql DB_DATABASE=lsp_sertifikasi_test php artisan test`).

**Spec:** `docs/superpowers/specs/2026-12-09-akun-simulasi-checkpoint-design.md`

## Global Constraints

- Email akun dummy: `dummy.tuk@sikaplsp.local`, `dummy.asesor@sikaplsp.local`, `dummy.asesi.mandiri@sikaplsp.local`, `dummy.asesi.kolektif@sikaplsp.local`; password default `dummy123`.
- Checkpoint keys (urut): `kosong`, `terdaftar`, `pra_asesmen`, `terjadwal`, `diases`, `tersertifikasi`, `didistribusikan`.
- Dummy: tanpa `SkHasilUjikom`, tanpa `Certificate`, tanpa `Payment`, schedule tanpa `sk_number`.
- Asesmen dummy = `user.is_dummy`; jadwal dummy = `tuk.user.is_dummy`.
- Hostinger: semua sinkron dalam satu request, satu transaksi DB.
- Jangan edit file lewat PowerShell (encoding UTF-8 rusak).

## Review Focus

- Akun dummy belum ada di DB (production belum dibuat) → halaman tetap tampil dengan pesan "akun belum ada", lompat tahap ditolak dengan pesan jelas, bukan 500.
- Skema tanpa unit/elemen dipilih → APL-02 kosong tapi lompat tahap tetap berhasil atau ditolak dengan pesan; tidak setengah jadi (transaksi).
- Admin impersonate lalu sesi habis atau logout → `impersonator_id` ikut terhapus; tidak bisa "kembali" ke admin dari sesi lain.
- Lompat tahap saat asesi dummy sedang dipakai di jadwal yang juga berisi asesmen riil → reset tidak menghapus jadwal itu (aturan reset yang ada: hanya bila jadwal kosong & milik TUK/asesor dummy).
- Dua kali klik lompat tahap → hasil akhir tetap satu asesmen dan satu jadwal.

---

### Task 1: Penanda dummy & scope

**Files:**
- Modify: `app/Models/Asesmen.php`, `app/Models/Schedule.php`
- Test: `tests/Feature/Simulasi/DummyScopeTest.php`, helper `tests/Feature/Simulasi/SimulasiTestHelpers.php`

**Interfaces:**
- Produces: `Asesmen::scopeBukanDummy($q)`, `Asesmen::isDummy(): bool`, `Schedule::scopeBukanDummy($q)`, `Schedule::isDummy(): bool`; trait `SimulasiTestHelpers::makeDummyAccounts(): array{tuk:User, asesor:User, mandiri:User, kolektif:User}` (membuat Tuk & Asesor terkait, `is_dummy=true`).

- [ ] Test `test_scopes_exclude_dummy_asesmen_and_schedule`: asesmen milik user dummy tidak muncul di `Asesmen::bukanDummy()`, asesmen riil muncul; jadwal dengan TUK dummy tidak muncul di `Schedule::bukanDummy()`; jadwal TUK tanpa user tetap muncul.
- [ ] Implement (`whereDoesntHave('user', is_dummy=true)` / `whereDoesntHave('tuk.user', is_dummy=true)`), run, pass.

### Task 2: DummyCheckpointService

**Files:**
- Create: `app/Services/DummyCheckpointService.php`
- Modify: `app/Services/DummySimulationService.php` (mandiri: `tuk_id` TUK dummy, `skip_payment=true`), `app/Services/DummyAccountResetService.php` (`resetAsesiAccount` juga hapus `surveilans`, `beritaAcaraAsesi`)
- Test: `tests/Feature/Simulasi/DummyCheckpointTest.php`

**Interfaces:**
- Produces:
  - `const CHECKPOINTS = ['kosong'=>'Belum ada', 'terdaftar'=>'Terdaftar', 'pra_asesmen'=>'Pra-asesmen selesai', 'terjadwal'=>'Terjadwal', 'diases'=>'Sudah diases (K)', 'tersertifikasi'=>'Tersertifikasi', 'didistribusikan'=>'Sertifikat didistribusikan']`
  - `lompat(string $jenis /* mandiri|kolektif */, string $checkpoint, int $skemaId, User $admin): ?Asesmen`
  - `checkpointSaatIni(?Asesmen $a): string`
  - `asesiUser(string $jenis): ?User`

Per checkpoint (kumulatif, semua dalam `DB::transaction`, diawali reset scope `asesi_{jenis}`):
- terdaftar: `DummySimulationService::createAsesmen`; set `users.password_changed_at = now()`, TTD PNG dummy di `users.signature` (GD, seperti skrip demo) bila kosong.
- pra_asesmen: isi biodata dummy (birth_date wajib), `PraAsesmenLspService::fillAll`, lalu `diisi_oleh_lsp=false` di APL-01/02/FR.AK.01; status `pra_asesmen_started`.
- terjadwal: Schedule (TUK dummy, asesor dummy, `approval_status=approved`, `approved_by=$admin`, `approved_at=now`, `assessment_date=today`, 08:00–16:00, `location='Simulasi'`, `location_type=offline`, `created_by=$admin`); asesmen `schedule_id`, status `scheduled`.
- diases: `hadir=true`; `BeritaAcara` (`tanggal_pelaksanaan=today`, `dibuat_oleh`=user asesor dummy) + `BeritaAcaraAsesi` `K`; status `assessed`.
- tersertifikasi: status `certified`, `result=kompeten`.
- didistribusikan: status `certificate_distributed`, `distributed_at=now`, `distributed_by=$admin`.

- [ ] Tests: `test_lompat_each_checkpoint_mandiri_and_kolektif` (data provider 6 checkpoint × 2 jenis → status yang diharapkan, data pendukung ada, `SkHasilUjikom`/`Certificate`/`Payment` count 0); `test_mundur_dari_didistribusikan_ke_pra_asesmen_bersih` (tidak ada schedule/BA tersisa, satu asesmen); `test_lompat_dua_kali_idempoten`; `test_akun_dummy_tidak_ada_ditolak` (RuntimeException berpesan); `test_checkpoint_saat_ini`.
- [ ] Implement, run, pass.

### Task 3: Isolasi dummy dari SK, honor, keuangan, Direktur, sertifikat

**Files:**
- Modify: `app/Http/Controllers/Bendahara/HonorAsesorController.php`, `app/Http/Controllers/Admin/AdminSkUjikomController.php` (index/create/store), `app/Http/Controllers/Direktur/DirekturSkUjikomController.php`, `DirekturScheduleController.php`, `DirekturDashboardController.php`, `DirekturKeuanganController.php`, `app/Http/Controllers/Bendahara/LaporanKeuanganController.php`, `RekapPendapatanController.php`, `app/Http/Controllers/Admin/AsesmenController.php` (generate sertifikat menolak dummy)
- Test: `tests/Feature/Simulasi/DummyIsolasiTest.php`

**Interfaces:** Consumes Task 1 scopes, Task 2 `lompat`.

- [ ] Tests (setelah `lompat('kolektif','diases')`): jadwal dummy tidak tampil di `bendahara.honor.index`; batch dummy tidak tampil di `admin.sk-ujikom.index`; POST `admin.sk-ujikom.store` untuk batch dummy → error, `SkHasilUjikom` count 0; jadwal dummy tidak tampil di daftar jadwal Direktur; generate sertifikat untuk asesmen dummy ditolak. Jadwal riil pembanding tetap tampil.
- [ ] Telusuri query per controller, pasang `bukanDummy()` (asesmen/jadwal) atau filter `collective_batch_id` batch dummy; run, pass, full suite hijau.

### Task 4: Halaman Akun Simulasi + kartu dashboard

**Files:**
- Create: `app/Http/Controllers/Admin/SimulasiController.php`, `resources/views/admin/simulasi/index.blade.php`
- Modify: `routes/web.php` (grup admin, dekat `dummy-accounts`), `resources/views/admin/dashboard.blade.php` (kartu ringkas + tombol "Kelola →"; JS reset/simulasi lama pindah ke halaman baru), sidebar admin (menu "Akun Simulasi")
- Test: `tests/Feature/Simulasi/SimulasiPageTest.php`

**Interfaces:**
- Routes: GET `admin/simulasi` `admin.simulasi.index`; POST `admin/simulasi/lompat` `admin.simulasi.lompat` (`jenis`, `checkpoint`, `skema_id`) → JSON `{success, message}`. Route reset/simulasi lama tetap.

- [ ] Tests: admin melihat 4 baris akun + status label + checklist; POST lompat valid → 200 & status berubah; checkpoint tak dikenal → 422; non-admin → 302/403; akun dummy belum ada → halaman 200 dengan teks "belum dibuat".
- [ ] Implement, run, pass.

### Task 5: Login sebagai akun dummy

**Files:**
- Create: `app/Http/Controllers/Admin/ImpersonateController.php`, `resources/views/partials/_impersonate_banner.blade.php`
- Modify: `routes/web.php` (POST `admin/simulasi/{user}/login` `admin.simulasi.impersonate` di grup admin; POST `/impersonate/kembali` `impersonate.stop` di grup `auth` saja), layout utama yang dipakai semua role (include banner), `AuthController` logout (hapus `impersonator_id`)
- Test: `tests/Feature/Simulasi/ImpersonateTest.php`

- [ ] Tests: admin → dummy asesi berhasil, redirect ke dashboard asesi, banner tampil; kembali → login sebagai admin lagi, session bersih; target user riil → 403; asesi biasa memanggil impersonate → 302/403; `impersonate.stop` tanpa session → redirect tanpa ganti user.
- [ ] Implement (`Auth::login`, `session()->regenerate()`, simpan `impersonator_id` setelah regenerate, `Log::info`), run, pass.

### Task 6: Verifikasi end-to-end

- [ ] Full suite hijau.
- [ ] DB demo: buat 4 akun dummy bila belum ada, jalankan halaman via server lokal, lompat ke tiap checkpoint, login sebagai asesi/asesor/TUK, pastikan halaman utama mereka terbuka; cek honor bendahara & SK tidak memuat dummy.
- [ ] Commit bila user meminta.
