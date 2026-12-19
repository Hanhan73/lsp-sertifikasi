<?php

namespace App\Services;

use App\Models\Asesmen;
use App\Models\HonorPaymentDetail;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\SkHasilUjikom;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Super admin mengubah data asesi apa pun (isian didefinisikan di DataAsesiForm).
 *
 * Hanya nilai yang benar-benar berubah yang divalidasi dan disimpan, jadi data lama
 * yang tidak memenuhi aturan sekarang tidak menghalangi koreksi di kolom lain.
 * Akibat di luar sistem (PDF SK, jurnal, TTD) diberi peringatan, tidak diblokir.
 */
class DataAsesiService
{
    private const SETELAH_JADWAL = ['scheduled', 'pre_assessment_completed', 'asesmen_started', 'assessed', 'certified', 'certificate_distributed'];

    public function __construct(private DataAsesiForm $form, private SurveilansService $surveilans) {}

    /** Penanda isi bagian saat halaman dibuka, untuk mendeteksi perubahan oleh orang lain. */
    public function versi(array $fields): string
    {
        return md5(json_encode(array_map(fn ($f) => $f['nilai'], $fields)));
    }

    /** @throws \Illuminate\Validation\ValidationException */
    public function cek(Asesmen $a, string $bagian, array $input, string $versi, bool $samakan = false): KoreksiPratinjau
    {
        return $this->rencana($a, $bagian, $input, $versi, $samakan)['pratinjau'];
    }

    /** @throws RuntimeException|\Illuminate\Validation\ValidationException */
    public function simpan(Asesmen $a, string $bagian, array $input, string $versi, bool $samakan, string $alasan): void
    {
        $r = DB::transaction(function () use ($a, $bagian, $input, $versi, $samakan) {
            // Kunci baris supaya dua penyimpanan bersamaan tidak saling menimpa.
            Asesmen::whereKey($a->id)->lockForUpdate()->first();
            $a->refresh();

            $r = $this->rencana($a, $bagian, $input, $versi, $samakan);
            if (!$r['pratinjau']->boleh()) {
                throw new RuntimeException($r['pratinjau']->tolak[0]);
            }

            $models = [];
            foreach ($r['ubah'] as $i => $u) {
                $f = $u['field'];
                $nilai = $u['baru'];
                if ($nilai instanceof UploadedFile) {
                    // Berkas lama sengaja tidak dihapus; lokasinya tercatat di audit log.
                    $nilai = $nilai->store($f['folder'], $f['disk']);
                    if (!$nilai) {
                        throw new RuntimeException("Berkas {$f['label']} gagal disimpan.");
                    }
                    $r['ubah'][$i]['baru'] = $nilai;
                }
                $this->isi($f, $nilai);
                $models[spl_object_id($f['model'])] = $f['model'];
            }
            foreach ($r['ikut'] as $k) {
                $k['model']->forceFill([$k['kolom'] => $k['baru']]);
                $models[spl_object_id($k['model'])] = $k['model'];
            }
            if ($bagian === 'surveilans' && $this->berubahKolom($r['ubah'], 'jawaban')) {
                $a->surveilans->forceFill($this->surveilans->summary($a->surveilans->jawaban));
            }
            foreach ($models as $m) {
                $m->save();
            }
            if ($bagian === 'akun' && $this->perluLoginUlang($r['ubah'])) {
                DB::table('sessions')->where('user_id', $a->user_id)->delete();
            }

            return $r;
        });

        $this->catat($a, $bagian, $r, $alasan);

        if ($bagian === 'akun' && $this->kirimVerifikasi($r['ubah'])) {
            try {
                $a->user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                Log::error("[DataAsesi] verifikasi email asesmen #{$a->id} gagal dikirim: " . $e->getMessage());
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────

    /**
     * @return array{pratinjau: KoreksiPratinjau, ubah: array, ikut: array}
     *   ubah = isian yang diganti, ikut = kolom lain yang harus ikut berubah
     */
    private function rencana(Asesmen $a, string $bagian, array $input, string $versi, bool $samakan): array
    {
        $p = new KoreksiPratinjau();
        $r = ['pratinjau' => $p, 'ubah' => [], 'ikut' => []];
        $fields = $this->form->fields($a, $bagian);

        if ($a->isDummy()) {
            $p->tolak[] = 'Asesi simulasi dikelola dari halaman Akun Simulasi.';
            return $r;
        }
        if ($bagian === 'akun' && $a->user?->role !== 'asesi') {
            $p->tolak[] = 'Akun ini bukan akun asesi. Ubah lewat Kelola Akun.';
            return $r;
        }
        if (!hash_equals($this->versi($fields), $versi)) {
            $p->tolak[] = 'Data asesi ini berubah sejak halaman dibuka. Muat ulang halaman, lalu ulangi perubahannya.';
            return $r;
        }

        $r['ubah'] = $this->yangBerubah($fields, $input);
        if (!$r['ubah']) {
            $p->tolak[] = 'Tidak ada perubahan.';
            return $r;
        }
        $this->validasi($r['ubah']);

        foreach ($r['ubah'] as $u) {
            $p->dampak[] = $this->nama($u['field']) . ': ' . $this->tampil($u['field'], $u['field']['nilai']) . ' → ' . $this->tampil($u['field'], $u['baru']);
        }

        match ($bagian) {
            'akun'       => $this->efekAkun($a, $r),
            'biodata'    => $this->efekBiodata($a, $r, $samakan),
            'proses'     => $this->efekProses($a, $r),
            'apl01'      => $this->efekDokumen($a->aplsatu, ['ttd_pemohon', 'ttd_admin'], $r),
            'apl02'      => $this->efekDokumen($a->apldua, ['ttd_asesi', 'ttd_asesor'], $r),
            'frak01'     => $this->efekDokumen($a->frak01, ['ttd_asesi', 'ttd_asesor'], $r),
            'frak04'     => $this->efekDokumen($a->frak04, ['ttd_asesi'], $r),
            'ujian'      => $this->efekUjian($a, $r),
            'hasil'      => $this->efekHasil($a, $r),
            'sertifikat' => $this->efekSertifikat($a, $r),
            'pembayaran' => $this->efekPembayaran($a, $r),
            'surveilans' => $this->efekSurveilans($a, $r),
            default      => null,
        };

        return $r;
    }

    private function yangBerubah(array $fields, array $input): array
    {
        $ubah = [];
        foreach ($fields as $key => $f) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $v = $input[$key];

            if ($f['tipe'] === 'file') {
                if ($v instanceof UploadedFile) {
                    $ubah[$key] = ['field' => $f, 'baru' => $v];
                }
                continue;
            }
            if ($f['tipe'] === 'hapus') {
                if ($v === 'hapus' && $f['nilai'] !== null) {
                    $ubah[$key] = ['field' => $f, 'baru' => null];
                }
                continue;
            }

            $baru = $this->form->normal($f, $v);
            if ($f['tipe'] === 'password' ? $baru !== null : $baru !== $f['nilai']) {
                $ubah[$key] = ['field' => $f, 'baru' => $baru];
            }
        }

        return $ubah;
    }

    private function validasi(array $ubah): void
    {
        $rules = $data = $nama = [];
        foreach ($ubah as $key => $u) {
            $f = $u['field'];
            if ($f['tipe'] === 'hapus') {
                continue;
            }
            $tipe = match ($f['tipe']) {
                'date'     => ['date_format:Y-m-d', 'after:1900-01-01', 'before:2100-01-01'],
                'datetime' => ['date_format:Y-m-d\TH:i', 'after:1971-01-01', 'before:2038-01-01'],
                'uang'     => ['numeric'],
                'select'   => [Rule::in(array_keys($f['opsi']))],
                'multi'    => ['array'],
                'file'     => ['file'],
                default    => ['string'],
            };
            $wajib = in_array('required', $f['rules'], true) ? ['bail', 'required'] : ['nullable'];
            $rules[$key] = [...$wajib, ...$tipe, ...$f['rules']];
            $data[$key]  = $u['baru'];
            $nama[$key]  = $this->nama($f);
        }

        Validator::make($data, $rules, [
            'required'    => ':attribute tidak boleh kosong.',
            'email'       => ':attribute bukan email yang valid.',
            'unique'      => ':attribute sudah dipakai data lain.',
            'digits'      => ':attribute harus :digits digit angka.',
            'url'         => ':attribute harus berupa link lengkap (https://…).',
            'in'          => 'Pilihan :attribute tidak valid.',
            'numeric'     => ':attribute harus berupa angka.',
            'date_format' => ':attribute bukan tanggal yang valid.',
            'after'       => ':attribute bukan tanggal yang wajar.',
            'before'      => ':attribute bukan tanggal yang wajar.',
            'image'       => ':attribute harus berupa gambar.',
            'mimes'       => ':attribute harus berformat :values.',
            'uploaded'    => ':attribute gagal diunggah.',
            'max'         => ['string' => ':attribute maksimal :max karakter.', 'file' => ':attribute maksimal 10 MB.', 'numeric' => ':attribute terlalu besar.'],
            'min'         => ['string' => ':attribute minimal :min karakter.', 'numeric' => ':attribute tidak boleh negatif.'],
        ], $nama)->validate();
    }

    // ── Akibat per bagian ─────────────────────────────────────────────────

    private function efekAkun(Asesmen $a, array &$r): void
    {
        $p = $r['pratinjau'];
        $u = $a->user;

        if (isset($r['ubah']['email']) && !isset($r['ubah']['email_verified_at'])) {
            $this->ikut($r, $u, 'email_verified_at', null);
            $p->dampak[] = 'Email baru belum terverifikasi; link verifikasi dikirim ke email tersebut';
        }
        if (isset($r['ubah']['password'])) {
            $this->ikut($r, $u, 'password_changed_at', null);
            $this->ikut($r, $u, 'remember_token', null);
            if ($a->is_collective) {
                $p->dampak[] = 'Asesi diminta mengganti password saat login berikutnya';
            }
        }
        if ($this->perluLoginUlang($r['ubah'])) {
            $p->dampak[] = 'Asesi otomatis keluar dan harus login ulang';
        }
    }

    private function efekBiodata(Asesmen $a, array &$r, bool $samakan): void
    {
        $p = $r['pratinjau'];

        if (isset($r['ubah']['full_name'])) {
            if ($sk = $this->skTerbit($a)) {
                $p->peringatan[] = "SK {$sk->nomor_sk} sudah terbit. Nama di PDF SK tidak ikut berubah.";
            }
            if ($a->certificate || $a->physical_certificate_number) {
                $p->peringatan[] = 'Sertifikat sudah terbit. Nama di file sertifikat tidak ikut berubah.';
            }
        }
        if (!$samakan) {
            return;
        }

        $gender = ['L' => 'Laki-laki', 'P' => 'Perempuan'];
        $tujuan = [
            'full_name'   => [[$a->user, 'name', 'Akun'], [$a->aplsatu, 'nama_lengkap', 'APL-01'], [$a->aplsatu, 'nama_ttd_pemohon', 'APL-01 (penanda tangan)'],
                              [$a->apldua, 'nama_ttd_asesi', 'APL-02 (penanda tangan)'],
                              [$a->frak01, 'nama_asesi', 'FR.AK.01'], [$a->frak01, 'nama_ttd_asesi', 'FR.AK.01 (penanda tangan)'],
                              [$a->frak04, 'nama_asesi', 'FR.AK.04'], [$a->frak04, 'nama_ttd_asesi', 'FR.AK.04 (penanda tangan)']],
            'nik'         => [[$a->aplsatu, 'nik', 'APL-01']],
            'birth_place' => [[$a->aplsatu, 'tempat_lahir', 'APL-01']],
            'birth_date'  => [[$a->aplsatu, 'tanggal_lahir', 'APL-01']],
            'gender'      => [[$a->aplsatu, 'jenis_kelamin', 'APL-01']],
            'phone'       => [[$a->aplsatu, 'hp', 'APL-01']],
            'email'       => [[$a->aplsatu, 'email', 'APL-01']],
            'address'     => [[$a->aplsatu, 'alamat_rumah', 'APL-01']],
            'education'   => [[$a->aplsatu, 'kualifikasi_pendidikan', 'APL-01']],
            'institution' => [[$a->aplsatu, 'nama_institusi', 'APL-01']],
        ];

        foreach ($tujuan as $kolom => $daftar) {
            $baru = $r['ubah'][$kolom]['baru'] ?? null;
            if ($baru === null) {
                continue; // tidak berubah, atau dikosongkan: dokumen lain dibiarkan
            }
            $kena = [];
            foreach ($daftar as [$model, $k, $nama]) {
                // Nama penanda tangan hanya diganti bila dokumennya memang sudah ditandatangani.
                if (!$model || (str_starts_with($k, 'nama_ttd_') && blank($model->{$k}))) {
                    continue;
                }
                $this->ikut($r, $model, $k, $kolom === 'gender' ? $gender[$baru] : $baru);
                $kena[] = $nama;
            }
            if ($kena) {
                $p->dampak[] = $r['ubah'][$kolom]['field']['label'] . ' ikut disamakan di: ' . implode(', ', $kena);
            }
        }
    }

    private function efekProses(Asesmen $a, array &$r): void
    {
        $status = $r['ubah']['status']['baru'] ?? null;
        if (!$status) {
            return;
        }
        $p = $r['pratinjau'];
        $setelahJadwal = in_array($status, self::SETELAH_JADWAL, true);

        if ($setelahJadwal && !$a->schedule_id) {
            $p->peringatan[] = 'Asesi belum punya jadwal, padahal status baru berada setelah penjadwalan.';
        }
        if (!$setelahJadwal && $a->schedule_id) {
            $p->peringatan[] = "Asesi masih terdaftar di jadwal #{$a->schedule_id}. Untuk melepasnya, pakai Keluarkan dari jadwal.";
        }
        if (in_array($status, ['certified', 'certificate_distributed'], true) && $a->hasilUjikom() !== 'kompeten') {
            $p->peringatan[] = 'Hasil asesi ini bukan Kompeten, tetapi statusnya akan menjadi tersertifikasi.';
        }
    }

    /** @param string[] $kolomTtd */
    private function efekDokumen(Model $d, array $kolomTtd, array &$r): void
    {
        foreach ($kolomTtd as $k) {
            if (filled($d->{$k})) {
                $r['pratinjau']->peringatan[] = 'Dokumen ini sudah ditandatangani. Gambar TTD tetap yang lama meskipun isinya berubah.';
                break;
            }
        }

        $status = $r['ubah']['status']['baru'] ?? null;
        if (!$status) {
            return;
        }
        $kolom = $d->getFillable();
        $selesai = in_array($status, ['verified', 'approved'], true);

        if ($status === 'draft') {
            $this->ikut($r, $d, 'submitted_at', null);
        } elseif ($status !== 'returned' && !$d->submitted_at) {
            $this->ikut($r, $d, 'submitted_at', now());
        }
        if (in_array('verified_at', $kolom, true)) {
            if (!$selesai) {
                $this->ikut($r, $d, 'verified_at', null);
                $this->ikut($r, $d, 'verified_by', null);
            } elseif (!$d->verified_at) {
                $this->ikut($r, $d, 'verified_at', now());
                $this->ikut($r, $d, 'verified_by', auth()->id());
            }
        }
    }

    private function efekUjian(Asesmen $a, array &$r): void
    {
        foreach ($r['ubah'] as $u) {
            if ($u['field']['kolom'] === 'gdrive_link') {
                $this->ikut($r, $u['field']['model'], 'uploaded_at', $u['baru'] ? now() : null);
            }
        }
        if ($this->berubahKolom($r['ubah'], 'jawaban')) {
            $r['pratinjau']->peringatan[] = 'Nilai teori asesi dihitung ulang dari jawaban baru.';
        }
        if ($this->skTerbit($a) || filled($a->result)) {
            $r['pratinjau']->peringatan[] = 'Hasil ujikom sudah keluar dan tidak berubah otomatis mengikuti jawaban.';
        }
    }

    private function efekHasil(Asesmen $a, array &$r): void
    {
        $p  = $r['pratinjau'];
        $ba = $a->beritaAcaraAsesi;
        $hasilBerubah = array_key_exists('result', $r['ubah']);
        $hasil = $hasilBerubah ? $r['ubah']['result']['baru'] : $a->result;
        $rekomBaru = $r['ubah']['ba_rekomendasi']['baru'] ?? null;
        $sk = $this->skTerbit($a);

        // Hasil resmi dan rekomendasi berita acara tidak boleh saling bertentangan.
        if ($hasilBerubah && $hasil && $ba) {
            $seharusnya = $hasil === 'kompeten' ? 'K' : 'BK';
            if ($rekomBaru && $rekomBaru !== $seharusnya) {
                $p->tolak[] = 'Hasil resmi dan rekomendasi berita acara bertentangan. Samakan dulu keduanya.';
                return;
            }
            if (!$rekomBaru && $ba->rekomendasi !== $seharusnya) {
                $this->ikut($r, $ba, 'rekomendasi', $seharusnya);
                $p->dampak[] = "Rekomendasi berita acara ikut menjadi {$seharusnya}";
            }
        } elseif (!$hasilBerubah && $rekomBaru && $hasil) {
            $hasil = $rekomBaru === 'K' ? 'kompeten' : 'belum_kompeten';
            $this->ikut($r, $a, 'result', $hasil);
            $hasilBerubah = true;
            $p->dampak[] = 'Hasil resmi ikut menjadi ' . ($rekomBaru === 'K' ? 'Kompeten' : 'Belum Kompeten');
        } elseif ($hasilBerubah && !$hasil && $ba) {
            $p->peringatan[] = 'Hasil resmi dikosongkan, jadi sistem kembali memakai rekomendasi berita acara.';
        }

        if ($hasilBerubah) {
            $status = match (true) {
                $hasil === 'belum_kompeten' && in_array($a->status, ['certified', 'certificate_distributed'], true) => 'assessed',
                $hasil === 'kompeten' && $a->status === 'assessed' && $sk !== null => 'certified',
                default => null,
            };
            if ($status) {
                $this->ikut($r, $a, 'status', $status);
                $p->dampak[] = "Status: {$a->status_label} → " . DataAsesiForm::STATUS_ASESI[$status];
            }
        }

        if ($hasilBerubah || $rekomBaru) {
            if ($sk) {
                $p->peringatan[] = "SK {$sk->nomor_sk} sudah terbit. PDF SK yang tersimpan tidak ikut berubah.";
            }
            if ($ba?->beritaAcara?->isSigned() || $ba?->beritaAcara?->hasFile()) {
                $p->peringatan[] = 'Berita acara sudah ditandatangani atau diunggah asesor. File aslinya tidak ikut berubah.';
            }
            if ($hasil !== 'kompeten' && ($a->certificate || $a->physical_certificate_number)) {
                $p->peringatan[] = 'Asesi ini sudah punya sertifikat. Nomor dan file sertifikatnya tetap tersimpan.';
            }
        }
        if (isset($r['ubah']['hadir']) && $a->schedule_id && HonorPaymentDetail::where('schedule_id', $a->schedule_id)->exists()) {
            $p->peringatan[] = 'Honor asesor untuk jadwal ini sudah dibuat. Jumlah asesi di honor tidak ikut berubah.';
        }
    }

    private function efekSertifikat(Asesmen $a, array &$r): void
    {
        if (isset($r['ubah']['physical_certificate_path']) && !isset($r['ubah']['physical_certificate_uploaded_at'])) {
            $this->ikut($r, $a, 'physical_certificate_uploaded_at', now());
        }
        if (isset($r['ubah']['distributed_at']) && $r['ubah']['distributed_at']['baru'] && $a->status !== 'certificate_distributed') {
            $r['pratinjau']->peringatan[] = 'Status asesi belum "Sertifikat Didistribusikan". Ubah di bagian Status & proses bila perlu.';
        }
    }

    private function efekPembayaran(Asesmen $a, array &$r): void
    {
        $p = $r['pratinjau'];

        foreach ($r['ubah'] as $u) {
            $b = $u['field']['model'];
            if (!$b instanceof Payment) {
                continue;
            }
            $kolom = $u['field']['kolom'];
            if ($kolom === 'status') {
                $verif = $u['baru'] === 'verified';
                $this->ikut($r, $b, 'verified_at', $verif ? now() : null);
                $this->ikut($r, $b, 'verified_by', $verif ? auth()->id() : null);
            }
            if (in_array($kolom, ['status', 'amount'], true)) {
                $berjurnal = JournalEntry::existsFor(Payment::class, $b->id) || JournalEntry::existsFor(Payment::class . '_piutang', $b->id);
                if ($berjurnal) {
                    $p->peringatan[] = "Pembayaran #{$b->id} sudah tercatat di jurnal keuangan. Jurnalnya tidak ikut berubah, beri tahu bendahara.";
                } elseif ($kolom === 'status' && $u['baru'] === 'verified') {
                    $p->peringatan[] = "Pembayaran #{$b->id} menjadi terverifikasi tanpa jurnal. Untuk verifikasi normal, gunakan halaman bendahara.";
                }
            }
        }
        $p->peringatan = array_values(array_unique($p->peringatan));

        if ($a->collective_batch_id && Invoice::whereJsonContains('batch_ids', $a->collective_batch_id)->exists()) {
            $p->peringatan[] = 'Batch asesi ini sudah masuk invoice. Nominal invoice tidak ikut berubah.';
        }
    }

    private function efekSurveilans(Asesmen $a, array &$r): void
    {
        $s = $a->surveilans;
        if (!$this->berubahKolom($r['ubah'], 'jawaban')) {
            return;
        }
        if ($s->diverifikasi_at || $s->ttd_petugas) {
            $r['pratinjau']->dampak[] = 'Verifikasi dan TTD petugas dihapus karena jawaban berubah';
        }
        $this->ikut($r, $s, 'ttd_petugas', null);
        $this->ikut($r, $s, 'diverifikasi_at', null);
    }

    // ── Pembantu ──────────────────────────────────────────────────────────

    private function ikut(array &$r, Model $model, string $kolom, mixed $baru): void
    {
        $r['ikut'][] = ['model' => $model, 'kolom' => $kolom, 'lama' => $model->{$kolom}, 'baru' => $baru];
    }

    private function isi(array $f, mixed $nilai): void
    {
        $model = $f['model'];
        if ($f['jalur'] === null) {
            $model->forceFill([$f['kolom'] => $nilai]);
            return;
        }

        $isi = $model->{$f['kolom']} ?? [];
        if ($f['tipe'] === 'multi') {
            $nilai ??= [];
        } elseif ($nilai !== null && is_int(array_key_first($f['opsi']))) {
            $nilai = (int) $nilai; // skala likert disimpan sebagai angka
        }
        data_set($isi, $f['jalur'], $nilai);
        $model->forceFill([$f['kolom'] => $isi]);
    }

    private function berubahKolom(array $ubah, string $kolom): bool
    {
        return collect($ubah)->contains(fn ($u) => $u['field']['kolom'] === $kolom);
    }

    private function perluLoginUlang(array $ubah): bool
    {
        return isset($ubah['email']) || isset($ubah['password']) || ($ubah['is_active']['baru'] ?? null) === '0';
    }

    private function kirimVerifikasi(array $ubah): bool
    {
        return isset($ubah['email']) && !isset($ubah['email_verified_at']);
    }

    private function skTerbit(Asesmen $a): ?SkHasilUjikom
    {
        return $a->collective_batch_id
            ? SkHasilUjikom::where('collective_batch_id', $a->collective_batch_id)->where('status', 'approved')->first()
            : null;
    }

    private function nama(array $f): string
    {
        return ($f['grup'] ? mb_strimwidth($f['grup'], 0, 80, '…') . ' · ' : '') . $f['label'];
    }

    private function tampil(array $f, mixed $v): string
    {
        return match (true) {
            $f['tipe'] === 'password'   => $v === null ? '(lama)' : '(baru)',
            $f['tipe'] === 'hapus'      => $v === null ? '(dihapus)' : '(ada)',
            $v instanceof UploadedFile  => $v->getClientOriginalName(),
            $v === null                 => '(kosong)',
            $f['tipe'] === 'file'       => '(berkas lama)',
            is_array($v)                => implode(', ', $v),
            $f['tipe'] === 'uang'       => 'Rp ' . number_format((float) $v, 0, ',', '.'),
            $f['tipe'] === 'datetime'   => str_replace('T', ' ', $v),
            default                     => mb_strimwidth((string) ($f['opsi'][$v] ?? $v), 0, 120, '…'),
        };
    }

    private function catat(Asesmen $a, string $bagian, array $r, string $alasan): void
    {
        $sebelum = $sesudah = [];
        foreach ($r['ubah'] as $u) {
            $f = $u['field'];
            $rahasia = in_array($f['tipe'], ['password', 'hapus'], true);
            $nama = $this->nama($f) . " [{$f['key']}]";
            $sebelum[$nama] = $rahasia ? $this->tampil($f, $f['nilai']) : $f['nilai'];
            $sesudah[$nama] = $rahasia ? $this->tampil($f, $u['baru']) : $u['baru'];
        }
        foreach ($r['ikut'] as $k) {
            if (in_array($k['kolom'], ['remember_token', 'ttd_petugas'], true)) {
                continue;
            }
            $teks = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v;
            $nama = '(ikut) ' . $k['model']->getTable() . '.' . $k['kolom'];
            $sebelum[$nama] = $teks($k['lama']);
            $sesudah[$nama] = $teks($k['baru']);
        }

        AuditLogger::log('koreksi.data_asesi', $a,
            'Ubah data ' . DataAsesiForm::BAGIAN[$bagian][0] . " {$a->full_name}",
            ['sebelum' => $sebelum, 'sesudah' => $sesudah, 'alasan' => $alasan]);
    }
}
