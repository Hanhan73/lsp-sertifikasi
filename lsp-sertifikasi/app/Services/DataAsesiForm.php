<?php

namespace App\Services;

use App\Models\Asesmen;
use App\Models\FrAk03UmpanBalik;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Definisi semua isian data asesi yang bisa diubah super admin, per bagian.
 *
 * Setiap field terikat ke satu kolom (`model` + `kolom`; `jalur` untuk isi kolom JSON),
 * jadi tampilan, validasi, pratinjau, dan penyimpanan membaca definisi yang sama.
 * Aturan simpan ada di DataAsesiService.
 */
class DataAsesiForm
{
    public const BAGIAN = [
        'akun'       => ['Akun login', 'bi-person-lock'],
        'biodata'    => ['Biodata & berkas', 'bi-person-vcard'],
        'proses'     => ['Status & proses', 'bi-signpost-split'],
        'apl01'      => ['APL-01', 'bi-file-earmark-text'],
        'apl02'      => ['APL-02', 'bi-list-check'],
        'frak01'     => ['FR.AK.01', 'bi-file-earmark-check'],
        'frak04'     => ['FR.AK.04 (banding)', 'bi-megaphone'],
        'frak03'     => ['FR.AK.03 (umpan balik)', 'bi-chat-left-text'],
        'ujian'      => ['Jawaban ujian', 'bi-pencil-square'],
        'hasil'      => ['Hasil ujikom', 'bi-award'],
        'sertifikat' => ['Sertifikat', 'bi-patch-check'],
        'pembayaran' => ['Biaya & pembayaran', 'bi-cash-coin'],
        'surveilans' => ['Surveilans', 'bi-clipboard-data'],
    ];

    public const STATUS_ASESI = [
        'registered'               => 'Terdaftar',
        'data_completed'           => 'Data Lengkap',
        'payment_pending'          => 'Menunggu Verifikasi Pembayaran',
        'pra_asesmen_started'      => 'Pra-Asesmen',
        'scheduled'                => 'Terjadwal',
        'pre_assessment_completed' => 'Pra-Asesmen Selesai',
        'asesmen_started'          => 'Asesmen Dimulai',
        'assessed'                 => 'Sudah Diases',
        'certified'                => 'Tersertifikasi',
        'certificate_distributed'  => 'Sertifikat Didistribusikan',
    ];

    private const STATUS_DOKUMEN = [
        'draft' => 'Draf', 'submitted' => 'Dikirim', 'verified' => 'Terverifikasi',
        'approved' => 'Disetujui', 'returned' => 'Dikembalikan',
    ];

    private const YA_TIDAK = ['1' => 'Ya', '0' => 'Tidak'];

    /** @return array<string, array> field (key => definisi); kosong bila datanya belum ada */
    public function fields(Asesmen $a, string $bagian): array
    {
        $fields = match ($bagian) {
            'akun'       => $this->akun($a),
            'biodata'    => $this->biodata($a),
            'proses'     => $this->proses($a),
            'apl01'      => $this->apl01($a),
            'apl02'      => $this->apl02($a),
            'frak01'     => $this->frak01($a),
            'frak04'     => $this->frak04($a),
            'frak03'     => $this->frak03($a),
            'ujian'      => $this->ujian($a),
            'hasil'      => $this->hasil($a),
            'sertifikat' => $this->sertifikat($a),
            'pembayaran' => $this->pembayaran($a),
            'surveilans' => $this->surveilans($a),
        };

        $hasil = [];
        foreach ($fields as $f) {
            $f['nilai'] = $this->nilai($f);
            // Nilai lama di luar daftar pilihan tetap ditampilkan, supaya tidak ikut berubah.
            if ($f['tipe'] === 'select' && $f['nilai'] !== null && !array_key_exists($f['nilai'], $f['opsi'])) {
                $f['opsi'] = [$f['nilai'] => $f['nilai']] + $f['opsi'];
            }
            $hasil[$f['key']] = $f;
        }

        return $hasil;
    }

    /** Bentuk seragam supaya nilai lama dan masukan bisa dibandingkan apa adanya. */
    public function normal(array $f, mixed $v): mixed
    {
        if ($f['tipe'] === 'multi') {
            $v = array_filter((array) ($v ?? []), 'is_string');

            return array_values(array_intersect(array_keys($f['opsi']), $v)) ?: null;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if ($v === null || is_array($v)) {
            return null;
        }

        $v = trim(str_replace("\r\n", "\n", (string) $v));
        if ($v === '') {
            return null;
        }
        if ($f['tipe'] === 'uang' && is_numeric($v)) {
            return preg_replace('/\.00$/', '', number_format((float) $v, 2, '.', ''));
        }

        return $v;
    }

    // ── Bagian ────────────────────────────────────────────────────────────

    private function akun(Asesmen $a): array
    {
        $u = $a->user;
        if (!$u) {
            return [];
        }

        return [
            $this->f($u, 'name', 'Nama akun', rules: ['required', 'max:255']),
            $this->f($u, 'email', 'Email login', rules: ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($u->id)]),
            $this->f($u, 'is_active', 'Akun aktif', 'select', self::YA_TIDAK, ['required']),
            $this->f($u, 'email_verified_at', 'Email terverifikasi pada', 'datetime', bantuan: 'Kosongkan bila asesi harus verifikasi ulang.'),
            $this->f($u, 'password', 'Password baru', 'password', rules: ['min:8', 'max:72'], bantuan: 'Kosongkan bila tidak diganti. Isinya tidak dicatat di Audit Log.'),
            $this->f($u, 'photo_path', 'Foto profil', 'file', rules: ['image', 'max:10240'], tambahan: ['disk' => 'public', 'folder' => 'profile-photos', 'url' => true]),
            $this->f($u, 'signature', 'Tanda tangan tersimpan', 'hapus', bantuan: 'Hanya bisa dihapus, supaya asesi membuat ulang sendiri.'),
        ];
    }

    private function biodata(Asesmen $a): array
    {
        $opsi   = fn (array $v) => array_combine($v, $v);
        $berkas = fn (string $folder) => ['disk' => 'public_html', 'folder' => $folder, 'url' => true];

        return [
            $this->f($a, 'full_name', 'Nama lengkap', rules: ['required', 'max:255']),
            $this->f($a, 'nik', 'NIK', rules: ['digits:16', Rule::unique('asesmens', 'nik')->ignore($a->id)]),
            $this->f($a, 'birth_place', 'Tempat lahir', rules: ['max:255']),
            $this->f($a, 'birth_date', 'Tanggal lahir', 'date'),
            $this->f($a, 'gender', 'Jenis kelamin', 'select', ['L' => 'Laki-laki', 'P' => 'Perempuan']),
            $this->f($a, 'phone', 'No. HP', rules: ['max:15']),
            $this->f($a, 'email', 'Email di data asesi', rules: ['email', 'max:255'], bantuan: 'Email untuk login diubah di bagian Akun login.'),
            $this->f($a, 'address', 'Alamat', 'textarea', rules: ['max:1000']),
            $this->f($a, 'province_code', 'Kode provinsi', rules: ['digits:2']),
            $this->f($a, 'city_code', 'Kode kota/kabupaten', rules: ['digits:4']),
            $this->f($a, 'education', 'Pendidikan terakhir', 'select', $opsi(['SD', 'SMP', 'SMA/SMK', 'D3', 'S1', 'S2', 'S3'])),
            $this->f($a, 'occupation', 'Pekerjaan', 'select', $opsi(['Siswa', 'Mahasiswa', 'Guru', 'Dosen', 'Karyawan Swasta', 'PNS', 'Lainnya'])),
            $this->f($a, 'budget_source', 'Sumber anggaran', 'select', $opsi(['Mandiri', 'APBN/APBD', 'Lembaga'])),
            $this->f($a, 'institution', 'Institusi', rules: ['max:255']),
            $this->f($a, 'photo_path', 'Pas foto', 'file', rules: ['image', 'max:10240'], tambahan: $berkas('uploads/photos')),
            $this->f($a, 'ktp_path', 'KTP (PDF)', 'file', rules: ['mimes:pdf', 'max:10240'], tambahan: $berkas('uploads/ktp')),
            $this->f($a, 'document_path', 'Dokumen pendukung (PDF)', 'file', rules: ['mimes:pdf', 'max:10240'], tambahan: $berkas('uploads/documents')),
        ];
    }

    private function proses(Asesmen $a): array
    {
        return [
            $this->f($a, 'status', 'Status asesi', 'select', self::STATUS_ASESI, ['required'],
                bantuan: 'Hanya mengubah tahap. Dokumen, jadwal, dan hasil tidak ikut dibuat atau dihapus.'),
            $this->f($a, 'registration_date', 'Tanggal daftar', 'date', rules: ['required']),
            $this->f($a, 'preferred_date', 'Tanggal ujikom yang diinginkan', 'date'),
            $this->f($a, 'training_flag', 'Ikut pelatihan', 'select', self::YA_TIDAK, ['required']),
            $this->f($a, 'pra_asesmen_menyusul', 'Pra-asesmen menyusul', 'select', self::YA_TIDAK, ['required']),
            $this->f($a, 'biodata_needs_revision', 'Biodata perlu direvisi asesi', 'select', self::YA_TIDAK, ['required']),
            $this->f($a, 'biodata_rejection_notes', 'Catatan revisi biodata', 'textarea', rules: ['max:2000']),
            $this->f($a, 'tuk_verification_notes', 'Catatan verifikasi TUK', 'textarea', rules: ['max:2000']),
            $this->f($a, 'observasi_reopen_until', 'Isian observasi dibuka sampai', 'datetime'),
        ];
    }

    private function apl01(Asesmen $a): array
    {
        if (!$d = $a->aplsatu) {
            return [];
        }
        $t = fn (string $k, string $l, array $r = ['max:255']) => $this->f($d, $k, $l, rules: $r);
        $tujuan = ['Sertifikasi', 'PKT', 'RPL', 'Lainnya'];
        $statusBukti = ['Ada Memenuhi Syarat', 'Ada Tidak Memenuhi Syarat', 'Tidak Ada'];

        $fields = [
            $t('nama_lengkap', 'Nama lengkap', ['required', 'max:255']),
            $t('nik', 'NIK', ['required', 'digits:16']),
            $t('tempat_lahir', 'Tempat lahir', ['required', 'max:255']),
            $this->f($d, 'tanggal_lahir', 'Tanggal lahir', 'date', rules: ['required']),
            $this->f($d, 'jenis_kelamin', 'Jenis kelamin', 'select', ['Laki-laki' => 'Laki-laki', 'Perempuan' => 'Perempuan'], ['required']),
            $t('kebangsaan', 'Kebangsaan', ['required', 'max:255']),
            $this->f($d, 'alamat_rumah', 'Alamat rumah', 'textarea', rules: ['required', 'max:1000']),
            $t('kode_pos', 'Kode pos'),
            $t('telp_rumah', 'Telepon rumah'),
            $t('telp_kantor', 'Telepon kantor (data pribadi)'),
            $t('hp', 'No. HP'),
            $t('email', 'Email', ['required', 'email', 'max:255']),
            $t('kualifikasi_pendidikan', 'Kualifikasi pendidikan'),
            $t('nama_institusi', 'Nama institusi'),
            $t('jabatan', 'Jabatan'),
            $this->f($d, 'alamat_kantor', 'Alamat kantor', 'textarea', rules: ['max:1000']),
            $t('kode_pos_kantor', 'Kode pos kantor'),
            $t('telp_kantor_detail', 'Telepon kantor'),
            $t('fax_kantor', 'Fax kantor'),
            $t('email_kantor', 'Email kantor', ['email', 'max:255']),
            $this->f($d, 'tujuan_asesmen', 'Tujuan asesmen', 'select', array_combine($tujuan, $tujuan), ['required']),
            $t('tujuan_asesmen_lainnya', 'Tujuan lainnya'),
            $this->f($d, 'status', 'Status APL-01', 'select', self::STATUS_DOKUMEN, ['required']),
            $this->f($d, 'rejection_notes', 'Catatan pengembalian', 'textarea', rules: ['max:2000']),
            $t('nama_ttd_pemohon', 'Nama penanda tangan pemohon'),
            $this->f($d, 'tanggal_ttd_pemohon', 'Tanggal TTD pemohon', 'date'),
            $t('nama_ttd_admin', 'Nama penanda tangan admin'),
            $this->f($d, 'tanggal_ttd_admin', 'Tanggal TTD admin', 'date'),
        ];

        foreach ($d->buktiKelengkapan as $b) {
            $grup = 'Bukti: ' . $b->nama_dokumen;
            $p = "bukti_{$b->id}_";
            $fields[] = $this->f($b, 'status', 'Status bukti', 'select', array_combine($statusBukti, $statusBukti), ['required'], $p, $grup);
            $fields[] = $this->f($b, 'gdrive_file_url', 'Link Google Drive', rules: ['url', 'max:255'], awalan: $p, grup: $grup);
            $fields[] = $this->f($b, 'catatan', 'Catatan', rules: ['max:500'], awalan: $p, grup: $grup);
        }

        return $fields;
    }

    private function apl02(Asesmen $a): array
    {
        if (!$d = $a->apldua) {
            return [];
        }

        $fields = [
            $this->f($d, 'status', 'Status APL-02', 'select', self::STATUS_DOKUMEN, ['required']),
            $this->f($d, 'rekomendasi_asesor', 'Rekomendasi asesor', 'select', ['lanjut' => 'Lanjut', 'tidak_lanjut' => 'Tidak lanjut']),
            $this->f($d, 'catatan_asesor', 'Catatan asesor', 'textarea', rules: ['max:2000']),
            $this->f($d, 'gdrive_ujikom', 'Link Google Drive bukti ujikom', rules: ['url', 'max:500']),
            $this->f($d, 'nama_ttd_asesi', 'Nama penanda tangan asesi', rules: ['max:255']),
            $this->f($d, 'tanggal_ttd_asesi', 'Waktu TTD asesi', 'datetime'),
            $this->f($d, 'nama_ttd_asesor', 'Nama penanda tangan asesor', rules: ['max:255']),
            $this->f($d, 'tanggal_ttd_asesor', 'Waktu TTD asesor', 'datetime'),
        ];

        foreach ($d->jawabans()->with('elemen.unitKompetensi')->get() as $j) {
            $grup = ($j->elemen?->unitKompetensi?->judul_unit ?? 'Unit') . ' › ' . ($j->elemen?->judul ?? "Elemen #{$j->elemen_id}");
            $p = "jawaban_{$j->id}_";
            $fields[] = $this->f($j, 'jawaban', 'Penilaian diri', 'select', ['K' => 'K (Kompeten)', 'BK' => 'BK (Belum Kompeten)'], awalan: $p, grup: $grup);
            $fields[] = $this->f($j, 'bukti', 'Bukti', rules: ['max:2000'], awalan: $p, grup: $grup);
        }

        return $fields;
    }

    private function frak01(Asesmen $a): array
    {
        if (!$d = $a->frak01) {
            return [];
        }
        $grup = 'Bukti yang akan dikumpulkan';
        $t = fn (string $k, string $l) => $this->f($d, $k, $l, rules: ['max:255']);
        $c = fn (string $k, string $l) => $this->f($d, $k, $l, 'select', self::YA_TIDAK, ['required'], grup: $grup);

        return [
            $t('nama_asesi', 'Nama asesi'),
            $t('nama_asesor', 'Nama asesor'),
            $t('skema_judul', 'Judul skema'),
            $t('skema_nomor', 'Nomor skema'),
            $t('tuk_nama', 'Nama TUK'),
            $t('hari_tanggal', 'Hari/tanggal'),
            $t('waktu_asesmen', 'Waktu'),
            $this->f($d, 'status', 'Status FR.AK.01', 'select', self::STATUS_DOKUMEN, ['required']),
            $this->f($d, 'rejection_notes', 'Catatan pengembalian', 'textarea', rules: ['max:2000']),
            $t('nama_ttd_asesi', 'Nama penanda tangan asesi'),
            $this->f($d, 'tanggal_ttd_asesi', 'Waktu TTD asesi', 'datetime'),
            $t('nama_ttd_asesor', 'Nama penanda tangan asesor'),
            $this->f($d, 'tanggal_ttd_asesor', 'Waktu TTD asesor', 'datetime'),
            $c('bukti_verifikasi_portofolio', 'Verifikasi portofolio'),
            $c('bukti_observasi_langsung', 'Observasi langsung'),
            $c('bukti_pertanyaan_lisan', 'Pertanyaan lisan'),
            $c('bukti_pertanyaan_tertulis', 'Pertanyaan tertulis'),
            $c('bukti_pertanyaan_wawancara', 'Pertanyaan wawancara'),
            $c('bukti_hasil_review_produk', 'Hasil review produk'),
            $c('bukti_hasil_kegiatan_terstruktur', 'Hasil kegiatan terstruktur'),
            $c('bukti_lainnya', 'Lainnya'),
            $this->f($d, 'bukti_lainnya_keterangan', 'Keterangan lainnya', rules: ['max:255'], grup: $grup),
        ];
    }

    private function frak04(Asesmen $a): array
    {
        if (!$d = $a->frak04) {
            return [];
        }
        $t = fn (string $k, string $l) => $this->f($d, $k, $l, rules: ['max:255']);

        return [
            $t('nama_asesi', 'Nama asesi'),
            $t('nama_asesor', 'Nama asesor'),
            $t('tanggal_asesmen', 'Tanggal asesmen'),
            $t('skema_sertifikasi', 'Skema sertifikasi'),
            $t('no_skema_sertifikasi', 'Nomor skema'),
            $this->f($d, 'proses_banding_dijelaskan', 'Proses banding sudah dijelaskan', 'select', self::YA_TIDAK),
            $this->f($d, 'sudah_diskusi_dengan_asesor', 'Sudah diskusi dengan asesor', 'select', self::YA_TIDAK),
            $this->f($d, 'melibatkan_orang_lain', 'Melibatkan orang lain', 'select', self::YA_TIDAK),
            $this->f($d, 'alasan_banding', 'Alasan banding', 'textarea', rules: ['max:3000']),
            $this->f($d, 'status', 'Status FR.AK.04', 'select', ['draft' => 'Draf', 'submitted' => 'Dikirim'], ['required']),
            $t('nama_ttd_asesi', 'Nama penanda tangan'),
            $this->f($d, 'tanggal_ttd_asesi', 'Waktu TTD', 'datetime'),
        ];
    }

    private function frak03(Asesmen $a): array
    {
        if (!$d = $a->frAk03) {
            return [];
        }

        $fields = [];
        foreach (FrAk03UmpanBalik::PERTANYAAN as $i => $tanya) {
            $grup = ($i + 1) . '. ' . $tanya;
            $fields[] = $this->f($d, 'jawaban', 'Jawaban', 'select', ['ya' => 'Ya', 'tidak' => 'Tidak'], ['required'], "p{$i}_", $grup, tambahan: ['jalur' => "{$i}.jawaban"]);
            $fields[] = $this->f($d, 'jawaban', 'Catatan', rules: ['max:500'], awalan: "c{$i}_", grup: $grup, tambahan: ['jalur' => "{$i}.catatan"]);
        }
        $fields[] = $this->f($d, 'catatan_lain', 'Catatan lain', 'textarea', rules: ['max:2000'], grup: 'Catatan lain');

        return $fields;
    }

    private function ujian(Asesmen $a): array
    {
        $ringkas = fn (?string $s, int $n) => mb_strimwidth(trim(html_entity_decode(strip_tags((string) $s))), 0, $n, '…');

        $fields = [];
        foreach ($a->jawabanObservasi()->with('paketSoalObservasi')->get() as $j) {
            $fields[] = $this->f($j, 'gdrive_link', 'Link Google Drive', rules: ['url', 'max:255'], awalan: "observasi_{$j->id}_",
                grup: 'Observasi: ' . ($j->paketSoalObservasi?->judul ?? "paket #{$j->paket_soal_observasi_id}"));
        }
        foreach ($a->soalTeoriAsesi()->with('soalTeori')->orderBy('urutan')->get() as $s) {
            $opsi = [];
            foreach (['a', 'b', 'c', 'd', 'e'] as $h) {
                if (filled($teks = $s->soalTeori?->{"pilihan_{$h}"})) {
                    $opsi[$h] = strtoupper($h) . '. ' . $ringkas($teks, 90);
                }
            }
            $fields[] = $this->f($s, 'jawaban', $s->urutan . '. ' . $ringkas($s->soalTeori?->pertanyaan, 160),
                'select', $opsi, awalan: "teori_{$s->id}_", grup: 'Soal teori');
        }

        return $fields;
    }

    private function hasil(Asesmen $a): array
    {
        $fields = [
            $this->f($a, 'hadir', 'Hadir saat ujikom', 'select', self::YA_TIDAK, ['required']),
            $this->f($a, 'result', 'Hasil resmi', 'select', ['kompeten' => 'Kompeten', 'belum_kompeten' => 'Belum Kompeten'],
                bantuan: 'Biasanya terisi otomatis saat SK disetujui Direktur.'),
            $this->f($a, 'result_notes', 'Catatan hasil', 'textarea', rules: ['max:2000']),
            $this->f($a, 'assessed_at', 'Waktu dinilai', 'datetime'),
        ];
        if ($b = $a->beritaAcaraAsesi) {
            $grup = 'Berita acara asesor';
            $fields[] = $this->f($b, 'rekomendasi', 'Rekomendasi', 'select', ['K' => 'K (Kompeten)', 'BK' => 'BK (Belum Kompeten)'], ['required'], 'ba_', $grup);
            $fields[] = $this->f($b, 'catatan', 'Catatan', 'textarea', rules: ['max:2000'], awalan: 'ba_', grup: $grup);
        }

        return $fields;
    }

    private function sertifikat(Asesmen $a): array
    {
        $fields = [
            $this->f($a, 'physical_certificate_number', 'Nomor sertifikat', rules: ['max:255']),
            $this->f($a, 'physical_certificate_adm_number', 'Nomor administrasi/registrasi', rules: ['max:255']),
            $this->f($a, 'physical_certificate_path', 'Scan sertifikat', 'file', rules: ['mimes:pdf,jpg,jpeg,png', 'max:10240'],
                tambahan: ['disk' => 'public_html', 'folder' => 'uploads/sertifikat-fisik', 'url' => true]),
            $this->f($a, 'physical_certificate_uploaded_at', 'Waktu scan diunggah', 'datetime'),
            $this->f($a, 'distributed_at', 'Waktu didistribusikan', 'datetime'),
        ];
        if ($c = $a->certificate) {
            $grup = 'Sertifikat sistem';
            $fields[] = $this->f($c, 'certificate_number', 'Nomor', rules: ['required', 'max:255', Rule::unique('certificates', 'certificate_number')->ignore($c->id)], awalan: 'sistem_', grup: $grup);
            $fields[] = $this->f($c, 'issued_date', 'Tanggal terbit', 'date', rules: ['required'], awalan: 'sistem_', grup: $grup);
            $fields[] = $this->f($c, 'valid_until', 'Berlaku sampai', 'date', awalan: 'sistem_', grup: $grup);
        }

        return $fields;
    }

    private function pembayaran(Asesmen $a): array
    {
        $fase = ['min:0', 'max:99999999'];
        $fields = [
            $this->f($a, 'fee_amount', 'Biaya', 'uang', rules: ['min:0', 'max:9999999999']),
            $this->f($a, 'payment_phases', 'Pola pembayaran', 'select', ['single' => 'Satu kali', 'two_phase' => 'Dua tahap']),
            $this->f($a, 'phase_1_amount', 'Nominal tahap 1', 'uang', rules: $fase),
            $this->f($a, 'phase_2_amount', 'Nominal tahap 2', 'uang', rules: $fase),
            $this->f($a, 'skip_payment', 'Lewati pembayaran', 'select', self::YA_TIDAK, ['required']),
            $this->f($a, 'collective_paid_by_tuk', 'Dibayar oleh TUK', 'select', self::YA_TIDAK, ['required']),
        ];
        foreach ($a->payments as $b) {
            $p = "bayar_{$b->id}_";
            $grup = "Pembayaran #{$b->id}";
            $fields[] = $this->f($b, 'amount', 'Nominal', 'uang', rules: ['required', 'min:0', 'max:9999999999'], awalan: $p, grup: $grup);
            $fields[] = $this->f($b, 'payment_phase', 'Tahap', 'select', ['full' => 'Penuh', 'phase_1' => 'Tahap 1', 'phase_2' => 'Tahap 2'], ['required'], $p, $grup);
            $fields[] = $this->f($b, 'method', 'Metode', 'select', ['transfer' => 'Transfer', 'cash' => 'Tunai', 'qris' => 'QRIS', 'midtrans' => 'Midtrans', 'other' => 'Lainnya'], ['required'], $p, $grup);
            $fields[] = $this->f($b, 'status', 'Status', 'select', ['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'], ['required'], $p, $grup);
            $fields[] = $this->f($b, 'notes', 'Catatan', rules: ['max:1000'], awalan: $p, grup: $grup);
            $fields[] = $this->f($b, 'rejection_notes', 'Alasan penolakan', rules: ['max:1000'], awalan: $p, grup: $grup);
            $fields[] = $this->f($b, 'proof_path', 'Bukti transfer', 'file', rules: ['mimes:pdf,jpg,jpeg,png', 'max:10240'], awalan: $p, grup: $grup,
                tambahan: ['disk' => 'private', 'folder' => 'uploads/payment-proofs']);
        }

        return $fields;
    }

    private function surveilans(Asesmen $a): array
    {
        if (!$d = $a->surveilans) {
            return [];
        }

        $fields = [];
        foreach (config('surveilans.sections') as $bagian) {
            foreach ($bagian['questions'] as $q) {
                $buat = fn (string $label, string $tipe, array $opsi, array $rules, string $jalur, string $awalan) =>
                    $this->f($d, 'jawaban', $label, $tipe, $opsi, $rules, $awalan, $bagian['title'], tambahan: ['jalur' => $jalur]);

                if ($q['type'] === 'likert') {
                    foreach ($q['statements'] as $i => $pernyataan) {
                        $fields[] = $buat($pernyataan, 'select', config('surveilans.likert'), ['required'], "{$q['key']}.{$i}", "{$q['key']}_{$i}_");
                    }
                } elseif ($q['type'] !== 'agree') { // pernyataan setuju milik asesi, tidak diubah admin
                    $tipe  = ['radio' => 'select', 'checkbox' => 'multi'][$q['type']] ?? $q['type'];
                    $opsi  = isset($q['options']) ? array_combine($q['options'], $q['options']) : [];
                    $rules = ['text' => ['max:255'], 'textarea' => ['max:3000']][$q['type']] ?? [];
                    if ($q['required'] ?? false) {
                        $rules[] = 'required';
                    }
                    $fields[] = $buat($q['label'], $tipe, $opsi, $rules, $q['key'], "{$q['key']}_");
                }
            }
        }
        $fields[] = $this->f($d, 'petugas_surveilans', 'Nama petugas surveilans', rules: ['max:255'], grup: 'Petugas');

        return $fields;
    }

    // ── Pembantu ──────────────────────────────────────────────────────────

    private function f(Model $model, string $kolom, string $label, string $tipe = 'text', array $opsi = [], array $rules = [],
        string $awalan = '', ?string $grup = null, ?string $bantuan = null, array $tambahan = []): array
    {
        return $tambahan + [
            'key' => $awalan . $kolom, 'model' => $model, 'kolom' => $kolom, 'label' => $label, 'tipe' => $tipe,
            'opsi' => $opsi, 'rules' => $rules, 'grup' => $grup, 'bantuan' => $bantuan, 'jalur' => null, 'url' => false,
        ];
    }

    private function nilai(array $f): mixed
    {
        // Password dan gambar TTD tidak pernah dikirim ke halaman.
        if ($f['tipe'] === 'password') {
            return null;
        }
        $v = $f['model']->{$f['kolom']};
        if ($f['tipe'] === 'hapus') {
            return filled($v) ? 'ada' : null;
        }
        if ($f['jalur'] !== null) {
            $v = data_get($v, $f['jalur']);
        }
        if ($v instanceof \DateTimeInterface) {
            $v = $v->format($f['tipe'] === 'date' ? 'Y-m-d' : 'Y-m-d\TH:i');
        }

        return $this->normal($f, $v);
    }
}
