# Super Admin Tahap 2 — Koreksi Data Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman Koreksi Data untuk super admin: ubah pendaftaran asesi, mundurkan tahap, ubah/batalkan jadwal approved — dengan pratinjau dampak, alasan wajib, dan audit.

**Architecture:**
- Semua aturan bisnis ada di `KoreksiDataService`. Polanya `cekX()` mengembalikan `KoreksiPratinjau` (dampak[] atau tolak[]), lalu `jalankanX()` menjalankan aksinya dalam transaksi dan memanggil `AuditLogger`.
- `KoreksiDataController` hanya meneruskan request ke service.
- Logika keluarkan-dari-jadwal diekstrak ke `KeluarkanAsesiService`, dipakai bersama oleh tombol lama dan halaman koreksi.

**Tech Stack:** Laravel 11, PHP 8.2, MySQL, Blade/Bootstrap 5, SweetAlert2, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-09-super-admin-tahap-2-koreksi-data-design.md`

## Global Constraints

- Route group: `['auth','role:admin','super.admin']`, prefix `super-admin`, nama `super-admin.koreksi.*`.
- Alasan: `required|string|min:10|max:500`.
- Asesi atau jadwal dummy (`isDummy()`) selalu ditolak.
- Audit action: `koreksi.skema`, `koreksi.batch`, `koreksi.jenis`, `koreksi.tuk`, `koreksi.buka_dokumen`, `koreksi.keluarkan_jadwal`, `koreksi.ubah_jadwal`, `koreksi.batal_jadwal`. `properties` berisi `{sebelum, sesudah, alasan}`.
- Test: `DB_CONNECTION=mysql DB_DATABASE=lsp_sertifikasi_test php artisan test`.
- Jangan edit file lewat PowerShell.

## Review Focus

1. Jadwal yang dibatalkan tidak boleh muncul di daftar aktif asesor, TUK, Direktur, honor, atau SK. Test: `scopeSiapHonor` dan daftar asesor tidak memuatnya.
2. Persetujuan setelah pembatalan tidak menghasilkan nomor surat tugas dobel. Test ada di Task 1.
3. Pratinjau dan jalankan harus konsisten: kalau `jalankan` dipanggil pada kondisi yang ditolak, data tidak berubah (422). Test per aksi di Task 3–4.
4. Ganti skema ke skema yang sama ditolak sebagai tidak ada perubahan. Test ada di Task 3.
5. Tombol "Keluarkan" lama tetap bekerja setelah dipindah ke service. Test ada di Task 2.

---

### Task 1: Status jadwal `cancelled` + perbaikan nomor surat tugas

**Files:**
- Create: `database/migrations/2026_12_09_200000_add_cancelled_to_schedules.php`
- Modify:
  - `app/Models/Schedule.php`: tambah `cancelled_at`, `cancelled_by`, `cancel_reason` ke fillable dan casts; tambah `isCancelled()`; label dan badge `cancelled` ("Dibatalkan", `dark`).
  - `app/Services/SkGeneratorService.php::generateSkNumber`: hitung `whereIn('approval_status',['approved','cancelled'])`.
- Test: `tests/Feature/SuperAdmin/KoreksiJadwalTest.php`

Migration memakai raw `ALTER TABLE schedules MODIFY approval_status ENUM('pending_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'pending_approval'`. Kolom baru: `cancelled_at` timestamp null, `cancelled_by` FK users nullOnDelete, `cancel_reason` text null. `down()` mengembalikan enum semula.

- [ ] Test `test_nomor_st_tidak_dobel_setelah_batal`:
  1. Setujui jadwal A via route Direktur, lalu set A menjadi `cancelled`.
  2. Setujui jadwal B.
  3. Assert `B.sk_number !== A.sk_number`.
- [ ] Jalankan test, pastikan FAIL. Implementasi, lalu jalankan lagi sampai PASS.

### Task 2: `KeluarkanAsesiService`

**Files:**
- Create: `app/Services/KeluarkanAsesiService.php`
- Modify: `app/Http/Controllers/Admin/AdminScheduleController.php::keluarkanAsesi`. Validasi tetap di controller; controller memanggil service dan mengembalikan JSON yang sama seperti sekarang.
- Test: `tests/Feature/SuperAdmin/KeluarkanAsesiTest.php`

**Interfaces:**
- `alasanTolak(Asesmen $a): ?string` mengembalikan pesan penolakan, atau null kalau boleh. Isinya dua cek yang sudah ada sekarang: hasil/status selesai, dan BA sudah ditandatangani.
- `keluarkan(Asesmen $a, bool $resetFrak01, bool $resetApl02): array` mengembalikan `['status_lama'=>..,'status_baru'=>..]`. Isi transaksinya identik dengan kode sekarang.

- [ ] Test `test_tombol_keluarkan_lama_tetap_bekerja`: asesi di jadwal dikeluarkan via `admin.schedules.keluarkan-asesi` → `schedule_id` null, status `verified`.
- [ ] Test `test_keluarkan_ditolak_bila_sudah_ada_hasil`: kirim request untuk asesi dengan `result='K'` → respons 422.
- [ ] Ekstrak logikanya, lalu jalankan test sampai PASS.

### Task 3: Koreksi asesi di `KoreksiDataService`

**Files:**
- Create:
  - `app/Services/KoreksiDataService.php`
  - `app/Services/KoreksiPratinjau.php`: class final berisi `array $dampak`, `array $tolak`, dan `boleh(): bool`.
- Test: `tests/Feature/SuperAdmin/KoreksiAsesiTest.php`

**Interfaces** (semua `cek*` mengembalikan `KoreksiPratinjau`; semua `jalankan*` melempar `\RuntimeException` dengan pesan pertama dari `tolak` kalau tidak boleh):
- `cekSkema(Asesmen, int $skemaId)` / `jalankanSkema(Asesmen, int $skemaId, string $alasan): void`
  - Menghapus `apldua` (beserta jawabannya, via relasi), `frak01`, dan `frak04`.
- `cekBatch(Asesmen, string $batchId)` / `jalankanBatch(...)`
  - Asesi ikut `tuk_id`, `skema_id`, `is_collective=true`, `collective_paid_by_tuk`, dan `skip_payment` dari anggota pertama batch tujuan.
  - Kalau skemanya berbeda, efeknya sama dengan ganti skema.
- `cekJenisMandiri(Asesmen)` / `jalankanJenisMandiri(Asesmen, string $alasan)`
  - Set `is_collective=false`, `collective_batch_id=null`, `collective_paid_by_tuk=false`.
- `cekTukMandiri(Asesmen, int $tukId)` / `jalankanTukMandiri(...)`
  - Hanya untuk asesi mandiri.
- `cekBukaDokumen(Asesmen, bool $apl02, bool $frak01)` / `jalankanBukaDokumen(...)`
  - Status dokumen menjadi `draft`.
  - Field TTD/verifikasi asesor dikosongkan dengan pola yang sama seperti `keluarkanAsesi`, ditambah `ttd_asesi`/`tanggal_ttd_asesi` kalau kolomnya ada (cek di migration).
- `cekKeluarkan(Asesmen)` / `jalankanKeluarkan(Asesmen, bool $resetFrak01, bool $resetApl02, string $alasan)`
  - Mendelegasikan ke `KeluarkanAsesiService`.

Kondisi tolak, diambil dari spec:
- Umum: dummy; `schedule_id` terisi; `result` terisi; status ∈ `scheduled, asesmen_started, pra_asesmen_completed, assessed, certified, certificate_distributed`. Berlaku untuk skema, batch, jenis, dan TUK.
- Batch: batch asal atau tujuan ada di `Invoice::whereJsonContains('batch_ids', $id)`.
- Mandiri → kolektif: ada `payments()->where('status','verified')`.
- Kolektif → mandiri: batch asal masuk invoice, atau ada pembayaran terverifikasi.
- Skema sama dengan skema sekarang: tolak dengan pesan "Tidak ada perubahan".
- Buka dokumen dan keluarkan: tolak bila `result` terisi atau status ∈ `assessed, certified, certificate_distributed`. Keluarkan juga ditolak bila tidak ada jadwal, atau BA sudah ditandatangani.

Pratinjau `dampak` berisi kalimat untuk ditampilkan, misalnya `"APL-02 dihapus (status: submitted)"` atau `"TUK: A → B"`.

Setiap `jalankan*` memanggil `AuditLogger::log('koreksi.x', $asesmen, "<ringkas>", ['sebelum'=>..,'sesudah'=>..,'alasan'=>$alasan])`.

- [ ] Tulis test per aksi:
  - 1 skenario berhasil, dengan assert nilai field dan data turunan yang dihapus.
  - 1 skenario per kondisi tolak, assert `RuntimeException` dan data tidak berubah.
  - Ganti ke skema yang sama ditolak.
  - Asesi dummy ditolak.
  - Audit tercatat dengan `properties.alasan`.
- [ ] Jalankan test sampai FAIL → implementasi → PASS.

### Task 4: Koreksi jadwal

**Files:**
- Modify: `app/Services/KoreksiDataService.php`
- Test: `tests/Feature/SuperAdmin/KoreksiJadwalTest.php`

**Interfaces:**
- `cekJadwal(Schedule)` adalah pengaman bersama. Hanya jadwal `approved` yang boleh. Tolak bila:
  - jadwalnya dummy;
  - `assessment_start` terisi;
  - `beritaAcara` ada;
  - ada asesi dengan `result`;
  - `honorPaymentDetails()->exists()`.
- `jalankanUbahJadwal(Schedule, array $data, string $alasan)`
  - `$data` berisi assessment_date, start_time, end_time, location_type, location, meeting_link (aturan validasi sama dengan `AdminScheduleController::update`).
  - Setelah update, regenerate `sk_path` via `SkGeneratorService::generate` dengan nomor tetap.
- `jalankanBatalJadwal(Schedule, string $alasan)`
  - Setiap asesi dikeluarkan via `KeluarkanAsesiService::keluarkan($a,false,false)`.
  - Jadwal di-set `approval_status=cancelled`, `cancelled_at`, `cancelled_by`, `cancel_reason`.

Test:
- [ ] `test_ubah_jadwal_approved_memperbarui_dan_nomor_tetap`
- [ ] `test_batal_jadwal_mengembalikan_asesi_ke_antrean`
- [ ] `test_jadwal_ditolak_bila_ada_berita_acara`
- [ ] `test_jadwal_ditolak_bila_honor_sudah_dibuat`
- [ ] `test_jadwal_batal_tidak_masuk_siap_honor`
- [ ] `test_jadwal_batal_tidak_tampil_di_daftar_asesor`
- [ ] Jalankan test sampai FAIL → implementasi → PASS. Periksa daftar jadwal asesor, TUK, dan Direktur; tambahkan filter `!= cancelled` di tempat yang tidak memfilter `approved`.

### Task 5: Controller, routes, views, sidebar, label audit

**Files:**
- Create:
  - `app/Http/Controllers/SuperAdmin/KoreksiDataController.php`
  - `resources/views/super-admin/koreksi/index.blade.php`
  - `resources/views/super-admin/koreksi/asesi.blade.php`
  - `resources/views/super-admin/koreksi/jadwal.blade.php`
- Modify:
  - `routes/web.php`
  - sidebar di `layouts/app.blade.php` (seksi SUPER ADMIN)
  - `app/Models/AuditLog.php` (`ACTIONS`: 8 label koreksi)
- Test: `tests/Feature/SuperAdmin/KoreksiHttpTest.php`

**Routes:**
- `koreksi.index` GET `/koreksi?q=`
  - Cari asesi berdasarkan full_name/email/nik, maksimal 20 hasil.
  - Cari jadwal berdasarkan id/sk_number, atau nama TUK; status `approved`; maksimal 20 hasil.
- `koreksi.asesi` GET `/koreksi/asesi/{asesmen}`
- `koreksi.jadwal` GET `/koreksi/jadwal/{schedule}`
- `koreksi.pratinjau` POST `/koreksi/pratinjau`
  - Body: `aksi`, `asesmen_id|schedule_id`, plus parameter.
  - Mengembalikan JSON `{boleh, dampak[], tolak[]}`.
- `koreksi.jalankan` POST `/koreksi/jalankan`
  - Body sama seperti pratinjau, ditambah `alasan`.
  - Berhasil → `{success:true, message}`. `RuntimeException` → 422.

Controller memetakan `aksi` ∈ `skema, batch, jenis_mandiri, tuk, buka_dokumen, keluarkan, ubah_jadwal, batal_jadwal` ke method service lewat match.

**View:**
- Ringkasan asesi: status, jenis, TUK, batch, skema, jadwal, dokumen.
- Satu kartu per aksi.
- Tombol "Pratinjau" memanggil `pratinjau`, lalu menampilkan daftar dampak atau tolak.
- Kalau boleh, SweetAlert dengan textarea alasan → `jalankan` → reload.

Test:
- [ ] `test_admin_biasa_403`
- [ ] `test_cari_asesi`
- [ ] `test_pratinjau_json`
- [ ] `test_jalankan_tanpa_alasan_422`
- [ ] `test_jalankan_skema_via_http`
- [ ] `test_sidebar_ada_koreksi_data`
- [ ] Jalankan test sampai FAIL → implementasi → PASS.

### Task 6: Script cek nomor surat tugas, verifikasi akhir

**Files:**
- Create: `scripts/tinker/cek_nomor_st.php`. Script ini mencetak `sk_number` yang muncul lebih dari satu kali, beserta id jadwal, tanggal, dan TUK.

- [ ] Jalankan script di DB demo; pastikan keluarannya "Tidak ada nomor dobel" atau daftar nomor dobel.
- [ ] Jalankan seluruh test suite; semua harus PASS.
- [ ] Coba di browser (demo :8010) dengan super admin `admin@lsp.com`:
  - cari asesi → pratinjau ganti skema → jalankan;
  - batalkan jadwal;
  - cek Audit Log.
