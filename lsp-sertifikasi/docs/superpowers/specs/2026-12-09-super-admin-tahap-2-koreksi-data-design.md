# Super Admin Tahap 2: Koreksi Data

Tanggal: 2026-12-09 · Status: draf, menunggu persetujuan

## Intent

Selama ini koreksi data asesi dan jadwal dikerjakan developer langsung di database, atas
permintaan admin LSP lewat WhatsApp. Daftar kasus diambil dari chat Pak Anggriawan dan Pak Aziz
(Maret–Desember 2026):

- Ganti skema, jenis, atau TUK satu asesi:
  - Fidya: kolektif→mandiri, lalu skema→Resepsionis.
  - Amalia: Sekretaris Direksi→Sekretaris.
  - Beberapa peserta dipindah ke TUK UNJ.
  - "Rubah skema peserta kolektif ga bisa."
- Ubah atau batalkan jadwal yang sudah disetujui Direktur:
  - Hapus jadwal Bu Chandra.
  - "Salah input tanggal ujikom besok."
- Mundurkan tahap asesi:
  - "Buka kembali", "masukkan ke pra-asesmen", "reset aja ke awal".

Tujuannya, super admin bisa mengerjakan koreksi ini sendiri. Pengaman dari aturan bisnis tetap
berlaku, alasan wajib diisi, dan setiap koreksi tercatat di Audit Log.

## Goals

Halaman baru **Koreksi Data** (`/super-admin/koreksi`), hanya untuk super admin.

- Cari asesi (nama, email, NIK) atau jadwal (ID, nomor surat tugas, TUK).
- Setiap aksi:
  1. Super admin memilih perubahan.
  2. Sistem menampilkan **pratinjau dampak**: apa yang akan berubah atau direset, atau alasan
     aksi ditolak.
  3. Super admin mengisi **alasan** (wajib, minimal 10 karakter).
  4. Super admin konfirmasi.
  5. Aksi dijalankan dalam satu transaksi.
  6. Audit Log mencatat nilai sebelum dan sesudah.

### 1. Ubah data pendaftaran asesi

Semua perubahan di bagian ini hanya boleh **sebelum asesi masuk jadwal**: `schedule_id` kosong,
`result` kosong, dan status belum `scheduled` atau tahap sesudahnya.

| Perubahan | Efek | Ditolak bila |
|---|---|---|
| **Skema** | APL-02, FR.AK.01, dan FR.AK.04 dihapus karena terikat unit skema lama. Ketiganya dibuat ulang otomatis saat asesi membuka formulir. APL-01 dan biodata tetap. | Sudah terjadwal |
| **Pindah batch kolektif** (sekaligus TUK) | `collective_batch_id` dan `tuk_id` mengikuti batch tujuan. Skema ikut skema batch tujuan; kalau berbeda, efeknya sama seperti ganti skema. | Batch asal atau tujuan sudah masuk invoice bendahara |
| **Kolektif → mandiri** | `is_collective=false`, `collective_batch_id=null`, dan `collective_paid_by_tuk=false`. TUK tetap. | Batch asal sudah masuk invoice; ada pembayaran terverifikasi |
| **Mandiri → kolektif** | Masuk ke batch tujuan. TUK dan flag pembayaran mengikuti anggota batch tersebut. | Ada pembayaran mandiri terverifikasi; batch tujuan sudah masuk invoice |
| **TUK asesi mandiri** | `tuk_id` diganti. | Sudah terjadwal |

### 2. Mundurkan tahap asesi

- **Buka kembali dokumen pra-asesmen.** APL-02 dan/atau FR.AK.01 yang sudah `submitted` atau
  `verified` dikembalikan ke draf, sehingga asesi bisa mengedit dan submit ulang. TTD dan
  verifikasi asesor dihapus.
- **Keluarkan dari jadwal, kembali ke antrean.** Logikanya sama dengan tombol "Keluarkan" di
  detail jadwal yang sudah ada:
  - Soal teori, link observasi, dan baris berita acara asesi itu dihapus.
  - Status kembali ke `verified` (kolektif) atau `paid` (mandiri).
  - Ada opsi untuk sekaligus mereset APL-02/FR.AK.01.
  - Logikanya dipindah ke service bersama supaya tombol lama dan halaman koreksi memakai kode
    yang sama.
- Kedua aksi ditolak bila asesi sudah punya hasil (K/BK), statusnya `assessed` atau sesudahnya,
  atau berita acara jadwalnya sudah ditandatangani.

### 3. Jadwal yang sudah disetujui Direktur

| Aksi | Efek | Ditolak bila |
|---|---|---|
| **Ubah tanggal, jam, atau lokasi** | Jadwal diperbarui. PDF surat tugas dibuat ulang dengan **nomor yang sama**. Tidak kembali ke antrean persetujuan Direktur. | Asesmen sudah dimulai (`assessment_start` terisi); ada berita acara; ada asesi dengan hasil; honor jadwal sudah dibuat |
| **Batalkan jadwal** | `approval_status = cancelled` dengan alasan, dan semua asesinya dikeluarkan ke antrean. Data jadwal tetap ada (tidak dihapus) supaya nomor surat tugasnya tercatat. | Sama seperti di atas |

## Temuan terkait: nomor surat tugas bisa dobel

`SkGeneratorService::generateSkNumber` menghitung jumlah jadwal *approved* di bulan berjalan.
Kalau ada jadwal approved yang dihapus atau dibatalkan, jadwal berikutnya yang disetujui bulan
itu mendapat **nomor yang sudah terpakai**. Ini juga bisa terjadi akibat penghapusan langsung di
database sebelumnya, misalnya kasus Bu Chandra (Juni).

Perbaikan: hitungan mencakup status `approved` dan `cancelled`. Ini tidak memperbaiki nomor dobel
yang mungkin sudah ada di data lama. Script pengecekannya dibuat terpisah: `scripts/tinker/cek_nomor_st.php`.

## Non-goals / anti-goals

- Tidak menghapus data permanen (asesi, jadwal, atau dokumen).
- Tidak mengubah **hasil asesmen** (K/BK), berita acara, SK Hasil Ujikom, honor, invoice, atau
  pembayaran. Semuanya punya pemilik dan alurnya sendiri (asesor, manajer, Direktur, bendahara).
- Tidak berlaku untuk data dummy; untuk itu ada halaman Akun Simulasi.
- Tidak ada aksi massal. Satu asesi atau satu jadwal per aksi.
- Ganti asesor tidak termasuk, karena sudah ada di detail jadwal.

## Pendekatan

| | Pendekatan | Trade-off |
|---|---|---|
| A | Buka pengaman di halaman admin yang ada (edit jadwal approved, ganti skema per asesi), khusus super admin | Tersebar di banyak halaman dan sulit diaudit; pengaman admin biasa jadi bercabang |
| **B** | **Satu halaman Koreksi Data, dengan service koreksi terpisah** | Halaman baru, tapi pengaman dan audit terpusat; halaman admin biasa tidak berubah |
| C | Form "jalankan perubahan kolom" generik | Sama saja dengan akses DB; pengaman bisnis hilang |

Dipilih **B**.

## Konstruksi

- **Service** `App\Services\KoreksiDataService`:
  - Setiap aksi punya dua method:
    - `cek…()` mengembalikan daftar dampak, atau alasan penolakan.
    - `jalankan…()` menjalankan aksinya di dalam transaksi.
  - Aksi yang tersedia: `ubahSkema`, `pindahBatch`, `ubahJenis`, `ubahTukMandiri`,
    `bukaDokumenPraAsesmen`, `keluarkanDariJadwal`, `ubahJadwal`, `batalkanJadwal`.
  - Logika keluarkan dipindah dari `AdminScheduleController::keluarkanAsesi` ke
    `App\Services\KeluarkanAsesiService`. Controller lama memanggil service ini.
- **Controller** `SuperAdmin\KoreksiDataController`:
  - Halaman utama `index`: pencarian.
  - Halaman detail `asesi(Asesmen)` dan `jadwal(Schedule)`.
  - Endpoint JSON `pratinjau` dan `jalankan`.
- **Migration:**
  - Enum `schedules.approval_status` ditambah `cancelled`.
  - Kolom baru `cancelled_at`, `cancelled_by`, dan `cancel_reason`.
- **Tampilan jadwal batal:**
  - Badge "Dibatalkan" di daftar jadwal admin.
  - Disembunyikan dari daftar aktif asesor, TUK, dan Direktur. Query mereka sudah memfilter
    `approved`, jadi perlu diverifikasi per halaman.
- **Audit:**
  - Aksi baru: `koreksi.skema`, `koreksi.batch`, `koreksi.jenis`, `koreksi.tuk`,
    `koreksi.buka_dokumen`, `koreksi.keluarkan_jadwal`, `koreksi.ubah_jadwal`,
    `koreksi.batal_jadwal`.
  - `properties` berisi `sebelum`, `sesudah`, dan `alasan`.
- **Sidebar:** "Koreksi Data" di seksi SUPER ADMIN.

## Testing

- Setiap aksi:
  - Berhasil pada kondisi yang valid, dengan nilai dan data turunan yang sesuai tabel di atas.
  - Ditolak pada setiap kondisi "Ditolak bila", dengan data yang tidak berubah.
  - Alasan wajib diisi.
  - Audit tercatat.
- Admin biasa mendapat 403; asesi atau jadwal dummy ditolak.
- Nomor surat tugas: setelah satu jadwal dibatalkan, persetujuan berikutnya mendapat nomor baru
  yang tidak dobel.
- Tombol "Keluarkan" lama tetap lolos test yang ada setelah dipindah ke service.

## Diputuskan oleh Claude (bisa dikoreksi)

1. Ganti jenis atau batch **ditolak bila sudah ada pembayaran terverifikasi atau invoice**, supaya
   keuangan tidak perlu dibereskan manual. Kasus seperti Fidya (sudah bayar lalu pindah jenis)
   tetap harus melibatkan bendahara.
2. Ubah tanggal jadwal approved **tidak** kembali ke Direktur, tapi surat tugasnya dibuat ulang
   dengan nomor yang sama.
3. Jadwal dibatalkan, **bukan dihapus**, supaya nomor surat tugas tidak hilang.
4. Ganti skema menghapus APL-02, FR.AK.01, dan FR.AK.04, tapi APL-01 dan biodata tetap.
