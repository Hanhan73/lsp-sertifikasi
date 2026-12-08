<?php

namespace Tests\Feature\Surveilans;

use App\Models\Asesmen;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraAsesi;
use Illuminate\Support\Collection;
use Tests\Concerns\MakesPraAsesmenFixtures;

trait SurveilansTestHelpers
{
    use MakesPraAsesmenFixtures;

    /** Batch berjadwal dengan status tertentu. @return Collection<int, Asesmen> */
    protected function makeScheduledBatch(int $count, string $status): Collection
    {
        $batch    = $this->makeBatch($count, false, 'scheduled');
        $schedule = $this->makeScheduleFor($batch);
        $batch->each(fn($a) => $a->update(['status' => $status]));

        return $batch->map->fresh();
    }

    protected function giveRekomendasi(Asesmen $a, string $rekom): void
    {
        $ba = BeritaAcara::firstOrCreate(
            ['schedule_id' => $a->schedule_id],
            ['tanggal_pelaksanaan' => today(), 'dibuat_oleh' => $this->makeAdmin()->id]
        );
        BeritaAcaraAsesi::create(['berita_acara_id' => $ba->id, 'asesmen_id' => $a->id, 'rekomendasi' => $rekom]);
    }

    protected function validPayload(array $overrides = []): array
    {
        return array_merge([
            'nama'                     => 'Ani',
            'no_sertifikat'            => 'NO-123',
            'skema'                    => 'Skema X',
            'tanggal_ujikom'           => '2026-10-29',
            'tahun_sertifikat'         => '2026',
            'instansi'                 => 'PT JISS',
            'jabatan'                  => 'Staf',
            'kontak'                   => '08123456789',
            'status_pekerjaan'         => 'Bekerja di perusahaan swasta',
            'kesesuaian_pekerjaan'     => 'Sesuai',
            'perubahan_jabatan'        => 'Ya, mendapatkan tambahan tanggung jawab',
            'penerapan'                => [5, 4, 4, 5, 4, 4, 5, 5],
            'relevansi'                => 'Relevan',
            'pelatihan_setelah'        => 'Tidak',
            'perkembangan_teknologi'   => 'Ya',
            'kompetensi_ditingkatkan'  => ['Komunikasi bisnis', 'Pengelolaan data dan informasi'],
            'manfaat'                  => [4, 4, 5, 4, 4],
            'manfaat_nyata'            => 'Lebih percaya diri.',
            'ada_kendala'              => 'Tidak',
            'kendala'                  => null,
            'butuh_pelatihan_lanjutan' => 'Ya',
            'saran'                    => null,
            'pernyataan'               => '1',
        ], $overrides);
    }
}
