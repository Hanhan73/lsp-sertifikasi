# Fitur Pra-Asesmen Menyusul — Urutan Layar

Screenshot diambil dari data demo (batch contoh "JISS"), bukan data asli.
Urutan file = urutan alur kerja.

## A. Pendaftaran & persiapan

| No | Layar | Siapa | Keterangan |
|---|---|---|---|
| 01 | `01-tuk-daftar-batch-centang-menyusul.png` | TUK | Menu **Pendaftaran Kolektif**. Centang **"Pra-asesmen diisi menyusul oleh LSP"** saat mendaftarkan batch. |
| 02 | `02-admin-praasesmen-batch-menyusul.png` | Admin | Menu **Manajemen Pra-Asesmen**. Batch bertanda muncul dengan badge kuning **Pra-asesmen menyusul** dan tombol **Mulai Pra-Asesmen**, walau biodata peserta belum diisi. |
| 03 | `03-admin-detail-batch-sebelum-mulai.png` | Admin | **Detail Batch**. Tombol **Pra-asesmen Menyusul / Nonaktifkan Menyusul** (kanan atas kartu Informasi Batch), kartu **Mulai Asesmen Batch**, dan kartu **Dokumen menyusul** (impor Excel + tombol "Isi Dokumen" per peserta). |
| 04 | `04-admin-detail-batch-setelah-mulai.png` | Admin | Detail batch setelah pra-asesmen dimulai. |

## B. Penjadwalan & hari asesmen

| No | Layar | Siapa | Keterangan |
|---|---|---|---|
| 05 | `05-admin-buat-jadwal-batch-menyusul-siap.png` | Admin | Menu **Jadwal Asesmen → Buat Jadwal**. Peserta batch menyusul sudah muncul di daftar siap dijadwalkan tanpa APL-01/APL-02/FR.AK.01. Selanjutnya sama seperti biasa (persetujuan Direktur, SK). |
| 06 | `06-admin-detail-jadwal-badge-menyusul.png` | Admin | Detail jadwal dengan badge **Pra-asesmen menyusul**. |
| 07 | `07-asesor-detail-jadwal-mulai-asesmen.png` | Asesor | Detail jadwal asesor: badge **Pra-asesmen menyusul** dan tombol **Mulai Asesmen** aktif walau peserta belum mengisi dokumen. Berita acara juga bisa disimpan & ditandatangani. |

## C. LSP melengkapi dokumen (setelah asesmen)

| No | Layar | Siapa | Keterangan |
|---|---|---|---|
| 08 | `08-admin-batch-dokumen-menyusul-progres.png` | Admin | Kartu **Dokumen menyusul**: berapa peserta yang belum lengkap + centang per dokumen. |
| 09 | `09-admin-impor-excel-pratinjau.png` | Admin | **Impor Excel**: (1) Download Template Peserta, (2) Upload & Pratinjau. Pratinjau menunjukkan Baru / Akan menimpa / Dilewati / Error (mis. NIK bukan 16 digit) sebelum **Konfirmasi & Proses**. |
| 10 | `10-admin-form-asesi-tab-apl01.png` | Admin | **Isi Dokumen** per asesi — tab APL-01, termasuk tabel **Bukti Kelengkapan Pemohon** (6 dokumen, default "Ada Memenuhi Syarat" seperti asesi biasa; status & catatan bisa diubah admin — contoh: Sertifikat Pelatihan diubah jadi "Tidak Ada"). |
| 11 | `11-admin-form-asesi-tab-apl02.png` | Admin | Tab APL-02 (pilih K/BK per elemen, tombol **Semua K**). |
| 12 | `12-admin-form-asesi-tab-frak01-ttd.png` | Admin | Tab FR.AK.01 + kartu **Tanda Tangan Asesi** (upload PNG/JPG). Badge **Diisi oleh LSP** menandai dokumen yang diisi LSP. |

## D. Hasil dokumen (PDF)

| No | File | Keterangan |
|---|---|---|
| 13 | `13-pdf-apl01-diisi-lsp-hal-1-dari-3.png` s/d `hal-3-dari-3.png` | APL-01 lengkap 3 halaman: data pribadi & pekerjaan, data sertifikasi & bukti kelengkapan, lalu rekomendasi & tanda tangan. |
| 13 | `13-pdf-apl01-diisi-lsp-tanpa-ttd.png/.pdf` | APL-01 halaman tanda tangan, tanpa TTD asesi → kotak TTD bertuliskan **"Diisi oleh LSP"** + tanggal. |
| 14 | `14-pdf-apl01-diisi-lsp-dengan-ttd.png/.pdf` | APL-01 dengan TTD hasil upload admin + catatan kecil "Diisi oleh LSP". |
| 15 | `15-pdf-apl02-diisi-lsp.png/.pdf` | APL-02 diisi LSP. |
| 16 | `16-pdf-frak01-diisi-lsp.png/.pdf` | FR.AK.01 diisi LSP. |

Export **Blanko Pengajuan** (Detail Batch → Export Data) tidak berubah dan bisa dipakai setelah berita acara ada.
