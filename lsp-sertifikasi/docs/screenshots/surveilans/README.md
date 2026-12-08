# Formulir Surveilans Pemegang Sertifikat Kompetensi

Screenshot alur fitur baru: formulir surveilans setelah FR.AK.04. Formulir hanya untuk asesi **Kompeten**, terbuka saat status asesi **Tersertifikasi** atau **Sertifikat Didistribusikan**, dan tidak memengaruhi status maupun alur asesi.

Data demo: batch `JISS-KAMIS-TUK-001-BBB222`
- Ahmad: sertifikat didistribusikan, sudah mengisi, sudah diverifikasi & ditandatangani petugas
- Budi: tersertifikasi, sudah mengisi; diverifikasi admin saat screenshot diambil
- Citra: Belum Kompeten (BK)
- Dewi: rekomendasi K dari Berita Acara, SK belum keluar (formulir terkunci)
- Rina: asesi mandiri, tersertifikasi

## Sisi asesi

| No | File | Keterangan |
|---|---|---|
| 01 | `01-asesi-jadwal-surveilans-terkunci.png` | Item Surveilans di bawah FR.AK.04, **terkunci** beserta keterangannya |
| 02 | `02-asesi-form-terkunci.png` | Form terbuka tetapi tidak bisa diisi (syarat belum terpenuhi) |
| 03 | `03-asesi-jadwal-surveilans-terbuka.png` | Setelah sertifikat terbit: badge **Isi Sekarang** |
| 04 | `04-asesi-form-kosong-full.png` | Form lengkap bagian I–VII. Identitas dari sistem tampil read-only |
| 05 | `05-asesi-kendala-muncul-bersyarat.png` | Pertanyaan 18 muncul hanya jika no. 17 = "Ya" |
| 06 | `06-asesi-validasi-kendala-wajib.png` | Validasi backend: kendala wajib diisi bila menjawab "Ya" |
| 07 | `07-asesi-konfirmasi-kirim.png` | Konfirmasi SweetAlert sebelum kirim |
| 08 | `08-asesi-pesan-konfirmasi.png` | Pesan konfirmasi sesuai sheet "Petunjuk Penggunaan" |
| 09 | `09-asesi-sudah-diisi.png` | Status "Sudah diisi" beserta tanggal dan status verifikasi LSP (**Diverifikasi** / **Menunggu verifikasi**), tombol Lihat/Unduh PDF dan **Edit Jawaban** |
| 10 | `10-asesi-jadwal-surveilans-sudah-diisi.png` | Item di halaman jadwal: Sudah Diisi |
| 11 | `11-asesi-edit-jawaban.png` | Mode edit, jawaban sebelumnya terisi. Bila sudah diverifikasi, ada peringatan bahwa menyimpan perubahan membatalkan verifikasi |

## Sisi admin

| No | File | Keterangan |
|---|---|---|
| 12 | `12-admin-batch-kolom-surveilans.png` | Kolom **Surveilans** setelah FR.AK.04: ⏳ sudah diisi, menunggu verifikasi; ✔ terverifikasi (klik untuk detail), – BK, 🔒 belum bisa diisi |
| 13a | `13a-admin-progress-surveilans.png` | Baris progress Surveilans; penyebutnya hanya asesi Kompeten |
| 13b | `13b-admin-export-rekap-surveilans.png` | Tombol **Rekap Surveilans Excel** di kartu Export Data |
| 14 | `14-admin-modal-detail-jawaban.png` | Modal detail jawaban (read-only): tanggal diisi/terakhir diubah dan status **Menunggu verifikasi** |
| 15a | `15a-admin-form-verifikasi-ttd.png` | Form verifikasi di bawah modal: nama petugas (default nama admin), tanda tangan (TTD tersimpan di profil atau gambar/upload baru), centang pernyataan verifikasi |
| 15b | `15b-admin-terverifikasi.png` | Setelah verifikasi: nama petugas, TTD, dan waktu verifikasi |
| 16 | `16-pdf-surveilans-asesi.pdf` | PDF format docx: kop baru, ☑/☐, tabel Likert, TTD asesi, dan TTD petugas (muncul setelah diverifikasi admin) |
| 17 | `17-rekap-surveilans-batch.xlsx` | Rekap Excel: satu baris per asesi, satu kolom per pertanyaan, plus petugas dan tanggal verifikasi |
| 18 | `18-admin-mandiri-kolom-surveilans.png` | Halaman asesi mandiri per TUK: kolom Surveilans dan ringkasan x/y |

## Catatan verifikasi

- Tanda tangan **petugas** hanya dibubuhkan admin lewat tombol **Verifikasi & Tanda Tangani**. Sebelum itu, kolom petugas di PDF masih kosong.
- Jika asesi mengubah jawaban setelah diverifikasi, verifikasi dan TTD petugas dibatalkan otomatis sehingga admin perlu memverifikasi ulang.
