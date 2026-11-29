<?php

namespace App\Services;

use App\Models\AplDua;
use App\Models\AplDuaJawaban;
use App\Models\AplSatu;
use App\Models\Asesmen;
use App\Models\FrAk01;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Pengisian dokumen pra-asesmen (APL-01, APL-02, FR.AK.01) oleh LSP
 * untuk batch "pra-asesmen menyusul". Dipakai oleh impor Excel & form admin.
 *
 * Aturan: dokumen berstatus verified/approved TIDAK pernah ditimpa
 * (method fill* mengembalikan null). Dokumen yang diisi ditandai
 * diisi_oleh_lsp + diisi_oleh, berstatus submitted.
 */
class PraAsesmenLspService
{
    public const STATUS_TERKUNCI = ['verified', 'approved'];

    /** Kunci $data => kolom asesmens. kode_pos & jabatan hanya untuk APL-01. */
    private const BIODATA_MAP = [
        'full_name'     => 'full_name',
        'nik'           => 'nik',
        'birth_place'   => 'birth_place',
        'birth_date'    => 'birth_date',
        'gender'        => 'gender',
        'address'       => 'address',
        'phone'         => 'phone',
        'email'         => 'email',
        'education'     => 'education',
        'institution'   => 'institution',
        'city_code'     => 'city_code',
        'province_code' => 'province_code',
        'occupation'    => 'occupation',
        'budget_source' => 'budget_source',
    ];

    public function updateBiodata(Asesmen $a, array $data): void
    {
        $update = [];
        foreach (self::BIODATA_MAP as $key => $column) {
            if (isset($data[$key]) && $data[$key] !== '') {
                $update[$column] = $data[$key];
            }
        }

        if ($update) {
            $a->update($update);
        }
    }

    public function fillApl01(Asesmen $a, User $admin, array $data = []): ?AplSatu
    {
        $a->loadMissing(['aplsatu', 'user']);
        if ($this->terkunci($a->aplsatu)) {
            return null;
        }

        $nilai = fn(string $key, $fallback) => (isset($data[$key]) && $data[$key] !== '') ? $data[$key] : $fallback;

        // apl_01.tanggal_lahir wajib (NOT NULL): tanpa tanggal lahir APL-01 belum bisa dibuat,
        // dan tetap terhitung "belum lengkap" di pengingat dokumen menyusul.
        if (!$nilai('birth_date', $a->birth_date)) {
            return null;
        }

        $fields = [
            'nama_lengkap'           => $nilai('full_name', $a->full_name ?? $a->user?->name ?? ''),
            'nik'                    => $nilai('nik', $a->nik ?? ''),
            'tempat_lahir'           => $nilai('birth_place', $a->birth_place ?? ''),
            'tanggal_lahir'          => $nilai('birth_date', $a->birth_date),
            'jenis_kelamin'          => $this->jenisKelamin($nilai('gender', $a->gender)),
            'kebangsaan'             => 'Indonesia',
            'alamat_rumah'           => $nilai('address', $a->address ?? ''),
            'hp'                     => $nilai('phone', $a->phone ?? ''),
            'email'                  => $nilai('email', $a->email ?? $a->user?->email ?? ''),
            'kualifikasi_pendidikan' => $nilai('education', $a->education ?? ''),
            'nama_institusi'         => $nilai('institution', $a->institution ?? ''),
            'tujuan_asesmen'         => 'Sertifikasi',
        ];
        if (isset($data['kode_pos']) && $data['kode_pos'] !== '') {
            $fields['kode_pos'] = $data['kode_pos'];
        }
        if (isset($data['jabatan']) && $data['jabatan'] !== '') {
            $fields['jabatan'] = $data['jabatan'];
        }

        $apl01 = AplSatu::updateOrCreate(
            ['asesmen_id' => $a->id],
            array_merge($fields, $this->penandaLsp($admin), [
                'status'       => 'submitted',
                'submitted_at' => now(),
            ])
        );

        $this->initBuktiTidakAda($apl01);

        $signature = $a->user?->signature;
        if ($signature) {
            $apl01->update([
                'ttd_pemohon'         => $signature,
                'tanggal_ttd_pemohon' => now(),
                'nama_ttd_pemohon'    => $apl01->nama_lengkap,
            ]);
        }

        return $apl01->fresh();
    }

    /**
     * @param array<int, array{jawaban: string, bukti?: ?string}>|null $jawaban null = semua elemen 'K'
     */
    public function fillApl02(Asesmen $a, User $admin, ?array $jawaban = null): ?AplDua
    {
        $a->loadMissing(['apldua', 'user', 'skema.unitKompetensis.elemens']);
        if ($this->terkunci($a->apldua)) {
            return null;
        }

        $apl02 = AplDua::updateOrCreate(
            ['asesmen_id' => $a->id],
            array_merge($this->penandaLsp($admin), $this->ttdAsesi($a), [
                'status'       => 'submitted',
                'submitted_at' => now(),
            ])
        );

        $elemenIds = $a->skema?->unitKompetensis->flatMap->elemens->pluck('id') ?? collect();
        foreach ($elemenIds as $elemenId) {
            $row = $jawaban[$elemenId] ?? null;
            AplDuaJawaban::updateOrCreate(
                ['apl_02_id' => $apl02->id, 'elemen_id' => $elemenId],
                [
                    'jawaban' => $row['jawaban'] ?? 'K',
                    'bukti'   => isset($row['bukti']) ? mb_substr((string) $row['bukti'], 0, 1000) : null,
                ]
            );
        }

        return $apl02->fresh('jawabans');
    }

    /**
     * @param array<string, bool>|null $bukti flag bukti_* ; null = turunkan dari distribusi jadwal
     */
    public function fillFrAk01(Asesmen $a, User $admin, ?array $bukti = null, ?string $buktiLainnyaKet = null): ?FrAk01
    {
        $a->loadMissing(['frak01', 'user', 'skema', 'tuk', 'schedule.asesor']);
        if ($this->terkunci($a->frak01)) {
            return null;
        }

        $schedule = $a->schedule;
        $bukti ??= $this->buktiDariJadwal($a);

        $flags = [];
        foreach (self::BUKTI_FLAGS as $flag) {
            $flags[$flag] = (bool) ($bukti[$flag] ?? false);
        }

        $frak01 = FrAk01::updateOrCreate(
            ['asesmen_id' => $a->id],
            array_merge($flags, $this->penandaLsp($admin), $this->ttdAsesi($a), [
                'bukti_lainnya_keterangan' => $buktiLainnyaKet,
                'skema_judul'   => $a->skema?->name,
                'skema_nomor'   => $a->skema?->nomor_skema ?? $a->skema?->code,
                'tuk_nama'      => $a->tuk?->name,
                'waktu_asesmen' => $schedule?->start_time
                    ? $schedule->start_time . ($schedule->end_time ? ' – ' . $schedule->end_time : '')
                    : null,
                'hari_tanggal'  => $schedule?->assessment_date?->translatedFormat('l, d F Y'),
                'nama_asesor'   => $schedule?->asesor?->nama,
                'nama_asesi'    => $a->full_name,
                'status'        => 'submitted',
                'submitted_at'  => now(),
            ])
        );

        return $frak01->fresh();
    }

    public const BUKTI_FLAGS = [
        'bukti_verifikasi_portofolio',
        'bukti_observasi_langsung',
        'bukti_pertanyaan_lisan',
        'bukti_lainnya',
        'bukti_hasil_review_produk',
        'bukti_hasil_kegiatan_terstruktur',
        'bukti_pertanyaan_tertulis',
        'bukti_pertanyaan_wawancara',
    ];

    /** @return array{apl01: ?AplSatu, apl02: ?AplDua, frak01: ?FrAk01} */
    public function fillAll(Asesmen $a, User $admin, array $biodata = []): array
    {
        return DB::transaction(function () use ($a, $admin, $biodata) {
            $this->updateBiodata($a, $biodata);
            $a->refresh();

            return [
                'apl01'  => $this->fillApl01($a, $admin, $biodata),
                'apl02'  => $this->fillApl02($a, $admin),
                'frak01' => $this->fillFrAk01($a, $admin),
            ];
        });
    }

    /**
     * Simpan TTD asesi (PNG/JPG maks 1 MB) ke users.signature, lalu terapkan
     * ke dokumen yang belum terkunci.
     */
    public function saveSignature(Asesmen $a, UploadedFile $file, User $admin): void
    {
        Validator::make(['ttd' => $file], [
            'ttd' => 'required|file|mimes:png,jpg,jpeg|max:1024',
        ], [
            'ttd.mimes' => 'Tanda tangan harus berupa file PNG atau JPG.',
            'ttd.max'   => 'Ukuran file tanda tangan maksimal 1 MB.',
        ])->validate();

        $base64 = base64_encode(file_get_contents($file->getRealPath()));

        DB::transaction(function () use ($a, $base64, $admin) {
            $a->user->update(['signature' => $base64]);
            $a->refresh()->load(['aplsatu', 'apldua', 'frak01']);

            if ($a->aplsatu && !$this->terkunci($a->aplsatu)) {
                $a->aplsatu->update([
                    'ttd_pemohon'         => $base64,
                    'tanggal_ttd_pemohon' => now(),
                    'nama_ttd_pemohon'    => $a->aplsatu->nama_lengkap,
                ]);
            }
            foreach (['apldua', 'frak01'] as $rel) {
                $doc = $a->{$rel};
                if ($doc && !$this->terkunci($doc)) {
                    $doc->update([
                        'ttd_asesi'         => $base64,
                        'nama_ttd_asesi'    => $a->full_name,
                        'tanggal_ttd_asesi' => now(),
                    ]);
                }
            }
        });

        Log::info('[PRA-ASESMEN-LSP] TTD asesi diupload', ['asesmen_id' => $a->id, 'admin_id' => $admin->id]);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /**
     * Bukti kelengkapan default (sama dengan alur asesi), tapi berstatus "Tidak Ada":
     * batch menyusul belum tentu menyerahkan berkas — admin yang mengubah statusnya.
     * Baris yang sudah ada tidak diubah.
     */
    private function initBuktiTidakAda(AplSatu $apl01): void
    {
        foreach (app(Apl01Service::class)->getDefaultBuktiDokumen() as $kategori => $dokumenList) {
            foreach ($dokumenList as $dokumen) {
                \App\Models\AplSatuBukti::firstOrCreate(
                    ['apl_01_id' => $apl01->id, 'kategori' => $kategori, 'nama_dokumen' => $dokumen],
                    ['status' => 'Tidak Ada']
                );
            }
        }
    }

    private function terkunci($doc): bool
    {
        return $doc !== null && in_array($doc->status, self::STATUS_TERKUNCI);
    }

    private function penandaLsp(User $admin): array
    {
        return ['diisi_oleh_lsp' => true, 'diisi_oleh' => $admin->id];
    }

    private function ttdAsesi(Asesmen $a): array
    {
        $signature = $a->user?->signature;
        if (!$signature) {
            return [];
        }

        return [
            'ttd_asesi'         => $signature,
            'nama_ttd_asesi'    => $a->full_name,
            'tanggal_ttd_asesi' => now(),
        ];
    }

    private function jenisKelamin($gender): string
    {
        return match (strtolower((string) $gender)) {
            'p', 'perempuan', 'female', 'wanita', 'f' => 'Perempuan',
            default => 'Laki-laki',
        };
    }

    /** @return array<string, bool> */
    private function buktiDariJadwal(Asesmen $a): array
    {
        $schedule = $a->schedule;
        if (!$schedule) {
            return [];
        }

        return [
            'bukti_observasi_langsung'    => $schedule->distribusiSoalObservasi()->exists(),
            'bukti_verifikasi_portofolio' => $schedule->distribusiPortofolio()->exists(),
            'bukti_pertanyaan_tertulis'   => $schedule->distribusiSoalTeori()->exists(),
        ];
    }
}
