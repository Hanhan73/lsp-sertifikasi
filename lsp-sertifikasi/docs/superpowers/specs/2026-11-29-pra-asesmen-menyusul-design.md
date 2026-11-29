# Desain: Batch "Pra-Asesmen Menyusul"

Tanggal: 2026-11-29 · Permintaan: Pak Anggriawan (LSP) · Kasus pertama: batch PT JISS

## 1. Latar belakang dan tujuan

Untuk batch tertentu (PT JISS, ke depan 2000+ peserta per periode), waktunya sangat mepet:
daftar nama peserta datang dari Kemendagri Selasa pagi, pra-asesmen Selasa malam, asesmen Kamis sore.
Banyak peserta gaptek, sehingga biodata, APL-01, APL-02, dan FR.AK.01 tidak terkumpul tepat waktu.

Keputusan LSP: untuk batch seperti ini, **asesmen jalan dulu**. Dokumen pra-asesmen **diisi menyusul oleh pihak LSP**,
dan **pengajuan blanko** ke BNSP bisa dilakukan lebih dulu (cukup nama + hasil K/BK).

**Sukses jika:** batch bertanda bisa dijadwalkan, diasesmen, berita acaranya disimpan dan ditandatangani (honor asesor
tidak tertahan), serta blanko bisa di-export, semuanya tanpa satu pun peserta mengisi pra-asesmen. Setelah itu admin
LSP bisa melengkapi dokumen 2000 peserta dalam hitungan menit (impor massal), dan memperbaiki per orang lewat form.

### Non-goal
- Tidak mengubah alur batch biasa dan asesi mandiri. Semua gerbang lama tetap berlaku untuk batch tanpa tanda.
- Tidak mengubah cara peserta login atau mengikuti ujian teori/observasi saat hari asesmen.
- Tidak mengubah format export blanko (sudah bisa jalan dengan data kosong, lihat §3).

### Anti-goal (gagal walau secara teknis jalan)
- Dokumen yang diisi LSP tampil seolah-olah diisi dan ditandatangani asesi sendiri. Asal pengisian harus selalu tercatat
  dan terlihat di PDF.
- Satu peserta yang dokumennya belum lengkap memblokir berita acara, honor asesor, atau blanko satu jadwal.

## 2. Kondisi sekarang (gerbang yang menghambat)

| # | Gerbang | Lokasi |
|---|---|---|
| G1 | Admin hanya bisa "mulai pra-asesmen" batch jika asesi `data_completed` (biodata lengkap) | `AdminPraAsesmenController::processBatch` |
| G2 | Admin hanya bisa menjadwalkan asesi yang APL-01 `verified` + APL-02 & FR.AK.01 sudah disubmit | `AdminScheduleController::readyToScheduleQuery` |
| G3 | Asesor "Mulai Asesmen" (bulk & per asesi) hanya untuk asesi yang APL-02 & FR.AK.01 sudah submitted/verified | `AsesorController::mulaiAsesmen`, `canStartAsesmen`, `mulaiAsesmenSingle` |
| G4 | Simpan/upload/TTD berita acara dan input hasil butuh **semua** asesi di jadwal sudah submit APL-02 & FR.AK.01 | `HasilPenilaianController::isApl02Ak01Ready` (+ `$apl02Ak01Ready` di `AsesorController::show` untuk view) |

Catatan: export blanko batch (`AsesmenController::exportBatchBlanko`) **tidak** bergantung pada dokumen pra-asesmen.
Kolom kosong ikut kosong, dan K/BK diambil dari berita acara. Jadi blanko otomatis bisa diajukan setelah G1–G4 terbuka.

Pendaftaran kolektif oleh TUK (`TukController::storeCollectiveRegistration`) hanya membuat nama + email + akun
(password default). Peserta tetap login dengan akun itu untuk ujian saat hari asesmen. Hal ini tidak berubah.

## 3. Pendekatan yang dipertimbangkan

**Bagian 1 – membuka gerbang (satu cara yang masuk akal):** penanda per batch yang dicek di G1–G4.
Alternatif "admin membuat dokumen dummy otomatis agar lolos gerbang" ditolak karena menyamarkan data kosong sebagai
data asli (melanggar anti-goal).

**Bagian 2 – cara LSP mengisi menyusul:**
- **A. Impor massal dari Excel.** **Dipilih.** Satu proses untuk seluruh batch, satu-satunya cara realistis untuk 2000 orang.
- **B. Admin login sebagai asesi.** Ditolak: tidak realistis untuk 2000 orang dan mencampur jejak audit (terlihat diisi asesi).
- **C. Form khusus admin per asesi.** **Dipilih** sebagai pelengkap A, untuk koreksi dan pengisian satu-satu.

Diputuskan: **Bagian 1 + Bagian 2A + Bagian 2C**.

## 4. Desain

### 4.1 Penanda batch
- Kolom baru `asesmens.pra_asesmen_menyusul` (boolean, default false). Batch tidak punya tabel sendiri; penanda disimpan
  di semua baris dengan `collective_batch_id` yang sama, dan selalu di-set serentak per batch.
- Helper di model: `Asesmen::isPraAsesmenMenyusul(): bool`.
- **TUK**: checkbox "Pra-asesmen diisi menyusul oleh LSP" di form pendaftaran kolektif.
- **Admin**: tombol toggle aktif/nonaktif di halaman detail batch (`admin/asesi/batch-show`), dengan konfirmasi.
  Admin bisa menonaktifkan kapan saja. Saat nonaktif, gerbang lama berlaku lagi untuk proses yang belum lewat.
- Peserta yang ditambahkan ke batch belakangan (`TukController::addParticipantToBatch`) mewarisi penanda batch.
- Badge "Pra-asesmen menyusul" tampil di daftar batch admin, halaman pra-asesmen admin, dan detail jadwal (admin & asesor).

### 4.2 Gerbang untuk batch bertanda
- **G1:** `processBatch` juga menerima asesi berstatus `registered` jika batch bertanda (biodata tidak wajib).
- **G2:** `readyToScheduleQuery` juga mengikutkan asesi bertanda yang sudah `pra_asesmen_started` (atau status sesudahnya)
  dan belum punya jadwal, tanpa syarat APL-01/APL-02/FR.AK.01. Pesan error di `store` disesuaikan.
- **G3:** asesi bertanda dianggap "siap" untuk Mulai Asesmen walau APL-02/FR.AK.01 belum ada.
- **G4:** asesi bertanda dilewati dalam pengecekan `isApl02Ak01Ready`. Asesi tak bertanda di jadwal yang sama tetap dicek.
  `$apl02Ak01Ready` di view asesor ikut aturan yang sama.
- Semua logika "siap" dipusatkan di satu tempat (mis. method `Asesmen::isPraAsesmenReadyForAsesmen()`), supaya keempat
  gerbang tidak menduplikasi aturan.

### 4.3 Pengingat dokumen menyusul
- Di detail batch admin: "Dokumen menyusul: X dari N peserta belum lengkap" dengan rincian per dokumen (APL-01, APL-02, FR.AK.01)
  dan tautan ke form per asesi (§4.5).
- Tidak memblokir penerbitan maupun distribusi sertifikat (keputusan saya; LSP bisa minta diubah nanti).

### 4.4 Impor massal (Bagian 2A)
Lokasi: tombol "Lengkapi Dokumen Pra-Asesmen (Excel)" di detail batch admin, hanya untuk batch bertanda.

1. **Download template** Excel berisi semua peserta batch (kolom kunci: ID asesmen, nama, email), plus kolom biodata
   APL-01: NIK, tempat lahir, tanggal lahir, jenis kelamin, alamat, kode pos, HP, pendidikan, institusi, jabatan.
   Kolom kode kota/provinsi, pekerjaan, sumber anggaran ikut supaya blanko juga terisi.
2. **Upload** → halaman pratinjau: baris valid, baris error (NIK bukan 16 digit, tanggal tidak valid, ID tidak cocok),
   dan baris yang akan menimpa data yang sudah ada.
3. **Konfirmasi** → untuk tiap baris valid, dalam transaksi:
   - Update kolom biodata di `asesmens` (nama, NIK, dll.).
   - Buat/isi **APL-01** dari biodata. Status `submitted`, ditandai diisi LSP (§4.6).
   - Buat **APL-02** dengan semua elemen skema dijawab **K** (bukti kosong). Status `submitted`.
   - Buat **FR.AK.01** terisi dari skema/jadwal/asesor (sama seperti `Asesi\FrAk01Controller` membuatnya), dengan bukti
     yang dicentang mengikuti metode di jadwal (observasi → observasi langsung; portofolio → verifikasi portofolio;
     teori → pertanyaan tertulis). Status `submitted`.
   - Dokumen yang sudah berstatus `verified`/`approved` **tidak ditimpa**; dokumen `draft`/`returned`/`submitted` boleh ditimpa.
4. Ringkasan hasil: berhasil / dilewati / error. Proses dijalankan per potongan (chunk) agar 2000 baris tidak time out.
   Kalau tetap terlalu lama, jalankan sebagai queued job (queue `database` sudah ada) dan tampilkan progresnya.

Verifikasi APL-01 oleh admin tetap memakai alur verifikasi yang sudah ada (bisa per asesi). **Verifikasi massal tidak
termasuk lingkup ini.**

### 4.5 Form admin per asesi (Bagian 2C)
Lokasi: dari detail batch (dan pengingat §4.3), tombol "Isi Dokumen" per asesi bertanda. Satu halaman dengan tiga tab:
- **APL-01**: field yang sama dengan form asesi.
- **APL-02**: tabel elemen dengan pilihan K/BK + bukti. Tombol "Semua K".
- **FR.AK.01**: checkbox bukti, terisi otomatis dari jadwal.
- Simpan sebagai `submitted`, ditandai diisi LSP. Aturan tidak-menimpa-yang-sudah-verified berlaku sama.
- Komponen form asesi yang sudah ada dipakai ulang bila memungkinkan. Kalau terlalu terikat ke sisi asesi, buat view admin
  terpisah dengan field yang sama.

### 4.6 Tanda tangan dan jejak "diisi oleh LSP"
- Kolom baru di `apl_01`, `apl_02`, `fr_ak_01`: `diisi_oleh_lsp` (boolean) dan `diisi_oleh` (user id admin).
- **Upload TTD asesi oleh admin:** di form per asesi (§4.5) ada upload PNG/JPG tanda tangan (maks. 1 MB). Disimpan sebagai
  base64 di `users.signature` milik asesi, lalu dipakai untuk `ttd_pemohon` (APL-01) dan `ttd_asesi` (APL-02, FR.AK.01)
  setiap kali dokumen diisi atau disimpan ulang. Upload TTD massal (zip) **tidak termasuk lingkup ini**.
- **Kalau tidak ada TTD:** kolom TTD dibiarkan kosong. PDF APL-01, APL-02, FR.AK.01 menampilkan teks
  "Diisi oleh LSP" (dengan tanggal pengisian) di kotak tanda tangan asesi.
- Bila TTD ada tetapi dokumen diisi LSP, PDF menampilkan TTD + catatan kecil "Diisi oleh LSP".
  Ini memenuhi anti-goal: asal pengisian selalu terlihat.

### 4.7 Data dan migrasi
- `asesmens.pra_asesmen_menyusul` boolean default false.
- `apl_01`, `apl_02`, `fr_ak_01`: `diisi_oleh_lsp` boolean default false, `diisi_oleh` foreignId nullable → users.
- Tidak ada perubahan data lama.

### 4.8 Hak akses
- Toggle penanda, impor, form per asesi, upload TTD: role **admin** saja.
- TUK hanya bisa men-set penanda saat membuat batch.

## 5. Pengujian minimum
- Feature test: batch bertanda bisa melewati G1–G4. Batch biasa tetap terblokir.
- Feature test: jadwal campuran (bertanda + tidak) → G4 hanya mengecek yang tidak bertanda.
- Feature test: impor membuat APL-01/02/FR.AK.01 `submitted` + `diisi_oleh_lsp`, dan tidak menimpa yang `verified`.
- Unit test validasi baris impor (NIK, tanggal).

## 6. Diserahkan ke builder
- Nama route, controller, dan view baru, mengikuti pola folder `Admin/` yang ada.
- Desain detail halaman pratinjau impor dan form tiga tab (ikuti gaya Bootstrap yang dipakai).
- Chunk vs queued job untuk impor (§4.4), berdasarkan waktu proses nyata 2000 baris.

## 7. Keputusan tambahan
- Email peserta tetap disediakan oleh pihak batch (PT JISS / Kemendagri). Jadi pendaftaran kolektif tetap memakai nama + email
  seperti sekarang, tanpa perubahan.
