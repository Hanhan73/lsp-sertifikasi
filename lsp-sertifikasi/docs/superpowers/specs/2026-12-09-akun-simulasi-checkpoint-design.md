# Akun Simulasi: Monitoring & Lompat Tahap (Checkpoint)

Tanggal: 2026-12-09 · Status: menunggu persetujuan

## Intent

Akun dummy (TUK, Asesor, Asesi Mandiri, Asesi Kolektif; `users.is_dummy = true`) dipakai untuk
**demo, pelatihan, dan testing** di production. Saat ini hanya ada tombol Reset & Buat Simulasi di
kartu dashboard admin; status dummy tidak terlihat dan untuk sampai ke tahap tertentu alur harus
dijalankan manual dari awal.

Yang diinginkan:
1. Melihat posisi setiap akun dummy (status + kelengkapan dokumen).
2. Memindahkan asesi dummy ke tahap tertentu dengan **data pendukung yang lengkap**, sehingga
   halaman-halaman setelahnya benar-benar berfungsi untuk demo/pelatihan.
3. Masuk sebagai akun dummy dengan satu klik.

Ini juga langkah pertama menuju Super Admin (fitur "login sebagai" dan halaman kelola akun).

## Goals

- Halaman admin baru **"Akun Simulasi"** + kartu ringkas di dashboard dengan tautan ke halaman itu.
- Lompat ke checkpoint, maju maupun mundur.
- Login sebagai akun dummy, lalu kembali ke akun admin.
- **Dummy hanya untuk demo**: tidak masuk ke SK, honor, keuangan/jurnal, atau laporan resmi.

## Non-goals

- Lompat ke 11 status satu per satu. Tahap di antara checkpoint didemokan dengan menjalankan
  alurnya langsung.
- Simulasi asesi BK, beberapa asesi per batch, atau batch berisi campuran dummy dan asesi riil.
- Kelola akun lintas role, audit log, dan role super admin. Itu pekerjaan berikutnya.

## Anti-goals (gagal walaupun "jalan")

- Data dummy muncul di daftar honor bendahara, jurnal, laporan keuangan, SK Hasil Ujikom,
  penomoran sertifikat, atau dashboard/persetujuan Direktur.
- Lompat tahap meninggalkan data setengah jadi, sehingga halaman asesi/asesor/admin error.
- Fitur "login sebagai" bisa dipakai untuk masuk ke akun **riil**.

## Pendekatan (dipilih: C)

| | Pendekatan | Trade-off |
|---|---|---|
| A | Lompat ke status apa pun, semua data dibuat | Paling fleksibel, paling berat; rapuh setiap alur berubah |
| B | Ubah kolom status saja | Cepat dibuat, tapi halaman error/kosong; tidak layak untuk demo |
| **C** | **5–6 checkpoint utama, data dibuat lengkap; mundur = reset lalu bangun ulang** | Mencakup kebutuhan demo, data yang harus dirawat sedikit |

Dipilih C oleh user.

## Checkpoint

Berlaku untuk asesi dummy **mandiri** dan **kolektif**. Setiap checkpoint mencakup semua checkpoint
sebelumnya.

| # | Checkpoint | Status asesmen | Data yang dibuat |
|---|---|---|---|
| 0 | Belum ada | – | Tidak ada asesmen (sama dengan Reset) |
| 1 | Terdaftar | `registered` | Asesmen simulasi seperti `DummySimulationService` sekarang. **Mandiri juga memakai TUK dummy** dan `skip_payment = true` (tanpa baris Payment) |
| 2 | Pra-asesmen selesai | status yang dipakai alur asli setelah APL-01, APL-02 & FR.AK.01 lengkap (cek `PraAsesmenLspService` dan gerbang pra-asesmen) | `PraAsesmenLspService::fillAll()` + TTD dummy (PNG yang dibuat sistem) untuk asesi; dokumen berstatus seperti setelah diverifikasi |
| 3 | Terjadwal | `scheduled` | Schedule: TUK dummy, asesor dummy, `approval_status = approved`, tanggal hari ini, lokasi "Simulasi". `asesmen.schedule_id` terisi |
| 4 | Sudah diases (K) | `assessed` | `hadir = 1`; BeritaAcara + BeritaAcaraAsesi rekomendasi **K** |
| 5 | Tersertifikasi | `certified`, `result = kompeten` | **Tanpa** record `SkHasilUjikom` dan **tanpa** `Certificate` bernomor seri resmi |
| 6 | Sertifikat didistribusikan | `certificate_distributed` | `distributed_at`, `distributed_by` |

- **Maju dan mundur:** reset asesi itu (`DummyAccountResetService`, scope asesi terkait), lalu
  bangun dari 0 sampai target, dalam satu transaksi. Membangun ulang dari awal lebih sederhana dan
  pasti konsisten dibanding menambah dari tahap saat ini.
- **Status di panel:** checkpoint tertinggi yang terpenuhi plus label status asli (`status_label`),
  karena setelah alur dijalankan manual, statusnya bisa berada di antara dua checkpoint.

## Isolasi data dummy ("dummy hanya untuk demo")

Definisi:
- **Asesmen dummy**: `user.is_dummy = true`.
- **Jadwal dummy**: TUK-nya milik user `is_dummy`. Dummy mandiri juga memakai TUK dummy (lihat
  checkpoint 1), sehingga semua jadwal dummy tertangkap.
- **Batch dummy**: `collective_batch_id` diawali `DUMMY-BATCH-` (sudah begitu sekarang) atau
  anggotanya asesmen dummy.

Scope baru: `Asesmen::scopeBukanDummy()`, `Schedule::scopeBukanDummy()`, plus helper
`isDummy()` di kedua model.

Disaring dari:
- **Honor**: `HonorAsesorController` (index/show/store), dengan menambah `bukanDummy()` di samping `siapHonor()`.
- **Keuangan**: `LaporanKeuanganController`, `RekapPendapatanController`,
  `DirekturKeuanganController`. Dummy memang tidak membuat Payment (`skip_payment`), tapi tetap
  pasang saringan di query yang berbasis asesmen/jadwal.
- **SK Hasil Ujikom**: daftar batch siap SK (`AdminSkUjikomController::index/create/store`) dan
  sisi Direktur (`DirekturSkUjikomController`). Batch dummy tidak bisa dibuatkan SK; `store` menolak.
- **Direktur**: daftar persetujuan jadwal dan statistik dashboard.
- **Sertifikat resmi**: generate sertifikat individual (`AsesmenController`, sekitar baris 760) menolak asesmen dummy.

Tetap terlihat di halaman operasional admin (daftar batch, detail batch, daftar asesi mandiri, jadwal)
dengan badge **SIMULASI**, supaya tetap bisa dipakai untuk demo/pelatihan.

## Halaman "Akun Simulasi"

Route admin `admin/simulasi` (nama `admin.simulasi.*`). Kartu di dashboard dikecilkan menjadi
ringkasan status 4 akun dan tombol **Kelola →**.

```
Akun Simulasi                                         [+ Buat Simulasi]
┌──────────────┬───────────────┬──────────────────────┬──────────────────────────┐
│ Akun         │ Status        │ Dokumen              │ Aksi                     │
├──────────────┼───────────────┼──────────────────────┼──────────────────────────┤
│ Asesi Mandiri│ Terjadwal     │ APL1 ✔ APL2 ✔ AK01 ✔ │ [Lompat ke ▾] [Login]    │
│              │               │ Jadwal ✔ BA – Surv – │ [Reset]                  │
│ Asesi Kolekt.│ Belum ada     │ –                    │ [Lompat ke ▾] [Login]    │
│ Asesor       │ 1 jadwal aktif│                      │ [Login] [Reset]          │
│ TUK          │ 1 batch       │                      │ [Login] [Reset]          │
└──────────────┴───────────────┴──────────────────────┴──────────────────────────┘
```

- **Lompat ke**: pilih skema (default skema asesmen saat ini atau skema aktif pertama), pilih
  checkpoint, konfirmasi SweetAlert, POST, lalu muat ulang halaman.
- **Checklist dokumen**: APL-01, APL-02, FR.AK.01, Jadwal, Berita Acara, Surveilans (relasi yang
  sudah ada; eager load).
- **Asesor/TUK**: jumlah jadwal/batch dummy aktif.
- Password default tetap ditampilkan (`dummy123`).

## Login sebagai (impersonate)

- Admin klik **Login**: session menyimpan `impersonator_id`, lalu `Auth::login($dummyUser)`.
  Hanya user `is_dummy = true` yang diizinkan; selain itu 403.
- Banner tetap di semua layout saat impersonate: "Anda masuk sebagai Asesi Dummy — [Kembali ke Admin]".
  Route kembali tidak memakai middleware role, cukup memeriksa session `impersonator_id`, lalu
  login kembali sebagai admin tersebut.
- Dicatat ke `Log::info` (audit log menyusul di fase Super Admin).
- Middleware yang perlu dilewati saat impersonate: `check.first.login` dan `verified`. Akun dummy
  sudah `email_verified_at`; reset mengosongkan `password_changed_at`. Opsi: biarkan halaman ganti
  password muncul (realistis untuk pelatihan) atau set `password_changed_at` saat impersonate.
  **Keputusan builder:** set `password_changed_at` saat lompat tahap/impersonate, supaya demo tidak
  tertahan di layar ganti password. Reset tetap mengosongkannya, seperti sekarang.

## Constraints

- Laravel 11 / Hostinger shared hosting: tanpa queue worker khusus, tanpa shell. Lompat tahap harus
  selesai sinkron dalam satu request.
- Generator **memakai service yang sudah ada** (`PraAsesmenLspService`, `DummyAccountResetService`,
  `DummySimulationService`). Logika alur asli tidak disalin kalau bisa dipanggil langsung.
- Reset tetap membersihkan semua yang dibuat lompat tahap (schedule, BA, surveilans, TTD).
  `resetAsesiAccount` perlu ditambah `surveilans`, `beritaAcaraAsesi`, dan data `hadir`.
- Tidak boleh ada guard yang mengubah perilaku untuk data riil. Semua saringan hanya mengecualikan dummy.

## Testing

- Feature test per checkpoint (mandiri dan kolektif): status benar, data pendukung ada, halaman kunci
  milik asesi/asesor/admin merespons 200 saat diakses sebagai akun tersebut.
- Mundur dari tahap 6 ke 2 berhasil dan tidak menyisakan schedule/BA.
- Isolasi: jadwal dummy di tahap 4 tidak muncul di honor bendahara, daftar SK, persetujuan Direktur,
  dan laporan keuangan; `store` SK untuk batch dummy ditolak; generate sertifikat untuk dummy ditolak.
- Impersonate: admin bisa masuk ke dummy dan kembali; ke user riil 403; non-admin 403.

## Diserahkan ke builder

- Status persis untuk checkpoint 2 dan field dokumen yang menandai "terverifikasi".
- Bentuk TTD dummy (PNG yang dibuat GD, seperti di skrip demo).
- Pembagian file: `DummyCheckpointService` (baru), `Admin\SimulasiController` (baru), view
  `admin/simulasi/index`, middleware/partial banner impersonate.
- Daftar lengkap query honor/keuangan/Direktur yang perlu `bukanDummy()`. Telusuri saat implementasi;
  yang disebut di atas adalah titik utamanya.
