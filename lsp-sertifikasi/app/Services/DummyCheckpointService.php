<?php

namespace App\Services;

use App\Models\Asesmen;
use App\Models\Asesor;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraAsesi;
use App\Models\Schedule;
use App\Models\Tuk;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lompat tahap akun simulasi (dummy) ke checkpoint tertentu dengan data
 * pendukung lengkap. Selalu: reset asesi dummy → bangun dari nol sampai target.
 * Data dummy sengaja TIDAK membuat SK, Certificate, maupun Payment.
 */
class DummyCheckpointService
{
    public const CHECKPOINTS = [
        'kosong'          => 'Belum ada',
        'terdaftar'       => 'Terdaftar',
        'pra_asesmen'     => 'Pra-asesmen selesai',
        'terjadwal'       => 'Terjadwal',
        'diases'          => 'Sudah diases (K)',
        'tersertifikasi'  => 'Tersertifikasi',
        'didistribusikan' => 'Sertifikat didistribusikan',
    ];

    public const EMAIL = [
        'tuk'      => 'dummy.tuk@sikaplsp.local',
        'asesor'   => 'dummy.asesor@sikaplsp.local',
        'mandiri'  => 'dummy.asesi.mandiri@sikaplsp.local',
        'kolektif' => 'dummy.asesi.kolektif@sikaplsp.local',
    ];

    public function __construct(
        private DummyAccountResetService $reset,
        private DummySimulationService $simulasi,
        private PraAsesmenLspService $praAsesmen,
    ) {}

    public function akun(string $key): ?User
    {
        return User::where('email', self::EMAIL[$key] ?? null)->where('is_dummy', true)->first();
    }

    public function asesmenOf(string $jenis): ?Asesmen
    {
        $user = $this->akun($jenis);

        return $user ? Asesmen::where('user_id', $user->id)->latest('id')->first() : null;
    }

    /**
     * @param string $jenis 'mandiri' | 'kolektif'
     * @throws \RuntimeException bila akun dummy/checkpoint tidak valid
     */
    public function lompat(string $jenis, string $checkpoint, int $skemaId, User $admin): ?Asesmen
    {
        if (!in_array($jenis, ['mandiri', 'kolektif'], true) || !array_key_exists($checkpoint, self::CHECKPOINTS)) {
            throw new \InvalidArgumentException('Jenis atau checkpoint tidak dikenal.');
        }

        $asesi = $this->akun($jenis);
        $tuk   = ($u = $this->akun('tuk')) ? Tuk::where('user_id', $u->id)->first() : null;
        $asesorUser = $this->akun('asesor');
        $asesor = $asesorUser ? Asesor::where('user_id', $asesorUser->id)->first() : null;

        foreach (['asesi ' . $jenis => $asesi, 'TUK' => $tuk, 'asesor' => $asesor] as $label => $obj) {
            if (!$obj) {
                throw new \RuntimeException("Akun dummy {$label} belum dibuat.");
            }
        }

        $target = array_search($checkpoint, array_keys(self::CHECKPOINTS), true);
        $sampai = fn(string $cp) => array_search($cp, array_keys(self::CHECKPOINTS), true) <= $target;

        $asesmen = DB::transaction(function () use ($jenis, $checkpoint, $skemaId, $admin, $asesi, $tuk, $asesor, $asesorUser, $sampai) {
            $this->reset->reset('asesi_' . $jenis);

            // Kolektif di tahap "Terdaftar": layar ganti password pertama kali tetap
            // muncul, seperti siswa sungguhan yang baru menerima akun dari TUK.
            // Tahap lain (dan mandiri) melewatinya supaya demo langsung ke intinya.
            $tampilkanGantiPassword = $jenis === 'kolektif' && $checkpoint === 'terdaftar';

            $asesi->refresh(); // reset baru saja mengosongkan password_changed_at & signature
            $asesi->update([
                'password_changed_at' => $tampilkanGantiPassword ? null : now(),
                'signature'           => $asesi->signature ?: $this->ttdDummy(),
            ]);

            if (!$sampai('terdaftar')) {
                return null;
            }
            $a = $this->simulasi->createAsesmen($skemaId, $jenis);

            if ($sampai('pra_asesmen')) {
                $a->update([
                    'institution' => 'Instansi Simulasi', 'province_code' => $tuk->province_code,
                    'city_code' => $tuk->city_code, 'status' => 'pra_asesmen_started',
                ]);
                $this->praAsesmen->fillAll($a->fresh(), $admin, ['jabatan' => 'Staf Simulasi']);
                // Tampil seperti diisi asesi sendiri, bukan "diisi LSP".
                foreach (['aplsatu', 'apldua', 'frak01'] as $rel) {
                    $a->fresh($rel)->{$rel}?->update(['diisi_oleh_lsp' => false, 'diisi_oleh' => null]);
                }
            }

            if ($sampai('terjadwal')) {
                $schedule = Schedule::create([
                    'tuk_id'          => $tuk->id,
                    'skema_id'        => $a->skema_id,
                    'asesor_id'       => $asesor->id,
                    'assigned_by'     => $admin->id,
                    'assigned_at'     => now(),
                    'assessment_date' => today(),
                    'start_time'      => '08:00',
                    'end_time'        => '16:00',
                    'location'        => 'Simulasi',
                    'location_type'   => 'offline',
                    'notes'           => 'Jadwal simulasi (akun dummy) — bukan jadwal riil.',
                    'created_by'      => $admin->id,
                    'approval_status' => 'approved',
                    'approved_by'     => $admin->id,
                    'approved_at'     => now(),
                ]);
                $a->update(['schedule_id' => $schedule->id, 'status' => 'scheduled']);
            }

            if ($sampai('diases')) {
                $ba = BeritaAcara::create([
                    'schedule_id' => $a->schedule_id, 'tanggal_pelaksanaan' => today(),
                    'catatan' => 'Simulasi', 'dibuat_oleh' => $asesorUser->id,
                ]);
                BeritaAcaraAsesi::create(['berita_acara_id' => $ba->id, 'asesmen_id' => $a->id, 'rekomendasi' => 'K']);
                $a->update(['hadir' => true, 'status' => 'assessed']);
            }

            if ($sampai('tersertifikasi')) {
                $a->update(['status' => 'certified', 'result' => 'kompeten']);
            }

            if ($sampai('didistribusikan')) {
                $a->update(['status' => 'certificate_distributed', 'distributed_at' => now(), 'distributed_by' => $admin->id]);
            }

            return $a->fresh();
        });

        Log::info("[Simulasi] Admin #{$admin->id} lompat asesi dummy {$jenis} ke '{$checkpoint}'" . ($asesmen ? " (asesmen #{$asesmen->id})" : ''));

        return $asesmen;
    }

    /** Checkpoint tertinggi yang sudah terpenuhi oleh asesmen (status bisa di antara checkpoint). */
    public function checkpointSaatIni(?Asesmen $a): string
    {
        if (!$a) {
            return 'kosong';
        }

        return match (true) {
            $a->status === 'certificate_distributed'              => 'didistribusikan',
            $a->status === 'certified'                            => 'tersertifikasi',
            $a->status === 'assessed'                             => 'diases',
            in_array($a->status, ['scheduled', 'asesmen_started', 'pra_asesmen_completed'], true) => 'terjadwal',
            $a->status === 'pra_asesmen_started'                  => 'pra_asesmen',
            default                                               => 'terdaftar',
        };
    }

    /** PNG tanda tangan coretan sederhana (base64 tanpa prefix), seperti users.signature. */
    private function ttdDummy(): string
    {
        $im = imagecreatetruecolor(300, 100);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $c = imagecolorallocate($im, 20, 40, 120);
        imagesetthickness($im, 3);
        $pts = [[20, 70], [60, 30], [90, 75], [130, 25], [160, 70], [200, 40], [240, 65], [280, 35]];
        for ($i = 1; $i < count($pts); $i++) {
            imageline($im, $pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1], $c);
        }
        ob_start();
        imagepng($im);

        return base64_encode(ob_get_clean());
    }
}
