# Pra-Asesmen Menyusul Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Batch kolektif bertanda "pra-asesmen menyusul" bisa dijadwalkan, diasesmen, dan berita acaranya disimpan tanpa dokumen pra-asesmen. LSP lalu melengkapi APL-01/APL-02/FR.AK.01 lewat impor Excel massal atau form admin per asesi, dengan TTD upload atau keterangan "Diisi oleh LSP".

**Architecture:** Satu kolom penanda di `asesmens`. Satu aturan "siap asesmen" dipusatkan di `Asesmen::isSiapAsesmen()` / `Schedule::isPraAsesmenSiap()` dan dipakai oleh keempat gerbang. Pengisian dokumen oleh LSP dipusatkan di `App\Services\PraAsesmenLspService`, yang dipakai bersama oleh impor Excel dan form admin.

**Tech Stack:** Laravel 11, PHP 8.2, MySQL, Blade + Bootstrap 5, Maatwebsite Excel 3.1, DomPDF, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-11-29-pra-asesmen-menyusul-design.md`

## Global Constraints

- Batch tanpa penanda dan asesi mandiri: perilaku semua gerbang **tidak berubah**.
- Dokumen berstatus `verified` atau `approved` **tidak pernah ditimpa** oleh impor maupun form admin.
- Dokumen hasil isian LSP berstatus `submitted`, dengan `diisi_oleh_lsp = true` dan `diisi_oleh = <admin user id>`.
- Teks PDF kalau TTD asesi kosong dan dokumen diisi LSP: **"Diisi oleh LSP"** + tanggal pengisian (d-m-Y).
- Upload TTD: PNG/JPG, maksimal 1 MB, disimpan sebagai base64 di `users.signature` milik asesi.
- Toggle penanda, impor, form, dan upload TTD hanya untuk role `admin`. TUK hanya bisa men-set penanda saat membuat batch.
- Teks UI dalam Bahasa Indonesia, gaya Bootstrap seperti view yang ada.
- Test dijalankan di DB MySQL terpisah (jangan pernah DB `lsp_sertifikasi`):
  `$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='lsp_sertifikasi_test'; php artisan test --filter <Nama>`

## Review Focus

1. NIK di Excel terbaca sebagai angka (hilang digit, notasi ilmiah): NIK 16 digit harus tersimpan persis sebagai string. → test di Task 5.
2. Tanggal lahir di Excel bisa berupa serial date (angka) atau teks `dd/mm/yyyy`: keduanya harus terbaca sama. → test di Task 5.
3. File impor yang sama diunggah dua kali: tidak boleh ada jawaban APL-02 ganda atau dokumen duplikat. → test di Task 4.
4. Baris dengan `asesmen_id` dari batch lain: harus ditolak sebagai error, data batch lain tidak berubah. → test di Task 5.
5. Penanda dimatikan setelah jadwal dibuat: gerbang asesor (G3/G4) harus kembali memblokir asesi yang dokumennya belum ada. → test di Task 2.

---

### Task 1: Kolom penanda, kolom jejak LSP, dan aturan "siap asesmen"

**Files:**
- Create: `database/migrations/2026_11_29_100000_add_pra_asesmen_menyusul_columns.php`
- Modify: `app/Models/Asesmen.php`, `app/Models/Schedule.php`, `app/Models/AplSatu.php`, `app/Models/AplDua.php`, `app/Models/FrAk01.php`
- Create: `tests/Concerns/MakesPraAsesmenFixtures.php`
- Test: `tests/Feature/PraAsesmenMenyusul/SiapAsesmenTest.php`

**Interfaces:**
- Produces:
  - Kolom `asesmens.pra_asesmen_menyusul` boolean default false (after `collective_batch_id`). Kolom `diisi_oleh_lsp` boolean default false + `diisi_oleh` foreignId nullable → users, nullOnDelete, di `apl_01`, `apl_02`, `fr_ak_01`.
  - `Asesmen::isPraAsesmenMenyusul(): bool`
  - `Asesmen::isSiapAsesmen(): bool`: true jika menyusul, ATAU (apldua.status ∈ [verified, approved, submitted] DAN frak01.status ∈ [verified, approved, submitted]).
  - `Asesmen::setPraAsesmenMenyusulForBatch(string $batchId, bool $value): int` (static, mengembalikan jumlah baris).
  - `Asesmen::statusDokumenMenyusul(): array{apl01: bool, apl02: bool, frak01: bool}` (true = dokumen ada dan status ≠ draft).
  - `Schedule::isPraAsesmenSiap(): bool`: false jika tanpa asesmen. Selain itu true jika semua asesmen `isSiapAsesmen()`.
  - Model APL-01/APL-02/FR.AK.01: `diisi_oleh_lsp` di fillable + cast boolean, `diisi_oleh` di fillable, relasi `pengisi()` belongsTo User.
  - Trait `Tests\Concerns\MakesPraAsesmenFixtures`: `makeAdmin(): User`, `makeSkemaWithElemens(int $elemenCount = 2): Skema`, `makeBatch(int $count, bool $menyusul, string $status = 'registered', ?Skema $skema = null): Collection<Asesmen>`, `makeScheduleFor(Collection $asesmens, ?Asesor $asesor = null): Schedule` (assessment_date hari ini, approval_status approved), `makeAsesorUser(): array{0: User, 1: Asesor}`, `submitDocs(Asesmen $a): void` (APL-02 + FR.AK.01 status submitted).

- [ ] **Step 1: Tulis test yang gagal** di `SiapAsesmenTest`:
  - `test_menyusul_asesmen_is_siap_without_documents`: batch 1 menyusul → `isSiapAsesmen()` true.
  - `test_normal_asesmen_needs_apl02_and_frak01_submitted`: false tanpa dokumen, true setelah `submitDocs`.
  - `test_schedule_siap_requires_every_asesmen`: jadwal berisi 1 menyusul + 1 normal tanpa dokumen → false; setelah `submitDocs` pada yang normal → true.
  - `test_set_flag_for_batch_updates_all_rows`: batch 3 → `setPraAsesmenMenyusulForBatch($id, true)` mengembalikan 3 dan ketiganya `isPraAsesmenMenyusul()`.
  - `test_status_dokumen_menyusul`: tanpa dokumen → semua false; setelah `submitDocs` → apl02 & frak01 true, apl01 false.
- [ ] **Step 2: Jalankan** `... php artisan test --filter SiapAsesmenTest` → FAIL (kolom/method belum ada).
- [ ] **Step 3: Implementasi** migrasi, method model, dan trait fixture (cari kolom wajib `skemas`, `tuks`, `schedules`, `asesors`, `unit_kompetensis`, `elemens` dari migrasi).
- [ ] **Step 4: Jalankan** test yang sama → PASS, lalu seluruh suite → hijau.
- [ ] **Step 5: Commit** `feat: kolom & aturan siap asesmen untuk pra-asesmen menyusul`

### Task 2: Buka gerbang G1–G4 untuk batch bertanda

**Files:**
- Modify: `app/Http/Controllers/Admin/AdminPraAsesmenController.php` (`processBatch`)
- Modify: `app/Http/Controllers/Admin/AdminScheduleController.php` (`readyToScheduleQuery`, pesan error `store`)
- Modify: `app/Http/Controllers/Asesor/AsesorController.php` (`show`, `canStartAsesmen`, `mulaiAsesmen`, `mulaiAsesmenSingle`)
- Modify: `app/Http/Controllers/Asesor/HasilPenilaianController.php` (`isApl02Ak01Ready` → delegasi ke `Schedule::isPraAsesmenSiap()`)
- Modify: `resources/views/asesor/schedule/detail.blade.php:284-285` (`$bisaMulaiSingle` → `$asesmen->isSiapAsesmen()`)
- Test: `tests/Feature/PraAsesmenMenyusul/GerbangTest.php`

**Interfaces:**
- Consumes: semua method Task 1.
- Produces: tidak ada API baru. `$apl02Ak01Ready` di `AsesorController::show` = `$schedule->isPraAsesmenSiap()`.

- [ ] **Step 1: Tulis test yang gagal** di `GerbangTest`:
  - `test_admin_can_start_flagged_batch_from_registered`: batch 2 menyusul `registered` → POST route `processBatch` → keduanya `pra_asesmen_started`.
  - `test_admin_cannot_start_normal_batch_from_registered`: batch normal `registered` → status tetap `registered`.
  - `test_flagged_asesmen_is_ready_to_schedule`: batch menyusul `pra_asesmen_started` tanpa dokumen → POST `admin.schedules.store` berhasil, `schedule_id` terisi.
  - `test_asesor_can_start_flagged_asesmen_without_documents`: POST mulai asesmen (bulk) → status `asesmen_started`.
  - `test_berita_acara_mixed_schedule_checks_only_unflagged`: jadwal 1 menyusul + 1 normal tanpa dokumen → POST `berita-acara.simpan` ditolak (session error / tidak ada BeritaAcara). Setelah `submitDocs` pada yang normal → BeritaAcara tersimpan.
  - `test_turning_flag_off_blocks_asesor_again` (Review Focus 5): jadwal menyusul → `setPraAsesmenMenyusulForBatch(false)` → mulai asesmen mengembalikan 422.
- [ ] **Step 2: Jalankan** `--filter GerbangTest` → FAIL.
- [ ] **Step 3: Implementasi.**
  - `processBatch`: terima status `data_completed`, ATAU `registered` jika `pra_asesmen_menyusul = true`.
  - `readyToScheduleQuery`: `where(fn => [syarat lama] OR (pra_asesmen_menyusul = true AND status NOT IN ['registered','data_completed']))`, tetap `whereNull('schedule_id')`. Pesan error store ditambah "…atau batch pra-asesmen menyusul yang sudah dimulai".
  - Ketiga pengecekan siap di AsesorController dan `isApl02Ak01Ready` memanggil `isSiapAsesmen()` / `isPraAsesmenSiap()`.
- [ ] **Step 4: Jalankan** `--filter GerbangTest` → PASS. Seluruh suite → hijau.
- [ ] **Step 5: Commit** `feat: batch pra-asesmen menyusul melewati gerbang pra-asesmen`

### Task 3: Penanda di UI (TUK, admin toggle, badge, pengingat)

**Files:**
- Modify: `resources/views/tuk/collective/form.blade.php` (checkbox `pra_asesmen_menyusul`, value 1)
- Modify: `app/Http/Controllers/Tuk/TukController.php` (`storeCollectiveRegistration`: validasi `nullable|boolean`, simpan di create & convert; `addParticipantToBatch`: warisi dari `$existingBatch`)
- Modify: `app/Http/Controllers/Admin/AsesmenController.php` (method baru `togglePraAsesmenMenyusul(Request, string $batchId)`, data pengingat di `batchShow`)
- Modify: `routes/web.php` (dalam grup `admin.asesi.`: `PATCH /batch/{batchId}/pra-asesmen-menyusul` → name `batch.toggle-menyusul`)
- Modify: `resources/views/admin/asesi/batch-show.blade.php` (badge, tombol toggle + konfirmasi SweetAlert, kartu pengingat "Dokumen menyusul: X dari N belum lengkap" + tabel per asesi dengan centang APL-01/APL-02/FR.AK.01 + tombol "Isi Dokumen" (route dari Task 6, dibungkus `Route::has`) + tombol impor (Task 5, dibungkus `Route::has`))
- Modify: `resources/views/admin/pra-asesmen/index.blade.php`, `resources/views/asesor/schedule/detail.blade.php`, `resources/views/admin/schedules/show.blade.php` (badge "Pra-asesmen menyusul" jika ada asesmen bertanda)
- Test: `tests/Feature/PraAsesmenMenyusul/PenandaTest.php`

**Interfaces:**
- Consumes: `setPraAsesmenMenyusulForBatch`, `statusDokumenMenyusul` (Task 1).
- Produces: route `admin.asesi.batch.toggle-menyusul` (PATCH, field `value` 0/1). `batchShow` mengirim `$praMenyusul` (bool) dan `$dokumenMenyusul` (Collection keyed by asesmen_id → hasil `statusDokumenMenyusul()`) ke view.

- [ ] **Step 1: Tulis test yang gagal:**
  - `test_tuk_can_register_batch_with_flag`: POST `tuk.collective.store` dengan `pra_asesmen_menyusul=1` → semua asesmen batch bertanda.
  - `test_added_participant_inherits_flag`: batch bertanda → tambah peserta → peserta baru bertanda.
  - `test_admin_can_toggle_flag`: PATCH dengan `value=1` lalu `value=0` → semua baris mengikuti.
  - `test_non_admin_cannot_toggle_flag`: user TUK → 403 (atau redirect sesuai middleware role yang ada).
  - `test_batch_show_displays_pengingat`: GET `admin.asesi.batch.show` batch bertanda → `assertSee('Dokumen menyusul')`.
- [ ] **Step 2: Jalankan** `--filter PenandaTest` → FAIL.
- [ ] **Step 3: Implementasi** sesuai Files.
- [ ] **Step 4: Jalankan** → PASS. `php artisan view:cache` sukses. Suite hijau.
- [ ] **Step 5: Commit** `feat: penanda pra-asesmen menyusul di pendaftaran TUK & detail batch admin`

### Task 4: Service pengisian dokumen oleh LSP

**Files:**
- Create: `app/Services/PraAsesmenLspService.php`
- Test: `tests/Feature/PraAsesmenMenyusul/PraAsesmenLspServiceTest.php`

**Interfaces:**
- Consumes: Task 1 (kolom jejak), `Apl01Service::getOrCreateApl01` (pola prefill), pola `Asesi\FrAk01Controller` (prefill FR.AK.01, line ~152).
- Produces (semua mengembalikan model atau `null` jika dilewati karena verified/approved):
  - `updateBiodata(Asesmen $a, array $data): void`. Kunci `$data`: `full_name, nik, birth_place, birth_date (Carbon|null), gender ('L'|'P'), address, kode_pos, phone, email, education, institution, jabatan, city_code, province_code, occupation, budget_source`. Kunci yang tidak ada/kosong tidak menimpa. `kode_pos` & `jabatan` hanya ke APL-01.
  - `fillApl01(Asesmen $a, User $admin, array $data = []): ?AplSatu`. Map ke APL-01 (`jenis_kelamin` 'Laki-laki'/'Perempuan', `kebangsaan` 'Indonesia', `tujuan_asesmen` 'Sertifikasi'). Status `submitted`, `submitted_at` now. TTD = `signature` user asesi jika ada (`ttd_pemohon`, `tanggal_ttd_pemohon`, `nama_ttd_pemohon`).
  - `fillApl02(Asesmen $a, User $admin, ?array $jawaban = null): ?AplDua`. `$jawaban` = `[elemen_id => ['jawaban' => 'K'|'BK', 'bukti' => ?string]]`; null = semua elemen skema 'K'. Pakai `updateOrCreate` per (apl_02_id, elemen_id). Status `submitted`. TTD asesi dari `users.signature`.
  - `fillFrAk01(Asesmen $a, User $admin, ?array $bukti = null): ?FrAk01`. `$bukti` = map flag `bukti_*` → bool; null = turunkan dari jadwal (distribusi observasi → `bukti_observasi_langsung`; portofolio → `bukti_verifikasi_portofolio`; distribusi teori → `bukti_pertanyaan_tertulis`). Field skema/tuk/jadwal/asesor diisi ulang dari data terkini. Status `submitted`.
  - `fillAll(Asesmen $a, User $admin, array $biodata = []): array{apl01: ?AplSatu, apl02: ?AplDua, frak01: ?FrAk01}` (dalam satu transaksi).
  - `saveSignature(Asesmen $a, UploadedFile $file): void`. base64 PNG/JPG → `users.signature` asesi, lalu terapkan ke dokumen yang belum verified.
  - Semua dokumen yang disentuh: `diisi_oleh_lsp = true`, `diisi_oleh = $admin->id`.

- [ ] **Step 1: Tulis test yang gagal:**
  - `test_fill_all_creates_three_submitted_documents_marked_lsp`
  - `test_apl02_defaults_all_elemen_to_k`: skema 3 elemen → 3 jawaban 'K'.
  - `test_fill_twice_is_idempotent` (Review Focus 3): `fillAll` 2× → jumlah `apl_02_jawaban` tetap 3, satu dokumen per jenis.
  - `test_verified_document_is_not_overwritten`: APL-01 `verified` dengan nik X → `fillApl01` dengan nik Y mengembalikan null, nik tetap X.
  - `test_signature_applied_when_user_has_signature`: user asesi punya `signature` → `ttd_pemohon` dan `ttd_asesi` terisi.
  - `test_save_signature_rejects_non_image`: file .txt → `ValidationException` (validasi di service: `mimes:png,jpg,jpeg|max:1024`).
- [ ] **Step 2: Jalankan** `--filter PraAsesmenLspServiceTest` → FAIL.
- [ ] **Step 3: Implementasi** service.
- [ ] **Step 4: Jalankan** → PASS. Suite hijau.
- [ ] **Step 5: Commit** `feat: service pengisian dokumen pra-asesmen oleh LSP`

### Task 5: Impor massal Excel (template, pratinjau, konfirmasi)

**Files:**
- Create: `app/Http/Controllers/Admin/PraAsesmenMenyusulController.php` (`downloadTemplate`, `previewImport`, `confirmImport`)
- Create: `app/Imports/PraAsesmenMenyusulRowParser.php` (pure parsing/validasi baris)
- Create: `resources/views/admin/pra-asesmen-menyusul/preview.blade.php`
- Modify: `routes/web.php` (grup admin, prefix `pra-asesmen-menyusul`, name `pra-asesmen-menyusul.`: `GET batch/{batchId}/template` → `template`; `POST batch/{batchId}/preview` → `preview`; `POST batch/{batchId}/confirm` → `confirm`)
- Test: `tests/Unit/PraAsesmenMenyusulRowParserTest.php`, `tests/Feature/PraAsesmenMenyusul/ImporTest.php`

**Interfaces:**
- Consumes: `PraAsesmenLspService::fillAll` (Task 4).
- Produces:
  - Header template (baris 1, urutan tetap): `asesmen_id, nama, email, nik, tempat_lahir, tanggal_lahir, jenis_kelamin, alamat, kode_pos, hp, pendidikan, institusi, jabatan, kode_kota, kode_provinsi, kode_pekerjaan, sumber_anggaran`. Terisi semua peserta batch (data yang sudah ada ikut terisi). Kolom `nik`, `hp`, `kode_kota`, `kode_provinsi` diformat teks. Template ditulis dengan PhpSpreadsheet langsung seperti `exportBatchBlanko`.
  - `PraAsesmenMenyusulRowParser::parse(array $row, Collection $batchAsesmenIds): array{asesmen_id: ?int, data: array, errors: string[]}`. `data` memakai kunci `updateBiodata` (Task 4).
  - Aturan: `nik` → string digit saja, wajib 16 digit jika diisi (angka float/int dikonversi tanpa notasi ilmiah). `tanggal_lahir` → serial Excel (numeric) atau `d/m/Y` atau `Y-m-d`, selain itu error. `jenis_kelamin` → L/P (terima "Laki-laki"/"Perempuan"). `asesmen_id` wajib dan harus ada di `$batchAsesmenIds`.
  - Alur: `preview` menyimpan file ke disk `private` di `tmp/pra-asesmen-menyusul/{uuid}.xlsx` lalu merender tabel (valid / error / akan menimpa). `confirm` menerima `token` (uuid), mem-parse ulang, lalu memproses baris valid per chunk 200 dalam transaksi per chunk, menghapus file, dan redirect ke `admin.asesi.batch.show` dengan ringkasan "X berhasil, Y dilewati (sudah diverifikasi), Z error". Hanya untuk batch bertanda (selain itu 422).

- [ ] **Step 1: Tulis test unit yang gagal** di `PraAsesmenMenyusulRowParserTest`:
  - `test_numeric_nik_kept_exact` (Review Focus 1): `nik` = `3201010101010001.0` (float) → `'3201010101010001'`.
  - `test_nik_wrong_length_is_error`.
  - `test_excel_serial_and_text_dates_parse_equal` (Review Focus 2): `33970` dan `'01/01/1993'` → tanggal sama.
  - `test_asesmen_from_other_batch_is_error` (Review Focus 4).
  - `test_gender_normalized`.
- [ ] **Step 2: Jalankan** `--filter PraAsesmenMenyusulRowParserTest` → FAIL.
- [ ] **Step 3: Implementasi** parser → test unit PASS.
- [ ] **Step 4: Tulis feature test yang gagal** di `ImporTest`:
  - `test_template_contains_all_batch_participants` (unduh, baca dengan PhpSpreadsheet, baris = jumlah peserta + 1).
  - `test_preview_then_confirm_fills_documents`: buat xlsx di test dengan PhpSpreadsheet (2 baris valid, 1 baris batch lain) → preview 200 + `assertSee` error → confirm → 2 asesmen punya 3 dokumen `submitted`, asesmen batch lain tidak berubah.
  - `test_import_rejected_for_unflagged_batch` → 422.
- [ ] **Step 5: Jalankan** → FAIL. **Implementasi** controller, routes, view. **Jalankan** → PASS. Suite hijau.
- [ ] **Step 6: Commit** `feat: impor massal dokumen pra-asesmen menyusul dari Excel`

### Task 6: Form admin per asesi (3 tab) + upload TTD

**Files:**
- Modify: `app/Http/Controllers/Admin/PraAsesmenMenyusulController.php` (`form`, `saveApl01`, `saveApl02`, `saveFrAk01`, `uploadSignature`)
- Create: `resources/views/admin/pra-asesmen-menyusul/form.blade.php`
- Modify: `routes/web.php` (prefix yang sama: `GET asesi/{asesmen}` → `form`; `POST asesi/{asesmen}/apl01` → `apl01`; `POST asesi/{asesmen}/apl02` → `apl02`; `POST asesi/{asesmen}/frak01` → `frak01`; `POST asesi/{asesmen}/ttd` → `ttd`)
- Test: `tests/Feature/PraAsesmenMenyusul/FormAdminTest.php`

**Interfaces:**
- Consumes: `PraAsesmenLspService` (Task 4).
- Produces: view dengan tab Bootstrap APL-01 / APL-02 / FR.AK.01 + kartu TTD (preview TTD jika ada, input file). Tab yang dokumennya `verified`/`approved` tampil read-only dengan badge status. APL-02: tabel unit → elemen, radio K/BK + input bukti, tombol "Semua K" (JS). Setiap simpan redirect kembali ke tab yang sama (`?tab=apl02`) dengan flash sukses.
  - Validasi `saveApl01`: field sama dengan form asesi, nik `nullable|digits:16`. `saveApl02`: `jawaban.*` `required|in:K,BK`, `bukti.*` `nullable|string|max:1000`. `saveFrAk01`: boolean `bukti_*`, `bukti_lainnya_keterangan` `nullable|string|max:255`.
  - Hanya untuk asesmen bertanda (selain itu 404).

- [ ] **Step 1: Tulis test yang gagal:**
  - `test_form_renders_three_tabs` (`assertSee('APL-01')`, `'APL-02'`, `'FR.AK.01'`).
  - `test_save_apl02_stores_answers_and_marks_lsp`.
  - `test_upload_signature_applies_to_documents`: upload `UploadedFile::fake()->image('ttd.png')` → `users.signature` terisi, `apl_01.ttd_pemohon` terisi.
  - `test_form_404_for_unflagged_asesmen`.
  - `test_non_admin_forbidden`.
- [ ] **Step 2: Jalankan** `--filter FormAdminTest` → FAIL.
- [ ] **Step 3: Implementasi** controller, routes, view.
- [ ] **Step 4: Jalankan** → PASS. `php artisan view:cache` sukses. Suite hijau.
- [ ] **Step 5: Commit** `feat: form admin pengisian dokumen pra-asesmen per asesi`

### Task 7: "Diisi oleh LSP" di PDF

**Files:**
- Modify: `resources/views/pdf/aplsatu.blade.php:~504`, `resources/views/pdf/apldua.blade.php:~290`, `resources/views/pdf/frak01.blade.php:~371`
- Test: `tests/Feature/PraAsesmenMenyusul/PdfDiisiLspTest.php`

**Interfaces:**
- Consumes: kolom `diisi_oleh_lsp` (Task 1), service (Task 4) untuk menyiapkan data test.
- Produces: di kotak TTD asesi, jika `diisi_oleh_lsp` dan TTD kosong → teks "Diisi oleh LSP". Jika `diisi_oleh_lsp` dan TTD ada → gambar TTD + catatan kecil "Diisi oleh LSP". Tanggal memakai `tanggal_ttd_*` atau `submitted_at`.

- [ ] **Step 1: Tulis test yang gagal:** render tiap view PDF dengan `view('pdf.aplsatu', [...])->render()` (variabel sama dengan yang dikirim controller PDF masing-masing) → `assertStringContainsString('Diisi oleh LSP', $html)`. Juga satu negatif: dokumen biasa tidak memuat teks itu.
- [ ] **Step 2: Jalankan** `--filter PdfDiisiLspTest` → FAIL.
- [ ] **Step 3: Implementasi** di ketiga view.
- [ ] **Step 4: Jalankan** → PASS. Suite hijau.
- [ ] **Step 5: Commit** `feat: keterangan "Diisi oleh LSP" di PDF APL-01, APL-02, FR.AK.01`
