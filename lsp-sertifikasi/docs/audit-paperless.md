# Audit Kesiapan Paperless SIKAP LSP — SE BNSP No. SE.007/BNSP/V/2023 bagian D

Tanggal audit: 23-12-2026 · Cakupan: kode di repo `lsp-sertifikasi` (branch `main`, commit `3570c9c`) · Sifat: baca saja, tanpa menjalankan migration/seeder/perintah tulis, tanpa akses ke server production.
Sertifikasi jarak jauh (SJJ) di luar cakupan; asesmen tetap tatap muka.

> **Koreksi atas ringkasan di prompt** (setelah membaca PDF surat di `docs/`): isi ringkasan sesuai dengan klausul D.I.1, D.I.2 a–i, D.II.1 a–c, dan E.3. Ada tiga tambahan. (1) Daftar aplikasi SJJ (A.IV.8) memuat butir **j. Banding**, sedangkan daftar paperless (D.I.2) tidak; jadi banding memang tidak wajib untuk paperless. (2) D.II.1.a menyebut SOP secara spesifik: "SOP Melayani Kegiatan Sertifikasi Kompetensi yang relevan dengan penggunaan Nirkertas". (3) Waktu proses: BNSP memverifikasi paling lama 30 hari kerja (D.II.2), lalu terbit keputusan 15 hari kerja setelah batas perbaikan (D.II.3). Permohonan yang tidak sesuai D.II.1 tidak diproses (E.1). Jika ditolak, pengajuan ulang baru bisa 6 bulan kemudian (E.2).

---

## 1. Ringkasan

1. Butir **a, b, c, g** sudah ada sebagai form digital dengan TTD dan PDF (APL-01, APL-02, FR.AK.01, FR.AK.03). Namun FR.AK.03 tidak bertanda tangan, dan jalur "pra-asesmen menyusul" membuat b dan c diisi LSP **setelah** asesmen.
2. **d** baru sebagian. Bank soal dan distribusi per jadwal sudah ada, tetapi rencana asesmen, status validasi MUK, dan kaitan "instrumen ↔ rencana" belum ada.
3. **e** (ceklis meninjau instrumen) dan **i** (meninjau proses asesmen) **belum ada sama sekali**, termasuk setelah dicari ulang dengan kata kunci lain.
4. **f** (rekaman) dan **h** (laporan) baru sebagian. Rekaman berupa satu file Excel per jadwal per soal (bukan per asesi), link Google Drive, dan foto. Laporan yang ada adalah berita acara (K/BK per asesi), bukan laporan asesmen.
5. **Integritas data adalah risiko terbesar.** Rekomendasi K/BK bisa diubah setelah berita acara "dikunci". TTD di PDF berita acara dan daftar hadir diambil dari profil saat PDF dirender. TTD asesor di FR.AK.01 bisa di-reset setelah sertifikasi. Rekaman bisa terhapus permanen (hard delete + cascade).
6. Admin bisa mengunggah gambar TTD asesi lalu menempelkannya ke APL-01/APL-02/FR.AK.01. Admin biasa juga bisa "login sebagai" asesi lalu menandatangani. Kedua aksi itu tidak tercatat di audit log.
7. KTP, foto, dokumen, dan sertifikat fisik asesi disimpan di dalam webroot dan ditampilkan lewat URL statis tanpa pemeriksaan login.
8. Jadwal "online" bisa dibuat untuk skema apa pun (ranah SJJ). Selain itu, admin bisa membuat SK yang langsung berstatus "approved" tanpa Direktur.
9. **Status keseluruhan: belum siap diajukan ke BNSP.** Perlu ±8 perubahan wajib (bagian 5) dan template resmi dari LSP (bagian 6).
10. Rekomendasi: kerjakan dulu penguncian dan audit trail (data lama aman), baru form baru e, h, i, dan rencana asesmen.

---

## 2. Tabel butir a–i (klausul D.I.2)

Keterangan status: **ada** = form + simpan + TTD/tanggal + PDF berjalan di alur nyata; **sebagian** = ada tetapi kurang salah satunya atau bisa dilewati; **belum** = tidak ditemukan.

| Butir | Status | Bukti (file:baris) | Kekurangan |
|---|---|---|---|
| **a. Permohonan sertifikasi** (APL-01) | **ada** (dengan catatan) | Form/simpan: `app/Http/Controllers/Asesi/AsesiController.php:519` (update), `:692` (submit + TTD) → `app/Services/Apl01Service.php:67-92`. Verifikasi admin + TTD: `app/Http/Controllers/Admin/AplController.php` `verifyApl01` → `app/Services/Apl01Service.php:98-121`. PDF: `resources/views/pdf/aplsatu.blade.php:496-546`; route `routes/web.php:351,610`. Hak edit dibatasi draft/returned: `AsesiController.php:587,706`. | (1) `verifyApl01` tidak mengecek status, sehingga APL-01 berstatus draft tanpa TTD pemohon pun bisa "diverifikasi" (`Apl01Service.php:98-108`). (2) Nama penanda tangan admin berupa teks bebas (`AplController.php` `nama_admin`). (3) Kolom "Catatan" rekomendasi di PDF membaca `catatan_rekomendasi` (`aplsatu.blade.php:522`), padahal kolom itu tidak ada di migration mana pun, jadi selalu kosong. `rekomendasi` ada di `$fillable` (`app/Models/AplSatu.php:23`) tetapi tidak ditemukan di migration `2026_02_18_095125_create_apl_01_table.php` → **belum pasti** apakah kolomnya ada di DB. (4) `returnApl01` memvalidasi `catatan` tetapi tidak menyimpannya (`AplController.php` `returnApl01`). (5) Tidak ada audit log. |
| **b. Asesmen mandiri** (APL-02) | **sebagian** | Form + autosave: `AsesiController.php:767-848`. Submit + TTD asesi: `:850-937`. Verifikasi + TTD + rekomendasi asesor: `app/Http/Controllers/Asesor/AsesorController.php:199-249`. PDF: `resources/views/pdf/apldua.blade.php:283-334`. | (1) Jalur pra-asesmen menyusul: APL-02 diisi LSP dan "TTD asesi" ditempel admin, bisa **setelah** asesmen (`app/Services/PraAsesmenLspService.php:123-150,222-255`; desain: `docs/superpowers/specs/2026-11-29-pra-asesmen-menyusul-design.md` §1). (2) PDF APL-02 merender daftar unit/elemen/KUK **langsung dari master skema** (`apldua.blade.php:208-240`). Jika elemen diubah atau dihapus (`app/Http/Controllers/Admin/SkemaController.php` `updateElemen`/`destroyElemen`), isi dokumen yang sudah ditandatangani ikut berubah, dan jawaban hilang lewat cascade (`database/migrations/2026_02_23_083045_create_apl_02_tables.php:48`). (3) Asesmen boleh dimulai saat APL-02 baru `submitted` (belum diverifikasi asesor): `app/Models/Asesmen.php:312,323-331`. |
| **c. Persetujuan asesmen** (FR.AK.01) | **sebagian** | TTD asesi: `app/Http/Controllers/Asesi/FrAk01Controller.php:41-85`. TTD asesor: `app/Http/Controllers/Asesor/FrAk01Controller.php` `signAsesor`. PDF: `resources/views/pdf/frak01.blade.php:355-379`; route admin `routes/web.php:370`. | (1) Asesmen bisa dimulai walau FR.AK.01 baru ditandatangani asesi saja (`Asesmen.php:312`). Pesan error mengklaim "harus sudah diverifikasi" (`AsesorController.php` `mulaiAsesmen`), padahal tidak begitu. (2) `resetVerified` menghapus TTD asesor **tanpa cek status asesmen** (bisa setelah certified) dan tanpa riwayat (`Asesor/FrAk01Controller.php` `resetVerified`). (3) `returnFrak01` menghapus TTD asesi tanpa riwayat. (4) Jalur menyusul: persetujuan diisi LSP setelah asesmen berjalan (lihat b-1). (5) Pilihan bukti (checkbox) diisi **asesi sendiri** (`Asesi/FrAk01Controller.php:114-140`), tidak diturunkan dari rencana asesmen. |
| **d. Instrumen asesmen sesuai rencana asesmen** | **sebagian** | Bank soal per skema: teori/observasi/portofolio (`app/Http/Controllers/ManajerSertifikasi/DistribusiSoalController.php:44-588`). Distribusi ke jadwal: `:769`, `:917`, `:1031`. Paket teori per tahun: `database/migrations/2026_06_19_071818_create_paket_soal_teori_tables.php:13-21`. Impor MUK hanya unit/KUK: `SkemaController.php:113-131`. | Tidak ada entitas **rencana asesmen**. Pencarian `MAPA`, `rencana_asesmen`, `rencana asesmen` hanya menemukan `DataAsesiService::rencana()`, yang tidak terkait. Tidak ada kolom **status validasi** atau validator pada tabel soal/paket (`2026_03_30_021745..`, `021756..`, `021805..`, `031426..`). Distribusi tidak dicek terhadap rencana atau metode di FR.AK.01. Dokumen pengesahan skema ada (`skemas.dokumen_pengesahan_path`, `2026_02_17_152503_update_skemas_table.php:16-18`), tetapi itu pengesahan skema, bukan validasi MUK. |
| **e. Ceklis meninjau instrumen asesmen** | **belum** | Dicari: `ceklis`, `checklist`, `meninjau`, `tinjau`, `kaji ulang`, `review`, `validasi`, `MUK`, `instrumen`, `FR.IA`. Yang ditemukan hanya checklist **progres jadwal** (`app/Http/Controllers/Admin/AdminScheduleController.php:673-720`) dan checklist bukti FR.AK.01, keduanya bukan peninjauan instrumen. | Belum ada form, tabel, TTD, maupun PDF. |
| **f. Rekaman asesmen** | **sebagian** | Ujian teori per asesi (jawaban + `submitted_at`): `soal_teori_asesi` (`database/migrations/2026_03_30_021818_create_distribusi_soal_tables.php:48-54`), submit di `app/Http/Controllers/Asesi/SoalAsesiController.php:168-189`. Observasi asesi = link Google Drive (`2026_03_31_153014_ujian_asesi.php:33-46`; `SoalAsesiController.php:280`). Hasil observasi/portofolio asesor = upload .xlsx (`app/Http/Controllers/Asesor/HasilPenilaianController.php:33-127`). Foto dokumentasi 2 slot + catatan asesor (`AsesorController.php:611-751`). Daftar hadir PDF (`resources/views/pdf/daftar-hadir.blade.php`). | (1) File hasil observasi/portofolio **satu per jadwal per soal**, bukan per asesi (`HasilPenilaianController.php:45-48`), tanpa TTD dan tanpa PDF dari sistem. (2) Bukti kerja asesi tersimpan di Google Drive milik asesi (di luar kendali LSP) dan link-nya bisa diganti kapan saja, termasuk setelah keputusan (`AsesiController.php:1015-1062` tanpa cek status). (3) Upload ulang/hapus hasil observasi menghapus file lama permanen, **tanpa cek berita acara sudah ditandatangani** (`HasilPenilaianController.php:50-53,130-143,157-170`). (4) Reset submit teori bisa dilakukan setelah keputusan (`HasilPenilaianController.php:632-667`). (5) Asesi tidak pernah menandatangani daftar hadir; TTD profil ditempel otomatis bila `hadir=true` (`daftar-hadir.blade.php:233-237`). (6) Foto dan catatan bisa dihapus/diubah kapan saja (`AsesorController.php:650-663,735-751`). |
| **g. Umpan balik** (FR.AK.03) | **sebagian** | Form + submit asesi: `app/Http/Controllers/Asesi/FrAk03Controller.php` `index`/`submit`. Daftar pertanyaan: `app/Http/Controllers/ManajerSertifikasi/FrAk03ManajerController.php:98`. PDF (manajer): `:68-90`, `resources/views/pdf/frak03.blade.php`. | (1) Tidak ada TTD maupun tanggal TTD asesi (`app/Models/FrAk03UmpanBalik.php:12-18`; PDF hanya berisi tabel dan catatan, `frak03.blade.php:187-218`). (2) Hanya muncul jika ada soal teori (`Asesmen.php:442-443`, `teoriCount === 0 → false`); skema tanpa teori tidak pernah mendapat FR.AK.03. (3) PDF menyebut "diisi setelah pengambilan keputusan", tetapi gerbangnya hanya teori + observasi selesai (`Asesmen.php:436-481`). (4) Asesi tidak bisa mengunduh PDF-nya sendiri. (5) Tidak wajib sebelum SK/sertifikat. Apakah ini masalah → **belum pasti** (tergantung SOP LSP). |
| **h. Laporan asesmen** | **sebagian** | Berita acara: simpan rekomendasi K/BK per asesi (`HasilPenilaianController.php:376-431`), TTD/kunci (`:341-374`, `:521-551`), PDF (`resources/views/pdf/berita-acara.blade.php`, `berita-acara-batch.blade.php`, `berita-acara-mandiri.blade.php`), unduh admin (`app/Http/Controllers/Admin/AdminBeritaAcaraController.php:79,161`). SK hasil ujikom: `app/Http/Controllers/ManajerSertifikasi/SkUjikomController.php:115`, `app/Http/Controllers/Direktur/DirekturSkUjikomController.php:97-127`. | (1) Berita acara bukan laporan asesmen. Isi per asesi hanya K/BK + catatan umum; tidak ada rincian per unit, catatan per asesi, atau saran. Format resmi: lihat pertanyaan §6. (2) **`simpanBeritaAcara` tidak mengecek `isSigned()`**, sehingga K/BK bisa diubah setelah "dikunci" (`HasilPenilaianController.php:376-431`). (3) `parseAndSaveBeritaAcara` menimpa K/BK dari Excel lewat pencocokan nama fuzzy ≥70% dengan **fallback urutan baris**, juga tanpa cek tanda tangan (`:557-628`). (4) PDF berita acara menampilkan TTD asesor dari profil **walau belum ditandatangani** (`berita-acara.blade.php:218-230`; tidak ada `signed_at` di template). (5) `rekomendasi[asesmenId]` tidak divalidasi sebagai peserta jadwal itu (`HasilPenilaianController.php:392-412`). |
| **i. Meninjau proses asesmen** | **belum** | Dicari: `meninjau`, `tinjau`, `peninjauan`, `evaluasi asesmen`, `review`, `AK.06`, `FR.AK`. Tidak ditemukan form peninjauan proses. | Belum ada form, penanggung jawab, TTD, maupun PDF. |

---

## 3. Hasil cek 7 dugaan

| # | Dugaan | Hasil | Bukti |
|---|---|---|---|
| 1 | a, b, c, g sudah ada (APL-01, APL-02, FR.AK.01, FR.AK.03) | **Sebagian benar** | Keempat form ada dan tersimpan (lihat §2). Namun FR.AK.03 tanpa TTD (`app/Models/FrAk03UmpanBalik.php:12-18`) dan tidak muncul untuk skema tanpa teori (`app/Models/Asesmen.php:442-443`). APL-02 dan FR.AK.01 bisa diisi LSP setelah asesmen (`app/Services/PraAsesmenLspService.php:123-255`). Asesmen bisa mulai tanpa verifikasi asesor (`Asesmen.php:312`). |
| 2 | d sebagian: ada bank soal dan distribusi, belum ada rencana asesmen dan status validasi MUK | **Benar** | Bank soal/distribusi: `DistribusiSoalController.php:44-1091`. Tidak ada tabel/kolom rencana atau validasi di migration soal (`2026_03_30_021745..` s.d. `2026_06_19_071818..`); kata kunci `MAPA`/`validasi` tidak menemukan apa pun yang relevan. |
| 3 | e dan i belum ada sama sekali | **Benar** | Dicek ulang dengan 10+ kata kunci (lihat §2 baris e dan i). Satu-satunya "checklist" adalah progres jadwal (`AdminScheduleController.php:673`). |
| 4 | f dan h baru berupa upload observasi/portofolio dan berita acara | **Benar, dan lebih lemah dari dugaan** | Ditambah ujian teori per asesi (rekaman terstruktur yang baik), link GDrive, foto, dan daftar hadir. Namun file hasil satu per jadwal (`HasilPenilaianController.php:45-48`), bisa dihapus tanpa kunci (`:130-170`), dan K/BK bisa diubah setelah TTD (`:376-431`, `:557-628`). |
| 5 | Banding (FR.AK.04) berhenti di "submitted", tanpa petugas dan keputusan | **Benar** | Status hanya `draft`/`submitted` (`app/Models/FrAk04.php:44-60`); kolom tanpa penanggung jawab/keputusan (`:11-27`); asesor hanya pratinjau PDF (`routes/web.php:793-796`). Tambahan: draft dibuat otomatis begitu asesi punya jadwal, bahkan sebelum ada keputusan (`app/Http/Controllers/Asesi/FrAk04Controller.php:18-38`). |
| 6 | Jadwal bisa dibuat `location_type=online` untuk skema apa pun | **Benar** | Validasi `in:offline,online` tanpa syarat skema: `AdminScheduleController.php:159-161,192-194,302-313`; juga di koreksi super admin `app/Http/Controllers/SuperAdmin/KoreksiDataController.php:220-222` dan `app/Services/KoreksiDataService.php:470-478`. Model skema tidak punya penanda izin SJJ (`2026_02_04_231700_create_skemas_table.php`, `2026_02_17_152503_update_skemas_table.php`). |
| 7 | KTP dan dokumen asesi di disk `public_html`; bisa diakses tanpa login? | **Benar (dengan catatan)** | Disk berakar di dalam webroot: `config/filesystems.php:49-55` (`root .../public_html/storage`, `url https://sikaplsp.com/storage`, `visibility public`). Penyimpanan: `AsesiController.php:149,153,157` (foto, KTP, dokumen) dan `:1087` (sertifikat fisik). Ditampilkan lewat URL statis `asset('storage/'.ktp_path)` tanpa controller ber-auth: `resources/views/admin/asesmen/show.blade.php:428-454`, `admin/mandiri/verify.blade.php:160-177`, `admin/pra-asesmen/verify.blade.php:218-235`. Artinya siapa pun yang memegang URL bisa membuka file tanpa login. Nama file acak 40 karakter (default `store()` Laravel), jadi sulit ditebak. Directory listing di server: **belum pasti**, karena `Options -Indexes` di `public/.htaccess:3` berada di dalam `<IfModule mod_negotiation.c>` dan konfigurasi server production tidak terlihat dari repo. Tidak diuji langsung ke production. |

---

## 4. Temuan baru di luar dugaan

### 4.1 Data yang bisa berubah setelah ditandatangani

| # | Temuan | Bukti |
|---|---|---|
| N1 | K/BK berita acara bisa diubah lewat form setelah BA dikunci (tidak ada cek `isSigned`). | `app/Http/Controllers/Asesor/HasilPenilaianController.php:376-431` |
| N2 | Upload hasil observasi/portofolio otomatis menimpa K/BK BA dari Excel (nama fuzzy ≥70%, fallback urutan), juga setelah dikunci. | `HasilPenilaianController.php:67,115,557-628` |
| N3 | TTD di PDF BA dan daftar hadir diambil dari `users.signature` **saat render**. Bila TTD profil diganti/dihapus (`app/Http/Controllers/SignatureController.php:14-46`), PDF lama ikut berubah. PDF BA menampilkan TTD walau belum ditandatangani. | `resources/views/pdf/berita-acara.blade.php:220`, `berita-acara-batch.blade.php:345`, `berita-acara-mandiri.blade.php:145`, `daftar-hadir.blade.php:233,263` |
| N4 | Halaman jadwal admin menganggap daftar hadir "sudah TTD" bila asesor punya TTD profil. | `app/Http/Controllers/Admin/AdminScheduleController.php:255-257` |
| N5 | Asesor bisa me-reset TTD FR.AK.01 kapan pun, termasuk setelah sertifikasi; data TTD lama hilang. | `app/Http/Controllers/Asesor/FrAk01Controller.php` `resetVerified` |
| N6 | PDF APL-02 merender struktur skema terkini; edit/hapus elemen mengubah dokumen yang sudah ditandatangani. | `resources/views/pdf/apldua.blade.php:208-240`; `app/Http/Controllers/Admin/SkemaController.php` `updateElemen`/`destroyElemen` |
| N7 | Koreksi super admin bisa mengubah isi APL-01/02, FR.AK.01/03/04, dan hasil. TTD lama tetap menempel; hanya ada peringatan. (Sisi baiknya: tercatat di audit log dengan nilai sebelum/sesudah dan alasan.) | `app/Services/DataAsesiForm.php:23-27,175-330`; `app/Services/DataAsesiService.php:325-355,550-570` |
| N8 | Link GDrive bukti ujikom/observasi bisa diganti setelah keputusan. | `app/Http/Controllers/Asesi/AsesiController.php:1015-1062` |

### 4.2 Keaslian tanda tangan

| # | Temuan | Bukti |
|---|---|---|
| N9 | Admin mengunggah gambar TTD asesi lalu sistem menempelkannya ke APL-01, APL-02, dan FR.AK.01 dengan tanggal `now()`. Penanda "Diisi oleh LSP" memang tercetak di PDF, tetapi dokumen tetap tampak bertanda tangan asesi. | `app/Services/PraAsesmenLspService.php:222-255,271-282`; `resources/views/pdf/partials/diisi-lsp.blade.php` |
| N10 | Setiap admin (bukan hanya super admin) bisa "login sebagai" asesi (`routes/web.php:409`). Selama impersonasi tidak ada pembatasan menandatangani, dan aksi TTD tidak tercatat (hanya mulai/selesai impersonasi). | `app/Http/Controllers/Admin/AsesmenController.php:906-940`; `app/Services/AuditLogger.php:22` |
| N11 | TTD disimpan sebagai gambar base64 tanpa hash dokumen, IP, atau jejak perangkat. Nama penanda tangan asesor/admin diketik bebas. | `Asesor/AsesorController.php:199-249` (`nama_asesor`), `Admin/AplController.php` (`nama_admin`) |

### 4.3 Rekaman yang bisa terhapus (hard delete + cascade, tanpa SoftDeletes, tanpa backup di kode)

| # | Temuan | Bukti |
|---|---|---|
| N12 | Hapus soal teori (tunggal/massal) → jawaban ujian asesi ikut terhapus (cascade), tanpa guard. | `DistribusiSoalController.php` `destroySoalTeoriBySkema`/`bulkDestroySoalTeori`/`destroySoalTeori`; `2026_03_30_021818_create_distribusi_soal_tables.php:51` |
| N13 | Hapus soal observasi/portofolio → `hasil_observasi`/`hasil_portofolio`, distribusi, dan jawaban observasi asesi ikut terhapus (cascade), tanpa guard. | `DistribusiSoalController.php` `destroySoalObservasiBySkema`/`destroyPortofolioBySkema`; `2026_04_02_162118_create_hasil_penilaian_tables.php:18,34`; `2026_03_31_153014_ujian_asesi.php:37-39` |
| N14 | Hapus skema hanya dicegah bila ada asesi berstatus aktif tertentu; skema dengan asesi `certified`/`assessed` **bisa dihapus**, sehingga bank soal dan rekaman turunannya ikut hilang. | `SkemaController.php` `destroy` (daftar status `registered…scheduled`) |
| N15 | Hapus elemen/unit/KUK tanpa guard → jawaban APL-02 terhapus (cascade). | `SkemaController.php` `destroyElemen`/`destroyUnit`/`destroyKuk`; `2026_02_23_083045_create_apl_02_tables.php:48` |
| N16 | Hapus user → asesmen beserta APL, FR.AK, BA-asesi, dan ujian ikut terhapus (cascade `asesmens.user_id`). | `database/migrations/2026_02_04_231911_create_asesmens_table.php:16` dan FK `asesmen_id` di migration APL/FR.AK |
| N17 | Hapus asesi mandiri menghapus file dari disk `public`, padahal KTP/foto/dokumen ada di `public_html`. Akibatnya file yatim **tetap bisa diakses publik**. Penghapusan hanya dicatat di log file, tidak di audit log. | `Admin/AsesmenController.php:835-875`, `Admin/AdminMandiriVerificationController.php:100-150` vs `AsesiController.php:149-157` |
| N18 | Tidak ada `SoftDeletes` di model mana pun dan tidak ada paket/command backup. SE bagian A.III menyebut penyimpanan rekaman minimal satu periode masa berlaku sertifikat (untuk SJJ). Apakah ketentuan itu juga berlaku untuk paperless → **belum pasti**. | `grep SoftDeletes app` kosong; `routes/console.php`; `composer.json` |

### 4.4 Aksi penting tanpa audit log

Audit log (`app/Services/AuditLogger.php`) hanya dipanggil untuk akun, reset password, impersonasi, SK, jadwal, distribusi sertifikat, surveilans, honor, dan koreksi super admin (daftar lengkap: `grep AuditLogger::log app`).
**Tidak tercatat:** submit/TTD APL-01/02 dan FR.AK.01/03/04; verifikasi APL-01/02; return/reset FR.AK.01; simpan/TTD berita acara; upload/hapus hasil observasi/portofolio/BA; reset submit teori; buka-ulang observasi; tandai hadir dan TTD daftar hadir; pengisian dan upload TTD oleh LSP (menyusul); toggle menyusul batch (`AsesmenController.php` `togglePraAsesmenMenyusul`, hanya `Log::info`); hapus soal/skema/elemen; hapus asesi mandiri.

### 4.5 Alur keputusan dan hak akses

| # | Temuan | Bukti |
|---|---|---|
| N19 | Admin bisa membuat SK hasil ujikom yang **langsung `approved`** (tanpa Direktur), dan hanya jalur ini yang menyinkronkan status `certified`. Jalur resmi Manajer → Direktur (`DirekturSkUjikomController.php:97-127`) **tidak** mengubah status asesi. Apakah status certified diset di tempat lain → **belum pasti** (tidak ditemukan selain `AdminSkUjikomController.php:144,249-283`). | `app/Http/Controllers/Admin/AdminSkUjikomController.php:102-150` |
| N20 | SK bisa diajukan begitu minimal satu jadwal di batch punya BA (`$totalBA > 0`), tanpa syarat semua jadwal selesai atau BA sudah ditandatangani. | `ManajerSertifikasi/SkUjikomController.php:38-46` |
| N21 | Route lama `admin.assessments.input` masih aktif: admin bisa menetapkan hasil "kompeten/belum kompeten" tanpa asesor dan BA, tanpa audit log. Untuk "kompeten", `generateCertificate` memanggil view `certificates.template` yang **tidak ada**, sehingga error terjadi setelah status `assessed` tersimpan. | `routes/web.php:443-444`; `Admin/AsesmenController.php` `inputHasil`, `:759-788`; folder `resources/views/certificates` tidak ada |
| N22 | Asesi mandiri tidak masuk alur SK (SK hanya untuk `is_collective = true`). Jalur resmi mandiri menuju `certified` → **belum pasti**. | `SkUjikomController.php:25-31`; `AdminSkUjikomController.php:28` |
| N23 | `simpanBeritaAcara` mengubah status semua asesi yang hadir menjadi `assessed`, termasuk yang tidak pernah "mulai asesmen". | `HasilPenilaianController.php:419-428` |

### 4.6 Langkah yang masih butuh kertas / di luar sistem

| # | Temuan | Bukti |
|---|---|---|
| N24 | **Pra-asesmen menyusul** secara desain berarti asesmen jalan dulu, lalu dokumen pra-asesmen didigitalkan LSP. Jadwal boleh bertanggal mundur. Jalur ini tidak bisa diakui sebagai paperless dan harus dikeluarkan dari ruang lingkup pengajuan. | `docs/superpowers/specs/2026-11-29-pra-asesmen-menyusul-design.md` §1; `AdminScheduleController.php:145-155`; `Asesmen.php:325-327` |
| N25 | Form penilaian observasi/portofolio diunduh sebagai Excel, diisi di luar sistem, lalu diunggah. Kalau tidak dicetak, ini tetap digital, tetapi tidak bertanda tangan dan tidak per asesi. | `HasilPenilaianController.php:188-305` |
| N26 | TTD pengesahan KTP/dokumen dan sertifikat fisik: asesi mengunggah scan sertifikat fisik. Itu wajar (sertifikat BNSP memang fisik), tetapi file-nya publik (dugaan 7). | `AsesiController.php:1074-1100` |

---

## 5. Daftar perubahan per prioritas

Ukuran: **kecil** (< 1 hari), **sedang** (1–3 hari), **besar** (> 3 hari). Semua migration di bawah bersifat **menambah** kolom/tabel. Tidak ada yang mengubah atau menghapus data lama kecuali disebut lain.

### 5.1 WAJIB sebelum pengajuan ke BNSP

| # | Perubahan | File terdampak | Migration | Risiko ke data lama | Ukuran |
|---|---|---|---|---|---|
| W1 | **Kunci berita acara sungguhan.** Tolak `simpanBeritaAcara`, `parseAndSaveBeritaAcara`, upload/hapus hasil observasi/portofolio, reset teori, dan ubah link GDrive bila BA sudah `signed_at`. Gerbang SK: semua jadwal batch harus punya BA bertanda tangan. Validasi `rekomendasi[asesmenId]` hanya untuk peserta jadwal itu. Hentikan fallback "urutan baris" saat parse Excel. | `Asesor/HasilPenilaianController.php`, `Asesi/AsesiController.php` (`ujikomSimpan`), `Asesi/SoalAsesiController.php`, `ManajerSertifikasi/SkUjikomController.php` | tidak perlu | BA yang sudah `signed_at` langsung terkunci. BA lama yang K/BK-nya pernah berubah setelah TTD tidak bisa dideteksi (tidak ada riwayat). | sedang |
| W2 | **Snapshot TTD per dokumen.** Simpan TTD asesor (dan waktu) di tabel `berita_acara` dan `schedules` (daftar hadir) saat menandatangani. PDF hanya menampilkan TTD bila `signed_at` terisi. Daftar hadir: asesi menandatangani sendiri, atau kolom TTD asesi dikosongkan bila belum ada. | `pdf/berita-acara*.blade.php`, `pdf/daftar-hadir.blade.php`, `HasilPenilaianController.php`, `AsesorController.php`, `AdminScheduleController.php:255` | `berita_acara.ttd_asesor` (longText); `schedules.daftar_hadir_ttd_asesor`; opsional tabel `daftar_hadir_ttd` (asesmen_id, ttd, waktu) | BA lama yang sudah ditandatangani belum punya snapshot. Perlu backfill dari `users.signature` saat ini (best effort, dan dicatat di audit log bahwa itu backfill). PDF lama bisa berubah tampilan. | sedang |
| W3 | **Audit log untuk semua aksi pada dokumen asesmen** (daftar di §4.4), termasuk `impersonator_id` saat TTD. **Larang menandatangani saat impersonasi**, dan batasi impersonasi asesi hanya untuk super admin. | Semua controller di §4.4, `Admin/AsesmenController.php:906`, `routes/web.php:409` | tidak perlu (tabel `audit_logs` sudah ada) | Tidak ada. Riwayat lama tetap kosong. | sedang |
| W4 | **Cegah rekaman terhapus.** Guard hapus soal/paket/portofolio/elemen/unit/KUK/skema yang sudah pernah dipakai (pernah didistribusikan/dijawab), dengan opsi "arsipkan/nonaktifkan" sebagai gantinya. Ganti `cascadeOnDelete` pada FK rekaman (`soal_teori_asesi.soal_teori_id`, `hasil_observasi.soal_observasi_id`, `hasil_portofolio.portofolio_id`, `apl_02_jawaban.elemen_id`, `jawaban_observasi_asesi.*`) menjadi `restrict`. Upload ulang hasil = versi baru, bukan menghapus versi lama. | `DistribusiSoalController.php`, `SkemaController.php`, `HasilPenilaianController.php` | Ubah FK (drop + add constraint); kolom `is_active`/`archived_at` di soal/paket/portofolio/elemen; tabel versi `hasil_observasi` (atau kolom `superseded_at`) | Perubahan FK pada tabel berisi data harus diuji di salinan DB dulu dan berisiko lock. Jika ada baris yatim, constraint gagal dibuat. **Jangan dijalankan langsung di production.** | besar |
| W5 | **Pindahkan KTP/foto/dokumen/sertifikat fisik ke disk `private`** dan sajikan lewat controller ber-auth (pemilik, admin, TUK pemilik, asesor jadwal). Perbaiki penghapusan agar memakai disk yang benar. | `AsesiController.php:149-157,1087`, `Admin/AsesmenController.php:852`, `AdminMandiriVerificationController.php:121`, `ArsipSertifikatController.php`, `DataAsesiForm.php:136,375`, view `admin/asesmen/show`, `admin/mandiri/verify`, `admin/pra-asesmen/verify`, `asesi/complete-data` | tidak perlu (path tetap; hanya disk berubah) | Perlu skrip pemindahan file dari `public_html/storage/uploads/*` ke `storage/app/private/...`. **Harus dijalankan dengan persetujuan dan backup**, karena salah pindah = file hilang. Link lama yang sudah tersebar jadi mati (itu memang tujuannya). | sedang |
| W6 | **Form e: Ceklis meninjau instrumen asesmen**, terikat ke skema/paket instrumen. Berisi peninjau, tanggal, hasil, TTD, dan PDF. Distribusi soal ke jadwal hanya boleh untuk instrumen yang sudah ditinjau. | baru: model/controller/view/PDF di area Manajer Sertifikasi; `DistribusiSoalController.php` (gerbang distribusi) | tabel baru `tinjau_instrumen` (+ detail butir) | Tidak ada. Paket lama berstatus "belum ditinjau". Gerbang distribusi sebaiknya hanya berlaku untuk jadwal baru. | besar (**butuh template resmi**) |
| W7 | **Form h: Laporan asesmen** per jadwal/asesi (di samping BA), ditandatangani asesor dan dikunci, dengan PDF. **Form i: Meninjau proses asesmen** per jadwal (peninjau, tanggal, TTD, PDF). | baru: area Asesor (h) dan Manajer/peninjau (i); `pdf/*` | tabel baru `laporan_asesmen` (+ detail per asesi/unit), `tinjau_proses_asesmen` | Tidak ada (form baru). Jadwal lama tidak punya laporan; tandai sebagai "sebelum paperless". | besar (**butuh template resmi**) |
| W8 | **Rencana asesmen (d)** per skema: metode, bukti, dan instrumen per unit/elemen, dengan status validasi MUK (validator, tanggal, TTD). FR.AK.01 diisi otomatis dari rencana. Distribusi instrumen dicek terhadap rencana. Tambahkan juga gerbang "FR.AK.01 dan APL-02 sudah diverifikasi asesor" sebelum mulai asesmen (perbaiki `STATUS_DOKUMEN_SIAP`). | baru: area Manajer; `Asesi/FrAk01Controller.php`, `DistribusiSoalController.php`, `app/Models/Asesmen.php:312` | tabel baru `rencana_asesmen` (+ detail), kolom `validated_at/validated_by` di paket instrumen | Mengubah `STATUS_DOKUMEN_SIAP` bisa memblokir jadwal yang sedang berjalan bila asesi baru `submitted`. Terapkan hanya untuk jadwal yang dibuat setelah tanggal tertentu. | besar (**butuh template resmi**) |

Catatan pengajuan (bukan kode): BNSP juga meminta **SOP** (D.II.1.a), **video uji coba satu skema** (D.II.1.b), dan **PDF dokumen keluaran uji coba** (D.II.1.c). Uji coba sebaiknya dilakukan pada batch **non-menyusul** dengan skema yang punya teori dan observasi, setelah W1–W8 selesai. Paperless **tidak boleh** dipakai sebelum ada persetujuan BNSP (E.3).

### 5.2 SEBAIKNYA

| # | Perubahan | File terdampak | Migration | Risiko | Ukuran |
|---|---|---|---|---|---|
| S1 | Keluarkan jalur **pra-asesmen menyusul** dari ruang lingkup paperless. Beri penanda "non-paperless" di PDF, larang upload TTD asesi oleh admin (atau tampilkan "TTD diunggah LSP"), dan catat toggle menyusul di audit log. | `PraAsesmenLspService.php`, `PraAsesmenMenyusulController.php`, `partials/diisi-lsp.blade.php`, `AsesmenController.php` `togglePraAsesmenMenyusul` | opsional `apl_01/apl_02/fr_ak_01.ttd_diunggah_oleh` | Batch PT JISS yang sudah diproses tetap sah secara data; hanya label PDF yang bertambah. | sedang |
| S2 | Batasi `location_type=online` hanya untuk skema bertanda izin SJJ (default: tidak ada skema yang diizinkan). | `AdminScheduleController.php:159,302`, `KoreksiDataController.php:220`, `KoreksiDataService.php:470` | `skemas.izin_sjj` (boolean, default false) | Jadwal lama yang sudah `online` tetap ada. Perlu dicek manual apakah ada (query baca saja). | kecil |
| S3 | Matikan route `admin.assessments` dan `admin.assessments.input` (legacy, kini bisa memberi hasil tanpa asesor). | `routes/web.php:443-444`, `Admin/AsesmenController.php` `assessments`/`inputHasil`/`generateCertificate` | tidak perlu | Tidak ada; fitur tidak ada di menu (`welcome.blade.php:558` hanya kartu landing). | kecil |
| S4 | Samakan alur SK: jalur Direktur juga menyinkronkan status. SK langsung oleh admin dibatasi atau diberi persetujuan Direktur. Perjelas jalur keputusan asesi mandiri. | `AdminSkUjikomController.php`, `DirekturSkUjikomController.php` | tidak perlu | Batch lama yang disetujui lewat Direktur mungkin belum `certified`. Perlu dicek dulu (query baca saja) sebelum backfill. | sedang |
| S5 | `verifyApl01` hanya untuk status `submitted`. Simpan `catatan` saat return. Isi kolom rekomendasi/catatan di PDF APL-01 sesuai template. | `Apl01Service.php:98`, `AplController.php` `returnApl01`, `pdf/aplsatu.blade.php:522` | `apl_01.catatan_rekomendasi` (atau pakai kolom `rekomendasi` bila memang sudah ada, **belum pasti**) | Tidak ada. | kecil |
| S6 | FR.AK.03: tambah TTD dan tanggal asesi; tampilkan juga untuk skema tanpa teori; asesi bisa mengunduh PDF-nya. | `Asesi/FrAk03Controller.php`, `Asesmen.php:436`, `pdf/frak03.blade.php`, `FrAk03UmpanBalik.php` | `fr_ak03_umpan_balik.ttd_asesi`, `tanggal_ttd_asesi` | FR.AK.03 lama tanpa TTD; tandai "sebelum paperless". | kecil |
| S7 | Snapshot struktur skema (unit/elemen/KUK) ke dokumen APL-02 saat disubmit, sehingga PDF tidak berubah ketika master diedit. | `AsesiController.php:850-937`, `pdf/apldua.blade.php:208` | kolom `apl_02.snapshot_skema` (json) | APL-02 lama tidak punya snapshot. Backfill dari struktur saat ini hanya bisa best effort. | sedang |
| S8 | `resetVerified`/`returnFrak01` FR.AK.01: tolak bila asesmen sudah `asesmen_started` atau lebih lanjut, dan simpan riwayat (TTD lama di audit log/versi). | `Asesor/FrAk01Controller.php` | tidak perlu (pakai audit log) | Tidak ada. | kecil |
| S9 | Simpan salinan bukti asesi di server LSP (upload file), bukan hanya link GDrive. Minimal, kunci link setelah keputusan. | `Asesi/SoalAsesiController.php:280`, `AsesiController.php:1015` | kolom `jawaban_observasi_asesi.file_path` | Tidak ada. | sedang |

### 5.3 NANTI

| # | Perubahan | Catatan | Ukuran |
|---|---|---|---|
| L1 | Alur banding FR.AK.04: petugas, keputusan, tanggal, dan TTD (tidak wajib untuk paperless; wajib bila kelak mengajukan SJJ, butir A.IV.8.j). | Migration: kolom `ditangani_oleh`, `keputusan`, `diputuskan_at`, `ttd_*` di `fr_ak_04` | sedang |
| L2 | Hash dokumen (SHA-256 PDF final) dan metadata TTD (IP, user agent) untuk setiap penandatanganan. | Tabel `document_signatures` | sedang |
| L3 | SoftDeletes pada model rekaman dan backup terjadwal DB + `storage/app/private`. | Infrastruktur/hosting | sedang |
| L4 | Pisahkan data simulasi (dummy) dari data asli di laporan/arsip yang akan dikirim ke BNSP. | Sudah ada `scopeBukanDummy` (`Asesmen.php:552`) | kecil |

---

## 6. Pertanyaan untuk LSP

**Template resmi yang dibutuhkan** (tim tidak akan mengarang isinya; mohon kirim file form yang dipakai LSP / dari MUK yang berlaku):

1. **Rencana asesmen.** Format yang dipakai LSP (kemungkinan FR.MAPA.01; **perlu konfirmasi**) beserta form validasi/verifikasi MUK yang dipakai.
2. **Ceklis meninjau instrumen asesmen** (butir e). Nama/kode form, butir pertanyaan, siapa peninjau, dan kapan diisi (per skema, per paket, atau per periode?).
3. **Rekaman asesmen** (butir f). Form apa yang dianggap "rekaman" oleh LSP? Apakah ceklis observasi, pertanyaan lisan, dan rekaman asesmen kompetensi harus per asesi? Bisakah kami melihat file Excel form penilaian yang sekarang diunggah manajer?
4. **Laporan asesmen** (butir h). Template resmi dan isinya: per asesi, per unit, catatan, dan TTD siapa saja.
5. **Meninjau proses asesmen** (butir i). Template, siapa peninjau (asesor lain? manajer sertifikasi? komite?), dan apakah per jadwal atau per periode.
6. **FR.AK.03.** Apakah form resmi yang dipakai LSP memuat TTD asesi dan/atau asesor? Apakah 10 pertanyaan di `FrAk03ManajerController.php:98-110` sudah sesuai template?
7. **APL-01.** Apakah bagian "Rekomendasi (diisi LSP)" memuat pilihan diterima/tidak diterima dan catatan? Mohon template-nya.
8. **Daftar hadir.** Apakah asesi wajib menandatangani sendiri di hari-H (di perangkat asesor/tablet), atau cukup ditandai hadir oleh asesor?

**Pertanyaan kebijakan:**

9. Apakah batch **pra-asesmen menyusul** (mis. PT JISS) akan dikeluarkan dari ruang lingkup paperless? Kami sarankan ya (lihat N24).
10. Apakah TTD asesi yang **diunggah admin** boleh tetap dipakai? Jika ya, bagaimana menjelaskannya ke BNSP?
11. Siapa yang berwenang menerbitkan **SK hasil ujikom**: Direktur saja, atau admin juga boleh (N19)? Bagaimana alur keputusan untuk **asesi mandiri** (N22)?
12. Apakah ada skema yang **benar-benar** pernah memakai jadwal `online`? Jika belum ada izin SJJ, apakah opsi itu boleh disembunyikan?
13. Berapa lama rekaman harus disimpan (mis. sesuai masa berlaku sertifikat 3 tahun, `AsesmenController.php:782`)? Apakah ada backup server saat ini?
14. **Skema mana** yang akan dipakai untuk video uji coba dan PDF keluaran (D.II.1.b–c)? Sebaiknya skema yang memakai teori + observasi + portofolio agar semua butir terlihat.
15. Apakah **SOP paperless** (D.II.1.a) sudah disusun? Alur di aplikasi perlu disamakan dengan SOP tersebut, bukan sebaliknya.
16. Apakah FR.AK.03 harus diisi sebelum SK/sertifikat terbit?

---

## 7. Urutan pengerjaan yang disarankan

1. **Jawaban LSP** atas pertanyaan 1–9 dan 15 (template + kebijakan menyusul + SOP). Pekerjaan W6–W8 terhambat tanpa ini.
2. **W3 audit log + larangan TTD saat impersonasi** (kecil risikonya, langsung mulai mencatat).
3. **W1 kunci berita acara + S3 matikan route legacy + S8 guard FR.AK.01** (menutup jalur perubahan data setelah TTD; tanpa migration).
4. **W2 snapshot TTD** (migration tambah kolom; backfill dengan persetujuan).
5. **W5 pindahkan dokumen pribadi ke disk private** (butuh rencana pemindahan file + backup, dijalankan bersama pemilik server).
6. **S2 batasi jadwal online + S5 perbaikan APL-01 + S6 FR.AK.03 TTD** (kecil).
7. **W4 cegah rekaman terhapus** (uji di salinan DB dulu; perubahan FK).
8. **W8 rencana asesmen + validasi MUK**, lalu **W6 ceklis meninjau instrumen**, lalu **W7 laporan asesmen dan tinjau proses** (setelah template ada).
9. **S1, S4, S7, S9** sesuai keputusan LSP.
10. Uji coba satu skema end-to-end (batch non-menyusul) → rekam video → kumpulkan PDF keluaran: APL-01, APL-02, FR.AK.01, rencana, ceklis tinjau, rekaman, FR.AK.03, laporan, tinjau proses → ajukan ke `admin@bnsp.go.id`.
11. **L1–L4** setelah pengajuan.
